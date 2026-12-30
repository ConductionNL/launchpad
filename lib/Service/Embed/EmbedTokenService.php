<?php

/**
 * EmbedTokenService
 *
 * The lifecycle of embed tokens (REQ-EMB-001, REQ-EMB-002, REQ-EMB-009):
 * issue a signed JWT once and keep only its hash, show metadata without it,
 * validate a presented JWT (signature, expiry, the stored hash, revocation),
 * revoke and un-revoke, re-issue. Input is validated before anything is
 * stored, so a refused create leaves no row.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service\Embed
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service\Embed;

use OCA\LaunchPad\Entity\EmbedToken;
use OCA\LaunchPad\Exception\InvalidTokenException;
use OCA\LaunchPad\Exception\TokenExpiredException;
use OCA\LaunchPad\Exception\TokenRevokedException;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Issues, shows, validates and revokes embed tokens.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) The entity classes are stateless value helpers: named constructors and pure converters.
 *
 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-001--token-issuance-returns-jwt-exactly-once
 */
class EmbedTokenService {

	/**
	 * The one-time warning that accompanies a new JWT.
	 *
	 * @var string
	 */
	public const WARNING = 'keepThisSafe: This JWT is shown only once. Save it now. If lost, you must re-issue the token.';

	/**
	 * The issuer claim of every embed token.
	 *
	 * @var string
	 */
	public const ISSUER = 'launchpad';

	/**
	 * The notification subject sent to a revoked token's creator.
	 *
	 * @var string
	 */
	public const REVOKED_SUBJECT = 'embed_token_revoked';

	public const RESTORED_SUBJECT = 'embed_token_restored';

	/**
	 * Constructor.
	 *
	 * @param EmbedObjectStore         $store       The register objects.
	 * @param SigningKeyService        $keys        The signing keys.
	 * @param JwtSigningService        $jwt         Signs and verifies.
	 * @param EmbedTokenInputValidator $validator   Validates a create payload.
	 * @param RevocationCache          $revocations The 60-second revocation cache.
	 * @param ITimeFactory             $time        The clock.
	 * @param EmbedTokenNotifier       $notifier    Tells a creator their token was revoked or restored.
	 * @param EmbedTokenAudit          $audit       Writes the lifecycle steps to the audit log.
	 */
	public function __construct(
		private readonly EmbedObjectStore $store,
		private readonly SigningKeyService $keys,
		private readonly JwtSigningService $jwt,
		private readonly EmbedTokenInputValidator $validator,
		private readonly RevocationCache $revocations,
		private readonly ITimeFactory $time,
		private readonly EmbedTokenNotifier $notifier,
		private readonly EmbedTokenAudit $audit,
	) {
	}//end __construct()

	/**
	 * Issue a token: validate, store, sign, store the hash, return the JWT once.
	 *
	 * @param array<string, mixed> $input  The create payload.
	 * @param string               $userId The issuing admin.
	 *
	 * @return array<string, mixed> {id, name, jwt, warning, createdAt}, or a refusal
	 *                              {status: error, error, message, fieldErrors}.
	 *
	 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-001--token-issuance-returns-jwt-exactly-once
	 */
	public function createToken(array $input, string $userId): array {
		$refusal = $this->validator->refusalFor(input: $input);
		if ($refusal !== null) {
			return $refusal;
		}

		$now   = $this->nowIso();
		$token = EmbedToken::fromObject(
			object: [
				'name'            => trim((string)$input['name']),
				'description'     => (string)($input['description'] ?? ''),
				'subject'         => self::subjectOf(subject: $input['subject']),
				'scope'           => self::scopeOf(scope: $input['scope'] ?? []),
				'hostOrigins'     => array_values($input['hostOrigins']),
				'tenantThemeId'   => $input['tenantThemeId'] ?? null,
				'tokenExpiresAt'  => $input['tokenExpiresAt'] ?? null,
				'rateLimitPolicy' => $input['rateLimitPolicy'] ?? null,
				'createdBy'       => $userId,
				'createdAt'       => $now,
			]
		);

		$issued = $this->issue(token: $token);
		$this->audit->record(message: 'LaunchPad embed token "%s" (%s) issued by %s', params: [$issued['name'], $issued['id'], $userId]);

		return $issued;
	}//end createToken()

	/**
	 * A token's metadata (no JWT, no hash) with its actions, or null.
	 *
	 * @param string $id The token id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-001--token-issuance-returns-jwt-exactly-once
	 */
	public function getToken(string $id): ?array {
		$token = $this->load(id: $id);
		if ($token === null) {
			return null;
		}

		return $token->metadata() + ['actions' => self::actionsOf(token: $token)];
	}//end getToken()

	/**
	 * Every token's metadata, newest first.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/embedded-analytics/tasks.md#task-4
	 */
	public function listTokens(): array {
		$tokens = array_map(
			static fn (array $object): array => EmbedToken::fromObject(object: $object)->metadata(),
			$this->store->findBy(schema: EmbedObjectStore::TOKENS)
		);
		usort($tokens, static fn (array $a, array $b): int => strcmp((string)$b['createdAt'], (string)$a['createdAt']));

		return $tokens;
	}//end listTokens()

	/**
	 * Update what may change on a token: name, description, rate limit.
	 * Subject, scope and host origins are signed into the JWT and never change;
	 * any other field in the input is ignored.
	 *
	 * @param string               $id    The token id.
	 * @param array<string, mixed> $input {name?, description?, rateLimitPolicy?}.
	 *
	 * @return array<string, mixed>|null The updated metadata, a refusal, or null when there is no such token.
	 *
	 * @spec openspec/changes/embedded-analytics/tasks.md#task-32
	 */
	public function updateToken(string $id, array $input): ?array {
		$token = $this->load(id: $id);
		if ($token === null) {
			return null;
		}

		$object = $token->toObject();
		if (array_key_exists('name', $input) === true) {
			if (trim((string)$input['name']) === '') {
				return EmbedTokenInputValidator::refusal(error: 'invalid_name', message: 'Give the token a name.', field: 'name');
			}

			$object['name'] = trim((string)$input['name']);
		}

		if (array_key_exists('description', $input) === true) {
			$object['description'] = (string)$input['description'];
		}

		if (array_key_exists('rateLimitPolicy', $input) === true) {
			$refusal = EmbedTokenInputValidator::policyRefusal(policy: $input['rateLimitPolicy']);
			if ($refusal !== null) {
				return $refusal;
			}

			$object['rateLimitPolicy'] = $input['rateLimitPolicy'];
		}

		$object['updatedAt'] = $this->nowIso();
		$updated = EmbedToken::fromObject(object: $this->store->save(schema: EmbedObjectStore::TOKENS, object: $object));

		return $updated->metadata() + ['actions' => self::actionsOf(token: $updated)];
	}//end updateToken()

	/**
	 * The stored token a presented JWT stands for, when it holds.
	 *
	 * @param string $jwt The presented JWT.
	 *
	 * @return EmbedToken
	 *
	 * @throws InvalidTokenException  When the signature, the claims or the stored hash do not match.
	 * @throws TokenExpiredException  When the token has expired.
	 * @throws TokenRevokedException  When the token is revoked.
	 *
	 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-002--public-render-route-validates-jwt-and-enforces-scope
	 */
	public function validateToken(string $jwt): EmbedToken {
		$claims = $this->jwt->verify(jwt: $jwt, keys: $this->keys->keys());
		if (($claims['iss'] ?? null) !== self::ISSUER || is_string($claims['jti'] ?? null) === false) {
			throw new InvalidTokenException(message: 'The token was not issued by Launchpad.');
		}

		$token = $this->load(id: $claims['jti']);
		// The hash comparison runs whether or not the row exists, so a missing
		// row and a wrong token cost the same.
		$stored = ($token->tokenHash ?? str_repeat('0', 64));
		if (hash_equals($stored, hash('sha256', $jwt)) === false || $token === null) {
			throw new InvalidTokenException(message: 'The token is not a current Launchpad token.');
		}

		if ($this->revocations->isRevoked(tokenId: $token->id, lookup: static fn (): bool => $token->isRevoked()) === true) {
			throw new TokenRevokedException(message: 'The token has been revoked.');
		}

		if ($token->isExpiredAt(now: $this->time->getTime()) === true) {
			throw new TokenExpiredException(message: 'The token has expired.');
		}

		return $token;
	}//end validateToken()

	/**
	 * Revoke a token and tell its creator.
	 *
	 * @param string      $id     The token id.
	 * @param string      $reason One of EmbedToken::REASONS.
	 * @param string|null $notes  Free text.
	 * @param string      $userId The revoking admin.
	 *
	 * @return array<string, mixed>|null The updated metadata, a refusal for a bad reason, null when there is no such token.
	 *
	 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-009--token-revocation-takes-effect-within-60-seconds
	 */
	public function revokeToken(string $id, string $reason, ?string $notes, string $userId): ?array {
		$refusal = self::reasonRefusal(reason: $reason);
		if ($refusal !== null) {
			return $refusal;
		}

		$token = $this->load(id: $id);
		if ($token === null) {
			return null;
		}

		$revoked = $token->revoked(revokedAt: $this->nowIso(), reason: $reason, notes: $notes, revokedBy: $userId);
		$this->storeRevoked(revoked: $revoked);
		$this->audit->record(message: 'LaunchPad embed token "%s" (%s) revoked by %s, reason %s', params: [$revoked->name, $revoked->id, $userId, $reason]);

		return $revoked->metadata() + ['actions' => self::actionsOf(token: $revoked)];
	}//end revokeToken()

	/**
	 * The refusal for a revocation reason that is not one of EmbedToken::REASONS, null for a valid one.
	 *
	 * @param string $reason The submitted reason.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function reasonRefusal(string $reason): ?array {
		if (in_array($reason, EmbedToken::REASONS, true) === true) {
			return null;
		}

		return EmbedTokenInputValidator::refusal(
			error: 'invalid_reason',
			message: 'Choose a revocation reason: ' . implode(', ', EmbedToken::REASONS) . '.',
			field: 'reason'
		);
	}//end reasonRefusal()

	/**
	 * Store a revoked token, mark it in the revocation list and tell its creator.
	 *
	 * @param EmbedToken $revoked The revoked token.
	 *
	 * @return void
	 */
	private function storeRevoked(EmbedToken $revoked): void {
		$this->store->save(schema: EmbedObjectStore::TOKENS, object: $revoked->toObject());
		$this->revocations->markRevoked(tokenId: $revoked->id);
		$this->notifier->revoked(token: $revoked);
	}//end storeRevoked()

	/**
	 * Clear a token's revocation.
	 *
	 * @param string      $id     The token id.
	 * @param string|null $userId The admin, for the audit log.
	 *
	 * @return array<string, mixed>|null The updated metadata, null when there is no such token.
	 *
	 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-009--token-revocation-takes-effect-within-60-seconds
	 */
	public function unrevokeToken(string $id, ?string $userId=null): ?array {
		$token = $this->load(id: $id);
		if ($token === null) {
			return null;
		}

		$restored = $token->unrevoked(restoredAt: $this->nowIso());
		$history = ['unrevokedAt' => $restored->updatedAt, 'unrevokedBy' => $userId];
		$this->store->save(schema: EmbedObjectStore::TOKENS, object: $restored->toObject() + $history);
		$this->revocations->purge(tokenId: $token->id);
		$this->audit->record(message: 'LaunchPad embed token "%s" (%s) restored by %s', params: [$restored->name, $restored->id, (string)$userId]);
		$this->notifier->restored(token: $restored, history: $history);

		return $restored->metadata() + $history + ['actions' => self::actionsOf(token: $restored)];
	}//end unrevokeToken()

	/**
	 * Re-issue: revoke the token as `re-issued` and issue a new one like it.
	 *
	 * @param string $id     The token id.
	 * @param string $userId The admin.
	 *
	 * @return array<string, mixed>|null The new token's create response, null when there is no such token.
	 *
	 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-001--token-issuance-returns-jwt-exactly-once
	 */
	public function reissueToken(string $id, string $userId): ?array {
		$token = $this->load(id: $id);
		if ($token === null) {
			return null;
		}

		$now = $this->nowIso();
		if ($token->isRevoked() === false) {
			$retired = $token->revoked(revokedAt: $now, reason: 're-issued', notes: null, revokedBy: $userId);
			$this->store->save(schema: EmbedObjectStore::TOKENS, object: $retired->toObject());
			$this->revocations->markRevoked(tokenId: $token->id);
		}

		$fresh = $token->toObject();
		foreach (['id', 'tokenHash', 'keyId', 'revokedAt', 'revocationReason', 'revocationNotes', 'revokedBy', 'updatedAt'] as $field) {
			unset($fresh[$field]);
		}

		$issued = $this->issue(token: EmbedToken::fromObject(object: ['createdBy' => $userId, 'createdAt' => $now] + $fresh));
		$this->audit->record(message: 'LaunchPad embed token "%s" (%s) re-issued as %s by %s', params: [$token->name, $token->id, $issued['id'], $userId]);

		return $issued;
	}//end reissueToken()

	/**
	 * Drop a token's cached revocation answer, so every worker reads the store.
	 *
	 * @param string $id The token id.
	 *
	 * @return string|null The purge time, null when there is no such token.
	 *
	 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-009--token-revocation-takes-effect-within-60-seconds
	 */
	public function purgeCache(string $id): ?string {
		if ($this->load(id: $id) === null) {
			return null;
		}

		$this->revocations->purge(tokenId: $id);

		return $this->nowIso();
	}//end purgeCache()

	/**
	 * Store a token, sign its JWT under its id, store the hash.
	 *
	 * @param EmbedToken $token The token, not stored yet.
	 *
	 * @return array<string, mixed> {id, name, jwt, warning, createdAt}.
	 */
	private function issue(EmbedToken $token): array {
		$keys   = $this->keys->keysWithActive();
		$active = $this->jwt->activeKey(keys: $keys);
		// The JWT needs the stored id, so the first write carries a random hash
		// that no token matches and that the schema's pattern accepts.
		$stored = EmbedToken::fromObject(
			object: $this->store->save(
				schema: EmbedObjectStore::TOKENS,
				object: ['tokenHash' => bin2hex(random_bytes(32))] + $token->toObject()
			)
		);

		$claims = $this->claimsFor(token: $stored);
		$jwt = $this->jwt->sign(claims: $claims, keys: $keys);
		$this->store->save(
			schema: EmbedObjectStore::TOKENS,
			object: ['tokenHash' => hash('sha256', $jwt), 'keyId' => (string)$active['kid']] + $stored->toObject()
		);

		return [
			'id'        => $stored->id,
			'name'      => $stored->name,
			'jwt'       => $jwt,
			'warning'   => self::WARNING,
			'createdAt' => $stored->createdAt,
		];
	}//end issue()

	/**
	 * The JWT claims of a stored token.
	 *
	 * @param EmbedToken $token The stored token, with its id.
	 *
	 * @return array<string, mixed> The claims.
	 */
	private function claimsFor(EmbedToken $token): array {
		$claims = [
			'iss'         => self::ISSUER,
			'jti'         => $token->id,
			'sub'         => (string)($token->subject['type'] ?? '') . ':' . (string)($token->subject['id'] ?? ''),
			'scope'       => $token->scope,
			'hostOrigins' => $token->hostOrigins,
			'iat'         => $this->time->getTime(),
		];
		if ($token->tokenExpiresAt !== null) {
			$claims['exp'] = (int)strtotime($token->tokenExpiresAt);
		}

		return $claims;
	}//end claimsFor()

	/**
	 * The stored subject: type and id, and the filter context when one is given.
	 *
	 * @param array<string, mixed> $subject The validated subject.
	 *
	 * @return array<string, mixed>
	 */
	private static function subjectOf(array $subject): array {
		$stored = ['type' => $subject['type'], 'id' => $subject['id']];
		if (is_array($subject['filterContext'] ?? null) === true) {
			$stored['filterContext'] = $subject['filterContext'];
		}

		return $stored;
	}//end subjectOf()

	/**
	 * The stored scope, with its defaults filled in.
	 *
	 * @param array<string, mixed> $scope The validated scope.
	 *
	 * @return array<string, mixed>
	 */
	private static function scopeOf(array $scope): array {
		return [
			'mode'           => (string)($scope['mode'] ?? EmbedToken::MODE_READ),
			'allowedFilters' => array_values(array_filter((array)($scope['allowedFilters'] ?? []), is_string(...))),
			'allowedActions' => array_values((array)($scope['allowedActions'] ?? [])),
		];
	}//end scopeOf()

	/**
	 * The actions an admin can take on a token.
	 *
	 * @param EmbedToken $token The token.
	 *
	 * @return list<array<string, string>>
	 */
	private static function actionsOf(EmbedToken $token): array {
		$actions = [['id' => 're-issue', 'label' => 'Re-issue token', 'description' => 'Revoke this token and generate a new one']];
		if ($token->isRevoked() === true) {
			$actions[] = ['id' => 'unrevoke', 'label' => 'Un-revoke token', 'description' => 'Accept this token again'];
			$actions[] = ['id' => 'purge-cache', 'label' => 'Purge cache', 'description' => 'Make every render worker re-read this token now'];

			return $actions;
		}

		$actions[] = ['id' => 'revoke', 'label' => 'Revoke token', 'description' => 'Stop this token from rendering'];

		return $actions;
	}//end actionsOf()

	/**
	 * A stored token, or null.
	 *
	 * @param string $id The token id.
	 *
	 * @return EmbedToken|null
	 */
	private function load(string $id): ?EmbedToken {
		$object = $this->store->find(schema: EmbedObjectStore::TOKENS, id: $id);

		if ($object === null) {
			return null;
		}

		return EmbedToken::fromObject(object: $object);
	}//end load()

	/**
	 * Now, as ISO 8601 in UTC.
	 *
	 * @return string
	 */
	private function nowIso(): string {
		return gmdate('Y-m-d\TH:i:s\Z', $this->time->getTime());
	}//end nowIso()
}//end class

<?php

/**
 * EmbedToken
 *
 * One `embed_token` object of the launchpad register: what a token renders,
 * what it may do, where it may be framed, and whether it still holds. The
 * token itself is never part of it, only its sha256 hash.
 *
 * @category  Entity
 * @package   OCA\LaunchPad\Entity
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

namespace OCA\LaunchPad\Entity;

/**
 * An embed token record.
 *
 * @spec openspec/changes/embedded-analytics/tasks.md#task-2
 */
final class EmbedToken {

	/**
	 * Read-only scope: GET and HEAD only.
	 *
	 * @var string
	 */
	public const MODE_READ = 'read';

	/**
	 * Read with the interactions the scope lists.
	 *
	 * @var string
	 */
	public const MODE_INTERACT = 'read-with-interactions';

	/**
	 * The actions a scope may allow.
	 *
	 * @var list<string>
	 */
	public const ACTIONS = ['interact', 'export', 'drillDown'];

	/**
	 * The reasons a token may be revoked for.
	 *
	 * @var list<string>
	 */
	public const REASONS = ['compromised', 'no_longer_needed', 'host_decommissioned', 're-issued', 'other'];

	/**
	 * The object id ('' before the first save).
	 *
	 * @var string
	 */
	public readonly string $id;

	/**
	 * The kid it was signed with.
	 *
	 * @var string
	 */
	public readonly string $keyId;

	/**
	 * The admin who issued it.
	 *
	 * @var string
	 */
	public readonly string $createdBy;

	/**
	 * ISO 8601.
	 *
	 * @var string
	 */
	public readonly string $createdAt;

	/**
	 * ISO 8601 of the last change.
	 *
	 * @var string|null
	 */
	public readonly ?string $updatedAt;

	/**
	 * The theme, if any.
	 *
	 * @var string|null
	 */
	public readonly ?string $tenantThemeId;

	/**
	 * ISO 8601, null for no expiry.
	 *
	 * @var string|null
	 */
	public readonly ?string $tokenExpiresAt;

	/**
	 * The stored {requestsPerMinute, burstSize}, if any.
	 *
	 * @var array<string, int>|null
	 */
	public readonly ?array $rateLimitPolicy;

	/**
	 * ISO 8601 once revoked.
	 *
	 * @var string|null
	 */
	public readonly ?string $revokedAt;

	/**
	 * One of REASONS once revoked.
	 *
	 * @var string|null
	 */
	public readonly ?string $revocationReason;

	/**
	 * Free text once revoked.
	 *
	 * @var string|null
	 */
	public readonly ?string $revocationNotes;

	/**
	 * The admin who revoked it.
	 *
	 * @var string|null
	 */
	public readonly ?string $revokedBy;

	/**
	 * Constructor.
	 *
	 * @param string                 $name        The name.
	 * @param string                 $description The description.
	 * @param string                 $tokenHash   sha256 of the token, hex.
	 * @param array<string, mixed>   $subject     {type, id, filterContext?}.
	 * @param array<string, mixed>   $scope       {mode, allowedFilters, allowedActions}.
	 * @param list<string>           $hostOrigins The origins that may frame it.
	 * @param EmbedTokenLimits       $limits      The theme, expiry and rate limit.
	 * @param EmbedTokenStamps       $stamps      The id, key and issue stamps.
	 * @param EmbedTokenRevocation   $revocation  The revocation, empty while it holds.
	 */
	public function __construct(
		public readonly string $name,
		public readonly string $description,
		public readonly string $tokenHash,
		public readonly array $subject,
		public readonly array $scope,
		public readonly array $hostOrigins,
		EmbedTokenLimits $limits,
		EmbedTokenStamps $stamps,
		EmbedTokenRevocation $revocation=new EmbedTokenRevocation(),
	) {
		$this->id        = $stamps->id;
		$this->keyId     = $stamps->keyId;
		$this->createdBy = $stamps->createdBy;
		$this->createdAt = $stamps->createdAt;
		$this->updatedAt = $stamps->updatedAt;

		$this->tenantThemeId   = $limits->tenantThemeId;
		$this->tokenExpiresAt  = $limits->tokenExpiresAt;
		$this->rateLimitPolicy = $limits->rateLimitPolicy;

		$this->revokedAt        = $revocation->revokedAt;
		$this->revocationReason = $revocation->revocationReason;
		$this->revocationNotes  = $revocation->revocationNotes;
		$this->revokedBy        = $revocation->revokedBy;
	}//end __construct()

	/**
	 * A record from a stored object; missing or malformed fields read as empty.
	 *
	 * @param array<string, mixed> $object The stored object.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/embedded-analytics/tasks.md#task-2
	 */
	public static function fromObject(array $object): self {
		return new self(
			name: (string)($object['name'] ?? ''),
			description: (string)($object['description'] ?? ''),
			tokenHash: (string)($object['tokenHash'] ?? ''),
			subject: self::arrayOrEmpty(value: $object['subject'] ?? null),
			scope: self::arrayOrEmpty(value: $object['scope'] ?? null),
			hostOrigins: array_values(array_filter((array)($object['hostOrigins'] ?? []), is_string(...))),
			limits: new EmbedTokenLimits(
				tenantThemeId: self::optional(value: $object['tenantThemeId'] ?? null),
				tokenExpiresAt: self::optional(value: $object['tokenExpiresAt'] ?? null),
				rateLimitPolicy: self::policyFrom(value: $object['rateLimitPolicy'] ?? null),
			),
			stamps: new EmbedTokenStamps(
				id: (string)($object['id'] ?? ''),
				keyId: (string)($object['keyId'] ?? ''),
				createdBy: (string)($object['createdBy'] ?? ''),
				createdAt: (string)($object['createdAt'] ?? ''),
				updatedAt: self::optional(value: $object['updatedAt'] ?? null),
			),
			revocation: new EmbedTokenRevocation(
				revokedAt: self::optional(value: $object['revokedAt'] ?? null),
				revocationReason: self::optional(value: $object['revocationReason'] ?? null),
				revocationNotes: self::optional(value: $object['revocationNotes'] ?? null),
				revokedBy: self::optional(value: $object['revokedBy'] ?? null),
			),
		);
	}//end fromObject()

	/**
	 * A stored rate-limit policy as its two numbers, or null when none is stored.
	 *
	 * @param mixed $value The stored rateLimitPolicy.
	 *
	 * @return array{requestsPerMinute: int, burstSize: int}|null
	 */
	private static function policyFrom(mixed $value): ?array {
		if (is_array($value) === false) {
			return null;
		}

		return [
			'requestsPerMinute' => (int)($value['requestsPerMinute'] ?? 0),
			'burstSize'         => (int)($value['burstSize'] ?? 0),
		];
	}//end policyFrom()

	/**
	 * A stored object field that is an array, or an empty array.
	 *
	 * @param mixed $value The stored field.
	 *
	 * @return array<array-key, mixed>
	 */
	private static function arrayOrEmpty(mixed $value): array {
		if (is_array($value) === true) {
			return $value;
		}

		return [];
	}//end arrayOrEmpty()

	/**
	 * The object to store, with the hash; `id` only once it has one.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/embedded-analytics/tasks.md#task-2
	 */
	public function toObject(): array {
		$object = [
			'name'             => $this->name,
			'description'      => $this->description,
			'tokenHash'        => $this->tokenHash,
			'subject'          => $this->subject,
			'scope'            => $this->scope,
			'hostOrigins'      => $this->hostOrigins,
			'tenantThemeId'    => $this->tenantThemeId,
			'tokenExpiresAt'   => $this->tokenExpiresAt,
			'rateLimitPolicy'  => $this->rateLimitPolicy,
			'keyId'            => $this->keyId,
			'createdBy'        => $this->createdBy,
			'createdAt'        => $this->createdAt,
			'revokedAt'        => $this->revokedAt,
			'revocationReason' => $this->revocationReason,
			'revocationNotes'  => $this->revocationNotes,
			'revokedBy'        => $this->revokedBy,
			'updatedAt'        => $this->updatedAt,
		];
		if ($this->id !== '') {
			$object = ['id' => $this->id] + $object;
		}

		return $object;
	}//end toObject()

	/**
	 * What an admin sees: everything but the hash (REQ-EMB-001 1.2).
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-001--token-issuance-returns-jwt-exactly-once
	 */
	public function metadata(): array {
		$metadata = $this->toObject();
		unset($metadata['tokenHash']);
		$metadata['id'] = $this->id;

		return $metadata;
	}//end metadata()

	/**
	 * Whether the token has been revoked.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/embedded-analytics/tasks.md#task-2
	 */
	public function isRevoked(): bool {
		return $this->revokedAt !== null;
	}//end isRevoked()

	/**
	 * Whether the token has expired at a moment.
	 *
	 * @param int $now Unix time.
	 *
	 * @return bool False for a token without expiry or with an unreadable one.
	 *
	 * @spec openspec/changes/embedded-analytics/tasks.md#task-2
	 */
	public function isExpiredAt(int $now): bool {
		if ($this->tokenExpiresAt === null) {
			return false;
		}

		$expires = strtotime($this->tokenExpiresAt);

		return $expires !== false && $expires <= $now;
	}//end isExpiredAt()

	/**
	 * Whether the token renders this subject.
	 *
	 * @param string $type `widget` or `dashboard`.
	 * @param string $id   The subject id.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-002--public-render-route-validates-jwt-and-enforces-scope
	 */
	public function grants(string $type, string $id): bool {
		return $id !== ''
			&& (string)($this->subject['type'] ?? '') === $type
			&& hash_equals((string)($this->subject['id'] ?? ''), $id);
	}//end grants()

	/**
	 * A copy revoked now, for a reason.
	 *
	 * @param string      $revokedAt ISO 8601.
	 * @param string      $reason    One of REASONS.
	 * @param string|null $notes     Free text.
	 * @param string      $revokedBy The admin.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/embedded-analytics/tasks.md#task-2
	 */
	public function revoked(string $revokedAt, string $reason, ?string $notes, string $revokedBy): self {
		return $this->with(
			revocation: ['revokedAt' => $revokedAt, 'revocationReason' => $reason, 'revocationNotes' => $notes, 'revokedBy' => $revokedBy],
			updatedAt: $revokedAt
		);
	}//end revoked()

	/**
	 * A copy with the revocation cleared.
	 *
	 * @param string $restoredAt ISO 8601.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/embedded-analytics/tasks.md#task-2
	 */
	public function unrevoked(string $restoredAt): self {
		return $this->with(revocation: [], updatedAt: $restoredAt);
	}//end unrevoked()

	/**
	 * A copy with other revocation fields.
	 *
	 * @param array<string, string|null> $revocation The revocation fields (revokedAt, revocationReason, revocationNotes,
	 *                                               revokedBy); a missing one is null (not revoked).
	 * @param string                     $updatedAt  ISO 8601.
	 *
	 * @return self
	 */
	private function with(array $revocation, string $updatedAt): self {
		return new self(
			name: $this->name,
			description: $this->description,
			tokenHash: $this->tokenHash,
			subject: $this->subject,
			scope: $this->scope,
			hostOrigins: $this->hostOrigins,
			limits: new EmbedTokenLimits(
				tenantThemeId: $this->tenantThemeId,
				tokenExpiresAt: $this->tokenExpiresAt,
				rateLimitPolicy: $this->rateLimitPolicy,
			),
			stamps: new EmbedTokenStamps(
				id: $this->id,
				keyId: $this->keyId,
				createdBy: $this->createdBy,
				createdAt: $this->createdAt,
				updatedAt: $updatedAt,
			),
			revocation: new EmbedTokenRevocation(
				revokedAt: ($revocation['revokedAt'] ?? null),
				revocationReason: ($revocation['revocationReason'] ?? null),
				revocationNotes: ($revocation['revocationNotes'] ?? null),
				revokedBy: ($revocation['revokedBy'] ?? null),
			),
		);
	}//end with()

	/**
	 * A non-empty string, or null.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string|null
	 */
	private static function optional(mixed $value): ?string {
		if (is_string($value) === false || $value === '') {
			return null;
		}

		return $value;
	}//end optional()
}//end class

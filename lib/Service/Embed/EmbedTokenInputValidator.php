<?php

/**
 * EmbedTokenInputValidator
 *
 * Decides whether the payload that creates an embed token is acceptable, and
 * builds the refusal shape every token operation answers with (REQ-EMB-001).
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
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Validates an embed token create payload.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) The entity classes are stateless value helpers: constants only.
 *
 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-001--token-issuance-returns-jwt-exactly-once
 */
class EmbedTokenInputValidator {

	/**
	 * Constructor.
	 *
	 * @param CspService   $csp  Validates host origins.
	 * @param ITimeFactory $time The clock.
	 */
	public function __construct(
		private readonly CspService $csp,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * Why a create payload is refused, or null when it is acceptable.
	 *
	 * @param array<string, mixed> $input The create payload.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-001--token-issuance-returns-jwt-exactly-once
	 */
	public function refusalFor(array $input): ?array {
		if (trim((string)($input['name'] ?? '')) === '') {
			return self::refusal(error: 'invalid_name', message: 'Give the token a name.', field: 'name');
		}

		$refusal = self::subjectRefusal(subject: $input['subject'] ?? null) ?? self::scopeRefusal(scope: $input['scope'] ?? []);
		if ($refusal !== null) {
			return $refusal;
		}

		$originRefusal = (new HostOriginRefusal(csp: $this->csp))->refusal(origins: $input['hostOrigins'] ?? null);
		if ($originRefusal !== null) {
			return $originRefusal;
		}

		return self::policyRefusal(policy: $input['rateLimitPolicy'] ?? null)
			?? self::expiryRefusal(expiresAt: $input['tokenExpiresAt'] ?? null, now: $this->time->getTime());
	}//end refusalFor()

	/**
	 * A refusal in the REQ-EMB-001 1.3 shape.
	 *
	 * @param string $error   The error code.
	 * @param string $message The message.
	 * @param string $field   The field at fault.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-001--token-issuance-returns-jwt-exactly-once
	 */
	public static function refusal(string $error, string $message, string $field): array {
		return ['status' => 'error', 'error' => $error, 'message' => $message, 'fieldErrors' => [$field => $error]];
	}//end refusal()

	/**
	 * Why a subject is refused, or null: a widget or a dashboard with an id.
	 *
	 * @param mixed $subject The subject.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function subjectRefusal(mixed $subject): ?array {
		if (is_array($subject) === false || in_array($subject['type'] ?? null, ['widget', 'dashboard'], true) === false
			|| is_string($subject['id'] ?? null) === false || $subject['id'] === ''
		) {
			return self::refusal(error: 'invalid_subject', message: 'The subject is a widget or a dashboard with an id.', field: 'subject');
		}

		return null;
	}//end subjectRefusal()

	/**
	 * Why a scope is refused, or null.
	 *
	 * @param mixed $scope The scope.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function scopeRefusal(mixed $scope): ?array {
		if (is_array($scope) === false
			|| in_array($scope['mode'] ?? EmbedToken::MODE_READ, [EmbedToken::MODE_READ, EmbedToken::MODE_INTERACT], true) === false
		) {
			return self::refusal(error: 'invalid_scope', message: 'The scope mode is read or read-with-interactions.', field: 'scope.mode');
		}

		foreach ((array)($scope['allowedActions'] ?? []) as $action) {
			if (in_array($action, EmbedToken::ACTIONS, true) === false) {
				return self::refusal(
					error: 'invalid_scope',
					message: 'Allowed actions are ' . implode(', ', EmbedToken::ACTIONS) . '.',
					field: 'scope.allowedActions'
				);
			}
		}

		return null;
	}//end scopeRefusal()

	/**
	 * Why a rate-limit policy is refused, or null (null policy = the default).
	 *
	 * @param mixed $policy The policy.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-001--token-issuance-returns-jwt-exactly-once
	 */
	public static function policyRefusal(mixed $policy): ?array {
		if ($policy === null) {
			return null;
		}

		$valid = is_array($policy) === true
			&& is_int($policy['requestsPerMinute'] ?? null) === true && $policy['requestsPerMinute'] >= 1
			&& is_int($policy['burstSize'] ?? null) === true && $policy['burstSize'] >= 1;

		if ($valid === true) {
			return null;
		}

		return self::refusal(
			error: 'invalid_rateLimitPolicy',
			message: 'requestsPerMinute and burstSize are whole numbers of at least 1.',
			field: 'rateLimitPolicy'
		);
	}//end policyRefusal()

	/**
	 * Why an expiry is refused, or null (null = never expires).
	 *
	 * @param mixed $expiresAt The expiry.
	 * @param int   $now       Unix time.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function expiryRefusal(mixed $expiresAt, int $now): ?array {
		if ($expiresAt === null) {
			return null;
		}

		$time = false;
		if (is_string($expiresAt) === true) {
			$time = strtotime($expiresAt);
		}

		if ($time === false || $time <= $now) {
			return self::refusal(
				error: 'invalid_tokenExpiresAt',
				message: 'The expiry is a date and time in the future, or empty for no expiry.',
				field: 'tokenExpiresAt'
			);
		}

		return null;
	}//end expiryRefusal()
}//end class

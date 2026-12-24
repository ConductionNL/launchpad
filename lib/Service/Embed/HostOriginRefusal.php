<?php

/**
 * HostOriginRefusal
 *
 * Why an embed token's host origins are refused, naming the first bad one
 * (REQ-EMB-001 1.3). Split from EmbedTokenService so the token lifecycle stays
 * within the class-size limit.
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
 *
 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-001--token-issuance-returns-jwt-exactly-once
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service\Embed;

/**
 * Validates a list of host origins and words the refusal.
 */
class HostOriginRefusal {

	/**
	 * Constructor.
	 *
	 * @param CspService $csp Validates host origins.
	 */
	public function __construct(
		private readonly CspService $csp,
	) {
	}//end __construct()

	/**
	 * Why the host origins are refused, naming the first bad one, or null.
	 *
	 * @param mixed $origins The host origins.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/embedded-analytics/spec.md#requirement-req-emb-001--token-issuance-returns-jwt-exactly-once
	 */
	public function refusal(mixed $origins): ?array {
		$verdict = $this->csp->validateOrigins(origins: $origins);
		if ($verdict === null) {
			return null;
		}

		$listed = [];
		if (is_array($origins) === true) {
			$listed = array_values($origins);
		}

		$index   = $this->firstBadIndex(listed: $listed);
		$message = self::originMessage(verdict: $verdict, bad: ['listed' => $listed, 'index' => $index]);
		return [
			'status'      => 'error',
			'error'       => 'invalid_hostOrigins',
			'message'     => $message,
			'fieldErrors' => ['hostOrigins[' . $index . ']' => 'invalid_hostOrigins'],
		];
	}//end refusal()

	/**
	 * The index of the first origin that is not a plain origin; the last
	 * index when none is, 0 for an empty list.
	 *
	 * @param list<mixed> $listed The host origins.
	 *
	 * @return int
	 */
	private function firstBadIndex(array $listed): int {
		foreach ($listed as $index => $origin) {
			if ($this->isBadOrigin(origin: $origin) === true) {
				return $index;
			}
		}

		return max(0, (count($listed) - 1));
	}//end firstBadIndex()

	/**
	 * Whether one host origin is not a string, holds a wildcard or is not in
	 * origin format.
	 *
	 * @param mixed $origin The host origin.
	 *
	 * @return bool
	 */
	private function isBadOrigin(mixed $origin): bool {
		return is_string($origin) === false || str_contains($origin, '*') === true || $this->csp->validateOriginFormat(origin: $origin) === false;
	}//end isBadOrigin()

	/**
	 * The refusal's message: the validator's for no list or a wildcard, else
	 * the bad index and what is wrong with it.
	 *
	 * @param array<string, mixed>                    $verdict The validator's verdict.
	 * @param array{listed: list<mixed>, index: int} $bad     The origins and the bad index.
	 *
	 * @return string
	 */
	private static function originMessage(array $verdict, array $bad): string {
		if ($bad['listed'] === []) {
			return (string)($verdict['message'] ?? 'Invalid host origins.');
		}

		if (($verdict['details']['hostOrigins'] ?? '') === 'wildcard_not_permitted') {
			return (string)$verdict['message'];
		}

		$problem = self::originProblem(origin: $bad['listed'][$bad['index']] ?? null);
		return 'Invalid origin format at index ' . $bad['index'] . ': ' . $problem . '. Expected format: https://domain.com';
	}//end originMessage()

	/**
	 * What is wrong with a bad origin: a missing scheme, or not an origin.
	 *
	 * @param mixed $origin The bad origin.
	 *
	 * @return string
	 */
	private static function originProblem(mixed $origin): string {
		if (is_string($origin) === true && str_contains($origin, '://') === false) {
			return 'missing URI scheme';
		}

		return 'not an origin';
	}//end originProblem()
}//end class

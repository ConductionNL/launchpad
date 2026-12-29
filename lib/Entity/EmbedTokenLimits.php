<?php

/**
 * EmbedTokenLimits
 *
 * What an embed token's theme, expiry and rate limit allow.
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
 * The theme, expiry and rate-limit policy of an embed token.
 *
 * @spec openspec/changes/embedded-analytics/tasks.md#task-2
 */
final class EmbedTokenLimits {

	/**
	 * Constructor.
	 *
	 * @param string|null             $tenantThemeId   The theme, if any.
	 * @param string|null             $tokenExpiresAt  ISO 8601, null for no expiry.
	 * @param array<string, int>|null $rateLimitPolicy {requestsPerMinute, burstSize}.
	 */
	public function __construct(
		public readonly ?string $tenantThemeId=null,
		public readonly ?string $tokenExpiresAt=null,
		public readonly ?array $rateLimitPolicy=null,
	) {
	}//end __construct()
}//end class

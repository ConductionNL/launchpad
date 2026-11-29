<?php

/**
 * BlockedSiteReason
 *
 * Why a widget's feed address is refused (REQ-ASET-023), for the widgets that
 * report a refused feed next to the ones that loaded: calendar and news.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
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

namespace OCA\LaunchPad\Service;

use OCP\IAppConfig;

/**
 * Names the reason of a refused feed: the mode, the list or the egress guard.
 *
 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-a-widget-pointing-at-a-blocked-site-says-why-req-aset-023
 */
final class BlockedSiteReason {
	/**
	 * Constructor.
	 *
	 * @param IAppConfig       $appConfig The app configuration (mode and escape hatch).
	 * @param EgressGuard|null $guard     The egress guard; a resolving one when null.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ?EgressGuard $guard=null,
	) {
	}//end __construct()

	/**
	 * The refused feed as the widget reports it, or null when the address is
	 * not refused by the mode, the list or the guard (a feed that failed for
	 * another reason).
	 *
	 * @param string $url        The feed address.
	 * @param bool   $listPasses Whether the widget's allow-list admits the address.
	 *
	 * @return array{host: string, reason: string}|null
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-a-widget-pointing-at-a-blocked-site-says-why-req-aset-023
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) EgressGuard::mayReachPrivate is a stateless read of the escape hatch.
	 */
	public function reasonFor(string $url, bool $listPasses): ?array {
		$reason = AllowedSitesService::REASON_HOST_NOT_ALLOWED;
		if ($listPasses === true) {
			$reason = ($this->guard ?? new EgressGuard())->refusal(
				url: $url,
				reachPrivate: EgressGuard::mayReachPrivate(appConfig: $this->appConfig)
			);
		} else if ((new AllowedSitesService(appConfig: $this->appConfig))->mode() === AllowedSitesService::MODE_NONE) {
			$reason = AllowedSitesService::REASON_SITES_NONE;
		}

		if ($reason === null) {
			return null;
		}

		return ['host' => (string) parse_url(url: $url, component: PHP_URL_HOST), 'reason' => $reason];
	}//end reasonFor()
}//end class

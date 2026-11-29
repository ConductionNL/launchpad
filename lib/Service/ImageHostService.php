<?php

/**
 * ImageHostService
 *
 * The administrator's allow-list of external hosts image widgets may load
 * pictures from (REQ-IMG-006). The list is a JSON array of hostnames under
 * `image_allowed_hosts` (IAppConfig), the same shape as
 * `iframe_allowed_hosts`, and it is FAIL-CLOSED: an empty or missing list
 * admits no external image host. {@see \OCA\LaunchPad\Listener\CspListener}
 * adds each host to the `img-src` directive of LaunchPad pages.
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

use OCA\LaunchPad\AppInfo\Application;
use OCP\IAppConfig;

/**
 * Reads the hosts image widgets may load from.
 *
 * @spec openspec/specs/image-widget/spec.md#requirement-req-img-006-external-image-hosts-are-allow-listed-by-an-administrator
 */
class ImageHostService {

	/**
	 * IAppConfig key: JSON array of hostnames image widgets may load from.
	 *
	 * @var string
	 */
	public const CONFIG_KEY_ALLOWED_HOSTS = 'image_allowed_hosts';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig Holds the allow-list.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The hosts images may load from: this list and the allowed websites
	 * with purpose embed (REQ-ASET-021). The CSP reads this.
	 *
	 * @return string[]
	 *
	 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
	 */
	public function getPermittedHosts(): array {
		return (new HostAllowList(
			appConfig: $this->appConfig,
			configKey: self::CONFIG_KEY_ALLOWED_HOSTS,
			purpose: AllowedSitesService::PURPOSE_EMBED
		))->hosts();
	}//end getPermittedHosts()
}//end class

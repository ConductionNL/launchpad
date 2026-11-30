<?php

/**
 * OrgNavigationSources
 *
 * The org navigation service and the admin settings it reads.
 *
 * @category  Controller
 * @package   OCA\LaunchPad\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use OCA\LaunchPad\Db\AdminSettingMapper;
use OCA\LaunchPad\Service\OrgNavigationService;

/**
 * The org navigation service and the admin settings it reads.
 *
 * @spec openspec/specs/admin-settings/spec.md
 */
class OrgNavigationSources {
	/**
	 * Setting key of the former rail position (REQ-ONAV-004); it now only
	 * steers where the migration places the Menu widget (REQ-MENU-013).
	 *
	 * @var string
	 */
	public const SETTING_KEY_POSITION = 'org_navigation_position';

	/**
	 * The positions the setting could hold.
	 *
	 * @var array<int, string>
	 */
	public const ALLOWED_POSITIONS = ['left', 'right', 'top', 'hidden'];

	/**
	 * The position when the setting is unset.
	 *
	 * @var string
	 */
	public const DEFAULT_POSITION = 'hidden';

	/**
	 * Constructor.
	 *
	 * @param OrgNavigationService $service Tree storage + filter service.
	 * @param AdminSettingMapper   $settings Persistence layer for the position scalar.
	 */
	public function __construct(
		public readonly OrgNavigationService $service,
		public readonly AdminSettingMapper $settings,
	) {
	}//end __construct()

	/**
	 * The persisted rail position, or the default when it is unset or not
	 * one of the allowed positions (REQ-ONAV-004).
	 *
	 * @return string Always one of {@see self::ALLOWED_POSITIONS}.
	 *
	 * @spec openspec/specs/menu-widget/spec.md#requirement-req-menu-013-the-organisation-menu-becomes-a-menu-widget
	 */
	public function position(): string {
		$raw = $this->settings->getValue(
			key: self::SETTING_KEY_POSITION,
			default: self::DEFAULT_POSITION
		);

		if (is_string($raw) === false
			|| in_array(needle: $raw, haystack: self::ALLOWED_POSITIONS, strict: true) === false
		) {
			return self::DEFAULT_POSITION;
		}

		return $raw;
	}//end position()
}//end class

<?php

/**
 * AdminSettingsPatch
 *
 * Reads the settings map PUT /api/admin/settings stores from the request,
 * so the controller method needs no parameter per setting. Values are cast
 * the way Nextcloud casts a typed controller parameter, and the read-side
 * aliases fold into their short names (the short name wins).
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-update-admin-settings-req-aset-002
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCP\IRequest;

/**
 * The settings map of one admin settings update, read from the request.
 */
final class AdminSettingsPatch {

	/**
	 * Every stored setting and its type, in the order the service receives them.
	 *
	 * @var array<string, string>
	 */
	private const SETTINGS = [
		'defaultPermLevel'            => 'string',
		'allowUserDash'               => 'bool',
		'allowMultiDash'              => 'bool',
		'defaultGridCols'             => 'int',
		'linkCreateFileExts'          => 'array',
		'defaultSharePermissionLevel' => 'string',
		'forcedShareGroups'           => 'array',
		'legacyWidgetBridgeEnabled'   => 'bool',
		'maxDashboardsPerUser'        => 'int',
		'maxWidgetsPerDashboard'      => 'int',
		'quicksearchFallbackTarget'   => 'string',
		'sharingAllowedGroups'        => 'array',
		'sharingRecipientScope'       => 'string',
		'tileAllowedSchemes'          => 'array',
		'ssoLaunchTemplates'          => 'array',
		'announcementEditorGroups'    => 'array',
		'filterTelemetryEnabled'      => 'bool',
		'officeNetworks'              => 'array',
		'pinnedCommunities'           => 'array',
		'defaultAppEnabled'           => 'bool',
	];

	/**
	 * The read-side (GET) spelling of a setting, by its short name.
	 *
	 * @var array<string, string>
	 */
	private const ALIASES = [
		'defaultPermLevel'   => 'defaultPermissionLevel',
		'allowUserDash'      => 'allowUserDashboards',
		'allowMultiDash'     => 'allowMultipleDashboards',
		'defaultGridCols'    => 'defaultGridColumns',
		'linkCreateFileExts' => 'linkCreateFileExtensions',
	];

	/**
	 * The settings map for the service; a setting nobody sent is null.
	 *
	 * @param IRequest $request The update request.
	 *
	 * @return array<string, mixed> One entry per stored setting.
	 */
	public function settings(IRequest $request): array {
		$settings = [];
		foreach (self::SETTINGS as $name => $type) {
			$value = $this->cast(value: $request->getParam(key: $name), type: $type);
			if ($value === null && isset(self::ALIASES[$name]) === true) {
				$value = $this->cast(value: $request->getParam(key: self::ALIASES[$name]), type: $type);
			}

			$settings[$name] = $value;
		}

		return $settings;
	}//end settings()

	/**
	 * Cast a raw value the way Nextcloud casts a typed controller parameter.
	 *
	 * @param mixed  $value The raw request value.
	 * @param string $type  The setting's type.
	 *
	 * @return mixed The cast value, or null when nothing was sent.
	 */
	private function cast(mixed $value, string $type): mixed {
		if ($value === null) {
			return null;
		}

		if ($type === 'bool') {
			return $value !== 'false' && (bool) $value;
		}

		if ($type === 'int') {
			return (int) $value;
		}

		return $value;
	}//end cast()
}//end class

<?php

/**
 * LaunchPadAdmin
 *
 * Launchpad's admin settings page under Nextcloud's administration settings,
 * `/settings/admin/launchpad` (REQ-ADM-032): every tab. Nextcloud's admin
 * delegation grants this class to a delegated Launchpad administrator, and
 * the administrator endpoints name it in `#[AuthorizedAdminSetting]`
 * (REQ-ADM-034). The Announcements tab alone is
 * {@see LaunchPadAnnouncementsAdmin}.
 *
 * @category  Settings
 * @package   OCA\LaunchPad\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/specs/admin-settings/spec.md#requirement-the-admin-page-lives-in-nextclouds-settings-framework-req-adm-036
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Settings;

use OCP\AppFramework\Http\TemplateResponse;

class LaunchPadAdmin extends LaunchPadSectionSettings {
	/**
	 * Constructor.
	 *
	 * @param AdminSettingsForm $form Renders the admin settings page.
	 *
	 * @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/specs/admin-settings/spec.md#requirement-the-admin-page-lives-in-nextclouds-settings-framework-req-adm-036
	 */
	public function __construct(
		private readonly AdminSettingsForm $form,
	) {
	}//end __construct()

	/**
	 * The admin settings page with every tab.
	 *
	 * @return TemplateResponse The template response.
	 *
	 * @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/specs/admin-settings/spec.md#requirement-the-admin-page-lives-in-nextclouds-settings-framework-req-adm-036
	 */
	#[\Override]
	public function getForm(): TemplateResponse {
		return $this->form->render();
	}//end getForm()

	/**
	 * Get the settings priority.
	 *
	 * @return int The priority.
	 */
	#[\Override]
	public function getPriority(): int {
		return 10;
	}//end getPriority()

	/**
	 * Human-readable name of the delegated settings section.
	 *
	 * @return string|null The section name, or null to use the section default.
	 */
	#[\Override]
	public function getName(): ?string {
		return null;
	}//end getName()
}//end class

<?php

/**
 * ApplicableTemplatePicker
 *
 * Picks the admin template a user is served: the one rule both the
 * dashboard read and the permission check use.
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
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;

/**
 * Which admin template applies to a user.
 *
 * {@see TemplateService::getApplicableTemplate()} serves the template the
 * dashboard read shows; {@see PermissionService::resolveAccessLevel()} asks
 * the same question before it lets a user read that template's widgets.
 * One class keeps the two answers equal (lane
 * launchpad-admin-template-view-1220). It is built from plain mappers so the
 * permission service can use it without depending on the template service.
 *
 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-021
 */
class ApplicableTemplatePicker {
	/**
	 * Constructor.
	 *
	 * @param DashboardMapper      $dashboardMapper      Reads the templates.
	 * @param AdminTemplateService $adminTemplateService Reads the user's groups (REQ-TMPL-013).
	 * @param IAppConfig|null      $appConfig            Says which template is a shipped copy; NULL ranks none as shipped.
	 */
	public function __construct(
		private readonly DashboardMapper $dashboardMapper,
		private readonly AdminTemplateService $adminTemplateService,
		private readonly ?IAppConfig $appConfig=null,
	) {
	}//end __construct()

	/**
	 * The admin template that applies to a user.
	 *
	 * A template that targets one of the user's groups goes before the
	 * default template. When several target the user's groups, one rule
	 * picks, the same on every instance and every visit (REQ-TMPL-021):
	 * the installed copy of a shipped template first, the newest shipped
	 * version first among those, then the lowest id.
	 *
	 * @param string $userId The user ID.
	 *
	 * @return Dashboard|null The applicable template or null.
	 *
	 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-021
	 */
	public function pick(string $userId): ?Dashboard {
		$best = $this->bestTargeted(
			templates: $this->dashboardMapper->findAdminTemplates(),
			userGroups: $this->adminTemplateService->getUserGroupIdsFor(userId: $userId)
		);
		if ($best !== null) {
			return $best;
		}

		try {
			return $this->dashboardMapper->findDefaultTemplate();
		} catch (DoesNotExistException) {
			return null;
		}
	}//end pick()

	/**
	 * The best template among those that target one of the user's groups.
	 *
	 * @param array<Dashboard> $templates  Every admin template.
	 * @param array<string>    $userGroups The user's group ids.
	 *
	 * @return Dashboard|null The winner, or NULL when none targets the user.
	 */
	private function bestTargeted(array $templates, array $userGroups): ?Dashboard {
		$targeted = self::targeting(templates: $templates, userGroups: $userGroups);
		if ($targeted === []) {
			return null;
		}

		$versions = $this->shippedVersionsByUuid();
		usort(
			$targeted,
			static fn (Dashboard $left, Dashboard $right): int => self::rank(template: $left, versions: $versions)
				<=> self::rank(template: $right, versions: $versions)
		);

		return $targeted[0];
	}//end bestTargeted()

	/**
	 * The templates that target one of the user's groups. A template without
	 * target groups is not group-targeted; only the default flag can hand it out.
	 *
	 * @param array<Dashboard> $templates  Every admin template.
	 * @param array<string>    $userGroups The user's group ids.
	 *
	 * @return list<Dashboard> The targeting templates.
	 */
	private static function targeting(array $templates, array $userGroups): array {
		return array_values(
			array_filter(
				$templates,
				static fn (Dashboard $template): bool => array_intersect($userGroups, $template->getTargetGroupsArray()) !== []
			)
		);
	}//end targeting()

	/**
	 * The sort key that puts the winning template first: the newer shipped
	 * version first (a hand-made template counts as version 0), then the
	 * lower id.
	 *
	 * @param Dashboard          $template The template.
	 * @param array<string, int> $versions Shipped version by template UUID.
	 *
	 * @return array{0: int, 1: int} The key, compared element by element.
	 */
	private static function rank(Dashboard $template, array $versions): array {
		return [-($versions[(string)$template->getUuid()] ?? 0), (int)$template->getId()];
	}//end rank()

	/**
	 * The shipped version each installed shipped template carries, by the
	 * template's UUID. A template an administrator made by hand, and an
	 * earlier copy a forced install left behind, are not in the list.
	 *
	 * @return array<string, int> Template UUID to shipped version.
	 */
	private function shippedVersionsByUuid(): array {
		if ($this->appConfig === null) {
			return [];
		}

		$versions = [];
		foreach (ShippedTemplateService::SHIPPED_IDS as $id) {
			$uuid = $this->appConfig->getValueString(Application::APP_ID, ShippedTemplateService::CONFIG_PREFIX . $id, '');
			if ($uuid !== '') {
				$versions[$uuid] = $this->shippedVersion(config: $this->appConfig, shippedId: $id);
			}
		}

		return $versions;
	}//end shippedVersionsByUuid()

	/**
	 * The recorded version of one installed shipped template; at least 1, as a
	 * recorded install without a recorded version is still the shipped one.
	 *
	 * @param IAppConfig $config    The app config.
	 * @param string     $shippedId The shipped template id.
	 *
	 * @return int The version.
	 */
	private function shippedVersion(IAppConfig $config, string $shippedId): int {
		return max(1, $config->getValueInt(Application::APP_ID, ShippedTemplateService::CONFIG_VERSION_PREFIX . $shippedId, 0));
	}//end shippedVersion()
}//end class

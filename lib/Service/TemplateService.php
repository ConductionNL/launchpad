<?php

/**
 * TemplateService
 *
 * Service for managing admin dashboard templates.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use DateTime;
use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;

/**
 * Service for managing admin dashboard templates.
 *
 * @spec openspec/specs/admin-templates/spec.md
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A copy reads the template, its placements and its published version.
 */
class TemplateService {
	/**
	 * Constructor
	 *
	 * @param DashboardMapper $dashboardMapper Dashboard mapper.
	 * @param WidgetPlacementMapper $placementMapper Widget placement mapper.
	 * @param AdminTemplateService $adminTemplateService Routing resolver —
	 *                                                   single source of truth
	 *                                                   for
	 *                                                   `IGroupManager::getUserGroupIds`
	 *                                                   (REQ-TMPL-013).
	 * @param IAppConfig $appConfig Says which template is the installed
	 *                              copy of a shipped one (REQ-TMPL-021).
	 * @param PlacementReader|null $reader Gives a copy the template's published version (REQ-PUB-003).
	 */
	public function __construct(
		private readonly DashboardMapper $dashboardMapper,
		private readonly WidgetPlacementMapper $placementMapper,
		private readonly AdminTemplateService $adminTemplateService,
		private readonly IAppConfig $appConfig,
		private readonly ?PlacementReader $reader=null,
	) {
	}//end __construct()

	/**
	 * Get the applicable admin template for a user.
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
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-7
	 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-021
	 */
	public function getApplicableTemplate(string $userId): ?Dashboard {
		// Group memberships are read through the routing resolver so the
		// single-source-of-truth invariant (REQ-TMPL-013) holds. An empty
		// result means either an unknown user OR a known user with no
		// group memberships — in both cases no template can match and the
		// default template lookup at the end decides.
		$best = $this->bestGroupTemplate(
			templates: $this->dashboardMapper->findAdminTemplates(),
			userGroups: $this->adminTemplateService->getUserGroupIdsFor(userId: $userId)
		);
		if ($best !== null) {
			return $best;
		}

		// Return default template if exists.
		try {
			return $this->dashboardMapper->findDefaultTemplate();
		} catch (DoesNotExistException) {
			return null;
		}
	}//end getApplicableTemplate()

	/**
	 * The template that targets one of these groups and wins REQ-TMPL-021's
	 * rule: the newest shipped version first (a hand-made template counts as
	 * version 0), then the lowest id; null when none targets them. A
	 * template without target groups is not group-targeted.
	 *
	 * @param array $templates  The admin templates.
	 * @param array $userGroups The user's group ids.
	 *
	 * @return Dashboard|null The winning template, or null.
	 *
	 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-021
	 */
	private function bestGroupTemplate(array $templates, array $userGroups): ?Dashboard {
		$versions = $this->shippedVersionsByUuid();
		$ranked   = [];
		foreach ($templates as $template) {
			if (array_intersect($userGroups, $template->getTargetGroupsArray()) !== []) {
				$ranked[] = [-($versions[(string)$template->getUuid()] ?? 0), $template->getId(), $template];
			}
		}

		// The sort is stable: of two equal templates the first listed stays first.
		usort($ranked, static fn (array $one, array $other): int => [$one[0], $one[1]] <=> [$other[0], $other[1]]);

		return ($ranked[0][2] ?? null);
	}//end bestGroupTemplate()

	/**
	 * The shipped version each installed shipped template carries, by the
	 * template's UUID. A template an administrator made by hand, and an
	 * earlier copy a forced install left behind, are not in the list.
	 *
	 * @return array<string, int> Template UUID to shipped version.
	 */
	private function shippedVersionsByUuid(): array {
		$versions = [];
		foreach (ShippedTemplateService::SHIPPED_IDS as $id) {
			$uuid = $this->appConfig->getValueString(
				Application::APP_ID,
				ShippedTemplateService::CONFIG_PREFIX . $id,
				''
			);
			if ($uuid === '') {
				continue;
			}

			// At least 1: a recorded install without a recorded version is
			// still the shipped one.
			$versions[$uuid] = max(
				1,
				$this->appConfig->getValueInt(
					Application::APP_ID,
					ShippedTemplateService::CONFIG_VERSION_PREFIX . $id,
					0
				)
			);
		}

		return $versions;
	}//end shippedVersionsByUuid()

	/**
	 * Create a user dashboard based on an admin template.
	 *
	 * @param string $userId The user ID.
	 * @param Dashboard $template The admin template.
	 *
	 * @return Dashboard The created dashboard.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-7
	 */
	public function createDashboardFromTemplate(
		string $userId,
		Dashboard $template,
	): Dashboard {
		// Create user dashboard.
		$dashboard = $this->buildDashboardFromTemplate(
			userId: $userId,
			template: $template
		);

		// Deactivate other dashboards.
		$this->dashboardMapper->deactivateAllForUser(userId: $userId);

		$dashboard = $this->dashboardMapper->insert(entity: $dashboard);

		// Copy widget placements from template.
		$this->copyTemplatePlacements(
			template: $template,
			dashboardId: $dashboard->getId()
		);

		return $dashboard;
	}//end createDashboardFromTemplate()

	/**
	 * Build a dashboard entity from a template.
	 *
	 * @param string $userId The user ID.
	 * @param Dashboard $template The admin template.
	 *
	 * @return Dashboard The built dashboard entity.
	 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/specs/cross-widget-filter/spec.md#requirement-req-cwf-011-a-dashboard-stores-its-hierarchies
	 */
	private function buildDashboardFromTemplate(
		string $userId,
		Dashboard $template,
	): Dashboard {
		$now = (new DateTime())->format(format: 'Y-m-d H:i:s');
		$published = $this->reader?->dashboardFieldsForViewer(dashboard: $template, mayChange: false) ?? [];
		$dashboard = new Dashboard();
		$dashboard->setUuid(UuidV4::generate());
		$dashboard->setName($published['name'] ?? $template->getName());
		$dashboard->setDescription(
			$published['description'] ?? $template->getDescription()
		);
		$dashboard->setType(Dashboard::TYPE_USER);
		$dashboard->setUserId($userId);
		$dashboard->setBasedOnTemplate(
			$template->getId()
		);
		$dashboard->setGridColumns(
			$published['gridColumns'] ?? $template->getGridColumns()
		);
		$dashboard->setPermissionLevel(
			$template->getPermissionLevel()
		);
		// REQ-CWF-011: a dashboard made from a template drills down as the template does.
		$dashboard->setHierarchiesArray($template->getHierarchiesArray());
		$dashboard->setIsActive(1);
		$dashboard->setCreatedAt($now);
		$dashboard->setUpdatedAt($now);

		return $dashboard;
	}//end buildDashboardFromTemplate()

	/**
	 * Copy widget placements from a template to a new dashboard: those of
	 * the template's published version (publication-is-a-version REQ-PUB-003).
	 *
	 * @param Dashboard $template The template.
	 * @param int $dashboardId The target dashboard ID.
	 *
	 * @return void
	 */
	private function copyTemplatePlacements(
		Dashboard $template,
		int $dashboardId,
	): void {
		$templatePlacements = $this->reader?->forTemplateCopy(template: $template)
			?? $this->placementMapper->findByDashboardId(dashboardId: $template->getId());

		foreach ($templatePlacements as $templatePlacement) {
			$placement = $this->clonePlacement(
				source: $templatePlacement,
				dashboardId: $dashboardId
			);
			$this->placementMapper->insert(entity: $placement);
		}
	}//end copyTemplatePlacements()

	/**
	 * Clone a widget placement for a new dashboard.
	 *
	 * Copies every widget-, tile-, style- and grid-field byte-for-byte
	 * (mirrors {@see \OCA\LaunchPad\Db\WidgetPlacementMapper::cloneToDashboard()}
	 * so a first-access template copy and an owner-fork clone the exact
	 * same field set — a pre-existing gap where `content`, `customIcon`,
	 * and the `tile*` fields were silently dropped on template
	 * distribution, fixed while touching this method for
	 * `admin-template-resync`).
	 *
	 * Also stamps {@see WidgetPlacement::setTemplatePlacementId()} with the
	 * source template placement's `id` — the origin key
	 * {@see \OCA\LaunchPad\Service\TemplateResyncService} uses to tell
	 * template-origin placements apart from placements the user adds to
	 * their copy afterward (REQ-RESYNC-003 / REQ-RESYNC-004).
	 *
	 * @param WidgetPlacement $source The source placement.
	 * @param int $dashboardId The target dashboard ID.
	 *
	 * @return WidgetPlacement The cloned placement entity.
	 * @spec openspec/changes/archive/2026-11-24-visibility-dialog-board-sync/specs/conditional-visibility/spec.md#requirement-all-or-one-rule-must-match-req-vis-014
	 * @spec openspec/changes/archive/2026-11-25-template-rollout-choices/specs/admin-templates/spec.md#requirement-req-resync-007-merge-leaves-a-widget-where-the-person-put-it
	 */
	private function clonePlacement(
		WidgetPlacement $source,
		int $dashboardId,
	): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setDashboardId($dashboardId);
		$placement->setWidgetId($source->getWidgetId());
		$placement->setGridX($source->getGridX());
		$placement->setGridY($source->getGridY());
		$placement->setGridWidth($source->getGridWidth());
		$placement->setGridHeight(
			$source->getGridHeight()
		);
		$placement->setIsCompulsory(
			$source->getIsCompulsory()
		);
		$placement->setIsVisible($source->getIsVisible());
		$placement->setStyleConfig(
			$source->getStyleConfig()
		);
		$placement->setCustomTitle(
			$source->getCustomTitle()
		);
		$placement->setTextTranslations($source->getTextTranslations());
		$placement->setCustomIcon($source->getCustomIcon());
		$placement->setShowTitle($source->getShowTitle());
		$placement->setSortOrder($source->getSortOrder());
		// REQ-VIS-014: how the visibility rules combine travels with the copy.
		$placement->setRuleMatch($source->getRuleMatch());
		// REQ-DASH-020: `content` carries the widget configuration — for
		// `nc-widget` rows the `{"widgetId": ...}` JSON that tells the
		// renderer what to load. Dropping it distributes widgets into a
		// sourceless "No items available" state.
		$placement->setContent($source->getContent());
		// Tile fields — a template placement may be a tile (REQ-TMPL-007
		// "Template placements include tile data"); tileType is the
		// discriminator gating jsonSerialize()'s tile block, so all tile
		// columns must travel together.
		$placement->setTileType($source->getTileType());
		$placement->setTileTitle($source->getTileTitle());
		$placement->setTileIcon($source->getTileIcon());
		$placement->setTileIconType($source->getTileIconType());
		$placement->setTileBackgroundColor($source->getTileBackgroundColor());
		$placement->setTileTextColor($source->getTileTextColor());
		$placement->setTileLinkType($source->getTileLinkType());
		$placement->setTileLinkValue($source->getTileLinkValue());
		// REQ-ACK-001: copy the acknowledgement requirement and the stable
		// `announcementKey` so every recipient cloned from this template
		// placement shares one announcement identity (design D2).
		$placement->setRequiresAcknowledgement($source->getRequiresAcknowledgement());
		$placement->setAcknowledgementPrompt($source->getAcknowledgementPrompt());
		$placement->setAcknowledgementDeadline($source->getAcknowledgementDeadline());
		$placement->setReacknowledgeOnChange($source->getReacknowledgeOnChange());
		$placement->setAcknowledgementContentVersion($source->getAcknowledgementContentVersion());
		$placement->setAnnouncementKey($source->getAnnouncementKey());
		// REQ-RESYNC-003/004: stamp the template-origin key so a later
		// admin re-sync can reconcile this placement against the template
		// while leaving genuinely user-added placements alone.
		$placement->setTemplatePlacementId($source->getId());
		// REQ-RESYNC-007: the layout the template gave this copy, so a later
		// `merge` re-sync can tell whether the owner moved the widget.
		(new PlacementLayout())->stamp(placement: $placement);
		$now = (new DateTime())->format(format: 'Y-m-d H:i:s');
		$placement->setCreatedAt($now);
		$placement->setUpdatedAt($now);

		return $placement;
	}//end clonePlacement()
}//end class

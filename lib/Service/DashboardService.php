<?php

/**
 * DashboardService
 *
 * Service for managing dashboards (personal, group-shared, and the
 * visible-to-user resolution endpoint).
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use DateTime;
use DateTimeImmutable;
use Exception;
use InvalidArgumentException;
use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Db\AdminSetting;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Event\DashboardAudienceChangedEvent;
use OCA\LaunchPad\Event\DashboardChangedEvent;
use OCA\LaunchPad\Event\DashboardDeletedEvent;
use OCA\LaunchPad\Exception\DashboardHasChildrenException;
use OCA\LaunchPad\Exception\ForbiddenException;
use OCA\LaunchPad\Exception\PersonalDashboardsDisabledException;
use OCA\LaunchPad\Support\SeedTileBrands;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use Throwable;

/**
 * Service for managing dashboards.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Constructor wiring for the
 *                                                  three dashboard scopes at
 *                                                  once: mappers, permission
 *                                                  and share services, the
 *                                                  factory, plus the NC
 *                                                  collaborators the CRUD path
 *                                                  needs (user manager, L10N
 *                                                  factory, locking provider,
 *                                                  logger).
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)     Personal + group-shared + visible-to-user CRUD lives here intentionally.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Same; splitting risks losing the single-source-of-truth behaviour.
 * @SuppressWarnings(PHPMD.ExcessiveParameterList)   The constructor wires every dependency the three scopes need.
 * @SuppressWarnings(PHPMD.CyclomaticComplexity)     `resolveActiveDashboard` fans out the 7-step REQ-DASH-018 chain.
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)     Single source of truth for CRUD + tree + publication + footer.
 * @SuppressWarnings(PHPMD.TooManyMethods)           Mode methods live next to one another for grep-ability.
 * @spec                                             openspec/specs/dashboards/spec.md
 *
 * @SuppressWarnings(PHPMD.StaticAccess) SlugGenerator, DashboardLook, StartPageWidgetSeeds, StarterWidgetSeeds,
 * TileLinkTarget, DashboardHierarchies and CustomCssSanitiser are pure helpers of their arguments.
 */
class DashboardService {
	/**
	 * The optional createDashboard() fields and their defaults.
	 */
	private const CREATE_DEFAULTS = [
		'description'  => null,
		'icon'         => null,
		'parentUuid'   => null,
		'slug'         => null,
		'sortOrder'    => 0,
		'seedDefaults' => false,
		'seedSet'      => self::SEED_SET_DEFAULT,
		'menuAppIds'   => [],
		'gridColumns'  => null,
	];

	/**
	 * Group-rung wildcard: a group-shared dashboard of any group the viewer
	 * is in (REQ-DASH-040). Not a valid Nextcloud group id.
	 *
	 * @var string
	 */
	private const ANY_GROUP = '*';

	/**
	 * Seed set: the default widget bundle.
	 *
	 * @var string
	 */
	public const SEED_SET_DEFAULT = 'default';

	/**
	 * Seed set: the starter widgets of a first dashboard ({@see StarterWidgetSeeds}).
	 *
	 * @var string
	 */
	public const SEED_SET_STARTERS = 'starters';

	/**
	 * Seed set: the organisation's start page, board LpToday ({@see StartPageWidgetSeeds}).
	 *
	 * @var string
	 */
	public const SEED_SET_START = 'start';

	/**
	 * HTTP-like error message for non-admin attempting an admin-only mutation.
	 *
	 * @var string
	 */
	public const ERR_FORBIDDEN_NOT_ADMIN = 'Forbidden: admin only';

	/**
	 * Error message returned by the last-in-group delete guard.
	 *
	 * @var string
	 */
	public const ERR_LAST_IN_GROUP = 'Cannot delete the only dashboard in the group';

	/**
	 * Error message returned when the path-group does not match the record.
	 *
	 * @var string
	 */
	public const ERR_GROUP_MISMATCH = 'Dashboard does not belong to this group';

	/**
	 * Error message returned when the default-flip target is not found.
	 *
	 * @var string
	 */
	public const ERR_DEFAULT_TARGET_NOT_IN_GROUP = 'Dashboard not found in group';

	/**
	 * Preference key for the user's last-active dashboard UUID.
	 *
	 * Stored via IConfig::setUserValue / getUserValue.
	 * REQ-DASH-019.
	 *
	 * @var string
	 */
	public const ACTIVE_DASHBOARD_UUID_PREF_KEY = 'active_dashboard_uuid';

	/**
	 * User-pref key for the EXPLICIT default dashboard (wave3.7).
	 * Distinct from `active_dashboard_uuid` — this one is only ever
	 * written when the user explicitly pins a dashboard via the
	 * per-row "Set as default" action; it is NOT auto-overwritten on
	 * every switch. The resolver checks it BEFORE the active pref so
	 * an explicit pin survives across switches.
	 *
	 * @var string
	 */
	public const DEFAULT_DASHBOARD_UUID_PREF_KEY = 'default_dashboard_uuid';

	/**
	 * User preference holding a JSON list of organisation-wide dashboards
	 * (the `default` group) this user does not see. Only `default`-group
	 * rows can be set aside this way: what a user owns, reaches through
	 * their own group or was shared stays visible. The demo seed writes it
	 * for its first-run user so a first visit shows the empty state without
	 * touching the organisation's dashboard (Ruben, 25 Nov 2026).
	 *
	 * @var string
	 */
	public const HIDDEN_DASHBOARDS_PREF_KEY = 'hidden_dashboard_uuids';

	/**
	 * HTTP-like error message for non-owner / non-admin attempting a
	 * publication state mutation. REQ-DASH-032..034.
	 *
	 * @var string
	 */
	public const ERR_FORBIDDEN_NOT_OWNER_OR_ADMIN = 'Forbidden: owner or admin only';

	/**
	 * Validation error returned when `publishAt` is missing or in the
	 * past for the schedule action. REQ-DASH-033.
	 *
	 * @var string
	 */
	public const ERR_SCHEDULE_PAST_DATE = 'publishAt must be a future timestamp';

	/**
	 * Validation error when the take-down time is not after the go-live
	 * time (sharing-dashboard-schedule-screen REQ-SCHEDUI-002).
	 *
	 * @var string
	 */
	public const ERR_UNPUBLISH_BEFORE_PUBLISH = 'unpublishAt must be after publishAt';

	/**
	 * The default widget set of a brand-new dashboard.
	 *
	 * A tile with `iconType` `url` names a bundled image under
	 * `launchpad/img/`; {@see self::defaultWidgetSeeds()} resolves it.
	 * A brand tile is its white logo on the brand colour
	 * ({@see SeedTileBrands}, REQ-DWB-007).
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const DEFAULT_WIDGET_SEEDS = [
		[
			'widgetId' => 'tile',
			'gridX' => 0,
			'gridY' => 0,
			'gridWidth' => 4,
			'gridHeight' => 3,
			'sortOrder' => 0,
			'tile' => [
				'title' => 'Conduction',
				'icon' => SeedTileBrands::BRANDS['Conduction']['icon'],
				'iconType' => 'url',
				'backgroundColor' => SeedTileBrands::BRANDS['Conduction']['backgroundColor'],
				'textColor' => SeedTileBrands::TEXT_COLOR,
				'linkType' => 'url',
				'linkValue' => 'https://conduction.nl',
			],
		],
		[
			'widgetId' => 'tile',
			'gridX' => 4,
			'gridY' => 0,
			'gridWidth' => 4,
			'gridHeight' => 3,
			'sortOrder' => 1,
			'tile' => [
				'title' => 'Sendent',
				'icon' => SeedTileBrands::BRANDS['Sendent']['icon'],
				'iconType' => 'url',
				'backgroundColor' => SeedTileBrands::BRANDS['Sendent']['backgroundColor'],
				'textColor' => SeedTileBrands::TEXT_COLOR,
				'linkType' => 'url',
				'linkValue' => 'https://sendent.com',
			],
		],
		[
			'widgetId' => 'tile',
			'gridX' => 8,
			'gridY' => 0,
			'gridWidth' => 4,
			'gridHeight' => 3,
			'sortOrder' => 2,
			'tile' => [
				'title' => 'Nextcloud',
				'icon' => SeedTileBrands::BRANDS['Nextcloud']['icon'],
				'iconType' => 'url',
				'backgroundColor' => SeedTileBrands::BRANDS['Nextcloud']['backgroundColor'],
				'textColor' => SeedTileBrands::TEXT_COLOR,
				'linkType' => 'url',
				'linkValue' => 'https://nextcloud.com',
			],
		],
		[
			'widgetId' => 'files',
			'gridX' => 0,
			'gridY' => 3,
			'gridWidth' => 12,
			'gridHeight' => 5,
			'sortOrder' => 3,
			'tile' => null,
		],
	];

	/**
	 * Constructor
	 *
	 * @param DashboardStores    $stores The dashboard, placement, admin-setting and lock mappers.
	 * @param DashboardBuilders  $builders The template services, the dashboard factory and the resolver.
	 * @param DashboardStructure $structure The tree, personal-layer, translation and footer services.
	 * @param DashboardPlatform  $platform The group manager, database connection, config and l10n factory.
	 * @param DashboardOutlets   $outlets The logger, event dispatcher, URL generator and activity emitter.
	 * @param DashboardLimits    $limits The optional role-feature, public-share, quota and locking collaborators.
	 * @param TitlePlacementService|null $titles Gives a new dashboard its title widget (REQ-TTL-002).
	 */
	public function __construct(
		private readonly DashboardStores $stores,
		private readonly DashboardBuilders $builders,
		private readonly DashboardStructure $structure,
		private readonly DashboardPlatform $platform,
		private readonly DashboardOutlets $outlets,
		private readonly DashboardLimits $limits = new DashboardLimits(),
		private readonly ?TitlePlacementService $titles = null,
	) {
	}//end __construct()

	/**
	 * Resolve an app image to a web path that honours the app's actual web
	 * root. Hardcoding `/apps/launchpad/...` breaks when the app is served
	 * from a non-default apps directory (e.g. `/apps-shared/`); IURLGenerator
	 * resolves the correct prefix. Falls back to the legacy literal when the
	 * generator is unavailable (e.g. positional construction in unit tests).
	 *
	 * @param string $image The image filename under `img/`.
	 *
	 * @return string The web path to the image.
	 */
	private function appImagePath(string $image): string {
		if ($this->outlets->urlGenerator !== null) {
			return $this->outlets->urlGenerator->imagePath('launchpad', $image);
		}

		return '/apps/launchpad/img/' . $image;
	}//end appImagePath()

	/**
	 * Get all dashboards for a user.
	 *
	 * Returns only personal `user`-type dashboards owned by the caller —
	 * group-shared dashboards never appear here (REQ-DASH-014, see
	 * `getVisibleToUser` for the unioned endpoint).
	 *
	 * @param string $userId The user ID.
	 *
	 * @return Dashboard[] The list of personal dashboards.
	 * @spec   openspec/specs/dashboards/spec.md
	 */
	public function getUserDashboards(string $userId): array {
		return $this->stores->dashboardMapper->findByUserId(userId: $userId);
	}//end getUserDashboards()

	/**
	 * Get a single dashboard with its placements + permission level when
	 * the user is allowed to read it.
	 *
	 * Visibility is delegated to {@see self::getVisibleToUser()} so
	 * ownership, group-share, and publication-state filters all share one
	 * implementation. The returned shape mirrors {@see DashboardResolver::buildResult()}
	 * so the front-end's switch flow consumes the same envelope it gets
	 * from `GET /api/dashboard` (active dashboard).
	 *
	 * @param int $dashboardId The dashboard ID to load.
	 * @param string $userId The caller's user ID.
	 *
	 * @return array|null `{dashboard, placements, permissionLevel}` when
	 *                    visible; null when the user has no read access.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function getDashboardForUser(
		int $dashboardId,
		string $userId,
	): ?array {
		// `getVisibleToUser` returns entries shaped as
		// `{dashboard: Dashboard, source: string}` (per
		// {@see self::filterByPublicationState()} contract). Match on
		// `dashboard.id` rather than treating the entry itself as an
		// entity — calling `getId()` on the wrapper triggers the
		// "member function on array" fatal that broke the switch flow
		// when this method first shipped.
		$entry = $this->findVisibleEntryById(
			visible: $this->getVisibleToUser(userId: $userId),
			dashboardId: $dashboardId
		);
		if ($entry === null) {
			return null;
		}

		return $this->envelopeFor(entry: $entry, userId: $userId);
	}//end getDashboardForUser()

	/**
	 * The `{dashboard, placements, permissionLevel, source}` envelope of one visible entry.
	 *
	 * @param array{dashboard: Dashboard, source: string} $entry  The visible entry.
	 * @param string                                      $userId The viewing user.
	 *
	 * @return array The envelope.
	 */
	private function envelopeFor(array $entry, string $userId): array {
		$dashboard = $entry['dashboard'];
		$placements = $this->stores->placementMapper->findByDashboardId(
			dashboardId: $dashboard->getId()
		);

		// REQ-SHARE-004: for a dashboard reached through a share the
		// authoritative permission level is the SHARE's, not the row's —
		// the row carries the OWNER's level, which would advertise edit
		// rights to a view-only recipient. Server-side enforcement already
		// goes through PermissionService::resolveAccessLevel(); this keeps
		// the envelope the frontend renders from agreeing with it.
		$sharedLevel = null;
		if ((string)$entry['source'] === Dashboard::SOURCE_SHARED) {
			$sharedLevel = $this->sharedPermissionLevel(dashboard: $dashboard, userId: $userId);
		}

		$layered = $this->withPersonalLayer(
			placements: $placements,
			dashboard: $dashboard,
			userId: $userId
		);

		if ($sharedLevel !== null) {
			return [
				'dashboard' => $dashboard,
				'placements' => $layered,
				'permissionLevel' => $sharedLevel,
				'source' => Dashboard::SOURCE_SHARED,
			];
		}

		// The page's first paint names the kind of dashboard from `source` (REQ-FPS-001).
		return $this->withStartPageEditor(
			result: $this->builders->dashResolver->forUser(userId: $userId)->buildResult(dashboard: $dashboard, placements: $layered),
			userId: $userId
		) + ['source' => (string)$entry['source']];
	}//end envelopeFor()

	/**
	 * The first visible entry for the dashboard ID.
	 *
	 * @param array<int, array{dashboard: Dashboard, source: string}> $visible     The user's visible set.
	 * @param int                                                     $dashboardId The dashboard ID.
	 *
	 * @return array{dashboard: Dashboard, source: string}|null
	 */
	private function findVisibleEntryById(array $visible, int $dashboardId): ?array {
		foreach ($visible as $entry) {
			if ($entry['dashboard']->getId() === $dashboardId) {
				return $entry;
			}
		}

		return null;
	}//end findVisibleEntryById()

	/**
	 * The permission level a share grants the user on the dashboard, or NULL when none does.
	 *
	 * @param Dashboard $dashboard The shared dashboard.
	 * @param string    $userId    The recipient.
	 *
	 * @return string|null
	 */
	private function sharedPermissionLevel(Dashboard $dashboard, string $userId): ?string {
		$levels = $this->builders->dashResolver->findSharedLevels(
			userId: $userId,
			userGroupIds: $this->builders->adminTemplateService->getUserGroupIdsFor(
				userId: $userId
			)
		);

		if (isset($levels[$dashboard->getId()]) === true) {
			return $levels[$dashboard->getId()];
		}

		return null;
	}//end sharedPermissionLevel()

	/**
	 * The placements a reader sees after their own layer: hidden widgets out,
	 * their order and sizes in (REQ-PERSUI-001). For the published version a
	 * reader gets in place of the working copy, which the layer still names.
	 *
	 * @param array     $placements The placements, as entities.
	 * @param Dashboard $dashboard  The dashboard.
	 * @param string    $userId     The reader.
	 *
	 * @return array The placements the reader sees.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function withReaderLayer(array $placements, Dashboard $dashboard, string $userId): array {
		return $this->withPersonalLayer(placements: $placements, dashboard: $dashboard, userId: $userId);
	}//end withReaderLayer()

	/**
	 * Lay the caller's own arrangement over a dashboard somebody else owns.
	 *
	 * Their own dashboard is left alone: the arrangement there IS the
	 * dashboard, and a layer on top of it would be a second place the same
	 * thing is stored. A caller with no layer gets the placements back
	 * unchanged, so this costs one miss until somebody uses the feature.
	 *
	 * The layer service is required rather than nullable. It used to be
	 * nullable, and a null read exactly like a caller with no layer, so a
	 * wiring failure would have stored layers and applied none of them
	 * without a single test noticing.
	 *
	 * @param array $placements What the owner composed.
	 * @param Dashboard $dashboard The dashboard being read.
	 * @param string $userId The caller.
	 *
	 * @return array The placements the caller sees.
	 *
	 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/specs/dashboards-and-who-may-see-them/spec.md
	 */
	private function withPersonalLayer(
		array $placements,
		Dashboard $dashboard,
		string $userId,
	): array {
		if ((string)$dashboard->getUserId() === $userId) {
			return $placements;
		}

		return $this->structure->personalLayers->applyTo(
			placements: $placements,
			userId: $userId,
			dashboardId: (int)$dashboard->getId()
		);
	}//end withPersonalLayer()

	/**
	 * Get the effective dashboard for a user.
	 * Returns user's active dashboard or applicable admin template.
	 *
	 * This is `GET /api/dashboard`, the call the grid loads from, so it is
	 * the read the personal layer has to reach. The resolution chain below
	 * has eight exits, several of them inside DashboardResolver, so the
	 * layer goes on here, once, over whatever the chain settled on, rather
	 * than at eight places where the ninth would be forgotten.
	 *
	 * @param string     $userId  The user ID.
	 * @param array      $visible The user's visible dashboards as getVisibleToUser() answers
	 *                            them, when the caller read them already; empty reads them here.
	 *
	 * @return array|null The effective dashboard data or null.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/specs/dashboards-and-who-may-see-them/spec.md
	 */
	public function getEffectiveDashboard(string $userId, array $visible=[]): ?array {
		// REQ-DASH-041: a portal-only user gets no dashboard.
		if ($this->limits->portalUsers?->isPortalOnly(userId: $userId) === true) {
			return null;
		}

		$result = $this->resolveEffectiveDashboard(userId: $userId, visible: $visible);
		if ($result === null || isset($result['placements']) === false) {
			return $result;
		}

		$result['placements'] = $this->withPersonalLayer(
			placements: $result['placements'],
			dashboard: $result['dashboard'],
			userId: $userId
		);

		return $this->withStartPageEditor(result: $result, userId: $userId);
	}//end getEffectiveDashboard()

	/**
	 * The start page opens editable for who sets it up: a Nextcloud
	 * administrator or a holder of Launchpad's admin role (#3445). The row
	 * stays view only for everyone else; PermissionService already lets both
	 * change it, so the envelope now says the same.
	 *
	 * @param array  $result The resolved dashboard result.
	 * @param string $userId The viewer.
	 *
	 * @return array The result, with `permissionLevel` full for an editor of the start page.
	 *
	 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) StartPageWidgetSeeds is a stateless helper of pure functions.
	 */
	private function withStartPageEditor(array $result, string $userId): array {
		$dashboard = ($result['dashboard'] ?? null);
		if ($dashboard instanceof Dashboard === true
			&& ($result['permissionLevel'] ?? null) === Dashboard::PERMISSION_VIEW_ONLY
			&& StartPageWidgetSeeds::isStartPage(dashboard: $dashboard) === true
			&& $this->mayEditStartPage(userId: $userId) === true
		) {
			$result['permissionLevel'] = Dashboard::PERMISSION_FULL;
		}

		return $result;
	}//end withStartPageEditor()

	/**
	 * Whether the user sets up the organisation's start page: a Nextcloud
	 * administrator or a holder of Launchpad's admin role (#3445).
	 *
	 * @param string $userId The user.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
	 */
	public function mayEditStartPage(string $userId): bool {
		return $userId !== ''
			&& ($this->safeIsAdmin(userId: $userId) === true || $this->platform->roles?->isAdmin(userId: $userId) === true);
	}//end mayEditStartPage()

	/**
	 * The resolution chain behind {@see self::getEffectiveDashboard()}.
	 *
	 * @param string     $userId  The user ID.
	 * @param array      $visible The user's visible dashboards, or empty to read them.
	 *
	 * @return array|null The effective dashboard data or null.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	private function resolveEffectiveDashboard(string $userId, array $visible=[]): ?array {
		$result = $this->resolvePreferredEffectiveDashboard(userId: $userId, visible: $visible);
		if ($result !== null) {
			return $result;
		}

		// Same order as the page shell (resolveActiveDashboard): the
		// template and group rungs come before the user's own dashboards, so
		// the dashboard looked at last never decides (REQ-DASH-018).
		$result = $this->resolveRoleLayoutOrDefaultGroupDashboard(userId: $userId, visible: $visible);
		if ($result !== null) {
			return $result;
		}

		$result = $this->resolveOwnedEffectiveDashboard(userId: $userId);
		if ($result !== null) {
			return $result;
		}

		return $this->resolveSharedOrTemplateDashboard(userId: $userId);
	}//end resolveEffectiveDashboard()

	/**
	 * Step 1 of {@see self::resolveEffectiveDashboard()}: the person's
	 * chosen start dashboard (Set as default, `default_dashboard_uuid`).
	 * The last-used dashboard (`active_dashboard_uuid`) no longer decides
	 * where launchpad opens (REQ-DASH-018).
	 *
	 * Both resolve against the user's full visible set. This honours a
	 * group/default (showcase) dashboard whose `user_id` is NULL — not
	 * just personal `is_active` rows — so the API-driven view matches the
	 * server-rendered landing URL, which resolveActiveDashboard() resolves
	 * the same way. A stale pref (UUID no longer visible) falls through to
	 * the legacy chain.
	 *
	 * @param string     $userId  The user ID.
	 * @param array      $visible The user's visible dashboards, or empty to read them.
	 *
	 * @return array|null The built result, or null when no visible start dashboard is chosen.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 * @spec openspec/changes/archive/2026-11-27-start-page-stays-vandaag/specs/dashboards/spec.md
	 */
	private function resolvePreferredEffectiveDashboard(string $userId, array $visible=[]): array|null {
		$startUuid = $this->getDefaultPreference(userId: $userId);
		if ($startUuid === '') {
			return null;
		}

		if ($visible === []) {
			$visible = $this->getVisibleToUser(userId: $userId);
		}

		$entry = $this->findVisibleByUuid(visible: $visible, uuid: $startUuid);
		if ($entry === null) {
			return null;
		}

		return $this->preferredResult(entry: $entry, userId: $userId);
	}//end resolvePreferredEffectiveDashboard()

	/**
	 * The visible entry with this UUID; null for an empty UUID or no match.
	 *
	 * @param array<int, array{dashboard: Dashboard, source: string}> $visible The user's visible set.
	 * @param string                                                  $uuid    The preferred UUID.
	 *
	 * @return array{dashboard: Dashboard, source: string}|null The first match.
	 */
	private function findVisibleByUuid(array $visible, string $uuid): ?array {
		if ($uuid === '') {
			return null;
		}

		foreach ($visible as $entry) {
			if ((string)$entry['dashboard']->getUuid() === $uuid) {
				return $entry;
			}
		}

		return null;
	}//end findVisibleByUuid()

	/**
	 * The result for a preferred dashboard. One reached through a share
	 * reports the SHARE's level (REQ-SHARE-004), not the owner's row level,
	 * which would tell a view-only recipient they may edit.
	 *
	 * @param array{dashboard: Dashboard, source: string} $entry  The visible entry.
	 * @param string                                      $userId The user ID.
	 *
	 * @return array The built result.
	 */
	private function preferredResult(array $entry, string $userId): array {
		$result = $this->buildResultWithPlacements(dashboard: $entry['dashboard'], userId: $userId);
		if ((string)$entry['source'] === Dashboard::SOURCE_SHARED) {
			$result['permissionLevel'] = ($this->sharedPermissionLevel(dashboard: $entry['dashboard'], userId: $userId) ?? $result['permissionLevel']);
		}

		return $result;
	}//end preferredResult()

	/**
	 * The resolver result for a dashboard with its placements loaded.
	 *
	 * @param Dashboard $dashboard The resolved dashboard.
	 * @param string    $userId    The user the level is resolved for.
	 *
	 * @return array The built result.
	 */
	private function buildResultWithPlacements(Dashboard $dashboard, string $userId): array {
		$placements = $this->stores->placementMapper->findByDashboardId(
			dashboardId: $dashboard->getId()
		);
		return $this->builders->dashResolver->forUser(userId: $userId)->buildResult(
			dashboard: $dashboard,
			placements: $placements
		);
	}//end buildResultWithPlacements()

	/**
	 * Step 6 of REQ-DASH-018: the user's first personal dashboard, in the
	 * visible set's order, as resolveActiveDashboard() picks it. The
	 * `is_active` row (the dashboard looked at last) is not read: it made
	 * `GET /api/dashboard` open another dashboard than the page shell drew.
	 * An owned dashboard outside the visible set falls back to the first
	 * one, activated.
	 *
	 * @param string $userId The user ID.
	 *
	 * @return array|null The result, or null when the user owns none.
	 *
	 * @spec openspec/specs/dashboards/spec.md#requirement-req-dash-018-active-dashboard-resolution-chain-multi-scope
	 */
	private function resolveOwnedEffectiveDashboard(string $userId): ?array {
		$personal = $this->findFirstBySource(
			visible: $this->getVisibleToUser(userId: $userId),
			source: Dashboard::SOURCE_USER
		);
		if ($personal !== null) {
			return $this->buildResultWithPlacements(dashboard: $personal['dashboard'], userId: $userId);
		}

		return $this->builders->dashResolver->tryActivateExistingDashboard(
			userId: $userId
		);
	}//end resolveOwnedEffectiveDashboard()

	/**
	 * A dashboard shared with the user, else a new one from a template.
	 *
	 * REQ-SHARE-002: a dashboard someone deliberately shared with this
	 * user beats auto-provisioning a brand-new one from a template.
	 * Placed AFTER both owned-dashboard steps (same precedence as
	 * resolveActiveDashboard step 6b) and BEFORE the template step
	 * because tryCreateFromTemplate WRITES — it would otherwise mint an
	 * empty personal dashboard and permanently bury the share.
	 *
	 * @param string $userId The user ID.
	 *
	 * @return array|null The result.
	 */
	private function resolveSharedOrTemplateDashboard(string $userId): ?array {
		// Taken from the visible set so a share obeys the same publication
		// filter here as in `/api/dashboards/visible` (REQ-DASH-036).
		foreach ($this->getVisibleToUser(userId: $userId) as $entry) {
			if ((string)$entry['source'] === Dashboard::SOURCE_SHARED) {
				return $this->preferredResult(entry: $entry, userId: $userId);
			}
		}

		return $this->tryCreateFromTemplate(userId: $userId);
	}//end resolveSharedOrTemplateDashboard()

	/**
	 * The user's role layout when their groups carry one, else the instance default.
	 *
	 * Kept out of getEffectiveDashboard() so that method takes this as one
	 * step: inline, the extra branches put it over phpmd's NPath threshold.
	 *
	 * @param string $userId  The user to resolve for.
	 * @param array  $visible The user's visible dashboards, or empty to read them.
	 *
	 * @return array|null The built dashboard result, or null when neither exists.
	 *
	 * @spec openspec/specs/role-feature-permissions/spec.md#req-rfp-002-role-based-default-dashboard-layout
	 * @spec openspec/specs/dashboards/spec.md#requirement-req-dash-018-active-dashboard-resolution-chain-multi-scope
	 */
	private function resolveRoleLayoutOrDefaultGroupDashboard(string $userId, array $visible=[]): ?array {
		// REQ-DASH-040: no admin template is served as a live dashboard; an
		// organisation or group default is a normal group-shared dashboard
		// (organisation-default-is-a-normal-dashboard).
		// 🔴 ROLE DEFAULTS MUST BEAT THE INSTANCE-WIDE DEFAULT DASHBOARD.
		// REQ-RFP-002 says a new user is seeded from their group's
		// RoleLayoutDefault rows. Since #361 seeds one `default`
		// group-shared dashboard on install, the default group step matched
		// for EVERY new user, so `tryCreateFromTemplate()` at the end of
		// getEffectiveDashboard() never ran and no role layout was ever
		// seeded. Measured on a fresh instance: a user in a group with layout
		// defaults resolved to the shared `default` dashboard and owned
		// nothing.
		//
		// Narrow on purpose: only an instance that configured role layout
		// defaults for one of this user's groups takes the new path, and
		// `tryCreateFromTemplate()` still answers null when personal
		// dashboards are switched off, which falls through to the old
		// behaviour.
		// Only for a user who owns nothing yet: this rung now runs before the
		// owned-dashboard step and tryCreateFromTemplate() WRITES a dashboard.
		if ($this->limits->roleFeaturePerm?->hasRoleLayoutDefaultsFor(userId: $userId) === true
			&& $this->stores->dashboardMapper->findByUserId(userId: $userId) === []
		) {
			$result = $this->tryCreateFromTemplate(userId: $userId);
			if ($result !== null) {
				return $result;
			}
		}

		return $this->resolveGroupSharedEffectiveDashboard(userId: $userId, visible: $visible);
	}//end resolveRoleLayoutOrDefaultGroupDashboard()

	/**
	 * Steps 2-5 of REQ-DASH-018 for `GET /api/dashboard`: the group-shared
	 * dashboards of the user's primary group and of the reserved `default`
	 * group (everyone, REQ-DASH-012), in the rung order the page shell uses.
	 *
	 * The two chains used to disagree here: this one only knew the `default`
	 * group and ran after the user's own (last-used) dashboard, so the shell
	 * drew the start page while the grid opened another dashboard. The
	 * primary group comes from resolvePrimaryGroup(), as on the page
	 * (admin-templates: no parallel lookup).
	 *
	 * @param string $userId  The user to resolve for.
	 * @param array  $visible The user's visible dashboards, or empty to read them.
	 *
	 * @return array|null The built dashboard result, or null when none exists.
	 *
	 * @spec openspec/specs/dashboards/spec.md#requirement-req-dash-018-active-dashboard-resolution-chain-multi-scope
	 */
	private function resolveGroupSharedEffectiveDashboard(string $userId, array $visible=[]): ?array {
		if ($visible === []) {
			$visible = $this->getVisibleToUser(userId: $userId);
		}

		$groupShared = $this->resolveGroupSharedDashboard(
			visible: $visible,
			groupId: $this->normalisedGroupId(
				primaryGroupId: $this->builders->adminTemplateService->resolvePrimaryGroup(userId: $userId)
			)
		);
		if ($groupShared === null) {
			return null;
		}

		return $this->buildResultWithPlacements(dashboard: $groupShared['dashboard'], userId: $userId);
	}//end resolveGroupSharedEffectiveDashboard()

	/**
	 * Create a new dashboard for a user.
	 *
	 * Accepts the optional hierarchy fields introduced by REQ-DASH-023..029:
	 * `parentUuid`, `slug`, `sortOrder`. The factory generates a slug
	 * from the name when none is supplied; the tree service validates
	 * the parent (existence, cycle, depth) and the slug uniqueness
	 * (per-parent) before the row is persisted.
	 *
	 * @param string $userId The user ID.
	 * @param string $name The dashboard name.
	 * @param array $options Optional fields: `description` (null);
	 *                       `icon`, an opaque icon identifier (registry key
	 *                       or URL, see the `dashboard-icons` capability;
	 *                       null or '' ⇒ default glyph); `parentUuid` (null
	 *                       ⇒ root, REQ-DASH-023); `slug` (null ⇒ derived
	 *                       from the name, REQ-DASH-024); `sortOrder` (0,
	 *                       REQ-DASH-029); `seedDefaults` (false), whether
	 *                       to seed the default widget bundle (Conduction +
	 *                       Sendent + Nextcloud tiles + a Files widget).
	 *                       The controller path (`POST /api/dashboard`)
	 *                       opts in; the bootstrap path keeps it off to
	 *                       avoid double-seeding when role defaults apply.
	 *
	 * @return Dashboard The created dashboard.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function createDashboard(string $userId, string $name, array $options=[]): Dashboard {
		$options += self::CREATE_DEFAULTS;
		$this->assertMayCreate(userId: $userId, parentUuid: $options['parentUuid']);
		$options['gridColumns'] ??= $this->defaultGridColumns();

		$dashboard = $this->builders->dashboardFactory->create(
			userId: $userId,
			name: $name,
			options: self::factoryOptions(options: $options)
		);
		$this->applyNewIcon(dashboard: $dashboard, icon: $options['icon']);
		$this->assertNewSlugUnique(dashboard: $dashboard, options: $options);

		$this->stores->dashboardMapper->deactivateAllForUser(userId: $userId);

		$persisted = $this->stores->dashboardMapper->insert(entity: $dashboard);
		$this->completeNewDashboard(persisted: $persisted, options: $options);

		return $persisted;
	}//end createDashboard()

	/**
	 * The checks every dashboard creation passes first, before any DB
	 * write or entity is built.
	 *
	 * Task-7 of dashboard-public-share — public-share bearer cannot mutate.
	 * Dashboard-quota-limits REQ-QUOTA-002: enforce the per-user
	 * dashboard quota at the single creation choke point so every
	 * user-initiated surface (REST create, CLI, template
	 * instantiation) is bound. Admin provisioning paths wrap their
	 * calls in QuotaService::runProvisioning() to bypass this
	 * (REQ-QUOTA-004). REQ-DASH-023, REQ-DASH-028: parent existence +
	 * cycle + depth checks BEFORE the entity is built so the request is
	 * rejected without a partial row in memory.
	 *
	 * @param string      $userId     The user ID.
	 * @param string|null $parentUuid The requested parent, or null for a root.
	 *
	 * @return void
	 */
	private function assertMayCreate(string $userId, ?string $parentUuid): void {
		$this->limits->publicShareContext?->requireMutable();
		$this->limits->quotaService?->assertCanCreateDashboard(userId: $userId);
		$this->structure->treeService->validateParent(
			movingUuid: null,
			newParentUuid: $parentUuid
		);
	}//end assertMayCreate()

	/**
	 * The options the dashboard factory takes from the create options.
	 *
	 * @param array<string, mixed> $options The create options with defaults.
	 *
	 * @return array<string, mixed> The factory options.
	 */
	private static function factoryOptions(array $options): array {
		return [
			'description' => $options['description'],
			'parentUuid'  => $options['parentUuid'],
			'slug'        => $options['slug'],
			'sortOrder'   => $options['sortOrder'],
			'gridColumns' => $options['gridColumns'],
		];
	}//end factoryOptions()

	/**
	 * The grid columns a new dashboard gets when the create names none: the
	 * administrator's default (REQ-ASET-006), 12 when it is unset or not one
	 * of the offered counts.
	 *
	 * @return int The column count.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	private function defaultGridColumns(): int {
		$value = $this->stores->settingMapper->getValue(key: AdminSetting::KEY_DEFAULT_GRID_COLUMNS, default: 12);
		if (is_numeric($value) === true && in_array((int)$value, [6, 8, 12], true) === true) {
			return (int)$value;
		}

		return 12;
	}//end defaultGridColumns()

	/**
	 * Set a new dashboard's icon when one was given.
	 *
	 * Icon is an opaque string (registry key or URL) — see the
	 * `dashboard-icons` capability. NULL/empty means "use the
	 * frontend default glyph".
	 *
	 * @param Dashboard   $dashboard The new dashboard.
	 * @param string|null $icon      The requested icon.
	 *
	 * @return void
	 */
	private function applyNewIcon(Dashboard $dashboard, ?string $icon): void {
		if ($icon !== null && $icon !== '') {
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$dashboard->setIcon($icon);
		}
	}//end applyNewIcon()

	/**
	 * REQ-DASH-024: slug uniqueness within parent scope. The
	 * factory may have emitted NULL when the name yields no legal
	 * characters and the caller did not supply an explicit slug —
	 * skip the unique check in that case (NULL slugs are simply
	 * unaddressable by path).
	 *
	 * Root slugs share one namespace across users, so a slug derived from
	 * the name of a new root dashboard is first moved off one that any
	 * root dashboard holds.
	 *
	 * @param Dashboard            $dashboard The new dashboard.
	 * @param array<string, mixed> $options   The create options: parentUuid, slug.
	 *
	 * @return void
	 */
	private function assertNewSlugUnique(Dashboard $dashboard, array $options): void {
		$resolvedSlug = $dashboard->getSlug();
		if ($resolvedSlug === null || $resolvedSlug === '') {
			return;
		}

		if ($options['slug'] === null && $options['parentUuid'] === null) {
			$resolvedSlug = $this->freeRootSlug(slug: $resolvedSlug);
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$dashboard->setSlug($resolvedSlug);
		}

		$this->structure->treeService->validateSlugUnique(
			parentUuid: $options['parentUuid'],
			slug: $resolvedSlug
		);
	}//end assertNewSlugUnique()

	/**
	 * The first of `slug`, `slug-2`, `slug-3`… that no root dashboard
	 * holds, the owner's own included: names need not be unique, so a
	 * second "Work" gets `work-2` (REQ-DASH-007).
	 *
	 * @param string $slug The slug derived from the name.
	 *
	 * @return string The slug to store.
	 */
	private function freeRootSlug(string $slug): string {
		$base = substr(string: $slug, offset: 0, length: 120);
		for ($number = 1; $number <= 100; $number++) {
			$candidate = $slug;
			if ($number > 1) {
				$candidate = $base . '-' . $number;
			}

			$holder = $this->stores->dashboardMapper->findChildBySlug(parentUuid: null, slug: $candidate);
			if ($holder === null) {
				return $candidate;
			}
		}

		return $base . '-' . bin2hex(random_bytes(4));
	}//end freeRootSlug()

	/**
	 * Seed a stored dashboard's primary translation and, when asked, its
	 * default widgets.
	 *
	 * User-initiated dashboards (the "+" affordance in the sidebar)
	 * arrive here with $seedDefaults=true and are bootstrapped with
	 * the standard tile + files bundle. The bootstrap path
	 * (tryCreateFromTemplate) keeps $seedDefaults=false because it
	 * runs its own role-default-driven seed afterwards and would
	 * otherwise double-seed.
	 *
	 * @param Dashboard            $persisted The stored dashboard.
	 * @param array<string, mixed> $options   The create options with defaults.
	 *
	 * @return void
	 */
	private function completeNewDashboard(Dashboard $persisted, array $options): void {
		$this->seedPrimaryTranslation(dashboard: $persisted);

		if ($options['seedDefaults'] === true) {
			$this->seedDefaultWidgets(
				dashboardId: $persisted->getId(),
				seedSet: (string)$options['seedSet'],
				menuAppIds: array_values(array_filter((array)$options['menuAppIds'], 'is_string'))
			);
		}

		$this->titles?->ensure(dashboardId: (int)$persisted->getId());
	}//end completeNewDashboard()

	/**
	 * REQ-DASH-038, REQ-DASH-044: every newly created dashboard gets
	 * a primary translation row in the owner's Nextcloud locale (or
	 * the default fallback when no preference is set). The seed is
	 * best-effort — failure here does not abort dashboard creation,
	 * because the legacy materialiser keeps reads working until the
	 * seed retries via a subsequent translation API call.
	 *
	 * @param Dashboard $dashboard The stored dashboard.
	 *
	 * @return void
	 */
	private function seedPrimaryTranslation(Dashboard $dashboard): void {
		if ($this->structure->translationService === null) {
			return;
		}

		try {
			$this->structure->translationService->seedPrimaryFor(
				dashboard: $dashboard
			);
		} catch (Throwable $t) {
			$this->outlets->logger->warning(
				message: 'launchpad: failed to seed primary translation: {message}',
				context: ['message' => $t->getMessage()]
			);
		}
	}//end seedPrimaryTranslation()

	/**
	 * Update a dashboard.
	 *
	 * The caller authorises the update first: the layout and look through
	 * PermissionService::canEditDashboard(), the name and other metadata
	 * through PermissionService::canEditDashboardMetadata(). That lets a
	 * LaunchPad admin or a group's editor save a dashboard they do not own
	 * (REQ-ROLE-001, REQ-ROLE-002).
	 *
	 * @param int $dashboardId The dashboard ID.
	 * @param string $userId The user ID.
	 * @param array $data The data to update.
	 *
	 * @return Dashboard The updated dashboard.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-005-cards-are-cached-per-viewer-and-dropped-on-change
	 */
	public function updateDashboard(
		int $dashboardId,
		string $userId,
		array $data,
	): Dashboard {
		// Task-7 of dashboard-public-share — public-share bearer cannot mutate.
		$this->limits->publicShareContext?->requireMutable();
		$dashboard = $this->stores->dashboardMapper->find(id: $dashboardId);

		// REQ-THM-003: only administrators set custom CSS.
		if (array_key_exists('customCss', $data) === true && $this->isAdmin(userId: $userId) === false) {
			throw new ForbiddenException(message: 'Access denied');
		}

		$this->applyDashboardUpdates(
			dashboard: $dashboard,
			data: $data
		);

		$saved = $this->stores->dashboardMapper->update(entity: $dashboard);
		// Shared dashboards announce a save, at most once a day (#713).
		$this->announceSaved(dashboard: $saved, actor: $userId);

		return $saved;
	}//end updateDashboard()

	/**
	 * Delete a dashboard that has no children (REQ-DASH-030).
	 *
	 * A dashboard with children is refused with
	 * {@see DashboardHasChildrenException} so the controller can map it to
	 * HTTP 409 with the child count; {@see self::deleteDashboardTree()}
	 * removes a dashboard together with its subtree.
	 *
	 * @param int    $dashboardId The dashboard ID.
	 * @param string $userId      The user ID.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function deleteDashboard(int $dashboardId, string $userId): void {
		$dashboard = $this->ownedDashboardToDelete(dashboardId: $dashboardId, userId: $userId);
		$uuid = (string)$dashboard->getUuid();
		$this->assertNoChildrenUnlessCascading(uuid: $uuid, cascade: false);

		$this->deleteLeafWithChildRows(
			dashboard: $dashboard,
			dashboardId: $dashboardId,
			uuid: $uuid,
			fallbackOwnerId: $userId
		);
	}//end deleteDashboard()

	/**
	 * Delete a dashboard and its entire subtree, placements included
	 * (REQ-DASH-030), via {@see DashboardTreeService::deleteSubtree()}.
	 *
	 * @param int    $dashboardId The dashboard ID.
	 * @param string $userId      The user ID.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function deleteDashboardTree(int $dashboardId, string $userId): void {
		$dashboard = $this->ownedDashboardToDelete(dashboardId: $dashboardId, userId: $userId);
		$uuid = (string)$dashboard->getUuid();
		if ($uuid !== '') {
			$this->deleteSubtreeWithChildRows(dashboard: $dashboard, uuid: $uuid);
			return;
		}

		$this->deleteLeafWithChildRows(
			dashboard: $dashboard,
			dashboardId: $dashboardId,
			uuid: $uuid,
			fallbackOwnerId: $userId
		);
	}//end deleteDashboardTree()

	/**
	 * The dashboard to delete, after the public-share and ownership checks.
	 *
	 * @param int    $dashboardId The dashboard ID.
	 * @param string $userId      The user ID.
	 *
	 * @return Dashboard The caller's own dashboard.
	 *
	 * @throws ForbiddenException When the caller does not own it.
	 */
	private function ownedDashboardToDelete(int $dashboardId, string $userId): Dashboard {
		// Task-7 of dashboard-public-share — public-share bearer cannot mutate.
		$this->limits->publicShareContext?->requireMutable();
		$dashboard = $this->stores->dashboardMapper->find(id: $dashboardId);

		if ($dashboard->getUserId() !== $userId) {
			throw new ForbiddenException(message: 'Access denied');
		}

		return $dashboard;
	}//end ownedDashboardToDelete()

	/**
	 * Refuse a non-cascading delete of a dashboard that still has
	 * children.
	 *
	 * A cascading delete is allowed to proceed regardless, and a
	 * dashboard with no UUID cannot have children to begin with.
	 *
	 * @param string $uuid The dashboard's UUID.
	 * @param bool $cascade Whether the caller asked to cascade.
	 *
	 * @return void
	 *
	 * @throws DashboardHasChildrenException When children exist and the
	 *                                       caller did not cascade.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	private function assertNoChildrenUnlessCascading(string $uuid, bool $cascade): void {
		if ($uuid === '' || $cascade === true) {
			return;
		}

		$childCount = $this->stores->dashboardMapper->countChildrenByParent(
			parentUuid: $uuid
		);
		if ($childCount > 0) {
			throw new DashboardHasChildrenException(
				childCount: $childCount
			);
		}
	}//end assertNoChildrenUnlessCascading()

	/**
	 * Delete a single (childless, or force-deleted) dashboard together
	 * with the child rows this service owns.
	 *
	 * Translation variants are cleared first so they never outlive the
	 * parent (REQ-DASH-044); placements and the editing lock follow
	 * (REQ-LOCK-008); the row itself goes last, then the deletion event
	 * is dispatched for the cascade listeners.
	 *
	 * @param Dashboard $dashboard The dashboard to delete.
	 * @param int $dashboardId Its numeric ID.
	 * @param string $uuid Its UUID (may be empty).
	 * @param string $fallbackOwnerId Owner to attribute when the row
	 *                                carried none.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	private function deleteLeafWithChildRows(
		Dashboard $dashboard,
		int $dashboardId,
		string $uuid,
		string $fallbackOwnerId,
	): void {
		$this->deleteChildRows(dashboardId: $dashboardId, uuid: $uuid);

		$this->stores->dashboardMapper->delete(entity: $dashboard);

		$this->dispatchDashboardDeleted(
			dashboard: $dashboard,
			uuid: $uuid,
			fallbackOwnerId: $fallbackOwnerId
		);
	}//end deleteLeafWithChildRows()

	/**
	 * Delete the child rows this service owns for one dashboard: its
	 * translation variants (REQ-DASH-044), placements and editing lock
	 * (REQ-LOCK-008).
	 *
	 * @param int    $dashboardId The dashboard's numeric ID.
	 * @param string $uuid        Its UUID (may be empty).
	 *
	 * @return void
	 */
	private function deleteChildRows(int $dashboardId, string $uuid): void {
		// REQ-DASH-044: cascade-delete translation variants for the
		// dashboard about to disappear so they don't outlive the parent.
		if ($uuid !== '' && $this->structure->translationService !== null) {
			$this->structure->translationService->deleteAllForDashboard(
				dashboardUuid: $uuid
			);
		}

		$this->stores->placementMapper->deleteByDashboardId(
			dashboardId: $dashboardId
		);

		// Cascade-clear the editing lock so a deleted dashboard never
		// leaves an orphaned lock row behind (REQ-LOCK-008).
		if ($this->stores->lockMapper !== null && $uuid !== '') {
			$this->stores->lockMapper->deleteByDashboardUuid(
				dashboardUuid: $uuid
			);
		}
	}//end deleteChildRows()

	/**
	 * Delete a dashboard's whole subtree, clearing the child rows the
	 * tree walker does not own.
	 *
	 * Translation rows are scoped by uuid and are cleared BEFORE the
	 * walker drops the parent rows, so a variant is never orphaned on a
	 * vanished dashboard — for the root AND for every descendant
	 * (REQ-DASH-044). The editing lock is cleared for the root only
	 * (REQ-LOCK-008): the spec scopes locks to the dashboard the user is
	 * editing, so a descendant lock simply leaks a row that the
	 * next-acquire inline cleanup reaps.
	 *
	 * @param Dashboard $dashboard The subtree root to delete.
	 * @param string $uuid The root's UUID (already non-empty).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	private function deleteSubtreeWithChildRows(Dashboard $dashboard, string $uuid): void {
		if ($this->structure->translationService !== null) {
			$descendants = $this->stores->dashboardMapper->findDescendants(
				ancestorUuid: $uuid
			);
			foreach ($descendants as $descendant) {
				$descendantUuid = (string)$descendant->getUuid();
				if ($descendantUuid !== '') {
					$this->structure->translationService->deleteAllForDashboard(
						dashboardUuid: $descendantUuid
					);
				}
			}

			$this->structure->translationService->deleteAllForDashboard(
				dashboardUuid: $uuid
			);
		}

		if ($this->stores->lockMapper !== null) {
			$this->stores->lockMapper->deleteByDashboardUuid(
				dashboardUuid: $uuid
			);
		}

		$this->structure->treeService->deleteSubtree(dashboard: $dashboard);
	}//end deleteSubtreeWithChildRows()

	/**
	 * Dispatch {@see DashboardDeletedEvent} for a dashboard that has just
	 * been deleted.
	 *
	 * SB1 fix: the cascade listeners (comments, reactions, versions,
	 * metadata_values, public_shares, view_analytics) clean up their child
	 * rows off this event (REQ-CSC-001). No-op when no dispatcher is wired
	 * or the dashboard carried no UUID.
	 *
	 * @param Dashboard $dashboard The dashboard that was deleted.
	 * @param string $uuid Its UUID.
	 * @param string $fallbackOwnerId Owner to attribute when the row
	 *                                carried none.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	private function dispatchDashboardDeleted(
		Dashboard $dashboard,
		string $uuid,
		string $fallbackOwnerId,
	): void {
		if ($this->outlets->eventDispatcher === null || $uuid === '') {
			return;
		}

		$ownerId = $dashboard->getUserId();
		$resolvedOwnerId = $fallbackOwnerId;
		if ($ownerId !== null && $ownerId !== '') {
			$resolvedOwnerId = $ownerId;
		}

		$this->outlets->eventDispatcher->dispatchTyped(
			new DashboardDeletedEvent(
				dashboardUuid: $uuid,
				ownerUserId:   $resolvedOwnerId,
				type:          (string)($dashboard->getType() ?? Dashboard::TYPE_USER),
				deletedAt:     new DateTimeImmutable(),
				dashboardId:   $dashboard->getId()
			)
		);
	}//end dispatchDashboardDeleted()

	/**
	 * Activate a dashboard for a user.
	 *
	 * @param int $dashboardId The dashboard ID.
	 * @param string $userId The user ID.
	 *
	 * A recipient of a share gets the dashboard back unchanged: the active
	 * flag lives on the owner's row, so nothing is written (REQ-SHARE-005).
	 *
	 * @return Dashboard The activated dashboard.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 * @spec openspec/specs/dashboard-sharing/spec.md#requirement-owner-only-metadata-and-lifecycle-operations-req-share-005
	 */
	public function activateDashboard(
		int $dashboardId,
		string $userId,
	): Dashboard {
		$dashboard = $this->stores->dashboardMapper->find(id: $dashboardId);

		if ($dashboard->getUserId() !== $userId) {
			$entry = $this->findVisibleEntryById(
				visible: $this->getVisibleToUser(userId: $userId),
				dashboardId: $dashboardId
			);
			if ($entry !== null && (string)$entry['source'] === Dashboard::SOURCE_SHARED) {
				return $dashboard;
			}

			throw new ForbiddenException(message: 'Access denied');
		}

		$this->stores->dashboardMapper->setActive(
			$dashboardId,
			userId: $userId
		);
		// Cast to int — the entity column is SMALLINT.
		$dashboard->setIsActive(1);

		return $dashboard;
	}//end activateDashboard()

	/**
	 * Look up a dashboard by its UUID.
	 *
	 * Thin wrapper so controllers can resolve a UUID to a Dashboard entity
	 * for permission checks without importing DashboardMapper directly.
	 *
	 * @param string $uuid The dashboard UUID.
	 *
	 * @return Dashboard The dashboard entity.
	 *
	 * @throws DoesNotExistException When no dashboard with that UUID exists.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function findByUuid(string $uuid): Dashboard {
		return $this->stores->dashboardMapper->findByUuid(uuid: $uuid);
	}//end findByUuid()

	/**
	 * Whether a dashboard with this id exists, whoever owns it.
	 *
	 * Lets a read tell a dashboard the caller may not see (403) from one
	 * that does not exist (404), without handing the entity out.
	 *
	 * @param int $dashboardId The dashboard ID.
	 *
	 * @return bool True when the row exists.
	 *
	 * @spec openspec/specs/dashboard-sharing/spec.md
	 */
	public function dashboardExists(int $dashboardId): bool {
		try {
			$this->stores->dashboardMapper->find(id: $dashboardId);
		} catch (DoesNotExistException) {
			return false;
		}

		return true;
	}//end dashboardExists()

	/**
	 * List the group-shared dashboards in a single group.
	 *
	 * Any logged-in user may list — REQ-DASH-014.
	 *
	 * @param string $groupId The group ID.
	 *
	 * @return Dashboard[] The group-shared dashboards in the group.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function listGroupDashboards(string $groupId): array {
		return $this->stores->dashboardMapper->findByGroup(groupId: $groupId);
	}//end listGroupDashboards()

	/**
	 * Find a single group-shared dashboard, validating the path-group.
	 *
	 * Returns the dashboard only when its `groupId` matches the path
	 * parameter — otherwise the caller treats it as a 404.
	 * REQ-DASH-014 (group-id mismatch returns 404).
	 *
	 * @param string $groupId The group ID from the URL.
	 * @param string $uuid The dashboard UUID from the URL.
	 *
	 * @return Dashboard The dashboard.
	 *
	 * @throws DoesNotExistException When no dashboard with that UUID
	 *                               exists, or when its `groupId` does
	 *                               not match the path parameter, or
	 *                               when its type is not group_shared.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function findGroupDashboard(
		string $groupId,
		string $uuid,
	): Dashboard {
		$dashboard = $this->stores->dashboardMapper->findByUuid(uuid: $uuid);

		if ($dashboard->getType() !== Dashboard::TYPE_GROUP_SHARED) {
			throw new DoesNotExistException(
				msg: self::ERR_GROUP_MISMATCH
			);
		}

		if ($dashboard->getGroupId() !== $groupId) {
			throw new DoesNotExistException(
				msg: self::ERR_GROUP_MISMATCH
			);
		}

		return $dashboard;
	}//end findGroupDashboard()

	/**
	 * Create a new group-shared dashboard.
	 *
	 * For a Nextcloud administrator, a LaunchPad Admin, or an Editor in that
	 * group ({@see GroupDashboardCreation::allows()},
	 * REQ-DASH-014). Checked here as well as by the caller.
	 *
	 * @param string $actorUserId The acting user ID (for the admin
	 *                            check).
	 * @param string $groupId The group ID.
	 * @param array $fields The dashboard `name`, and optional `description`
	 *                      (null) and `gridColumns` (12).
	 *
	 * @return Dashboard The created group-shared dashboard.
	 *
	 * @throws Exception When the actor may not create a dashboard for the group.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function createGroupShared(string $actorUserId, string $groupId, array $fields): Dashboard {
		$fields += ['description' => null, 'gridColumns' => 12];
		if ($this->isAdmin(userId: $actorUserId) === false
			&& $this->platform->groupCreation?->allows(userId: $actorUserId, groupId: $groupId) !== true
		) {
			throw new Exception(message: self::ERR_FORBIDDEN_NOT_ADMIN);
		}

		$dashboard = $this->builders->dashboardFactory->create(
			userId: null,
			name: $fields['name'],
			options: [
				'description' => $fields['description'],
				'type'        => Dashboard::TYPE_GROUP_SHARED,
				'groupId'     => $groupId,
				'gridColumns' => $fields['gridColumns'],
			]
		);
		$dashboard->setPermissionLevel(Dashboard::PERMISSION_VIEW_ONLY);
		// REQ-DASH-016: new group-shared rows always start non-default.
		// Promotion is only possible via the dedicated
		// POST /api/dashboards/group/{groupId}/default endpoint.
		$dashboard->setIsDefault(0);

		$persisted = $this->stores->dashboardMapper->insert(entity: $dashboard);
		$this->titles?->ensure(dashboardId: (int)$persisted->getId());
		$this->announceAudience(dashboard: $persisted);

		return $persisted;
	}//end createGroupShared()

	/**
	 * Update a group-shared dashboard.
	 *
	 * The caller authorises the patch first: the layout and columns through
	 * PermissionService::canEditDashboard(), which includes the group's
	 * Nextcloud group admins, the name and description through
	 * PermissionService::administersGroupDashboards() (REQ-PERM-012).
	 * The path's `groupId` must match the record's `groupId`
	 * — otherwise `DoesNotExistException` (treated as 404 by caller).
	 * The `userId` field is intentionally never patched (REQ-DASH-014).
	 *
	 * @param string $actorUserId The acting user ID (for the activity entry).
	 * @param string $groupId The group ID from the URL.
	 * @param string $uuid The dashboard UUID from the URL.
	 * @param array $patch The patch data (name, description,
	 *                     gridColumns, placements supported).
	 *
	 * @return Dashboard The updated dashboard.
	 *
	 * @throws DoesNotExistException On 404.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 * @spec openspec/specs/permissions/spec.md#requirement-group-dashboard-editing-by-admins-and-group-admins-req-perm-012
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-005-cards-are-cached-per-viewer-and-dropped-on-change
	 */
	public function updateGroupShared(
		string $actorUserId,
		string $groupId,
		string $uuid,
		array $patch,
	): Dashboard {
		$dashboard = $this->findGroupDashboard(
			groupId: $groupId,
			uuid: $uuid
		);

		// REQ-DASH-017: PUT MUST NOT mutate `isDefault` regardless of
		// payload contents. Drop the field defensively before applying
		// updates — even though `applyDashboardUpdates` already ignores
		// unknown keys, we strip it explicitly so the contract is
		// visible at the service boundary.
		unset($patch['isDefault']);

		$this->applyDashboardUpdates(
			dashboard: $dashboard,
			data: $patch
		);

		$saved = $this->stores->dashboardMapper->update(entity: $dashboard);
		// The group hears about a save, at most once a day (#713).
		$this->announceSaved(dashboard: $saved, actor: $actorUserId);

		return $saved;
	}//end updateGroupShared()

	/**
	 * Delete a group-shared dashboard.
	 *
	 * Admin-only. The last-in-group guard returns an `Exception` (the
	 * controller maps to HTTP 400) when removing the row would leave
	 * the group with zero group-shared dashboards. The `default` group
	 * is exempt from the guard. REQ-DASH-014.
	 *
	 * @param string $actorUserId The acting user ID.
	 * @param string $groupId The group ID from the URL.
	 * @param string $uuid The dashboard UUID from the URL.
	 *
	 * @return void
	 *
	 * @throws Exception When the actor is not admin, or the
	 *                   last-in-group guard rejects the delete.
	 * @throws DoesNotExistException On 404.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function deleteGroupShared(
		string $actorUserId,
		string $groupId,
		string $uuid,
	): void {
		$this->assertAdmin(userId: $actorUserId);

		$dashboard = $this->findGroupDashboard(
			groupId: $groupId,
			uuid: $uuid
		);

		$this->assertNotLastInGroup(groupId: $groupId);
		$this->deleteWithPlacements(dashboard: $dashboard);
		$this->dispatchGroupSharedDeleted(dashboard: $dashboard, actorUserId: $actorUserId);
	}//end deleteGroupShared()

	/**
	 * Refuse an admin-only mutation for a non-admin actor.
	 *
	 * @param string $userId The acting user ID.
	 *
	 * @return void
	 *
	 * @throws Exception When the actor is not an admin.
	 */
	private function assertAdmin(string $userId): void {
		if ($this->isAdmin(userId: $userId) === false) {
			throw new Exception(message: self::ERR_FORBIDDEN_NOT_ADMIN);
		}
	}//end assertAdmin()

	/**
	 * Refuse removing the only group-shared dashboard of a group; the
	 * `default` group is exempt (REQ-DASH-014).
	 *
	 * @param string $groupId The group ID.
	 *
	 * @return void
	 *
	 * @throws Exception When the group has one dashboard or fewer.
	 */
	private function assertNotLastInGroup(string $groupId): void {
		if ($groupId === Dashboard::DEFAULT_GROUP_ID) {
			return;
		}

		$count = $this->stores->dashboardMapper->countByGroup(
			groupId: $groupId
		);
		if ($count <= 1) {
			throw new Exception(message: self::ERR_LAST_IN_GROUP);
		}
	}//end assertNotLastInGroup()

	/**
	 * Delete a dashboard's placements, then the dashboard itself.
	 *
	 * @param Dashboard $dashboard The dashboard to delete.
	 *
	 * @return void
	 */
	private function deleteWithPlacements(Dashboard $dashboard): void {
		$this->stores->placementMapper->deleteByDashboardId(
			dashboardId: $dashboard->getId()
		);
		$this->stores->dashboardMapper->delete(entity: $dashboard);
	}//end deleteWithPlacements()

	/**
	 * SB1 fix: dispatch DashboardDeletedEvent for cascade cleanup
	 * (REQ-CSC-001). Actor is the admin who performed the delete.
	 *
	 * @param Dashboard $dashboard   The deleted group-shared dashboard.
	 * @param string    $actorUserId The admin who deleted it.
	 *
	 * @return void
	 */
	private function dispatchGroupSharedDeleted(Dashboard $dashboard, string $actorUserId): void {
		$deletedUuid = (string)$dashboard->getUuid();
		if ($this->outlets->eventDispatcher !== null && $deletedUuid !== '') {
			$this->outlets->eventDispatcher->dispatchTyped(
				new DashboardDeletedEvent(
					dashboardUuid: $deletedUuid,
					ownerUserId:   $actorUserId,
					type:          (string)($dashboard->getType() ?? Dashboard::TYPE_GROUP_SHARED),
					deletedAt:     new DateTimeImmutable(),
					dashboardId:   $dashboard->getId()
				)
			);
		}
	}//end dispatchGroupSharedDeleted()

	/**
	 * Promote a single group-shared dashboard to the group's default.
	 *
	 * Admin-only. Wraps both mapper writes — clear the existing default
	 * on every other dashboard in the group, then set the target to
	 * `is_default = 1` — in a single DB transaction so concurrent
	 * promotions cannot leave two rows with `is_default = 1` in the
	 * same group. REQ-DASH-015.
	 *
	 * Order of operations matters: we issue the SET first; if the
	 * target uuid does not belong to the group the row count is `0`
	 * and we throw {@see DoesNotExistException} (mapped to HTTP 404 by
	 * the controller). The transaction is then rolled back, leaving
	 * the previous default untouched.
	 *
	 * @param string $actorUserId The acting user ID (for the admin
	 *                            check).
	 * @param string $groupId The group ID from the URL.
	 * @param string $uuid The dashboard UUID from the URL.
	 *
	 * @return void
	 *
	 * @throws Exception When the actor is not an admin.
	 * @throws DoesNotExistException When the uuid does not belong to
	 *                               the given group.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function setGroupDefault(
		string $actorUserId,
		string $groupId,
		string $uuid,
	): void {
		if ($this->isAdmin(userId: $actorUserId) === false) {
			throw new Exception(message: self::ERR_FORBIDDEN_NOT_ADMIN);
		}

		$this->swapGroupDefault(groupId: $groupId, uuid: $uuid);
	}//end setGroupDefault()

	/**
	 * Make one dashboard the group's default and clear every other default
	 * of that group, in one transaction (REQ-DASH-015).
	 *
	 * @param string $groupId The group ID.
	 * @param string $uuid    The dashboard that becomes the default.
	 *
	 * @return void
	 *
	 * @throws DoesNotExistException When the dashboard does not belong to
	 *                               the group (rolled back).
	 * @throws Throwable Any other DB error, after rollback.
	 */
	private function swapGroupDefault(string $groupId, string $uuid): void {
		$this->platform->db->beginTransaction();
		try {
			$affected = $this->stores->dashboardMapper->setGroupDefaultUuid(
				groupId: $groupId,
				uuid: $uuid
			);

			if ($affected === 0) {
				// The target uuid does not belong to this group — roll
				// back so the existing default in the group is
				// preserved. REQ-DASH-015 scenario "Default cannot be
				// set across groups".
				$this->platform->db->rollBack();
				throw new DoesNotExistException(
					msg: self::ERR_DEFAULT_TARGET_NOT_IN_GROUP
				);
			}

			$this->stores->dashboardMapper->clearGroupDefaults(
				groupId: $groupId,
				exceptUuid: $uuid
			);

			$this->platform->db->commit();
		} catch (DoesNotExistException $e) {
			// Already rolled back above — re-throw for the controller.
			throw $e;
		} catch (Throwable $t) {
			$this->platform->db->rollBack();
			throw $t;
		}//end try
	}//end swapGroupDefault()

	/**
	 * Get all dashboards visible to a user, source-tagged.
	 *
	 * Resolves the user's full group memberships through
	 * {@see AdminTemplateService::getUserGroupIdsFor()} (REQ-TMPL-013 —
	 * single source of truth for `IGroupManager::getUserGroupIds`) and
	 * wires the result into the mapper's union query. Returns the
	 * deduplicated list with `source` set per row. REQ-DASH-013.
	 * Due scheduled dashboards are stored as published first.
	 *
	 * @param string $userId The user ID.
	 *
	 * @return array<int, array{dashboard: Dashboard, source: string}>
	 *                                                                 List of {dashboard, source} pairs.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/specs/dashboards/spec.md#requirement-req-dash-041-portal-only-users-get-no-launchpad-dashboard
	 */
	public function getVisibleToUser(string $userId): array {
		// REQ-DASH-041: a portal-only user is offered no dashboard, the organisation default included.
		if ($this->limits->portalUsers?->isPortalOnly(userId: $userId) === true) {
			return [];
		}

		$this->materialiseScheduledDashboards();

		$userGroupIds = $this->builders->adminTemplateService->getUserGroupIdsFor(
			userId: $userId
		);

		$entries = $this->stores->dashboardMapper->findVisibleToUser(
			userId: $userId,
			userGroupIds: $userGroupIds
		);

		// REQ-DASH-031..035: apply publication-state filter and lazy
		// materialisation in one pass — drafts hidden from non-owners,
		// scheduled rows past `publishAt` surfaced as published without
		// a DB write, future scheduled rows hidden from non-owners.
		// Defensive cast: legacy test doubles may stub isAdmin to null.
		$isAdmin = (bool)$this->safeIsAdmin(userId: $userId);
		$filtered = $this->filterByPublicationState(
			entries: $entries,
			actorUserId: $userId,
			actorIsAdmin: $isAdmin
		);

		$filtered = $this->withSharedEntries(
			entries: $filtered,
			userId: $userId,
			userGroupIds: $userGroupIds,
			isAdmin: $isAdmin
		);

		return $this->withoutSetAside(userId: $userId, entries: $filtered);
	}//end getVisibleToUser()

	/**
	 * Whether one dashboard passes the filters getVisibleToUser() puts on
	 * top of access: a portal-only user sees none, and a draft or still
	 * scheduled dashboard is seen only by its owner and administrators.
	 * Who may reach the dashboard at all is PermissionService's answer.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 * @param string    $userId    The viewer.
	 *
	 * @return bool True when the filters let the viewer see it.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
	 */
	public function passesVisibilityFilters(Dashboard $dashboard, string $userId): bool {
		if ($this->limits->portalUsers?->isPortalOnly(userId: $userId) === true) {
			return false;
		}

		return $this->filterByPublicationState(
			entries: [['dashboard' => $dashboard, 'source' => Dashboard::SOURCE_USER]],
			actorUserId: $userId,
			actorIsAdmin: $this->safeIsAdmin(userId: $userId)
		) !== [];
	}//end passesVisibilityFilters()

	/**
	 * Add the dashboards reached through an explicit share row to the visible set.
	 *
	 * REQ-SHARE-002: they pass the same publication filter (REQ-DASH-036) and are
	 * deduped by UUID so an owned or group-reached row keeps its stronger source tag.
	 *
	 * @param array<int, array<string, mixed>> $entries      The owned, group and default entries.
	 * @param string                           $userId       The viewing user.
	 * @param array<int, string>               $userGroupIds The user's group ids.
	 * @param bool                             $isAdmin      Whether the user is an admin.
	 *
	 * @return array<int, array<string, mixed>> The entries plus the shared ones not yet present.
	 */
	private function withSharedEntries(array $entries, string $userId, array $userGroupIds, bool $isAdmin): array {
		$seenUuids = [];
		foreach ($entries as $entry) {
			$seenUuids[(string)$entry['dashboard']->getUuid()] = true;
		}

		$sharedEntries = $this->filterByPublicationState(
			entries: $this->builders->dashResolver->findSharedDashboards(
				userId: $userId,
				userGroupIds: $userGroupIds
			),
			actorUserId: $userId,
			actorIsAdmin: $isAdmin
		);
		foreach ($sharedEntries as $sharedEntry) {
			$uuid = (string)$sharedEntry['dashboard']->getUuid();
			if (isset($seenUuids[$uuid]) === true) {
				continue;
			}

			$seenUuids[$uuid] = true;
			$entries[] = $sharedEntry;
		}

		return $entries;
	}//end withSharedEntries()

	/**
	 * Drop the organisation-wide dashboards a user has set aside
	 * ({@see self::HIDDEN_DASHBOARDS_PREF_KEY}). Only `default`-source
	 * entries are dropped; a malformed preference hides nothing.
	 *
	 * @param string                                                  $userId  The user.
	 * @param array<int, array{dashboard: Dashboard, source: string}> $entries The visible set.
	 *
	 * @return array<int, array{dashboard: Dashboard, source: string}> The visible set without the set-aside rows.
	 *
	 * @spec openspec/changes/archive/2026-11-25-launchpad-demo-seed/specs/demo-data-showcases/spec.md
	 */
	private function withoutSetAside(string $userId, array $entries): array {
		$stored = json_decode(
			(string)$this->platform->config->getUserValue(
				userId: $userId,
				appName: Application::APP_ID,
				key: self::HIDDEN_DASHBOARDS_PREF_KEY,
				default: ''
			),
			true
		);
		if (is_array($stored) === false || $stored === []) {
			return $entries;
		}

		$hidden = array_fill_keys(keys: array_filter(array: $stored, callback: 'is_string'), value: true);
		$kept   = [];
		foreach ($entries as $entry) {
			if ($entry['source'] === Dashboard::SOURCE_DEFAULT
				&& isset($hidden[(string)$entry['dashboard']->getUuid()]) === true
			) {
				continue;
			}

			$kept[] = $entry;
		}

		return $kept;
	}//end withoutSetAside()

	/**
	 * Whether a dashboard's `publishAt` has passed. A missing or
	 * malformed timestamp is never due (the row stays scheduled).
	 *
	 * @param Dashboard $dashboard The dashboard.
	 * @param DateTime  $now       The moment to compare against.
	 *
	 * @return bool True when the scheduled publication is due.
	 */
	private function isDue(Dashboard $dashboard, DateTime $now): bool {
		$publishAt = $dashboard->getPublishAt();
		if ($publishAt === null || $publishAt === '') {
			return false;
		}

		try {
			return new DateTime($publishAt) <= $now;
		} catch (Exception) {
			// Malformed timestamp — leave the row as scheduled.
			return false;
		}
	}//end isDue()

	/**
	 * Defensive admin check for the visibility filter.
	 *
	 * Wraps {@see self::isAdmin()} in a try/catch so legacy test doubles
	 * that stub the underlying `IGroupManager::isAdmin` to return `null`
	 * or throw on unknown users degrade gracefully to "not admin"
	 * instead of taking down the whole `getVisibleToUser` call.
	 *
	 * @param string $userId The user ID.
	 *
	 * @return bool Whether the user is a Nextcloud admin (false on any
	 *              defect in the underlying group manager).
	 */
	private function safeIsAdmin(string $userId): bool {
		try {
			return (bool)$this->platform->groupManager->isAdmin(userId: $userId);
		} catch (Throwable) {
			return false;
		}
	}//end safeIsAdmin()

	/**
	 * Apply publication-state filtering and lazy materialisation to a
	 * visible-to-user result set. REQ-DASH-031..035.
	 *
	 * Rules:
	 *  - `published` rows pass through unchanged.
	 *  - `scheduled` rows whose `publishAt <= now()` are surfaced as
	 *    `published` (entity mutated in-memory only — no DB write).
	 *  - `scheduled` rows whose `publishAt > now()` and `draft` rows are
	 *    hidden from non-owner non-admin viewers; owners and admins
	 *    keep seeing them in their unmaterialised form.
	 *
	 * @param array<int, array{dashboard: Dashboard, source: string}> $entries The mapper result set.
	 * @param string $actorUserId The acting user ID.
	 * @param bool $actorIsAdmin Whether the actor is a Nextcloud admin.
	 *
	 * @return array<int, array{dashboard: Dashboard, source: string}>
	 *                                                                 The filtered, lazily-materialised result set.
	 */
	private function filterByPublicationState(
		array $entries,
		string $actorUserId,
		bool $actorIsAdmin,
	): array {
		$now = new DateTime();
		$filtered = [];
		foreach ($entries as $entry) {
			$published = $this->effectivePublicationStatus(dashboard: $entry['dashboard'], now: $now) === Dashboard::STATUS_PUBLISHED;
			// A draft or (still) scheduled dashboard is hidden from
			// non-owner non-admin viewers.
			if ($published === true || $this->isOwnedBy(dashboard: $entry['dashboard'], userId: $actorUserId) === true || $actorIsAdmin === true) {
				$filtered[] = $entry;
			}
		}

		return $filtered;
	}//end filterByPublicationState()

	/**
	 * Whether a dashboard has an owner and it is the given user.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 * @param string    $userId    The viewing user.
	 *
	 * @return bool True for the owner.
	 */
	private function isOwnedBy(Dashboard $dashboard, string $userId): bool {
		$ownerId = $dashboard->getUserId();

		return $ownerId !== null && $ownerId === $userId;
	}//end isOwnedBy()

	/**
	 * The publication state a dashboard has at read time, applied to the
	 * entity in memory only: an empty legacy status reads as published
	 * (REQ-DASH-035), a scheduled row past `publishAt` as published
	 * (REQ-DASH-034), and a published row past `unpublishAt` as a draft
	 * (REQ-SCHEDUI-002).
	 *
	 * @param Dashboard $dashboard The dashboard being read.
	 * @param DateTime $now The moment of the read.
	 *
	 * @return string The effective status.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	private function effectivePublicationStatus(Dashboard $dashboard, DateTime $now): string {
		$status = $this->materialisedStatus(dashboard: $dashboard, now: $now);

		// REQ-SCHEDUI-002 (sharing-dashboard-schedule-screen): a published
		// dashboard whose take-down time has passed reads as a draft, so
		// only its owner and administrators keep seeing it.
		if ($status === Dashboard::STATUS_PUBLISHED && $this->isTakenDown(dashboard: $dashboard, now: $now) === true) {
			$dashboard->setPublicationStatus(Dashboard::STATUS_DRAFT);
			return Dashboard::STATUS_DRAFT;
		}

		return $status;
	}//end effectivePublicationStatus()

	/**
	 * The stored publication status, with legacy empty rows read as
	 * published and due scheduled rows published in place.
	 *
	 * @param Dashboard $dashboard The dashboard (mutated when due).
	 * @param DateTime  $now       The moment to compare against.
	 *
	 * @return string The status before the take-down check.
	 */
	private function materialisedStatus(Dashboard $dashboard, DateTime $now): string {
		$status = $dashboard->getPublicationStatus();
		// Pre-migration / legacy rows that never set the column
		// semantically remain visible (REQ-DASH-035): treat an
		// empty string as `'published'` so backwards compatibility
		// holds even if an entity is hydrated without the column.
		if ($status === '') {
			return Dashboard::STATUS_PUBLISHED;
		}

		// REQ-DASH-034: lazy materialisation of due scheduled rows.
		if ($status === Dashboard::STATUS_SCHEDULED && $this->isDue(dashboard: $dashboard, now: $now) === true) {
			$dashboard->setPublicationStatus(
				Dashboard::STATUS_PUBLISHED
			);
			return Dashboard::STATUS_PUBLISHED;
		}

		return $status;
	}//end materialisedStatus()

	/**
	 * Resolve the active dashboard for a user using the 7-step precedence
	 * chain defined in REQ-DASH-018.
	 *
	 * Steps:
	 *  1. The chosen start dashboard (`default_dashboard_uuid`, Set as
	 *     default) — if the UUID resolves to a dashboard currently visible
	 *     to the user (REQ-DASH-013). The last-used dashboard
	 *     (`active_dashboard_uuid`) does not decide where launchpad opens.
	 *  2. `group_shared` with `isDefault = 1` in the user's primary group.
	 *  3. `group_shared` with `isDefault = 1` in the `'default'` group.
	 *  4. First `group_shared` (by sortOrder ASC, then createdAt) in the
	 *     user's primary group.
	 *  5. First `group_shared` in the `'default'` group.
	 *  6. User's first personal (`user`-type) dashboard.
	 *  6b. First dashboard SHARED with the user (REQ-SHARE-002) — last
	 *     resort, so a share never displaces anything the user already
	 *     owns, reaches through a group, or explicitly selected.
	 *  7. `null` — triggers the empty-state UI.
	 *
	 * The only side-effect on read is the stale-pref auto-clear in step 1:
	 * when the saved UUID is not visible the pref is deleted and a WARNING
	 * is logged before falling through to step 2.
	 *
	 * @param string      $userId         The user ID.
	 * @param string|null $primaryGroupId The user's primary group ID, or null /
	 *                                    {@see Dashboard::DEFAULT_GROUP_ID}.
	 * @param array|null  $visible        The user's visible dashboards as
	 *                                    getVisibleToUser() answers them, when
	 *                                    the caller has read them; null reads them.
	 *
	 * @return array{dashboard: Dashboard, source: string}|null
	 *                                                          `{dashboard, source}` where source is `'user'`, `'group'`, or
	 *                                                          `'default'`; or `null` when no dashboard exists at all.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 * @spec openspec/changes/archive/2026-11-27-start-page-stays-vandaag/specs/dashboards/spec.md
	 */
	public function resolveActiveDashboard(
		string $userId,
		?string $primaryGroupId,
		?array $visible=null,
	): ?array {
		// REQ-DASH-041: a portal-only user gets no dashboard and no default.
		if ($this->limits->portalUsers?->isPortalOnly(userId: $userId) === true) {
			return null;
		}

		// Normalise the sentinel so steps 2-5 can rely on it.
		$groupId = $this->normalisedGroupId(primaryGroupId: $primaryGroupId);

		// All visible dashboards, read once for the pref lookup and the steps below.
		$visible ??= $this->getVisibleToUser(userId: $userId);

		// Step 1: the chosen start dashboard.
		$preferred = $this->resolvePreferredActiveDashboard(
			userId: $userId,
			byUuid: $this->indexVisibleByUuid(visible: $visible)
		);
		if ($preferred !== null) {
			return $preferred;
		}

		// Steps 2-3: group-shared with isDefault = 1 (primary group, then the
		// organisation). Steps 4-5: first group-shared (sortOrder ASC,
		// createdAt ASC). REQ-DASH-040: no admin-template rung in front.
		$groupShared = $this->resolveGroupSharedDashboard(visible: $visible, groupId: $groupId);
		if ($groupShared !== null) {
			return $groupShared;
		}

		return $this->findFirstPersonalOrShared(visible: $visible);
	}//end resolveActiveDashboard()

	/**
	 * The primary group, or {@see Dashboard::DEFAULT_GROUP_ID} for none.
	 *
	 * @param string|null $primaryGroupId The user's primary group ID.
	 *
	 * @return string The group ID steps 2-5 resolve against.
	 */
	private function normalisedGroupId(string|null $primaryGroupId): string {
		if ($primaryGroupId === null || $primaryGroupId === '') {
			return Dashboard::DEFAULT_GROUP_ID;
		}

		return $primaryGroupId;
	}//end normalisedGroupId()

	/**
	 * A UUID-keyed index of the visible set for O(1) pref lookup.
	 *
	 * @param array<int, array{dashboard: Dashboard, source: string}> $visible The user's visible set.
	 *
	 * @return array<string, array{dashboard: Dashboard, source: string}> The index; empty UUIDs left out.
	 */
	private function indexVisibleByUuid(array $visible): array {
		$byUuid = [];
		foreach ($visible as $entry) {
			$uuid = (string)$entry['dashboard']->getUuid();
			if ($uuid !== '') {
				$byUuid[$uuid] = $entry;
			}
		}

		return $byUuid;
	}//end indexVisibleByUuid()

	/**
	 * Step 1 of {@see self::resolveActiveDashboard()}: the chosen start
	 * dashboard.
	 *
	 * Only the explicit "Set as default" choice counts, so visiting
	 * `/apps/launchpad/` opens the start page (Vandaag) or the chosen start
	 * dashboard regardless of where the user navigated last. The
	 * auto-overwriting `active_dashboard_uuid` pref is still written on a
	 * switch (REQ-DASH-019) but is not read here (REQ-DASH-018).
	 *
	 * @param string                                                     $userId The user ID.
	 * @param array<string, array{dashboard: Dashboard, source: string}> $byUuid UUID-keyed visible index.
	 *
	 * @return array{dashboard: Dashboard, source: string}|null The hit, or null to fall through.
	 *
	 * @spec openspec/changes/archive/2026-11-27-start-page-stays-vandaag/specs/dashboards/spec.md
	 */
	private function resolvePreferredActiveDashboard(string $userId, array $byUuid): ?array {
		return $this->resolvePreferredDashboard(
			userId: $userId,
			byUuid: $byUuid,
			prefKey: self::DEFAULT_DASHBOARD_UUID_PREF_KEY
		);
	}//end resolvePreferredActiveDashboard()

	/**
	 * Steps 6-7 of {@see self::resolveActiveDashboard()}.
	 *
	 * Step 6: first personal dashboard. Step 6b (REQ-SHARE-002): first
	 * dashboard shared WITH the user. Deliberately the LAST resort — after
	 * the saved preference, every group-shared candidate and every personal
	 * dashboard — so a share can never hijack a selection the user or their
	 * admin already made. It only ever fires for a user who would otherwise
	 * land on the empty state, which is exactly the case that made sharing
	 * inert. Step 7: nothing found ⇒ NULL.
	 *
	 * @param array<int, array{dashboard: Dashboard, source: string}> $visible The user's visible set.
	 *
	 * @return array{dashboard: Dashboard, source: string}|null The hit, or null.
	 */
	private function findFirstPersonalOrShared(array $visible): ?array {
		$personal = $this->findFirstBySource(
			visible: $visible,
			source: Dashboard::SOURCE_USER
		);
		if ($personal !== null) {
			return $personal;
		}

		return $this->findFirstBySource(
			visible: $visible,
			source: Dashboard::SOURCE_SHARED
		);
	}//end findFirstPersonalOrShared()

	/**
	 * Resolve a user-preference dashboard pointer, self-healing a stale
	 * one.
	 *
	 * Both preference keys behave identically: when the stored UUID is
	 * still visible to the user it wins outright; when it is not, the
	 * pref is a leftover pointing at a dashboard that has since been
	 * deleted or unshared, so it is cleared and logged and the caller
	 * falls through to the next resolution step.
	 *
	 * @param string $userId The user ID.
	 * @param array<string, array{dashboard: Dashboard, source: string}> $byUuid UUID-keyed visible index.
	 * @param string $prefKey The preference key to read.
	 *
	 * @return array{dashboard: Dashboard, source: string}|NULL The hit, or NULL to fall through.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	private function resolvePreferredDashboard(
		string $userId,
		array $byUuid,
		string $prefKey,
	): ?array {
		$uuid = $this->platform->config->getUserValue(
			userId: $userId,
			appName: Application::APP_ID,
			key: $prefKey,
			default: ''
		);

		if ($uuid === '') {
			return null;
		}

		if (isset($byUuid[$uuid]) === true) {
			return $byUuid[$uuid];
		}

		// Stale pref: UUID is no longer visible — clear and fall through.
		$this->platform->config->deleteUserValue(
			userId: $userId,
			appName: Application::APP_ID,
			key: $prefKey
		);
		$this->outlets->logger->warning(
			message: 'launchpad: stale ' . $prefKey . ' "{uuid}" cleared for user "{user}"',
			context: ['uuid' => $uuid, 'user' => $userId]
		);

		return null;
	}//end resolvePreferredDashboard()

	/**
	 * Resolve steps 2-5 of the active-dashboard ladder: the group-shared
	 * candidates.
	 *
	 * Order is normative — primary-group default, default-group default,
	 * primary-group first, default-group first. The primary-group rungs
	 * are skipped when the user has no primary group (the sentinel).
	 *
	 * @param array<int, array{dashboard: Dashboard, source: string}> $visible The visible set.
	 * @param string $groupId The normalised primary group.
	 *
	 * @return array{dashboard: Dashboard, source: string}|NULL The hit, or NULL to fall through.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	private function resolveGroupSharedDashboard(array $visible, string $groupId): ?array {
		foreach (self::groupSharedRungs(groupId: $groupId) as $rung) {
			$result = $this->findFirstGroupSharedWhere(
				visible: $visible,
				groupId: $rung[0],
				source: $rung[1],
				requireDefault: $rung[2]
			);
			if ($result !== null) {
				return $result;
			}
		}

		return null;
	}//end resolveGroupSharedDashboard()

	/**
	 * The group-shared fallback rungs in order, each `[groupId, source,
	 * requireDefault]`. Steps 2 and 4 (the primary group's default, then
	 * its first dashboard) only exist for a viewer whose primary group is
	 * not the default group; steps 3 and 5 are the default group's.
	 *
	 * @param string $groupId The viewer's primary group.
	 *
	 * @return list<array{0:string,1:string,2:bool}> The rungs.
	 */
	private static function groupSharedRungs(string $groupId): array {
		if ($groupId === Dashboard::DEFAULT_GROUP_ID) {
			// REQ-DASH-040: no configured group order names one of the
			// viewer's groups, so "their group's default" is the default of
			// any group they are in (first in list order), still ahead of the
			// organisation default.
			return [
				[self::ANY_GROUP, Dashboard::SOURCE_GROUP, true],
				[Dashboard::DEFAULT_GROUP_ID, Dashboard::SOURCE_DEFAULT, true],
				[Dashboard::DEFAULT_GROUP_ID, Dashboard::SOURCE_DEFAULT, false],
			];
		}

		return [
			[$groupId, Dashboard::SOURCE_GROUP, true],
			[Dashboard::DEFAULT_GROUP_ID, Dashboard::SOURCE_DEFAULT, true],
			[$groupId, Dashboard::SOURCE_GROUP, false],
			[Dashboard::DEFAULT_GROUP_ID, Dashboard::SOURCE_DEFAULT, false],
		];
	}//end groupSharedRungs()

	/**
	 * Return the first visible entry carrying the given source, in
	 * iteration order.
	 *
	 * @param array<int, array{dashboard: Dashboard, source: string}> $visible The visible set.
	 * @param string $source The source discriminator.
	 *
	 * @return array{dashboard: Dashboard, source: string}|NULL The hit, or NULL when none match.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	private function findFirstBySource(array $visible, string $source): ?array {
		foreach ($visible as $entry) {
			if ($entry['source'] === $source) {
				return $entry;
			}
		}

		return null;
	}//end findFirstBySource()

	/**
	 * Persist (or clear) the user's active-dashboard preference.
	 *
	 * Accepts any non-empty UUID string without performing an existence
	 * check — the resolver's stale-pref path handles invalid UUIDs on next
	 * read (REQ-DASH-019 "no existence check on write").
	 *
	 * @param string $userId The user ID.
	 * @param string $uuid The dashboard UUID, or empty string to clear.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function setActivePreference(string $userId, string $uuid): void {
		if ($uuid === '') {
			$this->platform->config->deleteUserValue(
				userId: $userId,
				appName: Application::APP_ID,
				key: self::ACTIVE_DASHBOARD_UUID_PREF_KEY
			);
			return;
		}

		$this->platform->config->setUserValue(
			userId: $userId,
			appName: Application::APP_ID,
			key: self::ACTIVE_DASHBOARD_UUID_PREF_KEY,
			value: $uuid
		);
	}//end setActivePreference()

	/**
	 * Persist (or clear) the user's EXPLICIT default-dashboard pin
	 * (wave3.7).
	 *
	 * Distinct from {@see self::setActivePreference()} — this pref is
	 * only ever written when the user clicks "Set as default" on a
	 * row's cog menu (it is NOT auto-overwritten on every switch).
	 * The resolver checks it before the active pref so an explicit
	 * pin survives across switches.
	 *
	 * Same write semantics as `setActivePreference`: no existence
	 * check on write, the resolver's stale-pref path handles missing
	 * UUIDs on next read.
	 *
	 * @param string $userId The user ID.
	 * @param string $uuid The dashboard UUID, or empty string to clear.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function setDefaultPreference(string $userId, string $uuid): void {
		if ($uuid === '') {
			$this->platform->config->deleteUserValue(
				userId: $userId,
				appName: Application::APP_ID,
				key: self::DEFAULT_DASHBOARD_UUID_PREF_KEY
			);
			return;
		}

		$this->platform->config->setUserValue(
			userId: $userId,
			appName: Application::APP_ID,
			key: self::DEFAULT_DASHBOARD_UUID_PREF_KEY,
			value: $uuid
		);
	}//end setDefaultPreference()

	/**
	 * The dashboard `/apps/launchpad` opens for this user: their pin, else
	 * their group's default, else the organisation default, else their own
	 * (REQ-DASH-040). The dashboard list puts its default badge here.
	 *
	 * @param string $userId The user ID.
	 *
	 * @return string The UUID, or '' when nothing opens.
	 *
	 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/specs/dashboards/spec.md#requirement-req-dash-040-one-resolution-order-for-the-page-and-the-api
	 */
	public function getStartUuid(string $userId): string {
		$active = $this->resolveActiveDashboard(
			userId: $userId,
			primaryGroupId: $this->builders->adminTemplateService->resolvePrimaryGroup(userId: $userId)
		);
		if ($active === null) {
			return '';
		}

		return (string)$active['dashboard']->getUuid();
	}//end getStartUuid()

	/**
	 * Read the user's explicit default-dashboard pin (wave3.7).
	 *
	 * Returns the empty string when no pin is set. No existence
	 * check is performed here — callers should treat the return
	 * value as advisory; the resolver's stale-pref path is the
	 * authoritative source-of-truth.
	 *
	 * @param string $userId The user ID.
	 *
	 * @return string The pinned dashboard UUID, or '' when unset.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function getDefaultPreference(string $userId): string {
		return (string)$this->platform->config->getUserValue(
			userId: $userId,
			appName: Application::APP_ID,
			key: self::DEFAULT_DASHBOARD_UUID_PREF_KEY,
			default: ''
		);
	}//end getDefaultPreference()

	/**
	 * Transition a dashboard to `published` and stamp `publishedAt`
	 * the first time it happens. REQ-DASH-032.
	 *
	 * Idempotent: republishing an already-published dashboard returns
	 * the existing entity without altering `publishedAt`. Owner-or-admin
	 * gated — non-owner non-admin callers raise `Exception` with the
	 * sentinel message {@see self::ERR_FORBIDDEN_NOT_OWNER_OR_ADMIN}
	 * so the controller can map to HTTP 403.
	 *
	 * @param string      $uuid        The dashboard UUID to publish.
	 * @param string      $userId      The acting user ID.
	 * @param string|null $unpublishAt When the published version comes down, or null.
	 *
	 * @return Dashboard The updated dashboard entity.
	 *
	 * @throws DoesNotExistException When the UUID does not exist.
	 * @throws Exception When the actor is neither the owner
	 *                   nor a Nextcloud administrator.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-exactly-one-version-of-a-dashboard-is-published-req-pub-001
	 */
	public function publishDashboard(string $uuid, string $userId, ?string $unpublishAt=null): Dashboard {
		$dashboard = $this->stores->dashboardMapper->findByUuid(uuid: $uuid);
		$this->assertOwnerOrAdmin(
			dashboard: $dashboard,
			actorUserId: $userId
		);

		// Publication-is-a-version REQ-PUB-001: the newest version becomes the published version.
		if ($this->outlets->publication !== null) {
			return $this->publishAsVersion(dashboard: $dashboard, userId: $userId, unpublishAt: $unpublishAt);
		}

		return $this->publishInPlace(dashboard: $dashboard, userId: $userId);
	}//end publishDashboard()

	/**
	 * Publish the newest version of a dashboard (REQ-PUB-001), announcing it
	 * only when the published version changed.
	 *
	 * @param Dashboard   $dashboard   The dashboard, already access-checked.
	 * @param string      $userId      The acting user ID.
	 * @param string|null $unpublishAt When the published version comes down, or null.
	 *
	 * @return Dashboard The updated dashboard entity.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-exactly-one-version-of-a-dashboard-is-published-req-pub-001
	 */
	private function publishAsVersion(Dashboard $dashboard, string $userId, ?string $unpublishAt): Dashboard {
		if ($unpublishAt !== null) {
			$unpublishAt = $this->parseFuturePublishAt(publishAt: $unpublishAt);
		}

		$wasLive = $dashboard->getPublishedVersionId();
		$saved   = $this->outlets->publication->publish(dashboard: $dashboard, userId: $userId, unpublishAt: $unpublishAt);
		if ($saved->getPublishedVersionId() !== $wasLive) {
			$this->outlets->activity?->published(dashboard: $saved, actor: $userId);
		}

		return $saved;
	}//end publishAsVersion()

	/**
	 * Publish a dashboard by its status field, without the version store
	 * (REQ-DASH-032): stamp `publishedAt` the first time, idempotent after.
	 *
	 * @param Dashboard $dashboard The dashboard, already access-checked.
	 * @param string    $userId    The acting user ID.
	 *
	 * @return Dashboard The updated dashboard entity.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	private function publishInPlace(Dashboard $dashboard, string $userId): Dashboard {
		$now = (new DateTime())->format(format: 'Y-m-d H:i:s');

		// REQ-SCHEDUI-002: publishing now overrides a take-down time that
		// already passed. The stored status can still read `published`
		// (the take-down is computed at read time), so this runs before the
		// idempotent return; otherwise the dashboard stays down.
		if ($this->isTakenDown(dashboard: $dashboard, now: new DateTime()) === true) {
			$dashboard->setUnpublishAt(null);
			if ($dashboard->getPublicationStatus() === Dashboard::STATUS_PUBLISHED) {
				$dashboard->setUpdatedAt($now);
				return $this->stores->dashboardMapper->update(entity: $dashboard);
			}
		}

		// Idempotent: already published — no-op other than touching
		// updatedAt is intentionally skipped so audit timestamps stay
		// accurate. Caller still receives the current state.
		if ($dashboard->getPublicationStatus() === Dashboard::STATUS_PUBLISHED) {
			return $dashboard;
		}

		return $this->markPublished(dashboard: $dashboard, userId: $userId, now: $now);
	}//end publishInPlace()

	/**
	 * Move an unpublished dashboard to published, store it and announce it.
	 *
	 * @param Dashboard $dashboard The dashboard, not yet published.
	 * @param string    $userId    The acting user ID.
	 * @param string    $now       The current time, as stored.
	 *
	 * @return Dashboard The updated dashboard entity.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	private function markPublished(Dashboard $dashboard, string $userId, string $now): Dashboard {
		$dashboard->setPublicationStatus(Dashboard::STATUS_PUBLISHED);

		// First-publication timestamp survives unpublish (REQ-DASH-032
		// scenario "Unpublish preserves publishedAt"); only set it when
		// the dashboard has never been published before.
		if ($dashboard->getPublishedAt() === null) {
			$dashboard->setPublishedAt($now);
		}

		// Clear any pending scheduled-publish hint; the dashboard is
		// published immediately and `publishAt` is meaningless now.
		$dashboard->setPublishAt(null);
		$dashboard->setUpdatedAt($now);

		$saved = $this->stores->dashboardMapper->update(entity: $dashboard);
		// Only the transition into published is announced; the idempotent
		// early return above sends nothing (#713).
		$this->outlets->activity?->published(dashboard: $saved, actor: $userId);

		return $saved;
	}//end markPublished()

	/**
	 * Transition a dashboard back to `draft` while preserving
	 * `publishedAt` for the audit trail. REQ-DASH-033.
	 *
	 * Idempotent: unpublishing an already-draft dashboard returns the
	 * existing entity unchanged. Owner-or-admin gated.
	 *
	 * @param string $uuid The dashboard UUID to unpublish.
	 * @param string $userId The acting user ID.
	 *
	 * @return Dashboard The updated dashboard entity.
	 *
	 * @throws DoesNotExistException When the UUID does not exist.
	 * @throws Exception When the actor is neither owner nor
	 *                   admin.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-exactly-one-version-of-a-dashboard-is-published-req-pub-001
	 */
	public function unpublish(string $uuid, string $userId): Dashboard {
		$dashboard = $this->stores->dashboardMapper->findByUuid(uuid: $uuid);
		$this->assertOwnerOrAdmin(
			dashboard: $dashboard,
			actorUserId: $userId
		);

		if ($this->outlets->publication !== null) {
			return $this->outlets->publication->unpublish(dashboard: $dashboard);
		}

		if ($dashboard->getPublicationStatus() === Dashboard::STATUS_DRAFT) {
			return $dashboard;
		}

		$dashboard->setPublicationStatus(Dashboard::STATUS_DRAFT);
		// REQ-DASH-033: publishedAt is preserved verbatim; publishAt is
		// cleared because the scheduled hint no longer applies once we
		// are explicitly back in draft state.
		$dashboard->setPublishAt(null);
		// REQ-SCHEDUI-002: a take-down time means nothing for a draft.
		$dashboard->setUnpublishAt(null);
		$dashboard->setUpdatedAt(
			(new DateTime())->format(format: 'Y-m-d H:i:s')
		);

		return $this->stores->dashboardMapper->update(entity: $dashboard);
	}//end unpublish()

	/**
	 * Schedule a dashboard for automatic publication at a future
	 * timestamp. REQ-DASH-034.
	 *
	 * Validates that `$publishAt` parses as a valid timestamp strictly
	 * greater than `now()`. Past or unparseable values raise
	 * `InvalidArgumentException` with the canonical error message
	 * {@see self::ERR_SCHEDULE_PAST_DATE} so the controller can map to
	 * HTTP 400 with an i18n-translatable copy. Owner-or-admin gated.
	 *
	 * @param string $uuid The dashboard UUID to schedule.
	 * @param string|null $publishAt The ISO-8601 timestamp at which the
	 *                          dashboard should automatically publish.
	 * @param string $userId The acting user ID.
	 * @param string|null $unpublishAt Optional take-down time (REQ-SCHEDUI-002); null or empty leaves none.
	 *
	 * @return Dashboard The updated dashboard entity.
	 *
	 * @throws DoesNotExistException When the UUID does not exist.
	 * @throws InvalidArgumentException When `publishAt` is missing,
	 *                                  unparseable, or in the past.
	 * @throws Exception When the actor is neither owner
	 *                   nor admin.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-exactly-one-version-of-a-dashboard-is-published-req-pub-001
	 */
	public function schedule(
		string $uuid,
		?string $publishAt,
		string $userId,
		?string $unpublishAt = null,
	): Dashboard {
		$dashboard = $this->stores->dashboardMapper->findByUuid(uuid: $uuid);
		$this->assertOwnerOrAdmin(
			dashboard: $dashboard,
			actorUserId: $userId
		);

		$window = $this->parsePublicationWindow(publishAt: $publishAt, unpublishAt: $unpublishAt);

		// Publication-is-a-version REQ-PUB-004: the schedule is on the newest version.
		if ($this->outlets->publication !== null) {
			return $this->outlets->publication->schedule(
				dashboard: $dashboard,
				userId: $userId,
				publishAt: $window->publishAt,
				unpublishAt: $window->unpublishAt
			);
		}

		if ($window->publishAt !== null) {
			$dashboard->setPublicationStatus(Dashboard::STATUS_SCHEDULED);
			$dashboard->setPublishAt($window->publishAt);
		}

		$dashboard->setUnpublishAt($window->unpublishAt);
		$dashboard->setUpdatedAt(
			(new DateTime())->format(format: 'Y-m-d H:i:s')
		);

		return $this->stores->dashboardMapper->update(entity: $dashboard);
	}//end schedule()

	/**
	 * Cancel the scheduled publication of the draft; the draft and the
	 * published version stay as they are. Owner-or-admin gated.
	 *
	 * @param string $uuid   The dashboard UUID.
	 * @param string $userId The acting user ID.
	 *
	 * @return Dashboard The updated dashboard entity.
	 *
	 * @throws DoesNotExistException When the UUID does not exist.
	 * @throws Exception When the actor is neither owner nor admin.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-publishing-can-be-scheduled-on-the-draft-req-pub-004
	 */
	public function cancelSchedule(string $uuid, string $userId): Dashboard {
		$dashboard = $this->stores->dashboardMapper->findByUuid(uuid: $uuid);
		$this->assertOwnerOrAdmin(
			dashboard: $dashboard,
			actorUserId: $userId
		);

		if ($this->outlets->publication !== null) {
			return $this->outlets->publication->cancelSchedule(dashboard: $dashboard);
		}

		if ($dashboard->getPublicationStatus() === Dashboard::STATUS_SCHEDULED) {
			$dashboard->setPublicationStatus(Dashboard::STATUS_DRAFT);
		}

		$dashboard->setPublishAt(null);
		$dashboard->setUpdatedAt((new DateTime())->format(format: 'Y-m-d H:i:s'));

		return $this->stores->dashboardMapper->update(entity: $dashboard);
	}//end cancelSchedule()

	/**
	 * Validate and parse the go-live and take-down times of a schedule request.
	 *
	 * @param string|null $publishAt   The requested go-live time.
	 * @param string|null $unpublishAt The requested take-down time.
	 *
	 * @return PublicationWindow The parsed times; null where none was given.
	 *
	 * @throws InvalidArgumentException When neither is given, either is unparseable
	 *                                  or past, or the take-down is not after the go-live.
	 */
	private function parsePublicationWindow(string|null $publishAt, string|null $unpublishAt): PublicationWindow {
		$hasPublishAt = $this->isFilledTime(value: $publishAt);
		$hasUnpublishAt = $this->isFilledTime(value: $unpublishAt);
		if ($hasPublishAt === false && $hasUnpublishAt === false) {
			throw new InvalidArgumentException(message: self::ERR_SCHEDULE_PAST_DATE);
		}

		$parsedPublish = null;
		if ($hasPublishAt === true) {
			$parsedPublish = $this->parseFuturePublishAt(publishAt: (string)$publishAt);
		}

		$parsedUnpublish = null;
		if ($hasUnpublishAt === true) {
			$parsedUnpublish = $this->parseTakeDownAfter(unpublishAt: (string)$unpublishAt, publishAt: $parsedPublish);
		}

		return new PublicationWindow(publishAt: $parsedPublish, unpublishAt: $parsedUnpublish);
	}//end parsePublicationWindow()

	/**
	 * Whether a requested time is given (not null, not blank).
	 *
	 * @param string|null $value The requested time.
	 *
	 * @return bool
	 */
	private function isFilledTime(string|null $value): bool {
		return $value !== null && trim($value) !== '';
	}//end isFilledTime()

	/**
	 * Parse a take-down time that is in the future and after the go-live time.
	 *
	 * REQ-SCHEDUI-002 (sharing-dashboard-schedule-screen): the take-down
	 * time is also in the future, and after the go-live time.
	 *
	 * @param string      $unpublishAt The requested take-down time.
	 * @param string|null $publishAt   The parsed go-live time, or null.
	 *
	 * @return string The parsed take-down time.
	 *
	 * @throws InvalidArgumentException When it is unparseable, past, or not after the go-live.
	 */
	private function parseTakeDownAfter(string $unpublishAt, string|null $publishAt): string {
		$parsedUnpublish = $this->parseFuturePublishAt(publishAt: $unpublishAt);
		if ($publishAt !== null && $parsedUnpublish <= $publishAt) {
			throw new InvalidArgumentException(message: self::ERR_UNPUBLISH_BEFORE_PUBLISH);
		}

		return $parsedUnpublish;
	}//end parseTakeDownAfter()

	/**
	 * Eagerly materialise scheduled dashboards whose `publishAt` is
	 * past-due. REQ-DASH-034 (optional eager path).
	 *
	 * Iterates every row with `publication_status = 'scheduled'` and
	 * `publish_at <= now()`, flips it to `'published'`, and stamps
	 * `publishedAt = now()`. It runs at the start of every visibility
	 * read, so the first read after the go-live flips the row and
	 * announces the dashboard to its audience once (REQ-DIGE-002). Lazy
	 * materialisation in the visibility filter still covers the read
	 * itself (correctness guarantee).
	 *
	 * @return int The number of dashboards this call flipped.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-exactly-one-version-of-a-dashboard-is-published-req-pub-001
	 */
	public function materialiseScheduledDashboards(): int {
		$claimed = 0;
		// Publication-is-a-version REQ-PUB-004: scheduled versions go live first.
		foreach ($this->outlets->publication?->materialiseDue() ?? [] as $live) {
			$this->outlets->activity?->surfaced(dashboard: $live);
			$claimed++;
		}

		$dueRows = $this->stores->dashboardMapper->findDueScheduled();
		if (count($dueRows) === 0) {
			return $claimed;
		}

		$now = (new DateTime())->format(format: 'Y-m-d H:i:s');
		foreach ($dueRows as $dashboard) {
			$dashboard->setPublicationStatus(Dashboard::STATUS_PUBLISHED);
			if ($dashboard->getPublishedAt() === null) {
				$dashboard->setPublishedAt($now);
			}

			$dashboard->setPublishAt(null);
			$dashboard->setUpdatedAt($now);
			if ($this->stores->dashboardMapper->setPublishedIfScheduled(dashboard: $dashboard) === false) {
				continue;
			}

			// Announced once, by the request that flipped the row, and not
			// to the owner who scheduled it (REQ-DIGE-002).
			$this->outlets->activity?->surfaced(dashboard: $dashboard);
			$claimed++;
		}

		return $claimed;
	}//end materialiseScheduledDashboards()

	/**
	 * Fork any dashboard the user can read into a brand-new personal copy.
	 *
	 * Implements REQ-DASH-020 / REQ-DASH-021 / REQ-DASH-022:
	 *  - source can be ANY dashboard the user can see — personal, group,
	 *    or default-group sentinel — resolved via the same visible-to-user
	 *    chain as the rest of the multi-scope dashboards code
	 *    (REQ-DASH-013). A source the caller cannot see is treated as a
	 *    404 ({@see DoesNotExistException}).
	 *  - REQ-ASET-003 (extended) gating runs FIRST — when the admin flag
	 *    `allow_user_dashboards` is off the call MUST throw
	 *    {@see PersonalDashboardsDisabledException} before any DB write.
	 *  - the fork is always a `user`-type row owned by `$userId`, with
	 *    `groupId = null`, `isDefault = 0`, and `isActive = 1` (every
	 *    other personal dashboard owned by the user is deactivated as a
	 *    side-effect, mirroring {@see self::createDashboard()}).
	 *  - the fork's `gridColumns` is copied from the source.
	 *  - all `widget_placements` rows on the source are byte-for-byte
	 *    cloned via {@see WidgetPlacementMapper::cloneToDashboard()} —
	 *    tile fields, styleConfig, grid coords, sortOrder, customTitle
	 *    are all preserved (REQ-DASH-020 scenario "byte-for-byte
	 *    clones"). Resource URL fields (e.g. `tileIcon`) reference the
	 *    SAME shared resource record (REQ-DASH-022).
	 *  - the entire operation runs inside a single
	 *    {@see IDBConnection::beginTransaction()} — any failure rolls
	 *    back the new dashboard row AND the partial placement clones
	 *    (REQ-DASH-021).
	 *  - the fork becomes the user's active dashboard (the legacy
	 *    `is_active` SMALLINT column on `user`-type rows is the source
	 *    of truth for personal-only stacks; the
	 *    `active_dashboard_uuid` user-preference is also written so the
	 *    REQ-DASH-018 resolution chain returns the fork on next render).
	 *
	 * @param string $userId The acting user.
	 * @param string $sourceUuid The source dashboard UUID.
	 * @param string|null $name Optional explicit name; when null
	 *                          or empty the default
	 *                          "My copy of {source name}" is
	 *                          used (translated via the user's
	 *                          active language).
	 *
	 * @return Dashboard The newly created (and activated) personal
	 *                   dashboard entity.
	 *
	 * @throws PersonalDashboardsDisabledException When the admin flag
	 *                                             `allow_user_dashboards`
	 *                                             is off — caller maps
	 *                                             to HTTP 403 with the
	 *                                             stable error code
	 *                                             `personal_dashboards_disabled`.
	 * @throws DoesNotExistException When the source UUID
	 *                               does not exist OR the
	 *                               user cannot read it
	 *                               (HTTP 404 — do not
	 *                               leak existence).
	 * @throws Throwable On any other DB error
	 *                   — the transaction is
	 *                   rolled back before
	 *                   rethrowing
	 *                   (REQ-DASH-021).
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function forkAsPersonal(
		string $userId,
		string $sourceUuid,
		?string $name = null,
	): Dashboard {
		$this->assertMayFork(userId: $userId);

		// REQ-DASH-020: source must be visible to the user — reuse the
		// visible-to-user resolver so personal / group / default-group
		// sources all resolve through the same indexed-and-deduped path.
		$source = $this->findVisibleDashboardForFork(
			userId: $userId,
			sourceUuid: $sourceUuid
		);

		$resolvedName = $this->resolveForkName(
			userId: $userId,
			requestedName: $name,
			sourceName: (string)$source->getName()
		);

		return $this->persistForkUnderLock(userId: $userId, source: $source, name: $resolvedName);
	}//end forkAsPersonal()

	/**
	 * Refuse a fork the user may not make: personal dashboards switched off
	 * (never for an administrator, #3481) or the per-user dashboard quota
	 * reached (REQ-QUOTA-002).
	 *
	 * @param string $userId The forking user.
	 *
	 * @return void
	 *
	 * @throws PersonalDashboardsDisabledException When personal dashboards are off.
	 * @throws Exception When the per-user dashboard quota is reached.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	private function assertMayFork(string $userId): void {
		// REQ-ASET-003 (extended): gate FIRST so we never persist when
		// personal dashboards are disabled — and so the caller surfaces
		// the stable `personal_dashboards_disabled` envelope no matter
		// what happens with the body. The switch never restricts a Nextcloud
		// administrator, exactly as denyCreate() does for a plain create (#3481).
		if ($this->isAdmin(userId: $userId) === false) {
			$this->assertPersonalDashboardsAllowed();
		}

		// Dashboard-quota-limits REQ-QUOTA-002: a fork creates a new
		// personal-scope dashboard, so it is bound by the per-user
		// dashboard quota exactly like a plain create. Runs before any DB
		// write and before the transaction opens.
		$this->limits->quotaService?->assertCanCreateDashboard(userId: $userId);
	}//end assertMayFork()

	/**
	 * Give the fork a name no other root dashboard of the user has, and
	 * persist it, under a per-user lock (REQ-DASH-020).
	 *
	 * @param string    $userId The forking user.
	 * @param Dashboard $source The dashboard being forked.
	 * @param string    $name   The requested or derived fork name.
	 *
	 * @return Dashboard The persisted fork.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	private function persistForkUnderLock(string $userId, Dashboard $source, string $name): Dashboard {
		// REQ-DASH-020: the slug is derived from the name, so a fork name
		// that collides with one of the user's existing root dashboards
		// would produce a duplicate "/my-copy-of-x" slug (forks bypass the
		// tree service's per-sibling slug check, and the unique index does
		// not cover NULL parent_uuid). Disambiguate the name up-front so
		// repeated forks of the same source get distinct names and slugs.
		//
		// The disambiguate (read) → insert (write) sequence is a TOCTOU
		// window: two simultaneous forks of the same source by the same
		// user would both read the same "taken" slug set, both compute the
		// same " (2)" candidate, and both insert — and the non-unique
		// (parent_uuid, slug) index would not stop them. Serialise the
		// whole read-compute-insert sequence behind a per-user exclusive
		// lock so the second fork only runs its naming pass after the
		// first has committed (and so picks " (3)"). The lock is cluster-
		// wide (DB-backed locking provider), so it holds across app
		// servers, not just within one PHP process.
		$lockKey = 'launchpad/fork/' . $userId;
		$lockAcquired = $this->acquireForkLock(lockKey: $lockKey);

		try {
			$resolvedName = $this->makeUniquePersonalName(
				userId: $userId,
				baseName: $name
			);

			return $this->persistFork(
				userId: $userId,
				source: $source,
				resolvedName: $resolvedName
			);
		} finally {
			if ($lockAcquired === true) {
				$this->limits->lockingProvider?->releaseLock(
					path: $lockKey,
					type: ILockingProvider::LOCK_EXCLUSIVE
				);
			}
		}//end try
	}//end persistForkUnderLock()

	/**
	 * Persist a fork inside a transaction, cloning the source's
	 * placements and pinning the result as the user's active dashboard.
	 *
	 * The whole body runs in one transaction: REQ-DASH-021 requires that
	 * the rollback cover the inserted dashboard row AND any partially
	 * cloned placements, so the catch is deliberately wide and never
	 * leaves a half-persisted fork behind.
	 *
	 * @param string $userId The forking user.
	 * @param Dashboard $source The dashboard being forked.
	 * @param string $resolvedName The already-disambiguated fork name.
	 *
	 * @return Dashboard The persisted fork.
	 *
	 * @throws Throwable Whatever the transaction body threw, after rollback.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/specs/cross-widget-filter/spec.md#requirement-req-cwf-011-a-dashboard-stores-its-hierarchies
	 */
	private function persistFork(
		string $userId,
		Dashboard $source,
		string $resolvedName,
	): Dashboard {
		$this->platform->db->beginTransaction();
		try {
			$fork = $this->newForkOf(userId: $userId, source: $source, resolvedName: $resolvedName);

			// REQ-DASH-020: deactivate every other personal dashboard
			// for this user before persisting the fork — mirrors
			// {@see self::createDashboard()} so the single-active
			// invariant holds across the transaction.
			$this->stores->dashboardMapper->deactivateAllForUser(userId: $userId);
			$fork->setIsActive(1);

			$persisted = $this->stores->dashboardMapper->insert(entity: $fork);
			$this->fillFork(source: $source, persisted: $persisted, userId: $userId);

			$this->platform->db->commit();

			return $persisted;
		} catch (Throwable $t) {
			$this->platform->db->rollBack();
			throw $t;
		}//end try
	}//end persistFork()

	/**
	 * The fork entity, not yet persisted: a full-permission personal
	 * dashboard carrying the source's description, grid, hierarchies and
	 * create action.
	 *
	 * @param string    $userId       The forking user.
	 * @param Dashboard $source       The dashboard being forked.
	 * @param string    $resolvedName The already-disambiguated fork name.
	 *
	 * @return Dashboard The fork, not yet persisted.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/specs/cross-widget-filter/spec.md#requirement-req-cwf-011-a-dashboard-stores-its-hierarchies
	 */
	private function newForkOf(string $userId, Dashboard $source, string $resolvedName): Dashboard {
		// REQ-DASH-020: force `isDefault = 0` and `groupId = null`
		// on the fork — the factory is the single source of truth
		// for the (type, groupId) invariant (REQ-DASH-011).
		$fork = $this->builders->dashboardFactory->create(
			userId: $userId,
			name: $resolvedName,
			options: [
				'description'     => $source->getDescription(),
				'type'            => Dashboard::TYPE_USER,
				'groupId'         => null,
				'gridColumns'     => $source->getGridColumns(),
				'permissionLevel' => Dashboard::PERMISSION_FULL,
			]
		);
		// Defensive — the factory already sets this for TYPE_USER but
		// we make the contract visible at the call site.
		$fork->setIsDefault(0);
		// REQ-CWF-011: the copy's filter bus joins widgets as the source's does.
		$fork->setHierarchiesArray($source->getHierarchiesArray());
		// REQ-DCA-001: the copy offers what the source's start page offers.
		$fork->setCreateActionArray($source->getCreateActionArray());

		return $fork;
	}//end newForkOf()

	/**
	 * Fill a just-inserted fork: clone the source's placements, ensure its
	 * titles, and pin it as the user's active dashboard. Runs inside the
	 * fork's transaction, so any error rolls the whole fork back.
	 *
	 * @param Dashboard $source    The dashboard being forked.
	 * @param Dashboard $persisted The inserted fork.
	 * @param string    $userId    The forking user.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	private function fillFork(Dashboard $source, Dashboard $persisted, string $userId): void {
		// REQ-DASH-020: byte-for-byte placement clone. Any DB error
		// bubbles out of the mapper and the caller rolls back.
		$this->stores->placementMapper->cloneToDashboard(
			sourceDashboardId: (int)$source->getId(),
			targetDashboardId: (int)$persisted->getId()
		);
		$this->titles?->ensure(dashboardId: (int)$persisted->getId());

		// REQ-DASH-018 / REQ-DASH-019: also pin the active-dashboard
		// user-pref so the resolver returns the fork on the next
		// render even when the personal `is_active` column is not
		// the source of truth (multi-scope deployments).
		$forkUuid = (string)$persisted->getUuid();
		if ($forkUuid !== '') {
			$this->setActivePreference(userId: $userId, uuid: $forkUuid);
		}
	}//end fillFork()

	/**
	 * Acquire the per-user exclusive fork-naming lock, with a bounded
	 * retry so a contending fork waits for the in-flight one to commit
	 * rather than failing.
	 *
	 * `ILockingProvider::acquireLock()` is non-blocking — it throws
	 * {@see LockedException} immediately when the key is held — so we
	 * poll a few times with a short backoff. If the lock still cannot be
	 * acquired within the window we proceed WITHOUT it: that degrades to
	 * the pre-lock behaviour (the narrow TOCTOU window) rather than
	 * failing a user-initiated fork outright. When no locking provider is
	 * wired (e.g. unit tests / minimal containers) we also proceed
	 * unlocked.
	 *
	 * @param string $lockKey The cluster-wide lock key (per user).
	 *
	 * @return bool True when the lock was acquired (caller MUST release it).
	 */
	private function acquireForkLock(string $lockKey): bool {
		if ($this->limits->lockingProvider === null) {
			return false;
		}

		$maxAttempts = 10;
		for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
			try {
				$this->limits->lockingProvider->acquireLock(
					path: $lockKey,
					type: ILockingProvider::LOCK_EXCLUSIVE
				);
				return true;
			} catch (LockedException) {
				// Held by a concurrent fork — wait briefly and retry.
				usleep(microseconds: 100000);
			}
		}

		$this->outlets->logger->warning(
			message: 'forkAsPersonal could not acquire the fork-naming lock; proceeding unlocked',
			context: [
				'app' => Application::APP_ID,
				'lockKey' => $lockKey,
			]
		);

		return false;
	}//end acquireForkLock()

	/**
	 * Resolve the source dashboard for a fork via the visible-to-user
	 * chain.
	 *
	 * Personal, group-shared (matching), and default-group sentinel
	 * dashboards are all eligible source candidates, and so is every admin
	 * template the gallery offers the user (REQ-TMPL-018). A source UUID the
	 * caller cannot see MUST be reported as a 404 to avoid leaking
	 * existence (REQ-DASH-020 scenario "Cannot fork a dashboard you
	 * cannot read").
	 *
	 * @param string $userId The acting user.
	 * @param string $sourceUuid The source UUID.
	 *
	 * @return Dashboard The resolved source dashboard entity.
	 *
	 * @throws DoesNotExistException When the source is not visible.
	 */
	private function findVisibleDashboardForFork(
		string $userId,
		string $sourceUuid,
	): Dashboard {
		$visible = $this->getVisibleToUser(userId: $userId);
		foreach ($visible as $entry) {
			$candidate = $entry['dashboard'];
			if ((string)$candidate->getUuid() === $sourceUuid) {
				return $candidate;
			}
		}

		// REQ-TMPL-018: a template the gallery offers the user is a source too.
		$template = $this->builders->adminTemplateService->findOfferedTemplate(
			userId: $userId,
			uuid: $sourceUuid
		);
		if ($template !== null) {
			return $template;
		}

		throw new DoesNotExistException(msg: 'Dashboard not found');
	}//end findVisibleDashboardForFork()

	/**
	 * Resolve the effective name for a forked dashboard.
	 *
	 * When the caller supplies a non-empty `$requestedName` we use it
	 * verbatim. Otherwise the system applies the localised default
	 * `t('My copy of {name}', ['name' => $sourceName])` using the
	 * acting user's active language (REQ-DASH-020).
	 *
	 * @param string $userId The acting user (drives the
	 *                       l10n locale).
	 * @param string|null $requestedName Caller-supplied name.
	 * @param string $sourceName The source dashboard's name —
	 *                           substituted into the default
	 *                           pattern via the IL10N
	 *                           placeholder mechanism (NOT
	 *                           string concatenation).
	 *
	 * @return string The resolved name (always non-empty).
	 */
	private function resolveForkName(
		string $userId,
		?string $requestedName,
		string $sourceName,
	): string {
		$trimmed = trim((string)$requestedName);
		if ($trimmed !== '') {
			return $trimmed;
		}

		$l10n = $this->platform->l10nFactory->get(
			app: Application::APP_ID,
			lang: $this->platform->config->getUserValue(
				userId: $userId,
				appName: 'core',
				key: 'lang',
				default: ''
			)
		);

		// IL10N::t uses positional `%s` placeholders (vsprintf under
		// the hood) — the cross-cutting JS / Python pipelines use
		// `{name}` curly placeholders, but the PHP boundary stays on
		// the standard sprintf substitution mechanism.
		return $l10n->t('My copy of %s', [$sourceName]);
	}//end resolveForkName()

	/**
	 * Disambiguate a fork name so its derived slug is free among the
	 * user's existing root personal dashboards. Appends " (2)", " (3)",
	 * … until {@see SlugGenerator::slugify()} yields an unused slug, so
	 * repeated forks of one source no longer share a name and slug
	 * (REQ-DASH-020). Names whose slug is empty (no legal characters)
	 * are returned unchanged — such rows stay unaddressable by path.
	 *
	 * @param string $userId The owning user.
	 * @param string $baseName The candidate fork name.
	 *
	 * @return string The disambiguated name (possibly suffixed).
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SlugGenerator is a stateless helper of pure functions.
	 */
	private function makeUniquePersonalName(
		string $userId,
		string $baseName,
	): string {
		$taken = [];
		foreach ($this->stores->dashboardMapper->findByUserId(userId: $userId) as $dash) {
			// Forks land at the root, so only root siblings can collide.
			if ($dash->getParentUuid() !== null) {
				continue;
			}

			$slug = (string)$dash->getSlug();
			if ($slug !== '') {
				$taken[$slug] = true;
			}
		}

		$candidate = $baseName;
		$counter = 2;
		while (isset($taken[SlugGenerator::slugify(name: $candidate)]) === true) {
			$candidate = $baseName . ' (' . $counter . ')';
			$counter++;
		}

		return $candidate;
	}//end makeUniquePersonalName()

	/**
	 * Check whether the given user is a Nextcloud administrator.
	 *
	 * Wraps `IGroupManager::isAdmin()` so callers don't have to import
	 * the interface and so tests can stub one method.
	 *
	 * @param string $userId The user ID.
	 *
	 * @return bool Whether the user is an admin.
	 * @spec   openspec/specs/dashboards/spec.md
	 */
	public function isAdmin(string $userId): bool {
		return $this->platform->groupManager->isAdmin(userId: $userId);
	}//end isAdmin()

	/**
	 * Check whether the user is a member of a group or is an admin.
	 *
	 * Used by listGroup / getGroup to gate group-shared dashboard
	 * endpoints against non-member callers (REQ-DASH-014, H1).
	 *
	 * @param string $userId The user ID.
	 * @param string $groupId The group ID from the URL.
	 *
	 * @return bool True when the user is in the group or is a NC admin.
	 *
	 * @spec openspec/changes/launchpad-legacy-quality-cleanup/tasks.md#task-1
	 */
	public function userCanAccessGroup(string $userId, string $groupId): bool {
		if ($this->platform->groupManager->isAdmin(userId: $userId) === true) {
			return true;
		}

		$userGroupIds = $this->builders->adminTemplateService->getUserGroupIdsFor(
			userId: $userId
		);

		return in_array(needle: $groupId, haystack: $userGroupIds, strict: true);
	}//end userCanAccessGroup()

	/**
	 * Read the admin `allow_user_dashboards` flag without throwing.
	 *
	 * Use this when callers need a plain boolean (e.g. to render the UI
	 * affordance or to push the flag into the initial-state contract);
	 * use {@see self::assertPersonalDashboardsAllowed()} when the call
	 * site needs the request to be rejected with a 403 envelope.
	 *
	 * The default is `false` (admins must opt in) — this is the secure
	 * default mandated by REQ-ASET-003: when the row is missing, personal
	 * dashboard creation MUST be blocked.
	 *
	 * @return bool Whether personal dashboard creation is currently
	 *              permitted by admin settings.
	 *
	 * @SuppressWarnings(PHPMD.BooleanGetMethodName) Intentional: the proposal
	 *  pins the public name to `getAllowUserDashboards()` so it mirrors the
	 *  initial-state key (`allowUserDashboards`) and the
	 *  setting key constant (`AdminSetting::KEY_ALLOW_USER_DASHBOARDS`).
	 *  Renaming to `isAllowUserDashboards()` would break the symmetry the
	 *  spec relies on.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function getAllowUserDashboards(): bool {
		return (bool)$this->stores->settingMapper->getValue(
			key: AdminSetting::KEY_ALLOW_USER_DASHBOARDS,
			default: false
		);
	}//end getAllowUserDashboards()

	/**
	 * Assert that personal-dashboard creation is permitted by admin settings.
	 *
	 * Implements REQ-ASET-003 runtime gating: when the admin flag
	 * `allow_user_dashboards` is `false` (or absent — default is `false`),
	 * creation of `type='user'` dashboards MUST be blocked at the service
	 * boundary. Read / update / delete operations on existing personal
	 * dashboards MUST NOT call this method.
	 *
	 * @return void
	 *
	 * @throws PersonalDashboardsDisabledException When the flag is off.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function assertPersonalDashboardsAllowed(): void {
		if ($this->getAllowUserDashboards() === false) {
			throw new PersonalDashboardsDisabledException();
		}
	}//end assertPersonalDashboardsAllowed()

	/**
	 * Scan the pre-fetched visible list for the first group-shared dashboard
	 * matching a given `groupId`, optionally filtered to `isDefault = 1`.
	 *
	 * The visible list preserves mapper order (sortOrder ASC, createdAt ASC
	 * for group-shared rows via {@see DashboardMapper::findByGroup}), so the
	 * "first" result is already correctly ordered without a secondary sort
	 * here.
	 *
	 * @param array<int, array{dashboard: Dashboard, source: string}> $visible The full visible-to-user list.
	 * @param string $groupId The group ID to filter on.
	 * @param string $source Expected source tag
	 *                       (`'group'` or
	 *                       `'default'`).
	 * @param bool $requireDefault When true, only rows with
	 *                             `isDefault = 1` are
	 *                             considered.
	 *
	 * @return array{dashboard: Dashboard, source: string}|null
	 */
	private function findFirstGroupSharedWhere(
		array $visible,
		string $groupId,
		string $source,
		bool $requireDefault,
	): ?array {
		foreach (self::entriesFromSource(visible: $visible, source: $source) as $entry) {
			if (self::isGroupSharedIn(dashboard: $entry['dashboard'], groupId: $groupId) === true
				&& self::meetsDefaultRequirement(dashboard: $entry['dashboard'], requireDefault: $requireDefault) === true
			) {
				return $entry;
			}
		}

		return null;
	}//end findFirstGroupSharedWhere()

	/**
	 * The visible entries resolved through the given source, in order.
	 *
	 * @param array<int, array{dashboard: Dashboard, source: string}> $visible The visible entries.
	 * @param string                                                  $source  The source.
	 *
	 * @return array<int, array{dashboard: Dashboard, source: string}> The matching entries.
	 */
	private static function entriesFromSource(array $visible, string $source): array {
		return array_filter(
			array: $visible,
			callback: static fn (array $entry): bool => $entry['source'] === $source
		);
	}//end entriesFromSource()

	/**
	 * Whether a dashboard is a group-shared dashboard of the given group.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 * @param string    $groupId   The group ID, or {@see self::ANY_GROUP}.
	 *
	 * @return bool True when it is.
	 */
	private static function isGroupSharedIn(Dashboard $dashboard, string $groupId): bool {
		return $dashboard->getType() === Dashboard::TYPE_GROUP_SHARED
			&& ($groupId === self::ANY_GROUP || $dashboard->getGroupId() === $groupId);
	}//end isGroupSharedIn()

	/**
	 * Whether a dashboard satisfies the rung's default requirement.
	 *
	 * @param Dashboard $dashboard      The dashboard.
	 * @param bool      $requireDefault Whether only a default dashboard qualifies.
	 *
	 * @return bool True when it qualifies.
	 */
	private static function meetsDefaultRequirement(Dashboard $dashboard, bool $requireDefault): bool {
		return $requireDefault === false || (int)$dashboard->getIsDefault() === 1;
	}//end meetsDefaultRequirement()

	/**
	 * A root slug for this user's auto-provisioned dashboard that no sibling holds.
	 *
	 * Root slugs share one namespace across every owner, so 'my-dashboard'
	 * belongs to whoever provisioned first. The owner's id is appended for
	 * everyone else, and a random segment settles the rest.
	 *
	 * @param string $userId The owner.
	 *
	 * @return string A slug free at root, or the plain one when nothing holds it.
	 *
	 * @spec openspec/specs/role-feature-permissions/spec.md#req-rfp-002-role-based-default-dashboard-layout
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SlugGenerator is a stateless helper of pure functions.
	 */
	private function uniqueRootSlugFor(string $userId): string {
		$base = SlugGenerator::slugify(name: 'My Dashboard');
		$candidates = [$base, ($base . '-' . SlugGenerator::slugify(name: $userId))];
		$candidates[] = ($base . '-' . bin2hex(random_bytes(4)));

		foreach ($candidates as $candidate) {
			if ($candidate === '' || $candidate === $base . '-') {
				continue;
			}

			try {
				$this->structure->treeService->validateSlugUnique(parentUuid: null, slug: $candidate);
				return $candidate;
			} catch (InvalidArgumentException) {
				continue;
			}
		}

		return ($base . '-' . bin2hex(random_bytes(6)));
	}//end uniqueRootSlugFor()

	/**
	 * Try to create a dashboard from a template, or from the user's role layout.
	 *
	 * A user with no template and no role layout gets nothing here: a read
	 * (`GET /api/dashboard`, the page's first load) does not mint a "My
	 * Dashboard" behind their back. The shell then shows the first-visit
	 * page, where they choose to start with the starter widgets or empty
	 * (REQ-SHELL-005, board LpFirstTime). Before, with personal dashboards
	 * allowed, the read always provisioned one, so that choice never showed
	 * (demo seed: `nieuw` opened on "My Dashboard", 26 Nov 2026).
	 *
	 * @param string $userId The user ID.
	 *
	 * @return array|null The dashboard result or null.
	 *
	 * @spec openspec/specs/runtime-shell/spec.md#requirement-empty-state-req-shell-005
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	private function tryCreateFromTemplate(string $userId): ?array {
		// REQ-DASH-040: a template is a starting point only; it is never
		// copied or served behind the user's back on a read.
		if ($this->getAllowUserDashboards() === true
			&& $this->limits->roleFeaturePerm?->hasRoleLayoutDefaultsFor(userId: $userId) === true
		) {
			return $this->provisionPersonalDashboard(userId: $userId);
		}

		return null;
	}//end tryCreateFromTemplate()

	/**
	 * Provision a user's first personal dashboard, laid out from their
	 * role defaults or, without any, the default bundle.
	 *
	 * 🔴 THE SLUG IS PER USER, BECAUSE THE ROOT SLUG NAMESPACE IS NOT.
	 * `validateSlugUnique()` looks for any root dashboard with this
	 * slug, whoever owns it, and every auto-provisioned dashboard is
	 * named 'My Dashboard'. So the SECOND user ever to reach this
	 * branch got `Slug must be unique among siblings` and the request
	 * answered HTTP 500 with no dashboard at all. Measured on a fresh
	 * instance: the first user provisioned, the next one 500'd.
	 *
	 * @param string $userId The user ID.
	 *
	 * @return array{dashboard: Dashboard, placements: array, permissionLevel: string}
	 */
	private function provisionPersonalDashboard(string $userId): array {
		$dashboard = $this->createDashboard(
			userId: $userId,
			name: 'My Dashboard',
			options: ['slug' => $this->uniqueRootSlugFor(userId: $userId)]
		);

		$seeded = $this->seedFromRoleDefaults(userId: $userId, dashboard: $dashboard);

		return [
			'dashboard' => $dashboard,
			'placements' => $this->provisionedPlacements(dashboard: $dashboard, seeded: $seeded),
			'permissionLevel' => Dashboard::PERMISSION_FULL,
		];
	}//end provisionPersonalDashboard()

	/**
	 * REQ-RFP-002: when no admin template applies, prefer seeding
	 * from the user's RoleLayoutDefault rows. The dependency is nullable
	 * to keep legacy PHPUnit doubles (built before role-based-content
	 * shipped) working — when null we treat it as "no defaults seeded" so
	 * the legacy hardcoded fallback runs.
	 *
	 * @param string    $userId    The user ID.
	 * @param Dashboard $dashboard The provisioned dashboard.
	 *
	 * @return int The number of placements seeded from role defaults.
	 */
	private function seedFromRoleDefaults(string $userId, Dashboard $dashboard): int {
		if ($this->limits->roleFeaturePerm === null) {
			return 0;
		}

		return $this->limits->roleFeaturePerm->seedLayoutFromRoleDefaults(
			userId: $userId,
			dashboard: $dashboard
		);
	}//end seedFromRoleDefaults()

	/**
	 * The provisioned dashboard's placements: the role-seeded ones, or —
	 * only when nothing was seeded — the hardcoded default bundle.
	 *
	 * The hardcoded pair is a FALLBACK: it used to be created on every
	 * path, so a role-seeded layout came out carrying the role defaults
	 * AND tile/tile/tile/files.
	 *
	 * @param Dashboard $dashboard The provisioned dashboard.
	 * @param int       $seeded    The number of role-seeded placements.
	 *
	 * @return array The placements.
	 */
	private function provisionedPlacements(Dashboard $dashboard, int $seeded): array {
		if ($seeded > 0) {
			return $this->stores->placementMapper->findByDashboardId(
				dashboardId: $dashboard->getId()
			);
		}

		if ($seeded === 0) {
			return $this->createDefaultPlacements(
				dashboardId: $dashboard->getId()
			);
		}

		return [];
	}//end provisionedPlacements()

	/**
	 * Create default widget placements for a new dashboard.
	 *
	 * Delegates to {@see self::seedDefaultWidgets()}; retained as a
	 * private alias because the bootstrap fallback in
	 * {@see self::tryCreateFromTemplate()} historically called this name.
	 *
	 * @param int $dashboardId The dashboard ID.
	 *
	 * @return WidgetPlacement[] The created placements.
	 */
	private function createDefaultPlacements(int $dashboardId): array {
		return $this->seedDefaultWidgets(dashboardId: $dashboardId);
	}//end createDefaultPlacements()

	/**
	 * Return all widget placements for a dashboard.
	 *
	 * Thin pass-through over the placement mapper used by callers that
	 * only have a dashboard id and need the full placement list (e.g.
	 * the `POST /api/dashboard` controller path returning the freshly
	 * seeded default widget bundle in its response envelope).
	 *
	 * @param int $dashboardId The dashboard ID.
	 *
	 * @return WidgetPlacement[] The placements ordered by sortOrder.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function findPlacements(int $dashboardId): array {
		return $this->stores->placementMapper->findByDashboardId(
			dashboardId: $dashboardId
		);
	}//end findPlacements()

	/**
	 * Provision the shipped default dashboard when the instance has none.
	 *
	 * WHY A FRESH INSTALL WAS EMPTY. `allowUserDashboards` deliberately
	 * defaults to `false` (REQ-ASET-003: an admin must opt in before users
	 * may create personal dashboards). That default closes the only
	 * branch of {@see self::tryCreateFromTemplate()} that WRITES, so on a
	 * brand-new instance nothing ever created a dashboard — not the app,
	 * not the user. `oc_launchpad_dashboards` stayed empty, every rung of
	 * {@see self::resolveActiveDashboard()} returned null, and
	 * `/apps/launchpad/` rendered "No dashboards available — contact your
	 * administrator". The default widget bundle
	 * ({@see self::defaultWidgetSeeds()}) had shipped and had unit tests
	 * the whole time; nothing ever called it, because nothing ever created
	 * the dashboard it seeds.
	 *
	 * THE SHAPE MATTERS, AND AN ADMIN TEMPLATE IS THE WRONG ONE. This app
	 * has two resolution chains and they do not agree.
	 * {@see self::getEffectiveDashboard()} consults admin templates via
	 * `tryCreateFromTemplate()`; the page shell
	 * ({@see \OCA\LaunchPad\Controller\PageController::index()}) calls
	 * `resolveActiveDashboard()`, which reads only
	 * {@see self::getVisibleToUser()} and never looks at a template at all.
	 * Seeding a default admin template therefore writes four placements the
	 * workspace still will not render. The shape the SHELL resolves is a
	 * `group_shared` dashboard on the reserved `default` group sentinel
	 * (REQ-DASH-012) with `isDefault = 1` — rung 3 of
	 * `resolveGroupSharedDashboard()`, which fires for every user whether or
	 * not they are in any Nextcloud group.
	 *
	 * It is created `published`, not `draft`: `filterByPublicationState()`
	 * hides drafts from everyone but the owner, and this row has no owner.
	 *
	 * Idempotent — it does nothing once a `default`-group dashboard exists,
	 * so it is safe on both `install` and `post-migration`. An admin who
	 * deletes it gets it back on the next upgrade; that is the same
	 * trade-off the app's other seeding repair steps make, and the reason
	 * this ships as shared instance content rather than as user content.
	 *
	 * @return Dashboard|null The provisioned dashboard, or null when one
	 *                        already existed.
	 *
	 * @spec openspec/specs/default-widget-bundle/spec.md
	 */
	public function ensureDefaultDashboard(): ?Dashboard {
		$existing = $this->stores->dashboardMapper->findByGroup(
			groupId: Dashboard::DEFAULT_GROUP_ID
		);
		if (count(value: $existing) > 0) {
			return $this->replaceUntouchedPreviousStartPage(existing: $existing);
		}

		return $this->createStartPage();
	}//end ensureDefaultDashboard()

	/**
	 * Create the organisation's start page: board LpToday, the `default`
	 * group's default dashboard, published, seeded with
	 * {@see StartPageWidgetSeeds} and named in the instance language.
	 *
	 * @return Dashboard The persisted start page.
	 *
	 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
	 */
	private function createStartPage(): Dashboard {
		$l10n = $this->platform->l10nFactory->get(app: Application::APP_ID);

		$dashboard = $this->builders->dashboardFactory->create(
			userId: null,
			name: $l10n->t('Today'),
			options: [
				'description'     => $l10n->t('The dashboard everyone starts on. Edit it to change what your whole organisation sees.'),
				'type'            => Dashboard::TYPE_GROUP_SHARED,
				'groupId'         => Dashboard::DEFAULT_GROUP_ID,
				'permissionLevel' => Dashboard::PERMISSION_VIEW_ONLY,
				'slug'            => StartPageWidgetSeeds::SLUG,
			]
		);
		$dashboard->setIcon('Home');
		// Rung 3 of resolveGroupSharedDashboard() requires isDefault; without
		// it the row is only reachable through the weaker rung-5 fallback.
		$dashboard->setIsDefault(1);
		// Drafts are hidden from every non-owner, and this row has no owner.
		$dashboard->setPublicationStatus(Dashboard::STATUS_PUBLISHED);

		$persisted = $this->stores->dashboardMapper->insert(entity: $dashboard);
		$this->seedDefaultWidgets(dashboardId: $persisted->getId(), seedSet: self::SEED_SET_START);
		// The welcome banner greets on the start page, so its title describes it.
		$this->titles?->ensure(dashboardId: (int)$persisted->getId(), subline: TitlePlacementService::SUBLINE_DESCRIPTION);
		$this->announceAudience(dashboard: $persisted);

		return $persisted;
	}//end createStartPage()

	/**
	 * Give an install that still starts on the previous seed the start page.
	 *
	 * Older versions seeded the `default` group's default dashboard as
	 * "Dashboard" with three brand tiles and a Files widget. When that
	 * dashboard is still exactly as seeded, the start page is created next
	 * to it and becomes the default; the old dashboard is kept, no longer
	 * the default, so nothing anyone made is removed. A changed dashboard,
	 * or one more start page, is left alone.
	 *
	 * @param array<int, Dashboard> $existing The `default` group's dashboards.
	 *
	 * @return Dashboard|null The new start page, or null when nothing changed.
	 *
	 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
	 */
	private function replaceUntouchedPreviousStartPage(array $existing): ?Dashboard {
		$previous = null;
		foreach ($existing as $dashboard) {
			if ($dashboard->getSlug() === StartPageWidgetSeeds::SLUG) {
				return null;
			}

			if ((int)$dashboard->getIsDefault() === 1 && $this->isUntouchedPreviousSeed(dashboard: $dashboard) === true) {
				$previous = $dashboard;
			}
		}

		if ($previous === null) {
			return null;
		}

		$previous->setIsDefault(0);
		$this->stores->dashboardMapper->update(entity: $previous);

		return $this->createStartPage();
	}//end replaceUntouchedPreviousStartPage()

	/**
	 * Whether a dashboard is the previous start seed, unchanged: named
	 * "Dashboard", with exactly the Conduction, Sendent and Nextcloud tiles
	 * and the Files widget, in that order.
	 *
	 * @param Dashboard $dashboard The candidate.
	 *
	 * @return bool True when it is the untouched previous seed.
	 *
	 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
	 */
	private function isUntouchedPreviousSeed(Dashboard $dashboard): bool {
		if ($dashboard->getName() !== 'Dashboard') {
			return false;
		}

		$shape = array_map(
			static fn (WidgetPlacement $placement): string => $placement->getWidgetId().':'.(string)$placement->getTileTitle(),
			$this->stores->placementMapper->findByDashboardId(dashboardId: (int)$dashboard->getId())
		);

		return $shape === ['tile:Conduction', 'tile:Sendent', 'tile:Nextcloud', 'files:'];
	}//end isUntouchedPreviousSeed()

	/**
	 * Announce a new group dashboard's audience, so its discussion object is
	 * written (openregister-leaf-integrations).
	 *
	 * @param Dashboard $dashboard The persisted group dashboard.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/openregister-leaf-integrations/tasks.md#task-4
	 */
	private function announceAudience(Dashboard $dashboard): void {
		$this->outlets->eventDispatcher?->dispatchTyped(new DashboardAudienceChangedEvent(dashboardId: (int)$dashboard->getId()));
	}//end announceAudience()

	/**
	 * Announce a saved dashboard: to its audience through the activity
	 * stream, and to the reference cache, so its cards are dropped.
	 *
	 * @param Dashboard $dashboard The saved dashboard.
	 * @param string    $actor     Who saved it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-005-cards-are-cached-per-viewer-and-dropped-on-change
	 */
	private function announceSaved(Dashboard $dashboard, string $actor): void {
		$this->outlets->activity?->updated(dashboard: $dashboard, actor: $actor);
		$this->outlets->eventDispatcher?->dispatchTyped(
			new DashboardChangedEvent(dashboardUuid: (string)$dashboard->getUuid(), dashboardId: (int)$dashboard->getId())
		);
	}//end announceSaved()

	/**
	 * Seed the default widget bundle on a freshly-created dashboard.
	 *
	 * Every brand-new personal dashboard is bootstrapped with three
	 * preconfigured `tile` widgets (Conduction, Sendent, Nextcloud) on
	 * the top row plus a `files` widget below, on a 12-column grid:
	 *
	 *   row 0..2 : Conduction (0..3) | Sendent (4..7) | Nextcloud (8..11)
	 *   row 3..7 : Files (0..11)
	 *
	 * A dashboard made from a template skips this seed: "Use this template"
	 * forks the template ({@see self::forkAsPersonal()}) and ships the
	 * widget set its author intended.
	 *
	 * The tile content is persisted via the legacy flat
	 * `tile{Title,Icon,IconType,BackgroundColor,TextColor,LinkType,LinkValue}`
	 * columns so the renderer's inline-or-flat coalescing path
	 * (REQ-TILE-PLACEMENT) picks them up without a JSON `content`
	 * column. The Nextcloud tile uses an `icon-` CSS class (no logo
	 * asset is shipped); Conduction and Sendent point at the PNGs in
	 * `launchpad/img/` via {@see self::appImagePath()}, which resolves the
	 * app's real web root (so the URLs work regardless of which apps
	 * directory the app is served from).
	 *
	 * With `$seedSet` {@see self::SEED_SET_STARTERS} the dashboard gets the
	 * first-run starter widgets ({@see StarterWidgetSeeds}) instead.
	 *
	 * @param int                $dashboardId The dashboard ID to seed.
	 * @param string             $seedSet     Which set: {@see self::SEED_SET_DEFAULT} or {@see self::SEED_SET_STARTERS}.
	 * @param array<int, string> $menuAppIds  The app ids in the user's app menu, for the starter app tiles.
	 *
	 * @return WidgetPlacement[] The persisted placements.
	 *
	 * @spec openspec/specs/runtime-shell/spec.md#req-shell-005
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) StartPageWidgetSeeds, StarterWidgetSeeds are stateless helpers of pure functions.
	 */
	private function seedDefaultWidgets(int $dashboardId, string $seedSet=self::SEED_SET_DEFAULT, array $menuAppIds=[]): array {
		$now = (new DateTime())->format(format: 'Y-m-d H:i:s');

		$seeds = $this->defaultWidgetSeeds();
		if ($seedSet === self::SEED_SET_STARTERS) {
			$seeds = StarterWidgetSeeds::seeds(menuAppIds: $menuAppIds, isEnabled: $this->appEnabledCheck());
		}

		if ($seedSet === self::SEED_SET_START) {
			$startPage = new StartPageWidgetSeeds(l10n: $this->platform->l10nFactory->get(app: Application::APP_ID));
			$seeds     = $startPage->seeds(brandTiles: $seeds, isEnabled: $this->appEnabledCheck());
		}

		$placements = [];
		foreach ($seeds as $config) {
			$placements[] = $this->stores->placementMapper->insert(
				entity: $this->buildSeedPlacement(
					dashboardId: $dashboardId,
					config: $config,
					now: $now
				)
			);
		}

		return $placements;
	}//end seedDefaultWidgets()

	/**
	 * Whether an app is enabled for anyone, so a seeded app tile opens an
	 * app that exists; null when the app manager is not wired (unit tests).
	 *
	 * @return (callable(string): bool)|null The check.
	 */
	private function appEnabledCheck(): ?callable {
		$appManager = $this->platform->appManager;
		if ($appManager === null) {
			return null;
		}

		return static fn (string $appId): bool => $appManager->isEnabledForAnyone(appId: $appId);
	}//end appEnabledCheck()

	/**
	 * The declarative seed table for a brand-new dashboard's default
	 * widget set.
	 *
	 * Pure data — extracted from {@see self::seedDefaultWidgets()} so the
	 * seeding logic and the seed content can be read (and changed)
	 * independently.
	 *
	 * @return array<int, array<string, mixed>> The seed configs.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	private function defaultWidgetSeeds(): array {
		$seeds = self::DEFAULT_WIDGET_SEEDS;
		foreach ($seeds as $index => $seed) {
			// A `url` icon names a bundled image; resolve it to the app's real web root.
			if (($seed['tile']['iconType'] ?? null) === 'url') {
				$seeds[$index]['tile']['icon'] = $this->appImagePath(image: $seed['tile']['icon']);
			}
		}

		return $seeds;
	}//end defaultWidgetSeeds()

	/**
	 * Materialise one seed config into an unsaved
	 * {@see WidgetPlacement}.
	 *
	 * @param int $dashboardId The owning dashboard.
	 * @param array<string, mixed> $config One entry of the seed table.
	 * @param string $now Current `Y-m-d H:i:s`.
	 *
	 * @return WidgetPlacement The populated, not-yet-inserted placement.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	private function buildSeedPlacement(int $dashboardId, array $config, string $now): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setDashboardId($dashboardId);
		$placement->setWidgetId($config['widgetId']);
		$placement->setGridX($config['gridX']);
		$placement->setGridY($config['gridY']);
		$placement->setGridWidth($config['gridWidth']);
		$placement->setGridHeight($config['gridHeight']);
		$placement->setSortOrder($config['sortOrder']);
		$placement->setShowTitle($config['showTitle'] ?? 1);
		$placement->setIsVisible(1);
		$placement->setCreatedAt($now);
		if (isset($config['customTitle']) === true) {
			$placement->setCustomTitle($config['customTitle']);
		}

		$placement->setUpdatedAt($now);

		if (isset($config['content']) === true) {
			$placement->setContentArray(content: $config['content']);
		}

		if ($config['tile'] === null) {
			return $placement;
		}

		$this->applySeedTile(placement: $placement, tile: $config['tile']);

		return $placement;
	}//end buildSeedPlacement()

	/**
	 * Copy a seed config's tile fields onto a placement.
	 *
	 * @param WidgetPlacement      $placement The placement being seeded.
	 * @param array<string, mixed> $tile      The seed config's `tile` entry.
	 *
	 * @return void
	 */
	private function applySeedTile(WidgetPlacement $placement, array $tile): void {
		// `tileType` MUST be non-null for `WidgetPlacement::jsonSerialize()`
		// to emit the flat tile* fields the renderer reads. The
		// sentinel `'preset'` distinguishes seed-tiles from the
		// legacy `'custom'` value that routes through the
		// pre-registry tile path in DashboardGrid.vue, so these
		// placements still flow through the registry-backed
		// TileWidget renderer (REQ-WDG-022).
		$placement->setTileType('preset');
		$placement->setTileTitle($tile['title']);
		$placement->setTileIcon($tile['icon']);
		$placement->setTileIconType($tile['iconType']);
		$placement->setTileBackgroundColor($tile['backgroundColor']);
		$placement->setTileTextColor($tile['textColor']);
		$placement->setTileLinkType($tile['linkType']);
		$placement->setTileLinkValue($tile['linkValue']);
	}//end applySeedTile()

	/**
	 * Apply updates to a dashboard entity.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 * @param array $data The update data.
	 *
	 * @return void
	 */
	private function applyDashboardUpdates(
		Dashboard $dashboard,
		array $data,
	): void {
		$this->applyFieldUpdates(dashboard: $dashboard, data: $data);
		$this->applyTreeUpdates(dashboard: $dashboard, data: $data);
		$this->applyFooterUpdates(dashboard: $dashboard, data: $data);
		$this->applyLookUpdates(dashboard: $dashboard, data: $data);
		$this->applyLinkTargetUpdate(dashboard: $dashboard, data: $data);
		$this->applyHierarchiesUpdate(dashboard: $dashboard, data: $data);
		$this->applyConversationUpdate(dashboard: $dashboard, data: $data);

		$dashboard->setUpdatedAt(
			(new DateTime())->format(format: 'Y-m-d H:i:s')
		);

		$this->applyPlacementUpdates(data: $data);
	}//end applyDashboardUpdates()

	/**
	 * Apply a patched look: accent, background colour and background image (REQ-THM-001/002).
	 *
	 * An empty string clears a field, so the dashboard follows the theme
	 * again. Colours are stored as lower-case `#rrggbb`, the image as a
	 * LaunchPad resource file name. Whenever the accent or the background
	 * changes, the accent that results must reach 3:1 against the background
	 * that results (the instance's when the dashboard has none).
	 *
	 * @param Dashboard            $dashboard The dashboard being updated.
	 * @param array<string, mixed> $data      The update payload.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a colour or image is malformed, or the accent is too pale.
	 *
	 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-a-look-must-stay-readable-req-thm-002
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DashboardLook is a stateless helper of pure functions.
	 */
	private function applyLookUpdates(Dashboard $dashboard, array $data): void {
		$colours    = $this->patchedColours(
			data: $data,
			current: ['themeAccent' => $dashboard->getThemeAccent(), 'themeBackgroundColor' => $dashboard->getThemeBackgroundColor()]
		);
		$accent     = $colours['themeAccent'];
		$background = $colours['themeBackgroundColor'];
		$this->applyBackgroundResourceUpdate(dashboard: $dashboard, data: $data);

		$colourChanged = array_key_exists('themeAccent', $data) === true || array_key_exists('themeBackgroundColor', $data) === true;
		if ($colourChanged === true && $accent !== null) {
			DashboardLook::assertAccentReadable(accent: $accent, background: $background);
		}

		$dashboard->setThemeAccent($accent);
		$dashboard->setThemeBackgroundColor($background);
		$this->applyCustomCssUpdate(dashboard: $dashboard, data: $data);
	}//end applyLookUpdates()

	/**
	 * The colours a patch leaves in the look: per field the current one when
	 * the patch does not name it, null when it sends an empty value, else the
	 * value as lower-case `#rrggbb` (REQ-THM-001). Fields are read in the order
	 * of `$current`, so the accent is judged before the background.
	 *
	 * @param array<string, mixed>       $data    The update payload.
	 * @param array<string, string|null> $current The dashboard's colours now, by field.
	 *
	 * @return array<string, string|null> The colours to store, by field.
	 *
	 * @throws InvalidArgumentException When a colour is malformed.
	 *
	 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-a-look-must-stay-readable-req-thm-002
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DashboardLook is a stateless helper of pure functions.
	 */
	private function patchedColours(array $data, array $current): array {
		$labels = ['themeAccent' => 'The accent', 'themeBackgroundColor' => 'The background color'];
		foreach (array_keys($current) as $key) {
			if (array_key_exists($key, $data) === false) {
				continue;
			}

			$current[$key] = null;
			if (trim((string)$data[$key]) !== '') {
				$current[$key] = DashboardLook::normaliseHex(colour: (string)$data[$key], field: $labels[$key]);
			}
		}

		return $current;
	}//end patchedColours()

	/**
	 * Apply a patched background image: a LaunchPad resource file name, or
	 * none for an empty value (REQ-THM-001).
	 *
	 * @param Dashboard            $dashboard The dashboard being updated.
	 * @param array<string, mixed> $data      The update payload.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the name is no LaunchPad resource.
	 *
	 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-a-look-must-stay-readable-req-thm-002
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DashboardLook is a stateless helper of pure functions.
	 */
	private function applyBackgroundResourceUpdate(Dashboard $dashboard, array $data): void {
		if (array_key_exists('themeBackgroundResource', $data) === false) {
			return;
		}

		$resource = trim((string)$data['themeBackgroundResource']);
		if ($resource !== '' && (new DashboardLook())->isResourceName(name: $resource) === false) {
			throw new InvalidArgumentException('The background image must be an image uploaded to Launchpad.');
		}

		$stored = null;
		if ($resource !== '') {
			$stored = $resource;
		}

		$dashboard->setThemeBackgroundResource($stored);
	}//end applyBackgroundResourceUpdate()

	/**
	 * Apply patched administrator CSS, cleaned and scoped to this dashboard (REQ-THM-003).
	 *
	 * The caller has checked that the user is an administrator. An empty
	 * value clears the CSS.
	 *
	 * @param Dashboard            $dashboard The dashboard being updated.
	 * @param array<string, mixed> $data      The update payload.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the CSS is larger than 20 KB.
	 *
	 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-administrators-add-custom-css-cleaned-and-scoped-req-thm-003
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CustomCssSanitiser is a stateless helper of pure functions.
	 */
	private function applyCustomCssUpdate(Dashboard $dashboard, array $data): void {
		if (array_key_exists('customCss', $data) === false) {
			return;
		}

		(new CustomCssSanitiser())->applyToDashboard(dashboard: $dashboard, css: (string)$data['customCss']);
	}//end applyCustomCssUpdate()

	/**
	 * Apply the patched default link target, when the payload names one.
	 *
	 * An empty value clears it, so tiles follow the link-type rule again.
	 *
	 * @param Dashboard            $dashboard The dashboard being updated.
	 * @param array<string, mixed> $data      The update payload.
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException When the value is not a link target.
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-tile-open-behaviour/specs/tiles/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) TileLinkTarget is a stateless helper of pure functions.
	 */
	private function applyLinkTargetUpdate(Dashboard $dashboard, array $data): void {
		if (array_key_exists(key: 'defaultLinkTarget', array: $data) === false) {
			return;
		}

		$dashboard->setDefaultLinkTarget(
			TileLinkTarget::validated(value: $data['defaultLinkTarget'], field: 'defaultLinkTarget')
		);
	}//end applyLinkTargetUpdate()

	/**
	 * Apply the patched hierarchy descriptors, when the payload names them.
	 *
	 * The empty list clears them, so widgets that consume a hierarchy
	 * dimension leave the filter bus (REQ-CWF-011).
	 *
	 * @param Dashboard            $dashboard The dashboard being updated.
	 * @param array<string, mixed> $data      The update payload.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a descriptor is malformed.
	 *
	 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/specs/cross-widget-filter/spec.md#requirement-req-cwf-011-a-dashboard-stores-its-hierarchies
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DashboardHierarchies is a stateless helper of pure functions.
	 */
	private function applyHierarchiesUpdate(Dashboard $dashboard, array $data): void {
		if (array_key_exists(key: 'hierarchies', array: $data) === false) {
			return;
		}

		$dashboard->setHierarchiesArray((new DashboardHierarchies())->validated(value: $data['hierarchies']));
	}//end applyHierarchiesUpdate()

	/**
	 * Apply the patched conversation switch, when the payload names it:
	 * true shows the Talk conversation beside a shared dashboard, false
	 * hides it, null returns to the default (shown).
	 *
	 * @param Dashboard            $dashboard The dashboard being updated.
	 * @param array<string, mixed> $data      The update payload.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the value is not a boolean or null.
	 *
	 * @spec openspec/changes/archive/2026-11-24-sharing-tab-embed-and-conversation/specs/dashboard-talk-leaf/spec.md#requirement-the-conversation-is-switched-on-from-the-sharing-tab-req-leaf-006
	 */
	private function applyConversationUpdate(Dashboard $dashboard, array $data): void {
		if (array_key_exists(key: 'conversationEnabled', array: $data) === false) {
			return;
		}

		$value = $data['conversationEnabled'];
		if ($value === null) {
			$dashboard->setConversationEnabled(null);
			return;
		}

		if (is_bool($value) === false && in_array(needle: $value, haystack: [0, 1], strict: true) === false) {
			throw new InvalidArgumentException(message: 'conversationEnabled must be true, false or null');
		}

		$dashboard->setConversationEnabled((int) $value);
	}//end applyConversationUpdate()

	/**
	 * Apply a patched placement position list, when the payload has one.
	 *
	 * @param array<string, mixed> $data The update payload.
	 *
	 * @return void
	 */
	private function applyPlacementUpdates(array $data): void {
		if (isset($data['placements']) === true
			&& is_array($data['placements']) === true
		) {
			$this->stores->placementMapper->updatePositions(
				updates: $data['placements']
			);
		}
	}//end applyPlacementUpdates()

	/**
	 * Apply the patched name, description, icon and grid columns.
	 *
	 * @param Dashboard            $dashboard The dashboard being updated.
	 * @param array<string, mixed> $data      The update payload.
	 *
	 * @return void
	 */
	private function applyFieldUpdates(Dashboard $dashboard, array $data): void {
		if (isset($data['name']) === true) {
			$dashboard->setName($data['name']);
		}

		if (isset($data['description']) === true) {
			$dashboard->setDescription($data['description']);
		}

		$this->applyIconUpdate(dashboard: $dashboard, data: $data);

		if (isset($data['gridColumns']) === true) {
			$dashboard->setGridColumns($data['gridColumns']);
		}
	}//end applyFieldUpdates()

	/**
	 * Apply a patched icon: a string is stored as given, anything else
	 * clears it.
	 *
	 * Icon may be NULL/empty (use default), a registry key, or a URL.
	 * The discriminator + lookup live frontend-side in the
	 * `dashboard-icons` capability — we just store the opaque string.
	 *
	 * @param Dashboard            $dashboard The dashboard being updated.
	 * @param array<string, mixed> $data      The update payload.
	 *
	 * @return void
	 */
	private function applyIconUpdate(Dashboard $dashboard, array $data): void {
		if (array_key_exists(key: 'icon', array: $data) === false) {
			return;
		}

		$iconToStore = null;
		if (is_string($data['icon']) === true) {
			$iconToStore = $data['icon'];
		}

		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setIcon($iconToStore);
	}//end applyIconUpdate()

	/**
	 * Apply per-dashboard footer override updates (REQ-FTR-006).
	 *
	 * Mode + HTML are decoupled — callers can patch either independently.
	 * Validates the mode against {@see Dashboard::FOOTER_MODES}, sanitises
	 * the HTML through {@see FooterService::sanitiseHtml()} when mode is
	 * `custom`, and clears the HTML to NULL when mode flips away from
	 * `custom` (REQ-FTR-006 mode-change scenario). When mode is `custom`
	 * but no HTML is supplied (and the dashboard has no stored HTML
	 * either), throws so the controller can return HTTP 400.
	 *
	 * @param Dashboard $dashboard The dashboard being updated.
	 * @param array $data The patch payload.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When mode is invalid or `custom`
	 *                                  is requested without HTML.
	 */
	private function applyFooterUpdates(
		Dashboard $dashboard,
		array $data,
	): void {
		$modeProvided = array_key_exists(key: 'dashboardFooterMode', array: $data);
		$htmlProvided = array_key_exists(key: 'dashboardFooterHtml', array: $data);

		if ($modeProvided === false && $htmlProvided === false) {
			return;
		}

		$newMode = $this->resolveFooterMode(
			dashboard: $dashboard,
			data: $data,
			modeProvided: $modeProvided
		);

		if ($newMode === Dashboard::FOOTER_MODE_CUSTOM) {
			$sanitised = $this->structure->footerService->sanitiseHtml(
				html: $this->resolveCustomFooterHtml(
					dashboard: $dashboard,
					data: $data,
					htmlProvided: $htmlProvided
				)
			);
			$dashboard->setDashboardFooterMode(Dashboard::FOOTER_MODE_CUSTOM);
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$dashboard->setDashboardFooterHtml($sanitised);
			return;
		}

		// Inherit / hidden — clear stale HTML to keep the invariant.
		$dashboard->setDashboardFooterMode($newMode);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setDashboardFooterHtml(null);
	}//end applyFooterUpdates()

	/**
	 * Resolve and validate the footer mode an update is asking for.
	 *
	 * Falls back to the dashboard's current mode when the payload does
	 * not carry one, and normalises NULL/empty to
	 * {@see Dashboard::FOOTER_MODE_INHERIT}.
	 *
	 * @param Dashboard $dashboard The dashboard being updated.
	 * @param array<string, mixed> $data The update payload.
	 * @param bool $modeProvided Whether the payload carried a mode.
	 *
	 * @return string The validated footer mode.
	 *
	 * @throws InvalidArgumentException When the mode is not in the enum.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	private function resolveFooterMode(
		Dashboard $dashboard,
		array $data,
		bool $modeProvided,
	): string {
		$newMode = $dashboard->getDashboardFooterMode();
		if ($modeProvided === true) {
			$newMode = $data['dashboardFooterMode'];
		}

		return self::validFooterMode(mode: $newMode);
	}//end resolveFooterMode()

	/**
	 * A footer mode with null / empty read as `inherit`, refused unless it
	 * is one of the known modes.
	 *
	 * @param mixed $mode The candidate mode.
	 *
	 * @return string The mode.
	 *
	 * @throws InvalidArgumentException When the mode is unknown.
	 */
	private static function validFooterMode(mixed $mode): string {
		if ($mode === null || $mode === '') {
			$mode = Dashboard::FOOTER_MODE_INHERIT;
		}

		if (is_string($mode) === false
			|| in_array(needle: $mode, haystack: Dashboard::FOOTER_MODES, strict: true) === false
		) {
			throw new InvalidArgumentException(
				message: 'dashboardFooterMode must be one of: ' . implode(separator: ', ', array: Dashboard::FOOTER_MODES)
			);
		}

		return $mode;
	}//end validFooterMode()

	/**
	 * Resolve the raw custom-footer HTML an update is asking to store.
	 *
	 * Falls back to the dashboard's current HTML when the payload does
	 * not carry any, and rejects an absent/blank value — a `custom`
	 * footer with no body is not a meaningful state.
	 *
	 * @param Dashboard $dashboard The dashboard being updated.
	 * @param array<string, mixed> $data The update payload.
	 * @param bool $htmlProvided Whether the payload carried HTML.
	 *
	 * @return string The raw (unsanitised) footer HTML.
	 *
	 * @throws InvalidArgumentException When no usable HTML is available.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	private function resolveCustomFooterHtml(
		Dashboard $dashboard,
		array $data,
		bool $htmlProvided,
	): string {
		$rawHtml = $dashboard->getDashboardFooterHtml();
		if ($htmlProvided === true) {
			$rawHtml = $data['dashboardFooterHtml'];
		}

		if ($rawHtml === null || is_string($rawHtml) === false || trim(string: $rawHtml) === '') {
			throw new InvalidArgumentException(
				message: 'dashboardFooterHtml is required when dashboardFooterMode=custom'
			);
		}

		return $rawHtml;
	}//end resolveCustomFooterHtml()

	/**
	 * Resolve the effective footer payload for a dashboard
	 * (REQ-FTR-006 — see {@see FooterService::resolveFooterForDashboard()}).
	 *
	 * Thin pass-through so callers (controllers, listeners, tests) can
	 * stay on the `DashboardService` surface.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return array|null The effective footer payload, or NULL.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function resolveFooterForDashboard(Dashboard $dashboard): ?array {
		return $this->structure->footerService->resolveFooterForDashboard(dashboard: $dashboard);
	}//end resolveFooterForDashboard()

	/**
	 * Apply hierarchy updates (parentUuid, slug, sortOrder) with the
	 * REQ-DASH-023..029 guards.
	 *
	 * The three keys are decoupled — callers can patch any subset:
	 *  - `parentUuid` (NULL or string) — re-parents the dashboard, runs
	 *    cycle and depth checks via {@see DashboardTreeService}.
	 *  - `slug` (string) — updates the slug, runs the per-parent
	 *    uniqueness guard against the resolved parent (post-update).
	 *  - `sortOrder` (int) — updates the sibling sort order verbatim.
	 *
	 * Slug uniqueness is rechecked against the dashboard's parent AFTER
	 * any pending `parentUuid` change so a single PUT can re-parent and
	 * rename in one atomic patch.
	 *
	 * @param Dashboard $dashboard The dashboard being updated.
	 * @param array $data The update payload.
	 *
	 * @return void
	 */
	private function applyTreeUpdates(
		Dashboard $dashboard,
		array $data,
	): void {
		if (array_key_exists(key: 'parentUuid', array: $data) === true) {
			$this->applyParentUpdate(dashboard: $dashboard, newParent: $data['parentUuid']);
		}

		// The slug uniqueness check fires against the parent as it stands
		// after any re-parenting above.
		if (array_key_exists(key: 'slug', array: $data) === true) {
			$this->applySlugUpdate(dashboard: $dashboard, newSlug: $data['slug']);
		}

		if (array_key_exists(key: 'sortOrder', array: $data) === true) {
			$sortOrder = $data['sortOrder'];
			$dashboard->setSortOrder((int)$sortOrder);
		}
	}//end applyTreeUpdates()

	/**
	 * Re-parent the dashboard after the REQ-DASH-028 cycle + depth check.
	 *
	 * @param Dashboard $dashboard The dashboard being updated.
	 * @param mixed     $newParent The requested parent UUID (NULL for root).
	 *
	 * @return void
	 */
	private function applyParentUpdate(Dashboard $dashboard, mixed $newParent): void {
		$newParent = $this->stringOrNull(value: $newParent);

		$this->structure->treeService->validateParent(
			movingUuid: $dashboard->getUuid(),
			newParentUuid: $newParent
		);

		$dashboard->setParentUuid($newParent);
	}//end applyParentUpdate()

	/**
	 * Set the slug; a non-empty one must be well-formed and unique under the dashboard's parent.
	 *
	 * @param Dashboard $dashboard The dashboard being updated.
	 * @param mixed     $newSlug   The requested slug.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the slug is malformed or taken.
	 */
	private function applySlugUpdate(Dashboard $dashboard, mixed $newSlug): void {
		$newSlug = $this->stringOrNull(value: $newSlug);
		if ($newSlug !== null && $newSlug !== '') {
			$this->assertSlugAllowed(dashboard: $dashboard, slug: $newSlug);
		}

		$dashboard->setSlug($newSlug);
	}//end applySlugUpdate()

	/**
	 * Refuse a malformed slug, then one a sibling already owns.
	 *
	 * @param Dashboard $dashboard The dashboard being updated.
	 * @param string    $slug      The non-empty requested slug.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the slug is malformed or taken.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SlugGenerator is a stateless helper of pure functions.
	 */
	private function assertSlugAllowed(Dashboard $dashboard, string $slug): void {
		if (SlugGenerator::isValid(slug: $slug) === false) {
			throw new InvalidArgumentException(
				message: 'Slug must match [a-z0-9_-]+ and be at most 128 characters'
			);
		}

		// REQ-DASH-024: per-parent uniqueness — exclude the row
		// being updated so no-op writes succeed.
		$this->structure->treeService->validateSlugUnique(
			parentUuid: $dashboard->getParentUuid(),
			slug: $slug,
			excludeUuid: $dashboard->getUuid()
		);
	}//end assertSlugAllowed()

	/**
	 * The value as a string, NULL kept as NULL.
	 *
	 * @param mixed $value A payload value.
	 *
	 * @return string|null The cast value.
	 */
	private function stringOrNull(mixed $value): string|null {
		if ($value !== null && is_string($value) === false) {
			return (string)$value;
		}

		return $value;
	}//end stringOrNull()

	/**
	 * Assert the actor is allowed to mutate the dashboard's publication
	 * state. REQ-DASH-031..034.
	 *
	 * Owner-or-admin is the gate: the dashboard's `userId` must match
	 * the actor, OR the actor must be a Nextcloud admin. Group-shared
	 * and admin-template dashboards (which have `userId = null`) fall
	 * back to the admin-only check.
	 *
	 * @param Dashboard $dashboard The dashboard being mutated.
	 * @param string $actorUserId The acting user ID.
	 *
	 * @return void
	 *
	 * @throws Exception When the actor is neither owner nor admin.
	 */
	private function assertOwnerOrAdmin(
		Dashboard $dashboard,
		string $actorUserId,
	): void {
		$ownerId = $dashboard->getUserId();
		if ($ownerId !== null && $ownerId === $actorUserId) {
			return;
		}

		if ($this->isAdmin(userId: $actorUserId) === true) {
			return;
		}

		throw new Exception(
			message: self::ERR_FORBIDDEN_NOT_OWNER_OR_ADMIN
		);
	}//end assertOwnerOrAdmin()

	/**
	 * Whether a dashboard's take-down time has passed.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 * @param DateTime $now The moment of the read.
	 *
	 * @return bool True when `unpublishAt` is set and not in the future.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	private function isTakenDown(Dashboard $dashboard, DateTime $now): bool {
		$unpublishAt = $dashboard->getUnpublishAt();
		if ($unpublishAt === null || $unpublishAt === '') {
			return false;
		}

		try {
			return new DateTime($unpublishAt) <= $now;
		} catch (Exception) {
			return false;
		}
	}//end isTakenDown()

	/**
	 * Parse and validate a `publishAt` argument for the schedule action.
	 * REQ-DASH-034.
	 *
	 * Accepts any string `DateTime::__construct` understands (ISO-8601
	 * recommended). The parsed value is normalised to the canonical
	 * `Y-m-d H:i:s` storage format used elsewhere on the entity.
	 *
	 * @param string $publishAt The caller-supplied publish-at string.
	 *
	 * @return string The normalised storage timestamp.
	 *
	 * @throws InvalidArgumentException When the string is empty,
	 *                                  unparseable, or not strictly in
	 *                                  the future.
	 */
	private function parseFuturePublishAt(string $publishAt): string {
		$trimmed = trim($publishAt);
		if ($trimmed === '') {
			throw new InvalidArgumentException(
				message: self::ERR_SCHEDULE_PAST_DATE
			);
		}

		try {
			$parsed = new DateTime($trimmed);
		} catch (Exception) {
			throw new InvalidArgumentException(
				message: self::ERR_SCHEDULE_PAST_DATE
			);
		}

		$now = new DateTime();
		if ($parsed <= $now) {
			throw new InvalidArgumentException(
				message: self::ERR_SCHEDULE_PAST_DATE
			);
		}

		return $parsed->format(format: 'Y-m-d H:i:s');
	}//end parseFuturePublishAt()
}//end class

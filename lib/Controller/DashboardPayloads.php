<?php

/**
 * DashboardPayloads
 *
 * The two dashboard answers the workspace reads first: the visible list and
 * the active dashboard. The API controller sends them, and the main page
 * carries the same payloads in its initial state, so they are built in one
 * place and cannot drift apart.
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
 * @spec openspec/changes/archive/2026-11-25-dashboard-first-load-from-initial-state/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Service\HideableSourceAnswers;
use OCA\LaunchPad\Service\StartPageReaderTexts;
use OCA\LaunchPad\Service\StartPageWidgetSeeds;
use OCA\LaunchPad\Service\VariantLanguages;

/**
 * Builds the visible-dashboards list and the active-dashboard envelope.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) VariantLanguages and StartPageWidgetSeeds are pure functions of their arguments.
 *
 * @spec openspec/changes/archive/2026-11-25-dashboard-first-load-from-initial-state/tasks.md#task-1
 */
class DashboardPayloads {
	/**
	 * Constructor.
	 *
	 * @param DashboardApiServices   $services The dashboard, quota, translation and visibility services.
	 * @param RequestActor|null      $actor    The action matrix check; without it no first load is given.
	 * @param WorkspaceApiReads|null $apiReads The workspace's first API reads, answered with the page.
	 * @param HideableSourceAnswers|null $sourceAnswers Which hideable sources of the opened dashboard are not here.
	 */
	public function __construct(
		private readonly DashboardApiServices $services,
		private readonly ?RequestActor $actor=null,
		public readonly ?WorkspaceApiReads $apiReads=null,
		private readonly ?HideableSourceAnswers $sourceAnswers=null,
	) {
	}//end __construct()

	/**
	 * What the workspace's first dashboard load would fetch, so the page can
	 * carry it in its initial state: `{visible, active}` with the payloads of
	 * `GET /api/dashboards/visible` and `GET /api/dashboard`. Null when the
	 * caller may not read either of them, or without the action check, so
	 * the store then asks the API as before.
	 *
	 * @param string                                            $userId  The caller's uid.
	 * @param list<array{dashboard: Dashboard, source: string}> $visible The visible entries the page read.
	 * @param array|null                                        $opening The dashboard the address names, as
	 *                                                                   DashboardService::getDashboardForUser()
	 *                                                                   answers it; null for the start page.
	 *
	 * @return array{visible: array, active: array|null, sourceAnswers?: array<string, false>}|null The first
	 *         load, or null; `sourceAnswers` only when a hideable source's register is not here.
	 *
	 * @spec openspec/changes/archive/2026-11-25-dashboard-first-load-from-initial-state/tasks.md#task-2
	 * @spec openspec/specs/admin-templates/spec.md#requirement-req-tmpl-022c-the-page-answers-a-source-whose-register-does-not-exist
	 */
	public function firstLoad(string $userId, array $visible, ?array $opening=null): ?array {
		if ($userId === '' || $this->actor === null) {
			return null;
		}

		foreach (['dashboard.visible', 'dashboard.get-active'] as $action) {
			if ($this->actor->refusal(userId: $userId, action: $action) !== null) {
				return null;
			}
		}

		$load = [
			'visible' => $this->visibleList(userId: $userId, items: $visible),
			'active' => $this->active(userId: $userId, opening: $opening, visible: $visible),
		];

		// The opened dashboard's hideable sources whose register is not here,
		// so the browser asks no question for them (REQ-TMPL-022c).
		$absent = $this->sourceAnswers?->absent(placements: $load['active']['placements'] ?? []) ?? [];
		if ($absent !== []) {
			$load['sourceAnswers'] = $absent;
		}

		return $load;
	}//end firstLoad()

	/**
	 * The visible-dashboards payload: each row serialised with its source,
	 * whether the caller owns it and its name in the reader's language
	 * (REQ-DASH-045), inside `{items, quota}` when the quota service is
	 * there, else the bare list (REQ-QUOTA-006).
	 *
	 * @param string                                            $userId The caller's uid.
	 * @param list<array{dashboard: Dashboard, source: string}> $items  The visible entries.
	 *
	 * @return array The payload.
	 *
	 * @spec openspec/changes/archive/2026-11-25-dashboard-first-load-from-initial-state/tasks.md#task-1
	 * @spec openspec/specs/dashboard-language-content/spec.md#requirement-req-dash-045-the-dashboard-list-names-each-dashboard-in-the-readers-language
	 */
	public function visibleList(string $userId, array $items): array {
		$names      = $this->readerNames(items: $items);
		$serialized = [];
		foreach ($items as $entry) {
			$row = $entry['dashboard']->jsonSerialize();
			$row['name']   = $names[(string)$entry['dashboard']->getUuid()] ?? $row['name'];
			$row['source'] = $entry['source'];
			// Only personal rows owned by the caller take the id-based
			// `is_active` path; group/default rows are activated by UUID.
			$row['isOwner'] = ($entry['dashboard']->getUserId() === $userId);
			$serialized[] = $row;
		}

		if ($this->services->quotaService === null) {
			return $serialized;
		}

		return [
			'items' => $serialized,
			'quota' => $this->services->quotaService->getQuotaStatus(userId: $userId),
		];
	}//end visibleList()

	/**
	 * The names of the visible dashboards in the reader's Nextcloud language,
	 * by UUID; empty without the reader-names service or the language.
	 *
	 * @param list<array{dashboard: Dashboard, source: string}> $items The visible entries.
	 *
	 * @return array<string, string> The names by UUID.
	 *
	 * @spec openspec/specs/dashboard-language-content/spec.md#requirement-req-dash-045-the-dashboard-list-names-each-dashboard-in-the-readers-language
	 */
	private function readerNames(array $items): array {
		if ($this->services->readerNames === null || $this->services->l10nFactory === null || $items === []) {
			return [];
		}

		$uuids = [];
		foreach ($items as $entry) {
			$uuids[] = (string)$entry['dashboard']->getUuid();
		}

		$names = $this->services->readerNames->namesInLanguage(
			dashboardUuids: $uuids,
			language: $this->services->l10nFactory->findLanguage()
		);

		return $names + $this->startPage()->names(items: $items);
	}//end readerNames()

	/**
	 * The start page's texts in the reader's language.
	 *
	 * @return StartPageReaderTexts The helper.
	 *
	 * @spec openspec/specs/dashboard-language-content/spec.md#requirement-req-dash-045-the-dashboard-list-names-each-dashboard-in-the-readers-language
	 */
	public function startPage(): StartPageReaderTexts {
		return new StartPageReaderTexts(l10nFactory: $this->services->l10nFactory);
	}//end startPage()

	/**
	 * The active-dashboard envelope: the dashboard, its rendered placements,
	 * the caller's permission level and ownership. Null when the caller has
	 * no dashboard.
	 *
	 * A page opened on a dashboard's address carries that dashboard, so the
	 * workspace opens it at once instead of opening the start page and then
	 * switching (a switch read, an activate write and the start page's reads).
	 *
	 * @param string     $userId  The caller's uid.
	 * @param array|null $opening The dashboard the address names (dashboard, placements,
	 *                            permissionLevel), or null for the effective dashboard.
	 * @param array      $visible The caller's visible dashboards when the caller has them
	 *                            already, so resolving the effective one reads them no second time.
	 *
	 * @return array|null The envelope, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-25-dashboard-first-load-from-initial-state/tasks.md#task-1
	 * @spec openspec/changes/archive/2026-11-27-start-page-stays-vandaag/specs/dashboards/spec.md
	 */
	public function active(string $userId, ?array $opening=null, array $visible=[]): ?array {
		$result = self::completeOpening(opening: $opening) ?? $this->services->dashboardService->getEffectiveDashboard(userId: $userId, visible: $visible);
		if ($result === null) {
			return null;
		}

		$result['permissionLevel'] = $this->startPageLevel(result: $result, userId: $userId);
		// REQ-PUB-003: a reader gets the published version, an editor the working copy.
		$result['mayChange'] = $this->mayChange(dashboard: $result['dashboard'], permissionLevel: (string)$result['permissionLevel'], userId: $userId);
		$result['userId']    = $userId;

		return $this->activeEnvelope(active: $result, view: $this->activeView(active: $result));
	}//end active()

	/**
	 * What the caller sees of the active dashboard: its placements, the fields
	 * and languages a reader gets, and whether it has variants.
	 *
	 * @param array $active The resolved dashboard with its placements, `mayChange` and the caller's `userId`.
	 *
	 * @return array{placements: array, fields: array, languages: mixed, variants: bool}
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) VariantLanguages is a stateless helper of pure functions.
	 */
	private function activeView(array $active): array {
		$dashboard = $active['dashboard'];
		$rows      = $this->variantsOf(uuid: (string)$dashboard->getUuid());
		$view      = [
			'placements' => $active['placements'],
			'fields'     => [],
			'languages'  => VariantLanguages::fromRows(variants: $rows),
			'variants'   => count($rows) > 1,
		];
		if ($this->services->reader !== null && $active['mayChange'] === false) {
			$view = $this->readerView(dashboard: $dashboard, userId: $active['userId']) + $view;
		}

		return $view;
	}//end activeView()

	/**
	 * The active-dashboard envelope from the resolved dashboard and its view.
	 * A reader gets the start page's own texts in their language; an editor
	 * keeps the stored ones.
	 *
	 * @param array $active The resolved dashboard with its permission level, `mayChange` and the caller's `userId`.
	 * @param array $view   The caller's view, see activeView().
	 *
	 * @return array The envelope.
	 */
	private function activeEnvelope(array $active, array $view): array {
		$dashboard = $active['dashboard'];
		$texts     = $this->startPage()->forReader(dashboard: $dashboard, mayChange: $active['mayChange']);
		$level     = (string)$active['permissionLevel'];
		$rendered  = $this->renderedPlacements(placements: $view['placements'], permissionLevel: $level, userId: $active['userId']);

		return [
			'dashboard'       => $texts + $view['fields'] + $this->dashboardJson(dashboard: $dashboard, userId: $active['userId']),
			'placements'      => $this->startPage()->placementsForReader(dashboard: $dashboard, placements: $rendered, mayChange: $active['mayChange']),
			'permissionLevel' => $active['permissionLevel'],
			'hasVariants'     => $view['variants'],
			'languages'       => $view['languages'],
		] + self::ownership(owner: $dashboard->getUserId(), userId: $active['userId']);
	}//end activeEnvelope()

	/**
	 * Whether the caller owns the dashboard, and who shared it when not. The
	 * effective dashboard can be a group or default dashboard the caller does
	 * not own, so ownership is tagged rather than assumed.
	 *
	 * @param string|null $owner  The dashboard owner's uid.
	 * @param string      $userId The caller's uid.
	 *
	 * @return array{isOwner: bool, sharedBy: string|null}
	 */
	private static function ownership(?string $owner, string $userId): array {
		if ($owner === $userId) {
			return ['isOwner' => true, 'sharedBy' => null];
		}

		return ['isOwner' => false, 'sharedBy' => $owner];
	}//end ownership()

	/**
	 * The dashboard the address names when it is complete (a Dashboard and
	 * its placements), else null, so the caller's effective one is read.
	 *
	 * @param array|null $opening The dashboard the address names, or null.
	 *
	 * @return array|null The opening, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-25-dashboard-first-load-from-initial-state/tasks.md#task-1
	 */
	private static function completeOpening(?array $opening): ?array {
		if (($opening['dashboard'] ?? null) instanceof Dashboard && isset($opening['placements']) === true) {
			return $opening;
		}

		return null;
	}//end completeOpening()

	/**
	 * The permission level to open with: the start page's editors get Edit on
	 * a view-only start page, also when a linked opening skipped
	 * getEffectiveDashboard() (#3445).
	 *
	 * @param array  $result The dashboard, its placements and the permission level.
	 * @param string $userId The caller's uid.
	 *
	 * @return mixed The permission level.
	 *
	 * @spec openspec/changes/archive/2026-11-27-start-page-stays-vandaag/specs/dashboards/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) StartPageWidgetSeeds is a stateless helper of pure functions.
	 */
	private function startPageLevel(array $result, string $userId): mixed {
		$level = $result['permissionLevel'] ?? null;
		if ($level === Dashboard::PERMISSION_VIEW_ONLY
			&& StartPageWidgetSeeds::isStartPage(dashboard: $result['dashboard']) === true
			&& $this->services->dashboardService->mayEditStartPage(userId: $userId) === true
		) {
			return Dashboard::PERMISSION_FULL;
		}

		return $level;
	}//end startPageLevel()

	/**
	 * What a reader sees of a dashboard: the published version with their
	 * own layer over it, its published fields and, when it has them, its
	 * published languages (REQ-PUB-003, REQ-PERSUI-001).
	 *
	 * @param Dashboard $dashboard The dashboard.
	 * @param string    $userId    The reader's uid.
	 *
	 * @return array{placements: array, fields: array, languages?: array, variants?: bool}
	 *
	 * @spec openspec/changes/archive/2026-11-25-dashboard-first-load-from-initial-state/tasks.md#task-1
	 */
	private function readerView(Dashboard $dashboard, string $userId): array {
		$reader    = $this->services->reader;
		$published = $reader->forViewer(dashboard: $dashboard, mayChange: false);
		$view      = [
			'placements' => $this->services->dashboardService->withReaderLayer(placements: $published, dashboard: $dashboard, userId: $userId),
			'fields'     => $reader->dashboardFieldsForViewer(dashboard: $dashboard, mayChange: false),
		];
		$languages = $reader->languagesForViewer(dashboard: $dashboard, mayChange: false);
		if ($languages !== null) {
			$view['languages'] = ['primaryLanguage' => $languages['primary'], 'availableLanguages' => $languages['available']];
			$view['variants']  = count($languages['available']) > 1;
		}

		return $view;
	}//end readerView()

	/**
	 * The placements a dashboard renders for the caller, with the widget
	 * visibility rules applied: a viewer does not get a hidden widget, the
	 * owner and editors get it marked `hiddenForViewers` (REQ-VIS-013). A
	 * widget the caller's role does not permit comes back with `isVisible` 0
	 * (REQ-RFP-001, REQ-RFP-003, REQ-RFP-004).
	 *
	 * @param array  $placements      The dashboard's placement entities.
	 * @param string $permissionLevel The caller's permission level on the dashboard.
	 * @param string $userId          The caller's uid.
	 *
	 * @return array The serialised placements.
	 *
	 * @spec openspec/specs/conditional-visibility/spec.md
	 * @spec openspec/specs/role-feature-permissions/spec.md
	 * @spec openspec/changes/archive/2026-11-25-dashboard-first-load-from-initial-state/tasks.md#task-1
	 */
	public function renderedPlacements(array $placements, string $permissionLevel, string $userId): array {
		$serialized = [];
		foreach ($placements as $placement) {
			$serialized[] = $placement->jsonSerialize();
		}

		if ($this->services->widgets->roleWidgets !== null) {
			$serialized = $this->services->widgets->roleWidgets->hideUnpermittedPlacements(
				placements: $serialized,
				userId: $userId
			);
		}

		if ($this->services->widgets->visibility === null) {
			return $serialized;
		}

		return $this->services->widgets->visibility->visiblePlacements(
			placements: $serialized,
			userId: $userId,
			canEdit: $permissionLevel !== Dashboard::PERMISSION_VIEW_ONLY
		);
	}//end renderedPlacements()

	/**
	 * Whether the user may change the dashboard: more than view rights, or
	 * the right to publish it (owner, administrator).
	 *
	 * @param Dashboard $dashboard       The dashboard.
	 * @param string    $permissionLevel The user's rights on it.
	 * @param string    $userId          The user.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-readers-always-get-the-published-version-req-pub-003
	 */
	private function mayChange(Dashboard $dashboard, string $permissionLevel, string $userId): bool {
		if ($permissionLevel !== Dashboard::PERMISSION_VIEW_ONLY) {
			return true;
		}

		return $this->services->publication?->guard->mayPublish(dashboard: $dashboard, actorUserId: $userId) ?? true;
	}//end mayChange()

	/**
	 * The placements and dashboard fields a caller gets: a reader the
	 * published version's, an editor the working copy's.
	 *
	 * @param Dashboard $dashboard       The dashboard.
	 * @param array     $placements      The working copy's placement entities.
	 * @param string    $permissionLevel The caller's rights on it.
	 * @param string    $userId          The caller.
	 *
	 * @return array{placements: array, fields: array<string, mixed>, mayChange: bool}
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-readers-always-get-the-published-version-req-pub-003
	 */
	public function forCaller(Dashboard $dashboard, array $placements, string $permissionLevel, string $userId): array {
		if ($this->mayChange(dashboard: $dashboard, permissionLevel: $permissionLevel, userId: $userId) === true) {
			return ['placements' => $placements, 'fields' => [], 'mayChange' => true];
		}

		// A reader gets the start page's own texts in their language.
		$readerTexts = $this->startPage()->forReader(dashboard: $dashboard, mayChange: false);
		if ($this->services->reader === null) {
			return ['placements' => $placements, 'fields' => $readerTexts, 'mayChange' => false];
		}

		// The published version, with the reader's own layer over it ("Hide for me", REQ-PERSUI-001).
		return [
			'placements' => $this->services->dashboardService->withReaderLayer(
				placements: $this->services->reader->forViewer(dashboard: $dashboard, mayChange: false),
				dashboard: $dashboard,
				userId: $userId
			),
			'fields'     => $readerTexts + $this->services->reader->dashboardFieldsForViewer(dashboard: $dashboard, mayChange: false),
			'mayChange'  => false,
		];
	}//end forCaller()

	/**
	 * The dashboard payload with its publication fields: the published, draft
	 * and scheduled version as this user reads them (publication-is-a-version).
	 *
	 * @param Dashboard $dashboard The dashboard.
	 * @param string    $userId    The reader.
	 *
	 * @return array<string, mixed> The payload.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-exactly-one-version-of-a-dashboard-is-published-req-pub-001
	 */
	public function dashboardJson(Dashboard $dashboard, string $userId): array {
		$json = $dashboard->jsonSerialize();
		if ($this->services->publication === null) {
			return $json;
		}

		return $this->services->publication->describe(dashboard: $dashboard, viewerId: $userId) + $json;
	}//end dashboardJson()

	/**
	 * Whether a dashboard has more than one language version, so the page
	 * asks for the resolved variant only when it can differ.
	 *
	 * @param string $uuid The dashboard UUID.
	 *
	 * @return bool True with two or more variants.
	 *
	 * @spec openspec/specs/dashboard-language-content/spec.md
	 * @spec openspec/changes/archive/2026-11-25-dashboard-first-load-from-initial-state/tasks.md#task-1
	 */
	public function hasVariants(string $uuid): bool {
		return count($this->variantsOf(uuid: $uuid)) > 1;
	}//end hasVariants()

	/**
	 * The dashboard's language versions; none without the translation service.
	 *
	 * @param string $uuid The dashboard UUID.
	 *
	 * @return array The DashboardTranslation rows.
	 *
	 * @spec openspec/specs/dashboard-language-content/spec.md
	 */
	private function variantsOf(string $uuid): array {
		if ($this->services->translationService === null || $uuid === '') {
			return [];
		}

		return $this->services->translationService->listVariants(dashboardUuid: $uuid);
	}//end variantsOf()

	/**
	 * The dashboard's languages: the primary and every language it has, the
	 * primary first. A plain widget text is the primary's value (REQ-WTL-002).
	 *
	 * @param string $uuid The dashboard uuid.
	 *
	 * @return array{primaryLanguage: string, availableLanguages: list<string>}
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-primary-language-is-the-primary-variant-req-wtl-002
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) VariantLanguages is a stateless helper of pure functions.
	 */
	public function languages(string $uuid): array {
		return VariantLanguages::fromRows(variants: $this->variantsOf(uuid: $uuid));
	}//end languages()
}//end class

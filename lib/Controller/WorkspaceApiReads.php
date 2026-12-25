<?php

/**
 * WorkspaceApiReads
 *
 * The API reads the workspace view makes right after it mounts (the notice
 * banner, the active dashboard's reactions and personal layer, the first page
 * of every Files widget), answered while the page renders so the page carries
 * them in its initial state instead of the browser asking for each one.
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
 * @spec openspec/changes/archive/2026-11-27-workspace-api-reads-from-initial-state/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use OCA\LaunchPad\Db\Dashboard;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Answers the workspace's first API reads in-process, through the very
 * controller actions the browser would call, so every access check and every
 * payload stays exactly the one the endpoint gives.
 *
 * @spec openspec/changes/archive/2026-11-27-workspace-api-reads-from-initial-state/tasks.md#task-1
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Each read is answered by the
 *     controller action the browser would call; those controllers are the feature.
 */
class WorkspaceApiReads {

	/**
	 * The query of the first page a Files widget asks for
	 * (FilesWidget.vue `contentsParams()` at the root, not appending).
	 */
	public const FILES_FIRST_PAGE = ['currentPath' => '/', 'limit' => 50];

	/**
	 * At most this many Files widgets get their first page carried; the rest
	 * ask, so a crowded dashboard cannot make the page itself slow.
	 */
	public const MAX_FILES_WIDGETS = 4;

	/**
	 * At most this many weather widgets get their reading carried; the rest
	 * ask, so a crowded dashboard cannot make the page itself slow.
	 */
	public const MAX_WEATHER_WIDGETS = 2;

	/**
	 * The widgets whose first read is GET /api/attention/sources: the
	 * attention widget, and the Today hero (`today-first`), whose "First
	 * thing today" card loads the same feed.
	 */
	public const ATTENTION_WIDGET_IDS = ['attention', 'today-first'];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The app container; a controller is
	 *                                      built only when its read is made.
	 * @param LoggerInterface    $logger    Logs a read that failed.
	 *
	 * @spec openspec/changes/archive/2026-11-27-workspace-api-reads-from-initial-state/tasks.md#task-1
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The reads, as `[{path, params, data}]`: `path` below `/apps/launchpad`,
	 * `params` the query the client sends, `data` exactly what the endpoint
	 * answers. A read that is refused, fails or answers anything but 200 is
	 * left out, so the browser asks for it and meets the same answer.
	 *
	 * @param string $userId  The viewer, or '' when nobody is logged in.
	 * @param array  $opening `{dashboard, layout, appPage, visible}`: the Dashboard
	 *                        the page opens on (or null), its serialised placements,
	 *                        whether the address is an app page and, when the page
	 *                        read them, the viewer's visible dashboards. An app page
	 *                        (Marketplace, Reports, Flows) draws no shell and
	 *                        mounts no dashboard, so it carries no reads.
	 *
	 * @return list<array{path: string, params: array<string, mixed>, data: mixed}>|null The reads, or null when none.
	 *
	 * @spec openspec/changes/archive/2026-11-27-workspace-api-reads-from-initial-state/tasks.md#task-1
	 * @spec openspec/changes/widgets-below-first-screen-wait-for-view/specs/widgets/spec.md#requirement-the-widgets-on-the-first-screen-render-in-the-first-pass-req-wdg-047
	 */
	public function firstLoad(string $userId, array $opening): ?array {
		if ($userId === '' || ($opening['appPage'] ?? false) === true) {
			return null;
		}

		$reads = [
			$this->read(
				request: ['path' => '/api/announcements'],
				read: fn (): mixed => $this->container->get(AnnouncementController::class)->index()
			),
			$this->read(
				request: ['path' => '/api/preferences/dismissed-notices'],
				read: fn (): mixed => $this->container->get(PreferencesController::class)->getPreference(key: 'dismissed-notices')
			),
		];

		$dashboard = $opening['dashboard'] ?? null;
		if ($dashboard instanceof Dashboard) {
			$layout = (array)($opening['layout'] ?? []);
			$reads = [
				...$reads,
				...$this->dashboardReads(
					userId: $userId,
					dashboard: $dashboard,
					visible: $opening['visible'] ?? null
				),
				...$this->resolvedReads(dashboard: $dashboard, opening: $opening),
				...$this->filesReads(layout: $layout),
				...$this->widgetReads(userId: $userId, layout: $layout),
			];
		}

		// The announcements' read state: every workspace asks it while it boots.
		$reads[] = $this->read(
			request: ['path' => '/api/announcements/read-state'],
			read: fn (): mixed => $this->container->get(AnnouncementReadController::class)->state()
		);

		$reads = array_values(array_filter($reads, static fn (?array $read): bool => $read !== null));
		if ($reads === []) {
			return null;
		}

		return $reads;
	}//end firstLoad()

	/**
	 * The reads that belong to the dashboard the page opens on: its reactions,
	 * and the viewer's personal layer when somebody else owns it (the
	 * workspace reads it only then).
	 *
	 * @param string     $userId    The viewer.
	 * @param Dashboard  $dashboard The dashboard.
	 * @param array|null $visible   The viewer's visible dashboards, or null to read them.
	 *
	 * @return list<array|null> The reads, null where one was left out.
	 *
	 * @spec openspec/changes/archive/2026-11-27-workspace-api-reads-from-initial-state/tasks.md#task-1
	 */
	private function dashboardReads(string $userId, Dashboard $dashboard, ?array $visible): array {
		$reads = [];
		$uuid = (string)$dashboard->getUuid();
		if ($uuid !== '') {
			$reads[] = $this->read(
				request: ['path' => '/api/dashboards/'.rawurlencode($uuid).'/reactions'],
				read: fn (): mixed => $this->container->get(DashboardReactionApiController::class)->getReactions(uuid: $uuid)
			);
		}

		$dashboardId = (int)$dashboard->getId();
		if ($dashboardId > 0 && $dashboard->getUserId() !== $userId) {
			$reads[] = $this->read(
				request: ['path' => '/api/dashboards/'.$dashboardId.'/personal-layer'],
				read: fn (): mixed => $this->layerRead(dashboardId: $dashboardId, visible: $visible)
			);
		}

		return $reads;
	}//end dashboardReads()

	/**
	 * GET /api/dashboards/{uuid}/resolved, which the workspace asks only for a
	 * dashboard with more than one language version (`hasVariants` in the opening).
	 *
	 * @param Dashboard $dashboard The dashboard.
	 * @param array     $opening   The opening the page renders; see firstLoad().
	 *
	 * @return list<array|null> The read, or none.
	 *
	 * @spec openspec/changes/widgets-below-first-screen-wait-for-view/specs/widgets/spec.md#requirement-the-widgets-on-the-first-screen-render-in-the-first-pass-req-wdg-047
	 */
	private function resolvedReads(Dashboard $dashboard, array $opening): array {
		$uuid = (string)$dashboard->getUuid();
		if ($uuid === '' || ($opening['hasVariants'] ?? false) !== true) {
			return [];
		}

		return [
			$this->read(
				request: ['path' => '/api/dashboards/'.rawurlencode($uuid).'/resolved'],
				read: fn (): mixed => $this->container->get(DashboardTranslationApiController::class)->resolved(uuid: $uuid)
			),
		];
	}//end resolvedReads()

	/**
	 * GET /api/dashboards/{id}/personal-layer, checked against the visible
	 * dashboards the page read: what the endpoint answers, or a 404 when the
	 * viewer may not see the dashboard.
	 *
	 * @param int        $dashboardId The dashboard.
	 * @param array|null $visible     The viewer's visible dashboards, or null to read them.
	 *
	 * @return JSONResponse The answer.
	 *
	 * @spec openspec/changes/archive/2026-11-27-workspace-api-reads-from-initial-state/tasks.md#task-1
	 */
	private function layerRead(int $dashboardId, ?array $visible): JSONResponse {
		$layer = $this->container->get(PersonalLayerApiController::class)->layerFor(dashboardId: $dashboardId, visible: $visible);
		if ($layer === null) {
			return new JSONResponse(['message' => 'dashboard_not_found'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse($layer);
	}//end layerRead()

	/**
	 * The first page of each visible Files widget on the layout.
	 *
	 * @param array $layout The serialised placements.
	 *
	 * @return list<array|null> The reads, null where one was left out.
	 *
	 * @spec openspec/changes/archive/2026-11-27-workspace-api-reads-from-initial-state/tasks.md#task-1
	 */
	private function filesReads(array $layout): array {
		$reads = [];
		foreach ($this->filesPlacementIds(layout: $layout) as $placementId) {
			$reads[] = $this->read(
				request: ['path' => '/api/widgets/files/'.$placementId.'/contents', 'params' => self::FILES_FIRST_PAGE],
				read: fn (): mixed => $this->container->get(FilesWidgetController::class)->contents(
					placementId: $placementId,
					currentPath: self::FILES_FIRST_PAGE['currentPath'],
					limit: self::FILES_FIRST_PAGE['limit']
				)
			);
		}

		return $reads;
	}//end filesReads()

	/**
	 * The ids of the visible Files widgets on the layout, at most
	 * {@see self::MAX_FILES_WIDGETS}.
	 *
	 * @param array $layout The serialised placements.
	 *
	 * @return list<int> The placement ids.
	 *
	 * @spec openspec/changes/archive/2026-11-27-workspace-api-reads-from-initial-state/tasks.md#task-1
	 */
	private function filesPlacementIds(array $layout): array {
		$ids = [];
		foreach ($layout as $placement) {
			if (is_array($placement) === false
				|| ($placement['widgetId'] ?? '') !== 'files'
				|| (int)($placement['isVisible'] ?? 1) !== 1
				|| (int)($placement['id'] ?? 0) <= 0
			) {
				continue;
			}

			$ids[] = (int)$placement['id'];
			if (count($ids) === self::MAX_FILES_WIDGETS) {
				break;
			}
		}

		return $ids;
	}//end filesPlacementIds()

	/**
	 * GET /api/attention/sources, which every attention widget and the Today
	 * hero (its "First thing today" card) ask first, when the dashboard shows
	 * one of them.
	 *
	 * @param array $layout The dashboard's serialised placements.
	 *
	 * @return list<array|null> The read, or none.
	 *
	 * @spec openspec/changes/widgets-below-first-screen-wait-for-view/specs/widgets/spec.md#requirement-the-widgets-on-the-first-screen-render-in-the-first-pass-req-wdg-047
	 */
	private function attentionReads(array $layout): array {
		foreach ($layout as $placement) {
			if (in_array(needle: $placement['widgetId'] ?? null, haystack: self::ATTENTION_WIDGET_IDS, strict: true) === true
				&& (int)($placement['isVisible'] ?? 1) === 1
			) {
				return [
					$this->read(
						request: ['path' => '/api/attention/sources'],
						read: fn (): mixed => $this->container->get(AttentionController::class)->sources()
					),
				];
			}
		}

		return [];
	}//end attentionReads()

	/**
	 * The reads the dashboard's widgets ask while they mount: the attention
	 * sources, the weather readings and the first-screen calendar events.
	 *
	 * @param string $userId The viewer.
	 * @param array  $layout The dashboard's serialised placements.
	 *
	 * @return list<array|null> The reads, null where one was left out.
	 *
	 * @spec openspec/changes/widgets-below-first-screen-wait-for-view/specs/widgets/spec.md#requirement-the-widgets-on-the-first-screen-render-in-the-first-pass-req-wdg-047
	 */
	private function widgetReads(string $userId, array $layout): array {
		return [
			...$this->attentionReads(layout: $layout),
			...$this->weatherReads(layout: $layout),
			...$this->calendarReads(userId: $userId, layout: $layout),
		];
	}//end widgetReads()

	/**
	 * GET /api/widgets/calendar/{placementId}/events of each visible agenda
	 * calendar widget on the first screen, at most
	 * {@see CalendarBootWindows::MAX_CALENDAR_WIDGETS}, with the very window CnCalendarWidget
	 * asks: today 00:00 to the last millisecond of today + daysAhead, in the
	 * user's time zone, written as UTC ISO strings. When the browser's zone
	 * differs from the stored one the key does not match and the browser
	 * simply asks itself.
	 *
	 * @param string $userId The viewer.
	 * @param array  $layout The dashboard's serialised placements.
	 *
	 * @return list<array|null> The reads, null where one was left out.
	 *
	 * @spec openspec/changes/widgets-below-first-screen-wait-for-view/specs/widgets/spec.md#requirement-the-widgets-on-the-first-screen-render-in-the-first-pass-req-wdg-047
	 */
	private function calendarReads(string $userId, array $layout): array {
		$windows = (new CalendarBootWindows(container: $this->container))->forLayout(userId: $userId, layout: $layout);
		$reads = [];
		foreach ($windows as $placementId => $params) {
			$reads[] = $this->read(
				request: ['path' => '/api/widgets/calendar/'.$placementId.'/events', 'params' => $params],
				read: fn (): mixed => $this->container->get(WidgetApiController::class)->calendarEvents(
					placementId: $placementId,
					from: $params['from'],
					to: $params['to']
				)
			);
		}

		return $reads;
	}//end calendarReads()


	/**
	 * GET /api/weather/{placementId} of each visible weather widget on the
	 * layout, at most {@see self::MAX_WEATHER_WIDGETS}: the request has no
	 * query, so the page answers it exactly as the browser would ask it, and
	 * the Workspace no longer waits on one more round trip while it loads.
	 *
	 * @param array $layout The dashboard's serialised placements.
	 *
	 * @return list<array|null> The reads, null where one was left out.
	 *
	 * @spec openspec/changes/archive/2026-11-27-workspace-api-reads-from-initial-state/tasks.md#task-1
	 */
	private function weatherReads(array $layout): array {
		$reads = [];
		foreach ($this->weatherPlacementIds(layout: $layout) as $placementId) {
			$reads[] = $this->read(
				request: ['path' => '/api/weather/'.$placementId],
				read: fn (): mixed => $this->container->get(WeatherController::class)->show(placementId: $placementId)
			);
		}

		return $reads;
	}//end weatherReads()

	/**
	 * The ids of the visible weather widgets on the layout, at most
	 * {@see self::MAX_WEATHER_WIDGETS}, in layout order.
	 *
	 * @param array $layout The serialised placements.
	 *
	 * @return list<int> The placement ids.
	 *
	 * @spec openspec/changes/archive/2026-11-27-workspace-api-reads-from-initial-state/tasks.md#task-1
	 */
	private function weatherPlacementIds(array $layout): array {
		$visible = array_filter($layout, static fn (mixed $placement): bool => self::isVisibleWidget(placement: $placement, widgetId: 'weather'));

		return array_slice(array_map(static fn (array $placement): int => (int)$placement['id'], array_values($visible)), 0, self::MAX_WEATHER_WIDGETS);
	}//end weatherPlacementIds()

	/**
	 * Whether a serialised placement is a visible, stored widget of one type.
	 *
	 * @param mixed  $placement The placement.
	 * @param string $widgetId  The widget type.
	 *
	 * @return bool True when it is.
	 *
	 * @spec openspec/changes/archive/2026-11-27-workspace-api-reads-from-initial-state/tasks.md#task-1
	 */
	private static function isVisibleWidget(mixed $placement, string $widgetId): bool {
		return is_array($placement) === true
			&& ($placement['widgetId'] ?? '') === $widgetId
			&& (int)($placement['isVisible'] ?? 1) === 1
			&& (int)($placement['id'] ?? 0) > 0;
	}//end isVisibleWidget()

	/**
	 * Make one read; keep it only when it answered 200 (see CarriedApiRead).
	 *
	 * @param array{path: string, params?: array<string, mixed>} $request The endpoint below `/apps/launchpad` and the query the client sends.
	 * @param callable(): mixed                                   $read    Calls the controller action.
	 *
	 * @return array{path: string, params: array<string, mixed>, data: mixed}|null The read, or null when left out.
	 *
	 * @spec openspec/changes/archive/2026-11-27-workspace-api-reads-from-initial-state/tasks.md#task-1
	 */
	private function read(array $request, callable $read): ?array {
		return (new CarriedApiRead(logger: $this->logger))->read(request: $request, read: $read);
	}//end read()
}//end class

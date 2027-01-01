<?php

/**
 * PersonalLayerApiController
 *
 * A person's own arrangement of a dashboard somebody else owns
 * (REQ-DWMS-001, REQ-DWMS-002). Three routes:
 *   - GET    /api/dashboards/{dashboardId}/personal-layer
 *   - PUT    /api/dashboards/{dashboardId}/personal-layer
 *   - DELETE /api/dashboards/{dashboardId}/personal-layer   (the reset)
 *
 * Every route reads the caller's own user id from the session and passes it
 * down. No route takes a user id from the request, so one person's
 * arrangement cannot be read or written through another's.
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
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Db\PersonalLayerMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Kernel\Contracts\PersonalLayerServiceInterface;
use OCA\LaunchPad\Service\DashboardService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use stdClass;

/**
 * Read, save and reset a personal dashboard layer.
 *
 * Every method is `#[NoAdminRequired]`: arranging a dashboard for yourself is
 * something any user may do on a dashboard they can already see, and the read
 * of the dashboard is what decides whether they can see it.
 *
 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/specs/dashboards-and-who-may-see-them/spec.md
 */
class PersonalLayerApiController extends Controller {
	use RespondsWithErrors;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param PersonalLayerServiceInterface $layers Applies, saves and resets a layer.
	 * @param PersonalLayerMapper $mapper Reads the layer for the GET.
	 * @param DashboardService $dashboards Decides whether the caller may see it.
	 * @param string|null $userId The acting user ID.
	 * @param WidgetPlacementMapper|null $placements Reads the hidden widgets so the list can name them.
	 */
	public function __construct(
		IRequest $request,
		private readonly PersonalLayerServiceInterface $layers,
		private readonly PersonalLayerMapper $mapper,
		private readonly DashboardService $dashboards,
		private readonly ?string $userId,
		private readonly ?WidgetPlacementMapper $placements = null,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * GET the caller's own layer on one dashboard.
	 *
	 * @param int $dashboardId The dashboard.
	 *
	 * @return JSONResponse The layer, or an empty one.
	 *
	 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/specs/dashboards-and-who-may-see-them/spec.md
	 */
	#[NoAdminRequired]
	public function show(int $dashboardId): JSONResponse {
		$layer = $this->layerFor(dashboardId: $dashboardId);
		if ($layer === null) {
			return $this->failure(message: 'dashboard_not_found', statusCode: Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse($layer);
	}//end show()

	/**
	 * Whether the caller may see the dashboard: it is in the visible
	 * dashboards given, or, without them, the dashboard read answers it.
	 *
	 * @param int        $dashboardId The dashboard.
	 * @param array|null $visible     The caller's visible dashboards, or null.
	 *
	 * @return bool
	 */
	private function mayRead(int $dashboardId, ?array $visible): bool {
		if ($visible === null) {
			return $this->visible(dashboardId: $dashboardId) !== null;
		}

		if ($this->userId === null || $this->userId === '') {
			return false;
		}

		$ids = array_map(static fn (array $entry): int => (int)$entry['dashboard']->getId(), $visible);

		return in_array(needle: $dashboardId, haystack: $ids, strict: true);
	}//end mayRead()

	/**
	 * What GET answers for the caller's layer on one dashboard, or null when
	 * the caller may not see that dashboard. The Workspace page passes the
	 * visible dashboards it read already, so the check reads nothing more.
	 *
	 * @param int        $dashboardId The dashboard.
	 * @param array|null $visible     The caller's visible dashboards as
	 *                                DashboardService::getVisibleToUser()
	 *                                answers them, or null to read them.
	 *
	 * @return array<string, mixed>|null The layer, an empty one, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-27-workspace-api-reads-from-initial-state/tasks.md#task-1
	 */
	public function layerFor(int $dashboardId, ?array $visible=null): ?array {
		if ($this->mayRead(dashboardId: $dashboardId, visible: $visible) === false) {
			return null;
		}

		$layer = $this->mapper->findForUser(userId: (string)$this->userId, dashboardId: $dashboardId);
		if ($layer === null) {
			return self::noLayer(dashboardId: $dashboardId);
		}

		return $layer->jsonSerialize() + [
			'hasLayer' => true,
			'hiddenPlacements' => $this->hiddenPlacements(
				dashboardId: $dashboardId,
				hidden: $layer->hiddenArray()
			),
		];
	}//end layerFor()

	/**
	 * The answer for a person without a layer on the dashboard.
	 *
	 * No layer means this person sees what the owner composed, which is a
	 * state worth answering plainly rather than with a 404. The answer
	 * carries the same keys and the same JSON types as a saved layer, so a
	 * client can read `overrides.<placementId>` and `hidden` without first
	 * branching on `hasLayer`.
	 *
	 * @param int $dashboardId The dashboard id.
	 *
	 * @return array<string, mixed> The empty layer.
	 */
	private static function noLayer(int $dashboardId): array {
		return [
			'id' => null,
			'dashboardId' => $dashboardId,
			'overrides' => new stdClass(),
			'hidden' => [],
			'updatedAt' => null,
			'hasLayer' => false,
			'hiddenPlacements' => [],
		];
	}//end noLayer()

	/**
	 * The placements this person hid, so the "Hidden (n)" list can name
	 * them. Read straight from the dashboard, because the dashboard read
	 * has already taken them out. Only ids in the caller's own layer are
	 * returned, on a dashboard the caller may see (checked by the caller).
	 *
	 * @param int $dashboardId The dashboard.
	 * @param array<int> $hidden The hidden placement ids of the layer.
	 *
	 * @return array<int, array<string, mixed>> Serialised hidden placements.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	private function hiddenPlacements(int $dashboardId, array $hidden): array {
		if ($this->placements === null || $hidden === []) {
			return [];
		}

		$out = [];
		foreach ($this->placements->findByDashboardId(dashboardId: $dashboardId) as $placement) {
			if (in_array((int)$placement->getId(), $hidden, true) === true) {
				$out[] = $placement->jsonSerialize();
			}
		}

		return $out;
	}//end hiddenPlacements()

	/**
	 * PUT the caller's arrangement.
	 *
	 * @param int $dashboardId The dashboard.
	 * @param array<int, array<string, mixed>> $overrides Per placement id, the
	 *                                                    keys they changed.
	 * @param array<int, int> $hidden The placement ids they want hidden.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/specs/dashboards-and-who-may-see-them/spec.md
	 */
	#[NoAdminRequired]
	public function save(int $dashboardId, array $overrides = [], array $hidden = []): JSONResponse {
		$visible = $this->visible(dashboardId: $dashboardId);
		if ($visible === null) {
			return $this->failure(message: 'dashboard_not_found', statusCode: Http::STATUS_NOT_FOUND);
		}

		$saved = $this->layers->save(
			userId: (string)$this->userId,
			dashboardId: $dashboardId,
			arrangement: ['overrides' => $overrides, 'hidden' => $hidden],
			placements: $this->sharedPlacements(dashboardId: $dashboardId, visible: $visible)
		);
		if (isset($saved['error']) === true) {
			// The refusal names the placement, so the message can say which
			// widget the administrator made compulsory.
			return new JSONResponse($saved, Http::STATUS_FORBIDDEN);
		}

		return new JSONResponse($saved);
	}//end save()

	/**
	 * DELETE the caller's layer: the reset.
	 *
	 * @param int $dashboardId The dashboard.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/specs/dashboards-and-who-may-see-them/spec.md
	 */
	#[NoAdminRequired]
	public function reset(int $dashboardId): JSONResponse {
		if ($this->visible(dashboardId: $dashboardId) === null) {
			return $this->failure(message: 'dashboard_not_found', statusCode: Http::STATUS_NOT_FOUND);
		}

		// A reset with no layer is not an error: the caller asked for the
		// owner's arrangement and that is what they have.
		return new JSONResponse(['reset' => $this->layers->reset(userId: (string)$this->userId, dashboardId: $dashboardId)]);
	}//end reset()

	/**
	 * The dashboard's own placements, before the caller's layer. The envelope
	 * the caller reads has their layer applied, so a placement they hid is
	 * not in it; checking a save against that list dropped every placement
	 * still hidden, and "Show again" on one of two brought both back.
	 *
	 * @param int                  $dashboardId The dashboard.
	 * @param array<string, mixed> $visible     The caller's envelope, the fallback.
	 *
	 * @return array<int, mixed> The placements.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	private function sharedPlacements(int $dashboardId, array $visible): array {
		if ($this->placements === null) {
			return (array)($visible['placements'] ?? []);
		}

		return $this->placements->findByDashboardId(dashboardId: $dashboardId);
	}//end sharedPlacements()

	/**
	 * The dashboard envelope when the caller may read it, else null.
	 *
	 * @param int $dashboardId The dashboard.
	 *
	 * @return array<string, mixed>|null
	 */
	private function visible(int $dashboardId): ?array {
		if ($this->userId === null || $this->userId === '') {
			return null;
		}

		return $this->dashboards->getDashboardForUser(dashboardId: $dashboardId, userId: (string)$this->userId);
	}//end visible()
}//end class

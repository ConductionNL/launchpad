<?php

/**
 * WidgetApiController
 *
 * Controller for managing dashboard widgets.
 *
 * @category  Controller
 * @package   OCA\LaunchPad\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Exception\InvalidWidgetContentException;
use OCA\LaunchPad\Exception\QuotaExceededException;
use OCA\LaunchPad\Exception\StalePlacementException;
use OCA\LaunchPad\Exception\TitleWidgetException;
use OCA\LaunchPad\ResponseDefinitions;
use OCA\LaunchPad\Service\CalculatedFields\CalculatedFieldCycleError;
use OCA\LaunchPad\Service\CalculatedFields\CalculatedFieldSources;
use OCA\LaunchPad\Service\CalculatedFields\CalculatedFieldValidationError;
use OCA\LaunchPad\Service\NewsWidgetService;
use OCA\LaunchPad\Service\WidgetPlacementService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * Controller for managing dashboard widgets.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Routes for calendar
 *                                                 events, tiles, and
 *                                                 generic widget CRUD
 *                                                 share this controller.
 *
 * @spec openspec/changes/role-based-content/tasks.md#task-3
 *
 * @SuppressWarnings(PHPMD.StaticAccess) RequestDataExtractor and CalculatedFieldService::sourceKey are
 *                                       pure functions of the request or the placement content.
 *
 * @psalm-import-type LaunchPadPlacement from ResponseDefinitions
 * @psalm-import-type LaunchPadStatusOk from ResponseDefinitions
 */
class WidgetApiController extends Controller {
	use RespondsWithErrors;
	use WidgetContentRefusals;
	use WidgetRequestRefusals;

	/**
	 * Constructor
	 *
	 * @param IRequest          $request The request.
	 * @param WidgetApiSources  $sources The widget, news, calendar and placement services.
	 * @param WidgetApiAccess $access Holds the permissionService and policy.
	 * @param ActorResponses $context Holds the actor, userId and responseHelper.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	public function __construct(
		IRequest $request,
		private readonly WidgetApiSources $sources,
		private readonly WidgetApiAccess $access,
		private readonly ActorResponses $context,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * List all available Nextcloud widgets, filtered by the caller's
	 * role-feature permissions (REQ-RFP-001 / REQ-RFP-003).
	 *
	 * @return JSONResponse The list of available widgets.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-32
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	#[NoAdminRequired]
	public function listAvailable(): JSONResponse {
		$denial = $this->denyListAvailable();
		if ($denial !== null) {
			return $denial;
		}

		$widgets = $this->sources->widgetService->getAvailableWidgets();

		$filter = new AllowedWidgetFilter(roleFeaturePerm: $this->access->policy->roleFeaturePerm, userId: $this->context->userId);

		return $this->context->responseHelper->success(data: $filter->filter(widgets: $widgets));
	}//end listAvailable()

	/**
	 * The caller guard of {@see self::listAvailable()}: no session user
	 * → 401, a denied ADR-023 action → 403; NULL to proceed.
	 *
	 * @return JSONResponse|null The refusal, or NULL.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function denyListAvailable(): ?JSONResponse {
		$user = $this->context->actor->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], \OCP\AppFramework\Http::STATUS_UNAUTHORIZED);
		}

		try {
			$this->context->actor->actionAuth->requireAction($user, 'widget.list-available');
		} catch (\OCP\AppFramework\OCS\OCSForbiddenException) {
			return new JSONResponse(['error' => 'Forbidden'], \OCP\AppFramework\Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end denyListAvailable()

	/**
	 * Get widget items for specified widgets.
	 *
	 * @param array $widgets Array of widget IDs.
	 * @param int $limit Maximum items per widget.
	 *
	 * @return JSONResponse The widget items.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-33
	 * @spec openspec/changes/role-based-content/tasks.md#task-3
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function getItems(
		array $widgets = [],
		int $limit = 7,
	): JSONResponse {
		$refusal = $this->actionRefusal(action: 'widget.get-items');
		if ($refusal !== null) {
			return $refusal;
		}

		// REQ-RFP-001 s.3 / REQ-RFP-006 s.2: deny content requests for
		// widgets the user's role does not permit. Log each denied widget
		// as an audit entry (Task 4). If every requested widget is denied,
		// return HTTP 403 so the caller cannot infer widget existence.
		$deniedWidgets = $this->deniedWidgetIds(widgets: $widgets);

		if (count(value: $deniedWidgets) > 0 && count(value: $widgets) === count(value: $deniedWidgets)) {
			return new JSONResponse(
				data: ['message' => 'Not authorized'],
				statusCode: Http::STATUS_FORBIDDEN
			);
		}

		$allowedWidgets = array_values(
			array: array_filter(
				array: $widgets,
				callback: fn ($widgetId) => in_array(needle: $widgetId, haystack: $deniedWidgets, strict: true) === false
			)
		);

		return $this->context->responseHelper->success(
			data: $this->sources->widgetService->getWidgetItems(
				userId: $this->context->userId,
				widgetIds: $allowedWidgets,
				limit: $limit
			)
		);
	}//end getItems()

	/**
	 * Add a widget to a dashboard.
	 *
	 * @param int $dashboardId Dashboard ID.
	 * @param string $widgetId Widget ID.
	 * @param int $gridX Grid X position.
	 * @param int $gridY Grid Y position.
	 * @param int $gridWidth Grid width.
	 * @param int $gridHeight Grid height.
	 *
	 * @return JSONResponse The created widget placement.
	 *
	 * @psalm-return JSONResponse<Http::STATUS_CREATED, LaunchPadPlacement, array<string, mixed>>|
	 *     JSONResponse<Http::STATUS_*, array<string, mixed>, array<string, mixed>>
	 * @openapi-stability public
	 * @spec openspec/specs/rest-api-reference/spec.md
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-34
	 */
	#[NoAdminRequired]
	public function addWidget(
		int $dashboardId,
		?string $widgetId = null,
		int $gridX = 0,
		int $gridY = 0,
		int $gridWidth = 4,
		int $gridHeight = 4,
	): JSONResponse {
		$denial = $this->denyAddWidget(
			dashboardId: $dashboardId,
			widgetId: $widgetId
		);
		if ($denial !== null) {
			return $denial;
		}

		// REQ-CONT-006: reject deeply-nested container payloads BEFORE
		// touching the placement mapper so no rows are inserted on a
		// depth violation. Tolerant of non-container payloads (no-op
		// when the request carries no `content.placements[]` blob).
		$contentParam = $this->request->getParam(key: 'content');
		$depthDenial = $this->denyContainerDepth(content: $contentParam);
		if ($depthDenial !== null) {
			return $depthDenial;
		}

		$layout = [
			'gridX'        => $gridX,
			'gridY'        => $gridY,
			'gridWidth'    => $gridWidth,
			'gridHeight'   => $gridHeight,
			'content'      => self::contentToPersist(content: $contentParam),
			'isCompulsory' => $this->compulsoryFlag(
				dashboardId: $dashboardId,
				requested: $this->request->getParam(key: 'isCompulsory')
			),
		];

		return $this->createPlacement(
			create: fn (): object => $this->sources->widgetService->addWidget(
				dashboardId: $dashboardId,
				widgetId: (string)$widgetId,
				layout: $layout
			)
		);
	}//end addWidget()

	/**
	 * The compulsory flag a new widget gets: what the request's
	 * `isCompulsory` asks for when a Nextcloud admin adds it to an admin
	 * template (REQ-TMPL-007), else 0.
	 *
	 * @param int   $dashboardId The dashboard ID.
	 * @param mixed $requested   The request's `isCompulsory`.
	 *
	 * @return int 1 or 0.
	 *
	 * @spec openspec/specs/admin-templates/spec.md#requirement-template-widget-management-req-tmpl-007
	 */
	private function compulsoryFlag(int $dashboardId, mixed $requested): int {
		if (in_array(needle: $requested, haystack: [1, '1', true], strict: true) === false) {
			return 0;
		}

		return (int)$this->access->permissionService->mayPlaceCompulsory(
			userId: (string)$this->context->userId,
			dashboardId: $dashboardId
		);
	}//end compulsoryFlag()

	/**
	 * The per-type content payload to persist with a new widget.
	 *
	 * Registry-driven custom widgets carry their config here — `label`,
	 * `text`, `image`, etc. Tolerant of legacy callers that send only
	 * `widgetId` and grid coords with no content blob: the content stays
	 * null and PlacementService leaves the column NULL.
	 *
	 * @param mixed $content The request's `content` parameter.
	 *
	 * @return array<string, mixed>|null The content, or null.
	 */
	private static function contentToPersist(mixed $content): ?array {
		if (is_array($content) === true) {
			return $content;
		}

		return null;
	}//end contentToPersist()

	/**
	 * Create a placement and answer 201 with it, mapping the widget quota
	 * to 409 and any other failure to the generic error.
	 *
	 * @param callable(): object $create Creates the placement.
	 *
	 * @return JSONResponse The placement, or the error.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function createPlacement(callable $create): JSONResponse {
		try {
			return $this->context->responseHelper->success(
				data: $create()->jsonSerialize(),
				statusCode: Http::STATUS_CREATED
			);
		} catch (QuotaExceededException $e) {
			// Dashboard-quota-limits REQ-QUOTA-003: the dashboard is at the
			// widget limit (tiles are placements too) — HTTP 409 with the
			// structured body.
			return $this->context->responseHelper->quotaExceeded(exception: $e);
		} catch (InvalidWidgetContentException $e) {
			return self::invalidContentResponse(exception: $e);
		} catch (TitleWidgetException $e) {
			return self::titleConflictResponse(exception: $e);
		} catch (\Exception $e) {
			return $this->context->responseHelper->error(exception: $e);
		}//end try
	}//end createPlacement()

	/**
	 * Resolve the guard chain for {@see self::addWidget()}.
	 *
	 * Returns the JSONResponse that must be sent when the request is
	 * refused, or NULL when every guard passes and the caller may
	 * proceed. Extracted so `addWidget()` reads as "guard, validate
	 * payload, persist" rather than a flat run of early returns.
	 *
	 * Order is load-bearing: authentication first, then the
	 * action-level authorisation (which throws), then payload
	 * validation, then the two per-object permission checks.
	 *
	 * @param int $dashboardId Dashboard ID.
	 * @param string|null $widgetId Widget ID from the request body.
	 *
	 * @return JSONResponse|NULL The refusal, or NULL to proceed.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-34
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function denyAddWidget(int $dashboardId, ?string $widgetId): ?JSONResponse {
		$user = $this->context->actor->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], \OCP\AppFramework\Http::STATUS_UNAUTHORIZED);
		}

		$this->context->actor->actionAuth->requireAction($user, 'widget.add-widget');

		if ($this->context->userId === null) {
			return $this->context->responseHelper->unauthorized();
		}

		return $this->denyWidgetChoice(dashboardId: $dashboardId, widgetId: $widgetId);
	}//end denyAddWidget()

	/**
	 * Refuse a widget the request does not name, or one the user may not
	 * add to this dashboard.
	 *
	 * Validate the widgetId parameter explicitly so a missing /
	 * empty value returns 400 rather than letting PHP's TypeError
	 * bubble up to a 500. The route declared `string $widgetId`
	 * (non-nullable) before — Newman's drift test sends a body
	 * without the field and used to crash the dispatcher.
	 *
	 * @param int         $dashboardId The dashboard ID.
	 * @param string|null $widgetId    The widget type ID.
	 *
	 * @return JSONResponse|null The refusal, or NULL to proceed.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function denyWidgetChoice(int $dashboardId, ?string $widgetId): ?JSONResponse {
		if (self::isBlankId(id: $widgetId) === true) {
			return $this->context->responseHelper->error(
				exception: new InvalidArgumentException(
					'Missing required field: widgetId'
				),
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		if ($this->mayAddWidget(dashboardId: $dashboardId, widgetId: (string)$widgetId) === false) {
			return $this->context->responseHelper->forbidden(
				message: $this->access->permissionService->widgetRefusal(userId: (string)$this->context->userId, dashboardId: $dashboardId)
			);
		}

		return null;
	}//end denyWidgetChoice()

	/**
	 * Whether an id is missing or empty.
	 *
	 * @param string|null $id The id.
	 *
	 * @return bool True when blank.
	 */
	private static function isBlankId(?string $id): bool {
		return $id === null || $id === '';
	}//end isBlankId()

	/**
	 * Whether the user may add this widget to this dashboard: the
	 * dashboard permission, then the role-feature profile.
	 *
	 * REQ-RFP-001 / REQ-RFP-003: a user may only add a widget that their
	 * role-feature-permission profile permits. `isWidgetAllowed` returns
	 * `true` when no restriction is configured (null allowed set), so
	 * unconfigured deployments are unaffected.
	 *
	 * @param int    $dashboardId The dashboard ID.
	 * @param string $widgetId    The widget type ID.
	 *
	 * @return bool True when both permit it.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function mayAddWidget(int $dashboardId, string $widgetId): bool {
		return $this->access->permissionService->canAddWidget(
			userId: $this->context->userId,
			dashboardId: $dashboardId
		) !== false
			&& $this->access->policy->roleFeaturePerm->isWidgetAllowed(
				userId: $this->context->userId,
				widgetId: $widgetId
			) !== false;
	}//end mayAddWidget()

	/**
	 * Add a tile to a dashboard.
	 *
	 * @param int $dashboardId Dashboard ID.
	 *
	 * @return JSONResponse The created tile placement.
	 *
	 * @psalm-return JSONResponse<Http::STATUS_CREATED, LaunchPadPlacement, array<string, mixed>>|
	 *     JSONResponse<Http::STATUS_*, array<string, mixed>, array<string, mixed>>
	 * @openapi-stability public
	 * @spec openspec/specs/rest-api-reference/spec.md
	 * @spec openspec/specs/widgets/spec.md
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	#[NoAdminRequired]
	public function addTile(int $dashboardId): JSONResponse {
		$user = $this->context->actor->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], \OCP\AppFramework\Http::STATUS_UNAUTHORIZED);
		}

		$this->context->actor->actionAuth->requireAction($user, 'widget.add-tile');

		if ($this->context->userId === null) {
			return $this->context->responseHelper->unauthorized();
		}

		if ($this->mayAddTo(dashboardId: $dashboardId) === false) {
			return $this->context->responseHelper->forbidden();
		}

		return $this->createPlacement(
			create: fn (): object => $this->addTileFromRequest(dashboardId: $dashboardId)
		);
	}//end addTile()

	/**
	 * Whether the user may add widgets or tiles to a dashboard.
	 *
	 * @param int $dashboardId The dashboard ID.
	 *
	 * @return bool True when allowed.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function mayAddTo(int $dashboardId): bool {
		return $this->access->permissionService->canAddWidget(
			userId: $this->context->userId,
			dashboardId: $dashboardId
		) !== false;
	}//end mayAddTo()

	/**
	 * Add the tile the request describes to a dashboard.
	 *
	 * @param int $dashboardId The dashboard ID.
	 *
	 * @return object The created placement.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RequestDataExtractor is a stateless helper of pure functions.
	 */
	private function addTileFromRequest(int $dashboardId): object {
		$tileData = (new RequestDataExtractor())->extractTileData(
			request: $this->request
		);
		// A program, remote-desktop or sso tile carries its settings in
		// content, checked with the link type on create (launcher-tile-launch-types).
		$content = $this->request->getParam(key: 'content');
		if (is_array($content) === true) {
			$tileData['content'] = $content;
		}

		return $this->sources->widgetService->addTileFromArray(
			dashboardId: $dashboardId,
			tileData: $tileData
		);
	}//end addTileFromRequest()

	/**
	 * Update a widget placement.
	 *
	 * @param int $placementId The placement ID.
	 *
	 * @return JSONResponse The updated widget placement.
	 *
	 * @psalm-return JSONResponse<Http::STATUS_OK, LaunchPadPlacement, array<string, mixed>>|
	 *     JSONResponse<Http::STATUS_*, array<string, mixed>, array<string, mixed>>
	 * @openapi-stability public
	 * @spec openspec/specs/rest-api-reference/spec.md
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-35
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	#[NoAdminRequired]
	public function updatePlacement(int $placementId): JSONResponse {
		return (new PlacementUpdateEndpoint(request: $this->request, sources: $this->sources, access: $this->access, context: $this->context))
			->update(placementId: $placementId);
	}//end updatePlacement()

	/**
	 * Remove a widget placement.
	 *
	 * @param int $placementId The placement ID.
	 *
	 * @return JSONResponse The removal confirmation.
	 *
	 * @psalm-return JSONResponse<Http::STATUS_OK, LaunchPadStatusOk, array<string, mixed>>|
	 *     JSONResponse<Http::STATUS_*, array<string, mixed>, array<string, mixed>>
	 * @openapi-stability public
	 * @spec openspec/specs/rest-api-reference/spec.md
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-36
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	#[NoAdminRequired]
	public function removePlacement(int $placementId): JSONResponse {
		return (new PlacementRemovalEndpoint(sources: $this->sources, access: $this->access, context: $this->context))
			->remove(placementId: $placementId);
	}//end removePlacement()

	/**
	 * Fetch merged news widget items for a placement (REQ-NEWS-003).
	 *
	 * Validates the caller, clamps the limit, and delegates to
	 * {@see NewsWidgetService::getItemsForPlacement()}. The response
	 * shape is `{items: array, feedsFailed: int, failedUrls: array}`
	 * — the placement-level metadata filter is applied server-side
	 * (REQ-NEWS-007), and a placement that fails the filter responds
	 * with an empty items array (no HTTP fetch occurs).
	 *
	 * @param integer $placementId Placement entity id.
	 * @param integer|null $limit Optional caller cap (default 10,
	 *                            rejected when outside [1, 50]).
	 *
	 * @psalm-param int<min, max>|null $limit Unbounded for Nextcloud's
	 *                            dispatcher, which otherwise answers a
	 *                            `limit` below 1 with a 500 before the
	 *                            controller can answer 400.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/widgets/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function newsItems(int $placementId, ?int $limit = 10): JSONResponse {
		return (new WidgetDataEndpoints(sources: $this->sources, access: $this->access, context: $this->context))
			->newsItems(placementId: $placementId, limit: $limit);
	}//end newsItems()

	/**
	 * The requested widgets the user's role does not permit, each logged as an audit entry.
	 *
	 * REQ-RFP-001 s.3 / REQ-RFP-006 s.2 (Task 4).
	 *
	 * @param array<int, mixed> $widgets The requested widget IDs.
	 *
	 * @return array<int, mixed> The denied widget IDs, in request order.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function deniedWidgetIds(array $widgets): array {
		$deniedWidgets = [];
		foreach ($widgets as $widgetId) {
			if ($this->access->policy->roleFeaturePerm->isWidgetAllowed(
				userId: (string)$this->context->userId,
				widgetId: (string)$widgetId
			) === false
			) {
				$deniedWidgets[] = $widgetId;
				$this->access->policy->logger->warning(
					message: 'role_permission_denied',
					context: [
						'userId' => $this->context->userId,
						'widgetId' => $widgetId,
						'timestamp' => (new DateTimeImmutable())->format(format: DateTimeInterface::ATOM),
						'reason' => 'role_permission_denied',
						'app' => Application::APP_ID,
					]
				);
			}//end if
		}//end foreach

		return $deniedWidgets;
	}//end deniedWidgetIds()

	/**
	 * Calendar events of a placement inside the range (REQ-CAL-003).
	 *
	 * @param int    $placementId The placement ID.
	 * @param string $from        ISO 8601 start.
	 * @param string $to          ISO 8601 end.
	 *
	 * @return JSONResponse The aggregated events payload.
	 *
	 * @spec openspec/specs/widgets/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function calendarEvents(
		int $placementId,
		string $from = '',
		string $to = '',
	): JSONResponse {
		return (new WidgetDataEndpoints(sources: $this->sources, access: $this->access, context: $this->context))
			->events(placementId: $placementId, from: $from, to: $to);
	}//end calendarEvents()

	/**
	 * The user's internal calendars for the calendar widget's config form (REQ-CAL-002).
	 *
	 * @return JSONResponse The user's calendars, or 401 when unauthenticated.
	 *
	 * @spec openspec/specs/calendar-widget/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function calendars(): JSONResponse {
		return $this->dataEndpoints()->calendars();
	}//end calendars()

	/**
	 * The news and calendar widgets' endpoints over this controller's collaborators.
	 *
	 * @return WidgetDataEndpoints The data endpoints.
	 */
	private function dataEndpoints(): WidgetDataEndpoints {
		return new WidgetDataEndpoints(sources: $this->sources, access: $this->access, context: $this->context);
	}//end dataEndpoints()
}//end class

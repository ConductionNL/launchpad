<?php

/**
 * AnalyticsController
 *
 * Admin-only HTTP entry points for the dashboard view-analytics
 * capability (REQ-ANLT-006..010). Exposes four endpoints:
 *   - `GET /api/admin/analytics/dashboards/top` — top-N dashboards
 *     by view count for the supplied period.
 *   - `GET /api/admin/analytics/dashboards/{uuid}` — daily
 *     breakdown for one dashboard.
 *   - `GET /api/admin/analytics/summary` — instance-wide totals +
 *     top-5.
 *   - `GET /api/admin/analytics/export` — CSV export download.
 *   - `GET|PUT /api/admin/analytics/retention` — the retention window
 *     in days (REQ-ANLT-009, the Retention card of board LpAdminAnalytics).
 *
 * Every endpoint applies a runtime admin guard via
 * {@see \OCP\IGroupManager::isAdmin()} — the framework attribute is
 * `#[NoAdminRequired]` because the in-body check is the actual
 * authorization point (gate-semantic-auth).
 *
 * @category  Controller
 * @package   OCA\LaunchPad\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use InvalidArgumentException;
use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Kernel\Contracts\AnalyticsServiceInterface;
use OCA\LaunchPad\Service\ActionAuthService;
use OCA\LaunchPad\Service\AnalyticsService;
use OCA\LaunchPad\Settings\LaunchPadAdmin;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

/**
 * Admin-only controller for dashboard view-analytics endpoints.
 *
 * @spec openspec/changes/archive/2026-05-02-dashboard-view-analytics/tasks.md
 */
class AnalyticsController extends Controller {
	use RespondsWithErrors;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The HTTP request.
	 * @param AnalyticsServiceInterface $analyticsService The analytics reporting service.
	 * @param ActionAuthService $actionAuth ADR-023 action authorization.
	 * @param AnalyticsContext $context Holds the userSession and responseHelper.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	public function __construct(
		IRequest $request,
		private readonly AnalyticsServiceInterface $analyticsService,
		private readonly ActionAuthService $actionAuth,
		private readonly AnalyticsContext $context,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Handle `GET /api/admin/analytics/dashboards/top` (REQ-ANLT-006).
	 *
	 * @param string $period The period string (`7d`, `30d`, `90d`).
	 * @param int $limit Maximum rows.
	 *
	 * @return JSONResponse The response.
	 *
	 * @spec openspec/specs/dashboard-view-analytics/spec.md
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	#[AuthorizedAdminSetting(LaunchPadAdmin::class)]
	public function topDashboards(
		string $period = '30d',
		int $limit = 10,
	): JSONResponse {
		$refusal = $this->actionRefusal(action: 'analytics.top-dashboards');
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$rows = $this->analyticsService->getTopDashboards(
				period: $period,
				limit: $limit
			);
		} catch (InvalidArgumentException $e) {
			return $this->badRequestWithCode(code: 'invalid_period', message: $e->getMessage());
		}

		return $this->context->responseHelper->success(data: $rows);
	}//end topDashboards()

	/**
	 * Handle `GET /api/admin/analytics/dashboards/{uuid}`
	 * (REQ-ANLT-007).
	 *
	 * @param string $uuid The dashboard UUID from the URL.
	 * @param string $period The period string.
	 *
	 * @return JSONResponse The response.
	 *
	 * @spec openspec/specs/dashboard-view-analytics/spec.md
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	#[AuthorizedAdminSetting(LaunchPadAdmin::class)]
	public function dashboardDetail(
		string $uuid,
		string $period = '30d',
	): JSONResponse {
		$refusal = $this->actionRefusal(action: 'analytics.dashboard-detail');
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$rows = $this->analyticsService->getDashboardDetail(
				dashboardUuid: $uuid,
				period: $period
			);
		} catch (DoesNotExistException) {
			return $this->errorCode(code: 'not_found', statusCode: Http::STATUS_NOT_FOUND);
		} catch (InvalidArgumentException $e) {
			return $this->badRequestWithCode(code: 'invalid_period', message: $e->getMessage());
		}//end try

		return $this->context->responseHelper->success(data: $rows);
	}//end dashboardDetail()

	/**
	 * Handle `GET /api/admin/analytics/summary` (REQ-ANLT-008).
	 *
	 * @param string $period The period string.
	 *
	 * @return JSONResponse The response.
	 *
	 * @spec openspec/specs/dashboard-view-analytics/spec.md
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	#[AuthorizedAdminSetting(LaunchPadAdmin::class)]
	public function instanceSummary(string $period = '30d'): JSONResponse {
		$refusal = $this->actionRefusal(action: 'analytics.instance-summary');
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$summary = $this->analyticsService->getInstanceSummary(
				period: $period
			);
		} catch (InvalidArgumentException $e) {
			return $this->badRequestWithCode(code: 'invalid_period', message: $e->getMessage());
		}

		return $this->context->responseHelper->success(data: $summary);
	}//end instanceSummary()

	/**
	 * Handle `GET /api/admin/analytics/export` (REQ-ANLT-010).
	 *
	 * Returns a `text/csv` attachment with the filename
	 * `dashboard-analytics-YYYY-MM-DD.csv` (today's UTC date).
	 *
	 * @param string $period The period string.
	 *
	 * @return Response The CSV download response or a JSON error
	 *                  envelope.
	 *
	 * @spec openspec/specs/dashboard-view-analytics/spec.md
	 */
	#[AuthorizedAdminSetting(LaunchPadAdmin::class)]
	public function exportCsv(string $period = '30d'): Response {
		$refusal = $this->actionRefusal(action: 'analytics.export-csv');
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$csv = $this->analyticsService->generateCsvExport(
				period: $period
			);
		} catch (InvalidArgumentException $e) {
			return $this->badRequestWithCode(code: 'invalid_period', message: $e->getMessage());
		}

		return new DataDownloadResponse(
			data: $csv,
			filename: $this->analyticsService->csvExportFilename(),
			contentType: 'text/csv'
		);
	}//end exportCsv()

	/**
	 * Handle `GET /api/admin/analytics/retention` (REQ-ANLT-009): the
	 * retention window and its bounds.
	 *
	 * @return JSONResponse The response.
	 *
	 * @spec openspec/specs/dashboard-view-analytics/spec.md#requirement-req-anlt-009-analytics-data-retention-and-purge
	 */
	#[AuthorizedAdminSetting(LaunchPadAdmin::class)]
	public function retention(): JSONResponse {
		$refusal = $this->actionRefusal(action: 'analytics.get-retention');
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->context->responseHelper->success(data: $this->retentionBody());
	}//end retention()

	/**
	 * Handle `PUT /api/admin/analytics/retention` (REQ-ANLT-009): store a
	 * retention window, clamped into its bounds.
	 *
	 * @param int $days The proposed retention window in days.
	 *
	 * @return JSONResponse The response, with the stored value.
	 *
	 * @spec openspec/specs/dashboard-view-analytics/spec.md#requirement-req-anlt-009-analytics-data-retention-and-purge
	 */
	#[AuthorizedAdminSetting(LaunchPadAdmin::class)]
	public function updateRetention(int $days): JSONResponse {
		$refusal = $this->actionRefusal(action: 'analytics.set-retention');
		if ($refusal !== null) {
			return $refusal;
		}

		$this->analyticsService->setRetentionDays(days: $days);

		return $this->context->responseHelper->success(data: $this->retentionBody());
	}//end updateRetention()

	/**
	 * The retention answer: the effective window and its bounds.
	 *
	 * @return array{days: int, min: int, max: int} The body.
	 *
	 * @spec openspec/specs/dashboard-view-analytics/spec.md#requirement-req-anlt-009-analytics-data-retention-and-purge
	 */
	private function retentionBody(): array {
		return [
			'days' => $this->analyticsService->getRetentionDays(),
			'min'  => AnalyticsService::MIN_RETENTION_DAYS,
			'max'  => AnalyticsService::MAX_RETENTION_DAYS,
		];
	}//end retentionBody()

	/**
	 * The caller guard: no session user → 401, a denied ADR-023 action → 403; NULL to proceed.
	 *
	 * @param string $action The action identifier to require.
	 *
	 * @return JSONResponse|null The refusal, or NULL.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function actionRefusal(string $action): ?JSONResponse {
		$check = new SessionActionCheck(userSession: $this->context->userSession, actionAuth: $this->actionAuth);
		return $check->refusal(action: $action);
	}//end actionRefusal()
}//end class

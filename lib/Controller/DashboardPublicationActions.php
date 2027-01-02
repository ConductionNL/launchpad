<?php

/**
 * DashboardPublicationActions
 *
 * The publication and schedule helpers of DashboardApiController: the publication runner, the schedule steps and the error mapping.
 *
 * @category Controller
 * @package  OCA\LaunchPad\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use InvalidArgumentException;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Exception\PersonalDashboardsDisabledException;
use OCA\LaunchPad\Service\DashboardService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Helpers behind the publish, unpublish and schedule endpoints.
 *
 * The using class is a controller holding `$this->services`, `$this->context`,
 * `dashboardResponse()` and using RespondsWithErrors.
 */
trait DashboardPublicationActions {
	/**
	 * The 403 answer when personal dashboards are switched off.
	 *
	 * @param PersonalDashboardsDisabledException $exception The refusal.
	 *
	 * @return JSONResponse The error envelope.
	 */
	private function personalDashboardsDisabled(PersonalDashboardsDisabledException $exception): JSONResponse {
		return new JSONResponse(
			data: [
				'status' => 'error',
				'error' => $exception->getErrorCode(),
				'message' => $exception->getMessage(),
			],
			statusCode: Http::STATUS_FORBIDDEN
		);
	}//end personalDashboardsDisabled()

	/**
	 * Run a publication change and answer with the dashboard, 404 when unknown,
	 * or the mapped publication error.
	 *
	 * @param \Closure $operation Runs the change and returns the updated dashboard.
	 *
	 * @return JSONResponse The response.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function publicationResponse(\Closure $operation): JSONResponse {
		try {
			return $this->dashboardResponse(dashboard: $operation());
		} catch (DoesNotExistException) {
			return $this->errorCode(code: 'not_found', statusCode: Http::STATUS_NOT_FOUND);
		} catch (\Exception $e) {
			return $this->mapPublicationError(exception: $e);
		}//end try
	}//end publicationResponse()

	/**
	 * Refuse a schedule without any time, then schedule.
	 *
	 * @param DashboardScheduleRequest $request The dashboard and its times.
	 *
	 * @return JSONResponse The updated dashboard payload, or the refusal.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function scheduleDated(DashboardScheduleRequest $request): JSONResponse {
		// A take-down time alone is a valid schedule (REQ-SCHEDUI-002).
		if ($this->isBlank(value: $request->publishAt) === true && $this->isBlank(value: $request->unpublishAt) === true) {
			return $this->context->responseHelper->invalidArgument(message: DashboardService::ERR_SCHEDULE_PAST_DATE);
		}

		return $this->scheduled(request: $request);
	}//end scheduleDated()

	/**
	 * Schedule the dashboard and answer with it, mapping the service's
	 * refusals to their responses.
	 *
	 * @param DashboardScheduleRequest $request The dashboard and its times.
	 *
	 * @return JSONResponse The updated dashboard payload, or the error.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function scheduled(DashboardScheduleRequest $request): JSONResponse {
		try {
			return $this->dashboardResponse(dashboard: $this->scheduleFor(request: $request));
		} catch (DoesNotExistException) {
			return $this->errorCode(code: 'not_found', statusCode: Http::STATUS_NOT_FOUND);
		} catch (InvalidArgumentException $e) {
			return $this->context->responseHelper->invalidArgument(message: $e->getMessage());
		} catch (\Exception $e) {
			return $this->mapPublicationError(exception: $e);
		}//end try
	}//end scheduled()

	/**
	 * Schedule the dashboard on behalf of the signed-in user.
	 *
	 * @param DashboardScheduleRequest $request The dashboard and its times.
	 *
	 * @return Dashboard The scheduled dashboard.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function scheduleFor(DashboardScheduleRequest $request): Dashboard {
		return $this->services->dashboardService->schedule(
			uuid: $request->uuid,
			publishAt: $request->publishAt,
			userId: $this->context->userId,
			unpublishAt: $request->unpublishAt
		);
	}//end scheduleFor()

	/**
	 * Whether a request value is missing or empty.
	 *
	 * @param string|null $value The request value.
	 *
	 * @return bool True for null or an empty string.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	private function isBlank(?string $value): bool {
		return $value === null || $value === '';
	}//end isBlank()

	/**
	 * Map publication-related service exceptions onto the right HTTP
	 * status. REQ-DASH-032..034.
	 *
	 * The service raises `Exception` with the sentinel message
	 * {@see DashboardService::ERR_FORBIDDEN_NOT_OWNER_OR_ADMIN} when
	 * the actor is not allowed; everything else falls through to the
	 * generic $this->context->responseHelper->error path.
	 *
	 * @param \Exception $exception The thrown exception.
	 *
	 * @return JSONResponse The mapped error envelope.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function mapPublicationError(\Exception $exception): JSONResponse {
		if ($exception->getMessage() === DashboardService::ERR_FORBIDDEN_NOT_OWNER_OR_ADMIN
		) {
			return $this->context->responseHelper->forbidden(
				message: DashboardService::ERR_FORBIDDEN_NOT_OWNER_OR_ADMIN
			);
		}

		if ($exception instanceof InvalidArgumentException) {
			return $this->context->responseHelper->invalidArgument(message: $exception->getMessage());
		}

		return $this->context->responseHelper->error(exception: $exception);
	}//end mapPublicationError()
}

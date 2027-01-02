<?php

/**
 * DashboardForkActions
 *
 * The fork helpers of DashboardApiController: the fork call and the answers for a created fork or a refused one.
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

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Exception\PersonalDashboardsDisabledException;
use OCA\LaunchPad\Exception\QuotaExceededException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Helpers behind the fork endpoint.
 *
 * The using class is a controller holding `$this->services`, `$this->access`
 * and `$this->context`, and using RespondsWithErrors.
 */
trait DashboardForkActions {
	/**
	 * Fork a dashboard for the signed-in user and answer 201, or map the
	 * failure to its response.
	 *
	 * @param string      $uuid The source dashboard UUID.
	 * @param string|null $name Optional name for the copy.
	 *
	 * @return JSONResponse The fork, or the error.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function forkFor(string $uuid, ?string $name): JSONResponse {
		try {
			$fork = $this->services->dashboardService->forkAsPersonal(
				userId: $this->context->userId,
				sourceUuid: $uuid,
				name: $name
			);

			return self::forkCreated(fork: $fork);
		} catch (\Throwable $t) {
			return $this->forkFailure(throwable: $t);
		}
	}//end forkFor()

	/**
	 * Answer 201 with a fork.
	 *
	 * @param Dashboard $fork The personal copy.
	 *
	 * @return JSONResponse The response.
	 */
	private static function forkCreated(Dashboard $fork): JSONResponse {
		return new JSONResponse(
			data: [
				'status' => 'success',
				'dashboard' => $fork->jsonSerialize(),
			],
			statusCode: Http::STATUS_CREATED
		);
	}//end forkCreated()

	/**
	 * Map a failed fork to its response.
	 *
	 * Personal dashboards switched off answer 403; dashboard-quota-limits
	 * REQ-QUOTA-002: a fork is bound by the per-user dashboard quota —
	 * HTTP 409 with the structured body; REQ-DASH-020: a source that is
	 * not visible answers 404 without leaking existence (the canonical
	 * message rather than the exception detail); anything else is
	 * logged and answered with a stable, generic envelope (REQ-DASH-021
	 * + ADR-005).
	 *
	 * @param \Throwable $throwable What the fork threw.
	 *
	 * @return JSONResponse The error response.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function forkFailure(\Throwable $throwable): JSONResponse {
		return match (true) {
			$throwable instanceof PersonalDashboardsDisabledException => $this->personalDashboardsDisabled(exception: $throwable),
			$throwable instanceof QuotaExceededException => $this->context->responseHelper->quotaExceeded(exception: $throwable),
			$throwable instanceof DoesNotExistException => $this->errorCode(code: 'not_found', statusCode: Http::STATUS_NOT_FOUND),
			default => $this->internalForkError(throwable: $throwable),
		};
	}//end forkFailure()

	/**
	 * Log the real cause of a failed fork and answer 500 with the generic
	 * envelope.
	 *
	 * @param \Throwable $throwable What the fork threw.
	 *
	 * @return JSONResponse The 500 response.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function internalForkError(\Throwable $throwable): JSONResponse {
		$this->access->history->logger->error(
			message: 'launchpad: fork failed for user {user}: {message}',
			context: [
				'user' => $this->context->userId,
				'message' => $throwable->getMessage(),
			]
		);

		return new JSONResponse(
			data: ['status' => 'error', 'error' => 'internal_error', 'message' => 'An unexpected error occurred'],
			statusCode: Http::STATUS_INTERNAL_SERVER_ERROR
		);
	}//end internalForkError()
}

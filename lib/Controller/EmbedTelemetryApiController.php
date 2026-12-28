<?php

/**
 * EmbedTelemetryApiController
 *
 * The admin switch for embed usage telemetry (REQ-EMB-009): read whether
 * usage is collected, and turn collection on or off. Admin-only: the
 * admin-setting attribute plus the request guard.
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
use OCA\LaunchPad\Service\Embed\UsageTelemetryService;
use OCA\LaunchPad\Service\RequestGuard;
use OCA\LaunchPad\Settings\LaunchPadAdmin;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use RuntimeException;

/**
 * Admin endpoints for the embed usage telemetry switch.
 *
 * @spec openspec/changes/embedded-analytics/tasks.md#task-30
 */
class EmbedTelemetryApiController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest              $request   The request.
	 * @param UsageTelemetryService $telemetry The telemetry switch.
	 * @param RequestGuard          $guard     The admin check.
	 */
	public function __construct(
		IRequest $request,
		private readonly UsageTelemetryService $telemetry,
		private readonly RequestGuard $guard,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Whether embed usage telemetry is collected.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/embedded-analytics/tasks.md#task-30
	 */
	#[AuthorizedAdminSetting(LaunchPadAdmin::class)]
	public function show(): JSONResponse {
		$admin = $this->guard->adminId();
		if ($admin instanceof JSONResponse) {
			return $admin;
		}

		return $this->unlessUnavailable(action: fn (): JSONResponse => new JSONResponse(data: ['enabled' => $this->telemetry->isEnabled()]));
	}//end show()

	/**
	 * Turn embed usage telemetry on or off.
	 *
	 * @param bool $enabled Whether to collect.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/embedded-analytics/tasks.md#task-30
	 */
	#[AuthorizedAdminSetting(LaunchPadAdmin::class)]
	public function update(bool $enabled): JSONResponse {
		$admin = $this->guard->adminId();
		if ($admin instanceof JSONResponse) {
			return $admin;
		}

		return $this->unlessUnavailable(
			action: function () use ($enabled, $admin): JSONResponse {
				$this->telemetry->setEnabled(enabled: $enabled, userId: $admin);

				return new JSONResponse(data: ['enabled' => $this->telemetry->isEnabled()]);
			}
		);
	}//end update()

	/**
	 * Run an action; 503 with the reason when OpenRegister is missing.
	 *
	 * @param callable $action fn(): JSONResponse.
	 *
	 * @return JSONResponse
	 */
	private function unlessUnavailable(callable $action): JSONResponse {
		try {
			return $action();
		} catch (RuntimeException $failure) {
			return new JSONResponse(data: ['error' => 'unavailable', 'message' => $failure->getMessage()], statusCode: Http::STATUS_SERVICE_UNAVAILABLE);
		}
	}//end unlessUnavailable()
}//end class

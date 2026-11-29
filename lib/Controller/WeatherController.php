<?php

/**
 * WeatherController
 *
 * HTTP entry point for the weather-widget capability. Exposes:
 *
 * - `GET /api/weather/{placementId}` — the cached (or freshly resolved)
 *   weather reading for one placement, view-time ACL guarded so a caller
 *   who cannot view the underlying dashboard never triggers a fetch
 *   (REQ-WEATHER-001).
 *
 * The response is exactly `{location, tempValue, units, condition,
 * conditionText, language, fetchedAt, stale}` — never the provider API key
 * or raw provider URL (REQ-WEATHER-001).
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
use OCA\LaunchPad\Kernel\Contracts\WeatherServiceInterface;
use OCA\LaunchPad\Service\PermissionService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * Controller for the weather-widget capability.
 *
 * @spec openspec/specs/clock-weather-widgets/spec.md
 */
class WeatherController extends Controller {
	use RespondsWithErrors;

	/**
	 * Constructor.
	 *
	 * @param IRequest          $request HTTP request.
	 * @param WeatherServiceInterface    $weatherService Resolves + caches the weather reading.
	 * @param PermissionService $permissionService Dashboard/placement permission gate.
	 * @param SessionLog        $session The session and logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly WeatherServiceInterface $weatherService,
		private readonly PermissionService $permissionService,
		private readonly SessionLog $session,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * `GET /api/weather/{placementId}`
	 *
	 * Returns the weather reading for one placement. Returns 401 when
	 * anonymous, 403 when the caller may not view the underlying
	 * dashboard (REQ-WEATHER-001 "Caller authorization" — the fetch is
	 * NEVER performed in that case), else 200: the reading (possibly
	 * `stale: true`) or, when no reading is available (no location or
	 * provider set up, or the upstream failed with nothing cached), the
	 * error shape `{status: 'error', error: 'weather_unavailable'}` the
	 * widget draws as its error state. That is an expected state on every
	 * instance without a provider, not a failed request, so it no longer
	 * answers 502 and leaves no console error on each page load (review
	 * item 30, console audit E1). Any other resolution error stays 502.
	 *
	 * @param integer $placementId The widget placement id.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/clock-weather-widgets/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function show(int $placementId): JSONResponse {
		// REQ-WEATHER-001 "Caller authorization" — the auth guard runs
		// BEFORE any resolution/fetch is attempted.
		$userId = $this->session->placementViewer(permissions: $this->permissionService, placementId: $placementId);
		if ($userId instanceof JSONResponse) {
			return $userId;
		}

		try {
			$reading = $this->weatherService->resolveForPlacement(
				placementId: $placementId,
				userId: $userId
			);
		} catch (Throwable $exception) {
			return $this->session->resolutionFailure(message: 'Unexpected weather resolution failure', exception: $exception);
		}

		$errorStatus = Http::STATUS_BAD_GATEWAY;
		if (($reading['error'] ?? null) === 'weather_unavailable') {
			$errorStatus = Http::STATUS_OK;
		}

		return $this->session->readingResponse(reading: $reading, errorStatus: $errorStatus);
	}//end show()
}//end class

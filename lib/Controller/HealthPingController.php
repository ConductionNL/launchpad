<?php

/**
 * HealthPingController
 *
 * HTTP entry point for the service-health-ping capability. Exposes:
 *
 * - `GET /api/health-ping/{placementId}` — the cached (or freshly
 *   resolved) health badge for one placement, view-time ACL guarded so a
 *   caller who cannot view the underlying dashboard never triggers a ping
 *   (REQ-HPING-003 "Caller authorization").
 * - `POST /api/health-ping/validate` — validates a candidate health-ping
 *   config (host allow-list) before the author saves the placement
 *   (REQ-HPING-001 "rejected at save time").
 *
 * The badge response is exactly `{state, checkedAt, latencyMs, stale, downSince}` —
 * never the health URL, request headers, or upstream response body
 * (REQ-HPING-003).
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
use OCA\LaunchPad\Service\HealthPingService;
use OCA\LaunchPad\Service\PermissionService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * Controller for the service-health-ping capability.
 *
 * @spec openspec/specs/service-health-ping/spec.md
 */
class HealthPingController extends Controller {
	use RespondsWithErrors;

	/**
	 * Constructor.
	 *
	 * @param IRequest          $request HTTP request.
	 * @param HealthPingService $healthPingService Resolves + caches + validates health-ping badges.
	 * @param PermissionService $permissionService Dashboard/placement permission gate.
	 * @param SessionLog        $session The session and logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly HealthPingService $healthPingService,
		private readonly PermissionService $permissionService,
		private readonly SessionLog $session,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * `GET /api/health-ping/{placementId}`
	 *
	 * Returns the health badge for one placement. Returns 401 when
	 * anonymous, 403 when the caller may not view the underlying
	 * dashboard (REQ-HPING-003 "Caller authorization" — the ping is NEVER
	 * performed in that case), 404 when the placement does not exist or
	 * has no ping configured, else 200 with the badge (possibly
	 * `stale: true`).
	 *
	 * @param integer $placementId The widget placement id.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/service-health-ping/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function show(int $placementId): JSONResponse {
		// REQ-HPING-003 "Caller authorization" — the auth guard runs
		// BEFORE any resolution/ping is attempted.
		$userId = $this->session->placementViewer(permissions: $this->permissionService, placementId: $placementId);
		if ($userId instanceof JSONResponse) {
			return $userId;
		}

		try {
			$badge = $this->healthPingService->resolveForPlacement(placementId: $placementId);
		} catch (Throwable $exception) {
			return $this->session->resolutionFailure(message: 'Unexpected health-ping resolution failure', exception: $exception);
		}

		return $this->session->readingResponse(reading: $badge, errorStatus: Http::STATUS_NOT_FOUND);
	}//end show()

	/**
	 * `POST /api/health-ping/validate`
	 *
	 * Validates a candidate health-ping config before the author saves
	 * the placement (REQ-HPING-001 "rejected at save time" — host
	 * allow-list, fail-closed). Performs NO ping — only the allow-list
	 * check that `resolveForPlacement()` would apply.
	 *
	 * @return JSONResponse `{valid: bool, errors: string[], reason?: string}`; `reason` names why a host is refused.
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-a-widget-pointing-at-a-blocked-site-says-why-req-aset-023
	 *
	 * @spec openspec/specs/service-health-ping/spec.md
	 */
	#[NoAdminRequired]
	public function validate(): JSONResponse {
		if ($this->session->userId() === null) {
			return $this->session->unauthorized();
		}

		$config = $this->request->getParam(key: 'config');
		if (is_array(value: $config) === false) {
			$config = [];
		}

		$errors = $this->healthPingService->validateConfig(config: $config);
		$reason = null;
		if (in_array(needle: 'host_not_allowed', haystack: $errors, strict: true) === true) {
			$reason = $this->healthPingService->refusalOf(url: trim(string: (string) ($config['healthUrl'] ?? '')));
		}

		return $this->session->validationResponse(errors: $errors, reason: $reason);
	}//end validate()
}//end class

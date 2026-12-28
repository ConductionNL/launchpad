<?php

/**
 * AdminDemoShowcasesController
 *
 * HTTP surface for the `demo-data-showcases` capability. Exposes
 * three admin-only endpoints (REQ-DEMO-002, REQ-DEMO-003, REQ-DEMO-006):
 *
 *   - `GET    /api/admin/demo-showcases`
 *   - `POST   /api/admin/demo-showcases/{id}/install`
 *   - `DELETE /api/admin/demo-showcases/{id}`
 *
 * Admin enforcement uses the same {@see \OCP\IGroupManager::isAdmin} runtime
 * gate as the sibling `dashboard-export-import` controller — the
 * request-attribute alone is not sufficient (per Hydra semantic-auth
 * gate).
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

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Exception\ShowcaseNotFoundException;
use OCA\LaunchPad\Service\RequestGuard;
use OCA\LaunchPad\Settings\LaunchPadAdmin;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * Admin endpoints for managing bundled demo showcase dashboards.
 */
class AdminDemoShowcasesController extends Controller {
	use RespondsWithErrors;

	/**
	 * Constructor.
	 *
	 * @param IRequest      $request The HTTP request.
	 * @param ShowcaseTools $showcases The showcase service and logger.
	 * @param RequestGuard $guard The administrator check.
	 * @param ResponseHelper $responseHelper Builds the JSON response envelopes.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	public function __construct(
		IRequest $request,
		private readonly ShowcaseTools $showcases,
		private readonly RequestGuard $guard,
		private readonly ResponseHelper $responseHelper,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * List bundled showcases with installation status (REQ-DEMO-002).
	 *
	 * @return JSONResponse Showcase descriptors, or 401/403.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 * @spec openspec/changes/archive/2026-11-29-wizard-sample-cards/specs/demo-data-showcases/spec.md
	 */
	#[AuthorizedAdminSetting(LaunchPadAdmin::class)]
	public function index(): JSONResponse {
		$guard = $this->guard->refusal();
		if ($guard !== null) {
			return $guard;
		}

		return $this->responseHelper->success(
			data: $this->showcases->showcasesSvc->getAvailableShowcases(
				language: $this->showcases->l10nFactory?->findLanguage(Application::APP_ID)
			)
		);
	}//end index()

	/**
	 * Install a bundled showcase (REQ-DEMO-003, REQ-DEMO-004).
	 *
	 * Always returns the dashboard UUID — when the showcase is
	 * already installed and `force` is unset, the existing UUID is
	 * returned with `alreadyInstalled: true` so callers can render an
	 * informational banner.
	 *
	 * @param string $id The showcase ID (path segment).
	 * @param string $lang Optional locale (always resolves to `nl`
	 *                     in v1; REQ-DEMO-007).
	 * @param bool|null $force Force reinstallation, removing the existing
	 *                    dashboard if any.
	 *
	 * @return JSONResponse The install result, or an error.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	#[AuthorizedAdminSetting(LaunchPadAdmin::class)]
	public function install(
		string $id,
		string $lang = 'nl',
		?bool $force = null,
	): JSONResponse {
		$guard = $this->guard->refusal();
		if ($guard !== null) {
			return $guard;
		}

		try {
			$result = $this->installed(showcaseId: $id, lang: $lang, force: ($force ?? false));
		} catch (Throwable $e) {
			return $this->installFailure(exception: $e, showcaseId: $id);
		}

		return self::installedResponse(result: $result);
	}//end install()

	/**
	 * Install the showcase, or replace an existing install when forced.
	 *
	 * @param string $showcaseId The showcase id.
	 * @param string $lang       The locale.
	 * @param bool   $force      Whether to replace an existing install.
	 *
	 * @return array{installedDashboardUuid:string, skippedWidgets:array<int, string>, alreadyInstalled:bool}
	 */
	private function installed(string $showcaseId, string $lang, bool $force): array {
		$svc = $this->showcases->showcasesSvc;
		if ($force === true) {
			return $svc->reinstallShowcase(showcaseId: $showcaseId, lang: $lang);
		}

		return $svc->installShowcase(showcaseId: $showcaseId, lang: $lang);
	}//end installed()

	/**
	 * Answer a failed install: 404 for an unknown showcase, otherwise a
	 * logged 500.
	 *
	 * @param Throwable $exception  The failure.
	 * @param string    $showcaseId The showcase id.
	 *
	 * @return JSONResponse The error response.
	 */
	private function installFailure(Throwable $exception, string $showcaseId): JSONResponse {
		if ($exception instanceof ShowcaseNotFoundException) {
			return $this->failure(message: 'Showcase not found', statusCode: Http::STATUS_NOT_FOUND);
		}

		$this->showcases->logger->error(
			message: 'Showcase install failed',
			context: [
				'showcaseId' => $showcaseId,
				'exception' => $exception,
			]
		);
		return $this->failure(message: 'Showcase installation failed', statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end installFailure()

	/**
	 * The answer of an install: 201 for a fresh install, 200 when it was
	 * already installed.
	 *
	 * @param array<string, mixed> $result The install result.
	 *
	 * @return JSONResponse The response.
	 */
	private static function installedResponse(array $result): JSONResponse {
		$statusCode = Http::STATUS_CREATED;
		if ($result['alreadyInstalled'] === true) {
			$statusCode = Http::STATUS_OK;
		}

		return new JSONResponse(
			data: [
				'installedDashboardUuid' => $result['installedDashboardUuid'],
				'skippedWidgets' => $result['skippedWidgets'],
				'alreadyInstalled' => $result['alreadyInstalled'],
			],
			statusCode: $statusCode
		);
	}//end installedResponse()

	/**
	 * Uninstall a previously-installed showcase (REQ-DEMO-006).
	 *
	 * Idempotent — returns 204 even when the showcase is not currently
	 * installed.
	 *
	 * @param string $id The showcase ID (path segment).
	 *
	 * @return JSONResponse Empty 204, or 401/403.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	#[AuthorizedAdminSetting(LaunchPadAdmin::class)]
	public function destroy(string $id): JSONResponse {
		$guard = $this->guard->refusal();
		if ($guard !== null) {
			return $guard;
		}

		try {
			$this->showcases->showcasesSvc->uninstallShowcase(showcaseId: $id);
		} catch (Throwable $e) {
			$this->showcases->logger->error(
				message: 'Showcase uninstall failed',
				context: [
					'showcaseId' => $id,
					'exception' => $e,
				]
			);
			return $this->failure(message: 'Showcase uninstall failed', statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse(data: [], statusCode: Http::STATUS_NO_CONTENT);
	}//end destroy()
}//end class

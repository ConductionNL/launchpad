<?php

/**
 * AdminHealthController
 *
 * `GET /api/admin/health`: the figures of the admin Health card.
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
use OCA\LaunchPad\Service\AdminHealthService;
use OCA\LaunchPad\Settings\LaunchPadAdmin;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The Health card figures, for LaunchPad administrators only.
 *
 * @spec openspec/changes/archive/2026-11-29-admin-board-differences/specs/admin-settings/spec.md
 */
class AdminHealthController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest           $request The request.
	 * @param AdminHealthService $health  Reads the figures.
	 */
	public function __construct(
		IRequest $request,
		private readonly AdminHealthService $health,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The Health card figures.
	 *
	 * @return JSONResponse `{checkedAt, database, lastCron, feeds, storageBytes}`.
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-board-differences/specs/admin-settings/spec.md
	 */
	#[AuthorizedAdminSetting(LaunchPadAdmin::class)]
	public function show(): JSONResponse {
		return new JSONResponse($this->health->figures());
	}//end show()
}//end class

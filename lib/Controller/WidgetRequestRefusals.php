<?php

/**
 * WidgetRequestRefusals
 *
 * The caller guards the widget controllers share.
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

use OCP\AppFramework\Http\JSONResponse;

/**
 * Refuses a request whose caller may not act or may not view the placement.
 *
 * Needs `$this->context` (ActorResponses) and `$this->access` (WidgetApiAccess).
 */
trait WidgetRequestRefusals {
	/**
	 * The caller guard: no session user → 401, no user ID → 401, a denied
	 * ADR-023 action → 403; NULL to proceed.
	 *
	 * @param string $action The action identifier to require.
	 *
	 * @return JSONResponse|null The refusal, or NULL.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	protected function actionRefusal(string $action): ?JSONResponse {
		$user = $this->context->actor->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], \OCP\AppFramework\Http::STATUS_UNAUTHORIZED);
		}

		if ($this->context->userId === null) {
			return $this->context->responseHelper->unauthorized();
		}

		try {
			$this->context->actor->actionAuth->requireAction($user, $action);
		} catch (\OCP\AppFramework\OCS\OCSForbiddenException) {
			return new JSONResponse(['error' => 'Forbidden'], \OCP\AppFramework\Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end actionRefusal()

	/**
	 * 403 when the caller may not view the placement; NULL to proceed.
	 *
	 * @param int $placementId The placement ID.
	 *
	 * @return JSONResponse|null The refusal, or NULL.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	protected function placementViewRefusal(int $placementId): ?JSONResponse {
		if ($this->access->permissionService->canViewPlacement(
			userId: (string)$this->context->userId,
			placementId: $placementId
		) === false
		) {
			return $this->context->responseHelper->forbidden();
		}

		return null;
	}//end placementViewRefusal()
}//end trait

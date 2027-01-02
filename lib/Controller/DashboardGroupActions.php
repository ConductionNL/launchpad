<?php

/**
 * DashboardGroupActions
 *
 * The group-dashboard helpers of DashboardApiController: the group reach check, the update guards and the group mutation wrapper.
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
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Helpers behind the group-shared dashboard endpoints.
 *
 * The using class is a controller holding `$this->services`, `$this->access`
 * and `$this->context`, and using RespondsWithErrors.
 */
trait DashboardGroupActions {
	/**
	 * Whether the signed-in user reaches a group's dashboards: a member of
	 * the group, an admin, or a Nextcloud group admin of that group
	 * (REQ-PERM-012). The default group never counts for a group admin.
	 *
	 * @param string $groupId The group ID from the URL.
	 *
	 * @return bool TRUE when the user may read the group's dashboards.
	 *
	 * @spec openspec/specs/permissions/spec.md#requirement-group-dashboard-editing-by-admins-and-group-admins-req-perm-012
	 */
	private function reachesGroup(string $groupId): bool {
		$userId = (string)$this->context->userId;

		return $this->services->dashboardService->userCanAccessGroup(userId: $userId, groupId: $groupId) === true
			|| $this->access->permissionService->managesGroup(userId: $userId, groupId: $groupId) === true;
	}//end reachesGroup()

	/**
	 * Check a group-shared patch before anything is written (ADR-005): 401
	 * without a user, 404 for an unknown dashboard, 403 for a patch the
	 * user may not make; NULL when the save may go on.
	 *
	 * @param GroupDashboardTarget $target The group and dashboard UUID.
	 * @param array<string, mixed> $patch  The non-null patch fields.
	 *
	 * @return JSONResponse|null The refusal, or NULL to go on.
	 *
	 * @spec openspec/specs/permissions/spec.md#requirement-group-dashboard-editing-by-admins-and-group-admins-req-perm-012
	 */
	private function authorizeGroupUpdate(GroupDashboardTarget $target, array $patch): ?JSONResponse {
		if ($this->context->userId === null) {
			return $this->context->responseHelper->unauthorized();
		}

		try {
			$dashboardId = (int)$this->services->dashboardService->findGroupDashboard(
				groupId: $target->groupId,
				uuid: $target->uuid
			)->getId();
		} catch (DoesNotExistException) {
			// ADR-005: do not leak raw exception messages to clients.
			return $this->failure(message: 'Dashboard not found', statusCode: Http::STATUS_NOT_FOUND);
		}

		return $this->groupUpdateRefusal(dashboardId: $dashboardId, patch: $patch);
	}//end authorizeGroupUpdate()

	/**
	 * Apply a group-shared patch for the signed-in user.
	 *
	 * @param GroupDashboardTarget $target The group and dashboard UUID.
	 * @param array<string, mixed> $patch  The non-null patch fields.
	 *
	 * @return JSONResponse The updated dashboard, or the error.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function updateGroupDashboard(GroupDashboardTarget $target, array $patch): JSONResponse {
		// The caller, authorizeGroupUpdate(), refused a request without a user already.
		return $this->runGroupMutation(
			mutation: fn (): JSONResponse => $this->dashboardResponse(
				dashboard: $this->saveGroupWithVersion(target: $target, patch: $patch)
			)
		);
	}//end updateGroupDashboard()

	/**
	 * The 403 for a group-shared patch the signed-in user may not make, or
	 * NULL when they may. Layout and columns need edit rights; any other
	 * field also needs an admin (REQ-PERM-012).
	 *
	 * @param int                  $dashboardId The group dashboard's ID.
	 * @param array<string, mixed> $patch       The non-null patch fields.
	 *
	 * @return JSONResponse|null The refusal, or NULL to go on.
	 *
	 * @spec openspec/specs/permissions/spec.md#requirement-group-dashboard-editing-by-admins-and-group-admins-req-perm-012
	 */
	private function groupUpdateRefusal(int $dashboardId, array $patch): ?JSONResponse {
		$userId      = (string)$this->context->userId;
		$permissions = $this->access->permissionService;
		if ($permissions->canEditDashboard(userId: $userId, dashboardId: $dashboardId) === false) {
			return $this->context->responseHelper->forbidden();
		}

		$adminFields = array_diff_key($patch, ['placements' => true, 'gridColumns' => true]);
		if ($adminFields !== [] && $permissions->administersGroupDashboards(userId: $userId) === false) {
			return $this->context->responseHelper->forbidden();
		}

		return null;
	}//end groupUpdateRefusal()

	/**
	 * Save a group-shared patch with its version (REQ-VERS-010/011): the
	 * group dashboard's settings save makes one version, in the save's
	 * transaction, like the personal dashboard's.
	 *
	 * @param GroupDashboardTarget $target The group and dashboard UUID.
	 * @param array<string, mixed> $patch  The non-null patch fields.
	 *
	 * @return Dashboard The saved dashboard.
	 *
	 * @throws DoesNotExistException When the group has no dashboard with that UUID.
	 *
	 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/dashboard-versioning/spec.md#requirement-every-save-makes-one-version-of-the-whole-dashboard-req-vers-010
	 */
	private function saveGroupWithVersion(GroupDashboardTarget $target, array $patch): Dashboard {
		$service = $this->services->dashboardService;
		$dashboardId = (int) $service->findGroupDashboard(groupId: $target->groupId, uuid: $target->uuid)->getId();

		return $this->saveWithVersion(
			dashboardId: $dashboardId,
			save: fn (): Dashboard => $service->updateGroupShared(
				actorUserId: (string) $this->context->userId,
				groupId: $target->groupId,
				uuid: $target->uuid,
				patch: $patch
			)
		);
	}//end saveGroupWithVersion()

	/**
	 * Run a group-shared mutation, answering an unknown dashboard with 404
	 * and any other failure with the generic error.
	 *
	 * @param callable(): JSONResponse $mutation The mutation and its answer.
	 *
	 * @return JSONResponse The mutation's answer, or the error.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function runGroupMutation(callable $mutation): JSONResponse {
		try {
			return $mutation();
		} catch (DoesNotExistException) {
			// ADR-005: do not leak raw exception messages to clients.
			return $this->failure(message: 'Dashboard not found', statusCode: Http::STATUS_NOT_FOUND);
		} catch (\Exception $e) {
			return $this->context->responseHelper->error(exception: $e);
		}//end try
	}//end runGroupMutation()

	/**
	 * Answer 200 with one dashboard.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return JSONResponse The response.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function dashboardResponse(Dashboard $dashboard): JSONResponse {
		return $this->context->responseHelper->success(
			data: ['dashboard' => $this->payloads()->dashboardJson(dashboard: $dashboard, userId: (string)$this->context->userId)]
		);
	}//end dashboardResponse()

	/**
	 * The 400 answer for a group-default request without a UUID.
	 *
	 * @return JSONResponse The response.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function missingUuid(): JSONResponse {
		return $this->context->responseHelper->error(
			exception: new InvalidArgumentException(
				'Missing required field: uuid'
			),
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end missingUuid()

	/**
	 * Make a group-shared dashboard its group's default and answer 200.
	 *
	 * @param GroupDashboardTarget $target The group and dashboard UUID.
	 *
	 * @return JSONResponse The response.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function markGroupDefault(GroupDashboardTarget $target): JSONResponse {
		$this->services->dashboardService->setGroupDefault(
			actorUserId: $this->context->userId,
			groupId: $target->groupId,
			uuid: $target->uuid
		);

		return $this->context->responseHelper->success(
			data: [
				'status' => 'ok',
				'groupId' => $target->groupId,
				'uuid' => $target->uuid,
			]
		);
	}//end markGroupDefault()
}

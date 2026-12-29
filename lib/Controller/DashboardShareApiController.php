<?php

/**
 * DashboardShareApiController
 *
 * Controller for dashboard sharing endpoints. Covers per-row add/remove
 * (REQ-SHARE-001..007), bulk replace (REQ-SHARE-009), and revoke-all-for-
 * recipient (REQ-SHARE-010).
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
use OCA\LaunchPad\Exception\ForbiddenException;
use OCA\LaunchPad\ResponseDefinitions;
use OCA\LaunchPad\Service\DashboardShareService;
use OCA\LaunchPad\Service\ShareGrant;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use Throwable;

/**
 * Controller for dashboard sharing API endpoints.
 *
 * All endpoints require a logged-in user (#[NoAdminRequired]). Owner checks
 * are delegated to DashboardShareService.
 *
 * @spec openspec/specs/dashboard-sharing/spec.md
 *
 * @psalm-import-type LaunchPadShare from ResponseDefinitions
 */
class DashboardShareApiController extends Controller {
	/**
	 * Constructor
	 *
	 * @param IRequest $request The request.
	 * @param DashboardShareService $shareService The share service.
	 * @param ShareApiTools $tools The sharee directories and the logger.
	 * @param string|null $userId The calling user ID.
	 */
	public function __construct(
		IRequest $request,
		private readonly DashboardShareService $shareService,
		private readonly ShareApiTools $tools,
		private readonly ?string $userId,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * List all shares for a dashboard.
	 *
	 * @param int $id The dashboard ID.
	 *
	 * @return DataResponse The list of shares.
	 *
	 * @psalm-return DataResponse<Http::STATUS_OK, list<LaunchPadShare>, array<string, mixed>>|
	 *     DataResponse<Http::STATUS_*, array<string, mixed>, array<string, mixed>>
	 * @openapi-stability public
	 * @spec openspec/specs/rest-api-reference/spec.md
	 * @spec openspec/specs/dashboard-sharing/spec.md
	 */
	#[NoAdminRequired]
	public function index(int $id): DataResponse {
		if ($this->userId === null) {
			return $this->notLoggedIn();
		}

		return $this->respond(
			operation: fn (): DataResponse => new DataResponse(
				data: $this->serializeShares(
					shares: $this->shareService->listShares(
						dashboardId: $id,
						userId: $this->userId
					)
				)
			),
			notFound: 'Dashboard not found'
		);
	}//end index()

	/**
	 * Add or upsert a single share. REQ-SHARE-001.
	 *
	 * @param int $id The dashboard ID.
	 * @param string|null $shareType The share type.
	 * @param string|null $shareWith The recipient.
	 * @param string|null $permissionLevel The permission level.
	 *
	 * @return DataResponse The created/updated share.
	 *
	 * @psalm-return DataResponse<Http::STATUS_CREATED, LaunchPadShare, array<string, mixed>>|
	 *     DataResponse<Http::STATUS_*, array<string, mixed>, array<string, mixed>>
	 * @openapi-stability public
	 * @spec openspec/specs/rest-api-reference/spec.md
	 * @spec openspec/specs/dashboard-sharing/spec.md
	 */
	#[NoAdminRequired]
	public function create(
		int $id,
		?string $shareType = null,
		?string $shareWith = null,
		?string $permissionLevel = null,
	): DataResponse {
		if ($this->userId === null) {
			return $this->notLoggedIn();
		}

		return $this->respond(
			operation: function () use ($id, $shareType, $shareWith, $permissionLevel): DataResponse {
				$share = $this->shareService->addShare(
					dashboardId: $id,
					grant: new ShareGrant(
						shareType: (string)$shareType,
						shareWith: (string)$shareWith,
						permissionLevel: (string)$permissionLevel
					),
					callerId: $this->userId
				);
				$this->tools->audienceChanged(dashboardId: $id);
				return new DataResponse(data: $share->jsonSerialize(), statusCode: Http::STATUS_CREATED);
			},
			notFound: 'Dashboard not found'
		);
	}//end create()

	/**
	 * Remove a share by ID. REQ-SHARE-001.
	 *
	 * @param int $shareId The share ID.
	 *
	 * @return DataResponse Empty 204 on success.
	 *
	 * @psalm-return DataResponse<Http::STATUS_NO_CONTENT, array{}, array<string, mixed>>|
	 *     DataResponse<Http::STATUS_*, array<string, mixed>, array<string, mixed>>
	 * @openapi-stability public
	 * @spec openspec/specs/rest-api-reference/spec.md
	 * @spec openspec/specs/dashboard-sharing/spec.md
	 */
	#[NoAdminRequired]
	public function destroy(int $shareId): DataResponse {
		if ($this->userId === null) {
			return $this->notLoggedIn();
		}

		return $this->respond(
			operation: function () use ($shareId): DataResponse {
				$dashboardId = $this->shareService->removeShare(
					shareId: $shareId,
					callerId: $this->userId
				);
				$this->tools->audienceChanged(dashboardId: $dashboardId);
				return new DataResponse(data: [], statusCode: Http::STATUS_NO_CONTENT);
			},
			notFound: 'Share not found'
		);
	}//end destroy()

	/**
	 * Atomically replace all shares for a dashboard. REQ-SHARE-009.
	 *
	 * @param int $id The dashboard ID.
	 * @param list<array{shareType: string, shareWith: string, permissionLevel?: string}>|null $shares The new share list.
	 *
	 * @return DataResponse The new full share list.
	 *
	 * @psalm-return DataResponse<Http::STATUS_OK, list<LaunchPadShare>, array<string, mixed>>|
	 *     DataResponse<Http::STATUS_*, array<string, mixed>, array<string, mixed>>
	 * @openapi-stability public
	 * @spec openspec/specs/rest-api-reference/spec.md
	 * @spec openspec/specs/dashboard-sharing/spec.md
	 */
	#[NoAdminRequired]
	public function replace(int $id, ?array $shares = null): DataResponse {
		if ($this->userId === null) {
			return $this->notLoggedIn();
		}

		if ($shares === null) {
			$shares = [];
		}

		return $this->respond(
			operation: function () use ($id, $shares): DataResponse {
				$replaced = $this->shareService->replaceShares(
					dashboardId: $id,
					shares: $shares,
					userId: $this->userId
				);
				$this->tools->audienceChanged(dashboardId: $id);
				return new DataResponse(data: $this->serializeShares(shares: $replaced));
			},
			notFound: 'Dashboard not found'
		);
	}//end replace()

	/**
	 * Revoke all shares the caller has granted to a specific recipient.
	 * REQ-SHARE-010.
	 *
	 * @param string $shareType The share type.
	 * @param string $shareWith The recipient user/group ID.
	 *
	 * @return DataResponse The count of deleted rows.
	 *
	 * @spec openspec/specs/dashboard-sharing/spec.md
	 */
	#[NoAdminRequired]
	public function revokeForRecipient(string $shareType, string $shareWith): DataResponse {
		if ($this->userId === null) {
			return $this->notLoggedIn();
		}

		return $this->respondOrFail(
			operation: function () use ($shareType, $shareWith): DataResponse {
				$dashboardIds = $this->shareService->revokeAllForRecipient(
					shareType: $shareType,
					shareWith: $shareWith,
					callerId: $this->userId
				);
				$this->tools->audiencesChanged(dashboardIds: $dashboardIds);
				return new DataResponse(data: ['deleted' => count($dashboardIds)]);
			}
		);
	}//end revokeForRecipient()

	/**
	 * Search users and groups for the share autocomplete picker.
	 * REQ-SHARE-006.
	 *
	 * @param string $query The search query.
	 *
	 * @return DataResponse The matching users and groups.
	 *
	 * @spec openspec/specs/dashboard-sharing/spec.md
	 *
	 * @no-admin-idor-exempt no object is addressed. The only parameter is a
	 * search string; the method reads no dashboard and no share, and returns
	 * the same directory any authenticated user already sees through the core
	 * share picker. It null-checks `$this->userId`, excludes the caller from
	 * its own results, blocks single-character sweeps as a directory
	 * enumeration guard, and bounds both searches to 10 rows.
	 */
	#[NoAdminRequired]
	public function searchSharees(string $query = ''): DataResponse {
		if ($this->userId === null) {
			return $this->notLoggedIn();
		}

		$trimmed = trim(string: $query);
		// M3: single-character a..z sweeps stay blocked (directory
		// enumeration guard, consistent with NC share picker) — but an
		// EMPTY query returns a bounded suggestion list so the picker is
		// never blank on focus (parity with the core share dialog).
		if (strlen(string: $trimmed) === 1) {
			return new DataResponse(data: ['users' => [], 'groups' => []]);
		}

		// REQ-SHARE-014: a user who may not share is offered nobody, and under
		// the shared-groups scope only recipients the share service would accept.
		$limits = $this->tools->limits;
		if ($limits !== null && $limits->mayShare(userId: $this->userId) === false) {
			return new DataResponse(data: ['users' => [], 'groups' => []]);
		}

		$users = $this->matchingUsers(pattern: $trimmed);
		$groups = $this->matchingGroups(pattern: $trimmed);
		if ($limits !== null) {
			$sharer = (string)$this->userId;
			$users = array_values(
				array_filter($users, fn (array $user): bool => $limits->mayReceive(sharerId: $sharer, shareType: 'user', shareWith: $user['id']))
			);
			$groups = array_values(
				array_filter($groups, fn (array $group): bool => $limits->mayReceive(sharerId: $sharer, shareType: 'group', shareWith: $group['id']))
			);
		}

		return new DataResponse(
			data: ['users' => $users, 'groups' => $groups]
		);
	}//end searchSharees()

	/**
	 * Up to 10 users matching the pattern, the caller left out.
	 *
	 * @param string $pattern The trimmed search query.
	 *
	 * @return array<int, array{id: string, displayName: string}>
	 */
	private function matchingUsers(string $pattern): array {
		$users = [];
		foreach ($this->tools->userManager->search(pattern: $pattern, limit: 10) as $user) {
			if ($user->getUID() === $this->userId) {
				continue;
			}

			$users[] = [
				'id' => $user->getUID(),
				'displayName' => $user->getDisplayName(),
			];
		}

		return $users;
	}//end matchingUsers()

	/**
	 * Up to 10 groups matching the pattern.
	 *
	 * @param string $pattern The trimmed search query.
	 *
	 * @return array<int, array{id: string, displayName: string}>
	 */
	private function matchingGroups(string $pattern): array {
		$groups = [];
		foreach ($this->tools->groupManager->search(search: $pattern, limit: 10) as $group) {
			$groups[] = [
				'id' => $group->getGID(),
				'displayName' => $group->getDisplayName(),
			];
		}

		return $groups;
	}//end matchingGroups()

	/**
	 * Answer a share request that failed for a reason other than the
	 * caller's input or access: a neutral 500, with the exception logged.
	 *
	 * @param Throwable $exception The failure.
	 *
	 * @return DataResponse The 500 response.
	 */
	private function internalError(Throwable $exception): DataResponse {
		$this->tools->logger->error(
			message: 'Dashboard share request failed: ' . $exception::class,
			context: ['app' => Application::APP_ID, 'exceptionClass' => $exception::class, 'exception' => $exception]
		);

		return new DataResponse(
			data: ['error' => 'Internal error'],
			statusCode: Http::STATUS_INTERNAL_SERVER_ERROR
		);
	}//end internalError()

	/**
	 * The 401 answer for a caller without a session.
	 *
	 * @return DataResponse The 401 response.
	 */
	private function notLoggedIn(): DataResponse {
		return new DataResponse(
			data: ['error' => 'Not logged in'],
			statusCode: Http::STATUS_UNAUTHORIZED
		);
	}//end notLoggedIn()

	/**
	 * Run a share operation and map its failures: invalid input → 400,
	 * unknown dashboard or share → 404, not the owner → 403, anything
	 * else → a logged 500.
	 *
	 * @param \Closure $operation Runs the service call and builds the success response.
	 * @param string   $notFound  The 404 message.
	 *
	 * @return DataResponse The response.
	 */
	private function respond(\Closure $operation, string $notFound): DataResponse {
		return $this->respondOrFail(
			operation: fn (): DataResponse => $this->refuseMissingOrForbidden(operation: $operation, notFound: $notFound)
		);
	}//end respond()

	/**
	 * Run a share operation and map its failures: invalid input → 400,
	 * anything else → a logged 500.
	 *
	 * @param \Closure $operation Runs the service call and builds the success response.
	 *
	 * @return DataResponse The response.
	 */
	private function respondOrFail(\Closure $operation): DataResponse {
		try {
			return $operation();
		} catch (InvalidArgumentException $e) {
			return new DataResponse(
				data: ['error' => $e->getMessage()],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		} catch (Throwable $e) {
			return $this->internalError(exception: $e);
		}
	}//end respondOrFail()

	/**
	 * Run a share operation and answer an unknown dashboard or share with
	 * 404 and a caller who is not the owner with 403. Other failures pass on.
	 *
	 * @param \Closure $operation Runs the service call and builds the success response.
	 * @param string   $notFound  The 404 message.
	 *
	 * @return DataResponse The response.
	 */
	private function refuseMissingOrForbidden(\Closure $operation, string $notFound): DataResponse {
		try {
			return $operation();
		} catch (DoesNotExistException) {
			return new DataResponse(
				data: ['error' => $notFound],
				statusCode: Http::STATUS_NOT_FOUND
			);
		} catch (ForbiddenException $e) {
			return new DataResponse(
				data: ['error' => $e->getMessage()],
				statusCode: Http::STATUS_FORBIDDEN
			);
		}
	}//end refuseMissingOrForbidden()

	/**
	 * The shares as plain arrays.
	 *
	 * @param array<int, \OCA\LaunchPad\Db\DashboardShare> $shares The share entities.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function serializeShares(array $shares): array {
		return array_map(
			callback: static fn ($share) => $share->jsonSerialize(),
			array: $shares
		);
	}//end serializeShares()
}//end class

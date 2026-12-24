<?php

/**
 * DashboardApiController update access test
 *
 * Traces the guard chain of `update()`: who is asked, for which
 * dashboard, and what a refusal answers, with permission doubles that say
 * yes only for the acting user.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\ActorResponses;
use OCA\LaunchPad\Controller\DashboardApiAccess;
use OCA\LaunchPad\Controller\DashboardApiController;
use OCA\LaunchPad\Controller\DashboardApiHistory;
use OCA\LaunchPad\Controller\DashboardApiServices;
use OCA\LaunchPad\Controller\DashboardApiWidgets;
use OCA\LaunchPad\Controller\RequestActor;
use OCA\LaunchPad\Controller\ResponseHelper;
use OCA\LaunchPad\Controller\UserResponses;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Exception\DraftConflictException;
use OCA\LaunchPad\Exception\ForbiddenException;
use OCA\LaunchPad\Service\ActionAuthService;
use OCA\LaunchPad\Service\AnalyticsService;
use OCA\LaunchPad\Service\CalculatedFieldService;
use OCA\LaunchPad\Service\DashboardService;
use OCA\LaunchPad\Service\DashboardTreeService;
use OCA\LaunchPad\Service\DashboardVersionService;
use OCA\LaunchPad\Service\DraftSaveService;
use OCA\LaunchPad\Service\PermissionService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The update() guards, case by case.
 */
#[CoversClass(\OCA\LaunchPad\Controller\DashboardApiController::class)]
#[UsesClass(\OCA\LaunchPad\Controller\ResponseHelper::class)]
#[UsesClass(\OCA\LaunchPad\Controller\RespondsWithErrors::class)]
#[UsesClass(\OCA\LaunchPad\Controller\DashboardApiHistory::class)]
#[UsesClass(\OCA\LaunchPad\Controller\DashboardApiServices::class)]
#[UsesClass(\OCA\LaunchPad\Controller\RequestActor::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Controller\ActorResponses::class)]
#[UsesClass(\OCA\LaunchPad\Controller\DashboardApiAccess::class)]
#[UsesClass(\OCA\LaunchPad\Controller\UserResponses::class)]
#[UsesClass(\OCA\LaunchPad\Exception\ForbiddenException::class)]
#[UsesClass(\OCA\LaunchPad\Controller\DashboardApiWidgets::class)]
#[UsesClass(\OCA\LaunchPad\Controller\DashboardPayloads::class)]
#[UsesClass(\OCA\LaunchPad\Db\DashboardVersion::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardDraft::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardPublicationGuard::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardPublicationService::class)]
#[UsesClass(\OCA\LaunchPad\Service\PublicationPayload::class)]
#[UsesClass(\OCA\LaunchPad\Support\WidgetTexts::class)]
#[UsesClass(\OCA\LaunchPad\Exception\DraftConflictException::class)]
#[UsesClass(\OCA\LaunchPad\Service\CalculatedFields\CalculatedFieldSources::class)]
class DashboardApiControllerUpdateAccessTest extends TestCase {

	/**
	 * Permission calls seen, as [method, userId, dashboardId].
	 *
	 * @var list<array{0: string, 1: string, 2: int}>
	 */
	private array $asked = [];

	/**
	 * Saves seen, as [dashboardId, userId].
	 *
	 * @var list<array{0: int, 1: string}>
	 */
	private array $saved = [];

	/**
	 * The calculated-field service the controller gets, none when null.
	 *
	 * @var CalculatedFieldService|null
	 */
	private ?CalculatedFieldService $fields = null;

	/**
	 * Action checks seen, as [uid, action].
	 *
	 * @var list<array{0: string, 1: string}>
	 */
	private array $actions = [];

	/**
	 * Build the controller.
	 *
	 * @param string|null $sessionUid The logged-in user, or null for none.
	 * @param string|null $userId     The injected session user id.
	 * @param string      $allowed    The only user the permission doubles allow.
	 * @param bool        $denyAction Whether the action check refuses.
	 * @param array       $body       Extra request parameters by name.
	 * @param DashboardVersionService|null $versions The version service, a plain double when null.
	 * @param \Exception|null              $serviceRefusal What the dashboard service throws on a save, or null.
	 * @param string|null                  $metadataAllowed The only user allowed metadata edits, $allowed when null.
	 * @param bool                         $mayDelete Whether deleting dashboards is allowed.
	 * @param DraftSaveService|null        $draftSave The draft save (REQ-EDIT-002), none when null.
	 * @param \OCA\LaunchPad\Service\DashboardPublicationService|null $publication The publication service, none when null.
	 *
	 * @return DashboardApiController
	 */
	private function controller(
		?string $sessionUid,
		?string $userId,
		string $allowed='alice',
		bool $denyAction=false,
		array $body=[],
		?DashboardVersionService $versions=null,
		?\Exception $serviceRefusal=null,
		?string $metadataAllowed=null,
		bool $mayDelete=true,
		?DraftSaveService $draftSave=null,
		?\OCA\LaunchPad\Service\DashboardPublicationService $publication=null
	): DashboardApiController {
		$user = null;
		if ($sessionUid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($sessionUid);
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$actionAuth = $this->createMock(ActionAuthService::class);
		$actionAuth->method('requireAction')->willReturnCallback(
			function (IUser $actor, string $action) use ($denyAction): void {
				$this->actions[] = [$actor->getUID(), $action];
				if ($denyAction === true) {
					throw new RuntimeException('action refused');
				}
			}
		);

		$permissions = $this->createMock(PermissionService::class);
		$allowedFor  = ['canEditDashboard' => $allowed, 'canEditDashboardMetadata' => ($metadataAllowed ?? $allowed)];
		foreach ($allowedFor as $method => $who) {
			$permissions->method($method)->willReturnCallback(
				function (string $userId, int $dashboardId) use ($method, $who): bool {
					$this->asked[] = [$method, $userId, $dashboardId];
					return $userId === $who;
				}
			);
		}
		$permissions->method('canDeleteDashboards')->willReturn($mayDelete);

		$service = $this->createMock(DashboardService::class);
		// The dashboard exists: a refused update stays 403 (a deleted one is 404, REQ-LOCK-008).
		$service->method('dashboardExists')->willReturn(true);
		$service->method('updateDashboard')->willReturnCallback(
			function (int $dashboardId, string $userId, array $data) use ($serviceRefusal): Dashboard {
				if ($serviceRefusal !== null) {
					throw $serviceRefusal;
				}

				$this->saved[] = [$dashboardId, $userId];
				return new Dashboard();
			}
		);
		if ($serviceRefusal !== null) {
			$service->method('deleteDashboard')->willThrowException($serviceRefusal);
		}
		if ($mayDelete === false) {
			$service->expects($this->never())->method('deleteDashboard');
		}

		if ($versions === null) {
			// The version service runs the save it wraps (REQ-VERS-010).
			$versions = $this->createMock(originalClassName: DashboardVersionService::class);
			$versions->method('saveWithVersion')->willReturnCallback(
				static fn (int $dashboardId, string $createdBy, \Closure $save): Dashboard => $save()
			);
		}

		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key) => $key === 'userId' ? 'alice' : ($body[$key] ?? null));

		return new DashboardApiController(
			request: $request,
			services: new DashboardApiServices(
				dashboardService: $service,
				widgets: new DashboardApiWidgets(draftSave: $draftSave, fields: $this->fields),
				publication: $publication
			),
			access: new DashboardApiAccess(permissionService: $permissions, history: new DashboardApiHistory(
				treeService: $this->createMock(DashboardTreeService::class),
				versionService: $versions,
				analyticsService: $this->createMock(AnalyticsService::class),
				logger: $this->createMock(LoggerInterface::class)
			)),
			context: new ActorResponses(actor: new RequestActor(
				userSession: $session,
				actionAuth: $actionAuth
			), responses: new UserResponses(userId: $userId, responseHelper: new ResponseHelper(
				logger: new NullLogger()
			)))
		);
	}//end controller()

	/**
	 * Without a session the update answers 401 and asks nothing.
	 *
	 * @return void
	 */
	public function testAnonymousIsUnauthorised(): void {
		$response = $this->controller(sessionUid: null, userId: null)->update(7, name: 'x');

		$this->assertSame(401, $response->getStatus());
		$this->assertSame([[], [], []], [$this->actions, $this->asked, $this->saved]);
	}//end testAnonymousIsUnauthorised()

	/**
	 * A session without an injected user id answers 401 after the action check.
	 *
	 * @return void
	 */
	public function testSessionWithoutUserIdIsUnauthorised(): void {
		$response = $this->controller(sessionUid: 'alice', userId: null)->update(7, name: 'x');

		$this->assertSame(401, $response->getStatus());
		$this->assertSame([['alice', 'dashboard.update']], $this->actions);
		$this->assertSame([[], []], [$this->asked, $this->saved]);
	}//end testSessionWithoutUserIdIsUnauthorised()

	/**
	 * A refused action check stops the update before any permission check.
	 *
	 * @return void
	 */
	public function testRefusedActionStopsTheUpdate(): void {
		try {
			$this->controller(sessionUid: 'alice', userId: 'alice', denyAction: true)->update(7, name: 'x');
			$this->fail('the action refusal must propagate');
		} catch (RuntimeException $e) {
			$this->assertSame('action refused', $e->getMessage());
		}

		$this->assertSame([[], []], [$this->asked, $this->saved]);
	}//end testRefusedActionStopsTheUpdate()

	/**
	 * A metadata-only update asks the metadata permission for the acting user.
	 *
	 * @return void
	 */
	public function testMetadataUpdateAsksTheMetadataPermission(): void {
		$response = $this->controller(sessionUid: 'alice', userId: 'alice')->update(7, name: 'x');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame([['canEditDashboardMetadata', 'alice', 7]], $this->asked);
		$this->assertSame([[7, 'alice']], $this->saved);
	}//end testMetadataUpdateAsksTheMetadataPermission()

	/**
	 * Changing how tiles open is a dashboard edit: it asks the full edit
	 * permission, and a user who only may edit metadata is refused.
	 *
	 * @return void
	 */
	public function testLinkTargetUpdateAsksTheFullEditPermission(): void {
		$response = $this->controller(sessionUid: 'alice', userId: 'alice', body: ['defaultLinkTarget' => 'side-panel'])->update(id: 7);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame([['canEditDashboard', 'alice', 7]], $this->asked);
		$this->assertSame([[7, 'alice']], $this->saved);
	}//end testLinkTargetUpdateAsksTheFullEditPermission()

	/**
	 * A link target change by a user without edit permission answers 403 and saves nothing.
	 *
	 * @return void
	 */
	public function testLinkTargetUpdateWithoutEditPermissionIsForbidden(): void {
		$response = $this->controller(sessionUid: 'alice', userId: 'alice', allowed: 'bob', body: ['defaultLinkTarget' => ''])->update(id: 7, name: 'x');

		$this->assertSame(403, $response->getStatus());
		$this->assertSame([['canEditDashboard', 'alice', 7]], $this->asked);
		$this->assertSame([], $this->saved);
	}//end testLinkTargetUpdateWithoutEditPermissionIsForbidden()

	/**
	 * A non-string link target is ignored, so the update stays metadata-only.
	 *
	 * @return void
	 */
	public function testNonStringLinkTargetKeepsTheUpdateMetadataOnly(): void {
		$response = $this->controller(sessionUid: 'alice', userId: 'alice', body: ['defaultLinkTarget' => ['side-panel']])->update(id: 7, name: 'x');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame([['canEditDashboardMetadata', 'alice', 7]], $this->asked);
	}//end testNonStringLinkTargetKeepsTheUpdateMetadataOnly()

	/**
	 * Changing the hierarchies is a dashboard edit: it asks the full edit
	 * permission and hands them to the service.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/specs/cross-widget-filter/spec.md#requirement-req-cwf-011-a-dashboard-stores-its-hierarchies
	 */
	public function testHierarchiesUpdateAsksTheFullEditPermission(): void {
		$response = $this->controller(sessionUid: 'alice', userId: 'alice', body: ['hierarchies' => []])->update(id: 7);

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: [['canEditDashboard', 'alice', 7]], actual: $this->asked);
		$this->assertSame(expected: [[7, 'alice']], actual: $this->saved);
	}//end testHierarchiesUpdateAsksTheFullEditPermission()

	/**
	 * A viewer who sends hierarchies is refused with 403 and nothing is saved.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/specs/cross-widget-filter/spec.md#requirement-req-cwf-011-a-dashboard-stores-its-hierarchies
	 */
	public function testHierarchiesUpdateWithoutEditPermissionIsForbidden(): void {
		$body     = ['hierarchies' => [['id' => 'x', 'levels' => [['dimension' => 'a']]]]];
		$response = $this->controller(sessionUid: 'alice', userId: 'alice', allowed: 'bob', body: $body)->update(id: 7);

		$this->assertSame(expected: 403, actual: $response->getStatus());
		$this->assertSame(expected: [], actual: $this->saved);
	}//end testHierarchiesUpdateWithoutEditPermissionIsForbidden()

	/**
	 * A malformed hierarchies value refused by the service answers 400.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/specs/cross-widget-filter/spec.md#requirement-req-cwf-011-a-dashboard-stores-its-hierarchies
	 */
	public function testAMalformedHierarchiesValueIsABadRequest(): void {
		$response = $this->controller(
			sessionUid: 'alice',
			userId: 'alice',
			body: ['hierarchies' => 'nl-administrative'],
			serviceRefusal: new \InvalidArgumentException('hierarchies must be a list')
		)->update(id: 7);

		$this->assertSame(expected: 400, actual: $response->getStatus());
		$this->assertSame(expected: [['canEditDashboard', 'alice', 7]], actual: $this->asked);
	}//end testAMalformedHierarchiesValueIsABadRequest()

	/**
	 * A placement update asks the full edit permission for the acting user.
	 *
	 * @return void
	 */
	public function testPlacementUpdateAsksTheEditPermission(): void {
		$response = $this->controller(sessionUid: 'alice', userId: 'alice')->update(7, placements: []);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame([['canEditDashboard', 'alice', 7]], $this->asked);
		$this->assertSame([[7, 'alice']], $this->saved);
	}//end testPlacementUpdateAsksTheEditPermission()

	/**
	 * Another user is refused 403 for metadata and placements, and nothing is saved,
	 * even when the request names the allowed user.
	 *
	 * @return void
	 */
	public function testOtherUserIsForbidden(): void {
		$metadata  = $this->controller(sessionUid: 'bob', userId: 'bob')->update(7, name: 'x');
		$placement = $this->controller(sessionUid: 'bob', userId: 'bob')->update(7, placements: []);

		$this->assertSame([403, 403], [$metadata->getStatus(), $placement->getStatus()]);
		$this->assertSame([['canEditDashboardMetadata', 'bob', 7], ['canEditDashboard', 'bob', 7]], $this->asked);
		$this->assertSame([], $this->saved);
	}//end testOtherUserIsForbidden()

	/**
	 * A layout update that also renames needs both permissions: a group's
	 * editor may change the layout but not rename, and nothing is saved.
	 *
	 * @return void
	 */
	public function testALayoutUpdateWithARenameNeedsTheMetadataPermissionToo(): void {
		$response = $this->controller(sessionUid: 'alice', userId: 'alice', metadataAllowed: 'bob')->update(7, name: 'x', placements: []);

		$this->assertSame(403, $response->getStatus());
		$this->assertSame([['canEditDashboard', 'alice', 7], ['canEditDashboardMetadata', 'alice', 7]], $this->asked);
		$this->assertSame([], $this->saved);
	}//end testALayoutUpdateWithARenameNeedsTheMetadataPermissionToo()

	/**
	 * A layout-only update by a user who may edit the layout but not rename is saved.
	 *
	 * @return void
	 */
	public function testALayoutOnlyUpdateDoesNotAskTheMetadataPermission(): void {
		$response = $this->controller(sessionUid: 'alice', userId: 'alice', metadataAllowed: 'bob')->update(7, placements: []);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame([['canEditDashboard', 'alice', 7]], $this->asked);
		$this->assertSame([[7, 'alice']], $this->saved);
	}//end testALayoutOnlyUpdateDoesNotAskTheMetadataPermission()

	/**
	 * REQ-ROLE-008: a Viewer's delete answers 403 before the delete runs,
	 * even for a dashboard they own.
	 *
	 * @return void
	 */
	public function testAViewersDeleteIsForbidden(): void {
		$response = $this->controller(sessionUid: 'alice', userId: 'alice', mayDelete: false)->delete(7);

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
	}//end testAViewersDeleteIsForbidden()

	/**
	 * The permission check runs for the injected user id, not the session's UID.
	 *
	 * @return void
	 */
	public function testPermissionUsesTheInjectedUserId(): void {
		$response = $this->controller(sessionUid: 'alice', userId: 'bob')->update(7, name: 'x');

		$this->assertSame(403, $response->getStatus());
		$this->assertSame([['canEditDashboardMetadata', 'bob', 7]], $this->asked);
	}//end testPermissionUsesTheInjectedUserId()
	/**
	 * REQ-VERS-010: an update runs inside the version service's save, so the
	 * version is written in the save's transaction by the acting user.
	 *
	 * @return void
	 */
	public function testAnUpdateSavesWithItsVersion(): void {
		$versions = $this->createMock(originalClassName: DashboardVersionService::class);
		$versions->expects($this->once())->method('saveWithVersion')
			->with(7, 'alice', $this->isInstanceOf(className: \Closure::class))
			->willReturnCallback(static fn (int $dashboardId, string $createdBy, \Closure $save): Dashboard => $save());

		$response = $this->controller(sessionUid: 'alice', userId: 'alice', versions: $versions)->update(7, name: 'After');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: [[7, 'alice']], actual: $this->saved);
	}//end testAnUpdateSavesWithItsVersion()

	/**
	 * A refused update records no version: the save never starts.
	 *
	 * @return void
	 */
	public function testARefusedUpdateRecordsNoSnapshot(): void {
		$versions = $this->createMock(originalClassName: DashboardVersionService::class);
		$versions->expects($this->never())->method('saveWithVersion');
		$versions->expects($this->never())->method('captureSnapshot');

		$response = $this->controller(sessionUid: 'bob', userId: 'bob', versions: $versions)->update(7, name: 'x');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
	}//end testARefusedUpdateRecordsNoSnapshot()

	/**
	 * The service refusing a non-owner's save answers 403, not 400.
	 *
	 * @return void
	 */
	public function testAServiceRefusalOfAnUpdateIsForbidden(): void {
		$response = $this->controller(sessionUid: 'alice', userId: 'alice', serviceRefusal: new ForbiddenException(message: 'Access denied'))
			->update(7, name: 'x');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
	}//end testAServiceRefusalOfAnUpdateIsForbidden()

	/**
	 * The service refusing a non-owner's delete answers 403, not 400.
	 *
	 * @return void
	 */
	public function testAServiceRefusalOfADeleteIsForbidden(): void {
		$response = $this->controller(sessionUid: 'alice', userId: 'alice', serviceRefusal: new ForbiddenException(message: 'Access denied'))
			->delete(7);

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
	}//end testAServiceRefusalOfADeleteIsForbidden()

	/**
	 * REQ-EDIT-002: a body marked as a draft goes to the draft save with its
	 * columns and full placement list; the stored placements come back.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/dashboards/spec.md#requirement-save-stores-the-whole-draft-at-once-req-edit-002
	 */
	public function testADraftBodyGoesToTheDraftSave(): void {
		$draftSave = $this->createMock(originalClassName: DraftSaveService::class);
		$draftSave->expects($this->once())->method('save')
			->with($this->callback(callback: static fn ($draft): bool => $draft->dashboardId === 7 && $draft->userId === 'alice'
				&& $draft->gridColumns === 8 && $draft->placements === [['id' => 1, 'gridY' => 2]]))
			->willReturn(['dashboard' => new Dashboard(), 'placements' => [new WidgetPlacement()]]);

		$response = $this->controller(
			sessionUid: 'alice',
			userId: 'alice',
			body: ['draft' => true, 'gridColumns' => 8],
			draftSave: $draftSave
		)->update(7, placements: [['id' => 1, 'gridY' => 2]]);

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertCount(expectedCount: 1, haystack: $response->getData()['data']['placements'] ?? $response->getData()['placements']);
		$this->assertSame(expected: [], actual: $this->saved);
	}//end testADraftBodyGoesToTheDraftSave()

	/**
	 * A widget a draft Save removed takes its calculated fields off its
	 * source schema, as the single-widget DELETE does; the cleanup's
	 * warnings travel with the answer (widget-calculated-fields, task 28).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/dashboards/spec.md#requirement-save-stores-the-whole-draft-at-once-req-edit-002
	 */
	public function testADraftSaveCleansUpTheRemovedWidgetsFields(): void {
		$withFields = new WidgetPlacement();
		$plain      = new WidgetPlacement();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$withFields->setId(5);
		$withFields->setContent(json_encode(value: ['register' => 'zaken', 'schema' => 'zaak']));
		$withFields->setCalculatedFields(json_encode(value: [['name' => 'days', 'server' => true]]));
		$plain->setId(6);
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		$draftSave = $this->createMock(originalClassName: DraftSaveService::class);
		$draftSave->method('save')->willReturn(['dashboard' => new Dashboard(), 'placements' => [], 'removed' => [$withFields, $plain]]);

		$fields = $this->createMock(originalClassName: CalculatedFieldService::class);
		$fields->method('hasServerFields')->willReturnCallback(static fn ($stored): bool => is_array($stored) && $stored !== []);
		$fields->expects($this->once())->method('cleanupServerFields')
			->with(['id' => '5', 'source' => 'zaken/zaak'])
			->willReturn(['The source schema zaken/zaak could not be reached.']);
		$this->fields = $fields;

		$response = $this->controller(sessionUid: 'alice', userId: 'alice', body: ['draft' => true], draftSave: $draftSave)
			->update(7, placements: []);

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$data = $response->getData()['data'] ?? $response->getData();
		$this->assertSame(expected: ['The source schema zaken/zaak could not be reached.'], actual: $data['warnings']);
	}//end testADraftSaveCleansUpTheRemovedWidgetsFields()

	/**
	 * Without the draft mark a placements list stays the old position patch.
	 *
	 * @return void
	 */
	public function testAPlacementsListWithoutTheDraftMarkStaysAPositionPatch(): void {
		$draftSave = $this->createMock(originalClassName: DraftSaveService::class);
		$draftSave->expects($this->never())->method('save');

		$response = $this->controller(sessionUid: 'alice', userId: 'alice', draftSave: $draftSave)
			->update(7, placements: [['id' => 1, 'gridY' => 2]]);

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: [[7, 'alice']], actual: $this->saved);
	}//end testAPlacementsListWithoutTheDraftMarkStaysAPositionPatch()

	/**
	 * A refused change answers 403 and a colleague's newer widget 409 with
	 * that widget as saved now.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/dashboards/spec.md#requirement-save-stores-the-whole-draft-at-once-req-edit-002
	 */
	public function testARefusedOrConflictingDraftAnswers403Or409(): void {
		$refused = $this->createMock(originalClassName: DraftSaveService::class);
		$refused->method('save')->willThrowException(new ForbiddenException(message: 'This widget is required'));
		$response = $this->controller(sessionUid: 'alice', userId: 'alice', body: ['draft' => true], draftSave: $refused)
			->update(7, placements: []);
		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());

		$newer = new WidgetPlacement();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$newer->setId(5);
		$conflict = $this->createMock(originalClassName: DraftSaveService::class);
		$conflict->method('save')->willThrowException(new DraftConflictException(current: [$newer]));
		$response = $this->controller(sessionUid: 'alice', userId: 'alice', body: ['draft' => true], draftSave: $conflict)
			->update(7, placements: [['id' => 5, 'gridY' => 1, 'version' => 1]]);
		$this->assertSame(expected: Http::STATUS_CONFLICT, actual: $response->getStatus());
		$this->assertSame(expected: 5, actual: $response->getData()['placements'][0]['id']);
		$this->assertSame(expected: 'stale', actual: $response->getData()['error']);
		$this->assertSame(expected: 'error', actual: $response->getData()['status']);
	}//end testARefusedOrConflictingDraftAnswers403Or409()

	/**
	 * A real publication service over doubles: femke owns dashboard 7, version 15 is its newest.
	 *
	 * @param Dashboard $dashboard The dashboard the mapper finds.
	 *
	 * @return \OCA\LaunchPad\Service\DashboardPublicationService
	 */
	private function publication(Dashboard $dashboard): \OCA\LaunchPad\Service\DashboardPublicationService {
		$version = new \OCA\LaunchPad\Db\DashboardVersion();
		$version->setId(15);
		$version->setVersionNumber(15);
		$versions = $this->createMock(originalClassName: \OCA\LaunchPad\Db\DashboardVersionMapper::class);
		$versions->method('findLatestByDashboard')->willReturn([$version]);
		$versions->method('findById')->willReturn($version);
		$versions->method('update')->willReturnArgument(0);
		$dashboards = $this->createMock(originalClassName: \OCA\LaunchPad\Db\DashboardMapper::class);
		$dashboards->method('find')->willReturn($dashboard);
		$dashboards->method('update')->willReturnArgument(0);
		$groups = $this->createMock(originalClassName: \OCP\IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);
		$audience = $this->createMock(originalClassName: \OCA\LaunchPad\Service\DashboardAudience::class);
		$audience->method('hasReaders')->willReturn(true);

		return new \OCA\LaunchPad\Service\DashboardPublicationService(
			dashboards: $dashboards,
			versions: $versions,
			versioning: $this->createMock(originalClassName: DashboardVersionService::class),
			guard: new \OCA\LaunchPad\Service\DashboardPublicationGuard(groupManager: $groups, dashboards: $dashboards),
			audience: $audience,
			payload: new \OCA\LaunchPad\Service\PublicationPayload(users: $this->createMock(originalClassName: \OCP\IUserManager::class))
		);
	}//end publication()

	/**
	 * Save and publish by someone who may save but not publish is refused as one: 403, nothing saved.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-who-may-publish-req-pub-005
	 */
	public function testSaveAndPublishByAMemberIsRefusedAsOne(): void {
		$dashboard = new Dashboard();
		$dashboard->setUserId('femke');
		$draftSave = $this->createMock(originalClassName: DraftSaveService::class);
		$draftSave->expects($this->never())->method('save');

		$response = $this->controller(
			sessionUid: 'alice',
			userId: 'alice',
			body: ['draft' => true, 'publish' => true],
			draftSave: $draftSave,
			publication: $this->publication(dashboard: $dashboard)
		)->update(7, placements: [['id' => 1, 'gridY' => 2]]);

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
	}//end testSaveAndPublishByAMemberIsRefusedAsOne()

	/**
	 * Save and publish by the owner carries the publish step into the save; the step publishes the new version.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-draft-bar-says-what-colleagues-see-req-pub-007
	 */
	public function testSaveAndPublishPublishesTheSavedVersion(): void {
		$dashboard = new Dashboard();
		$dashboard->setUuid('intranet');
		$dashboard->setUserId('alice');
		$steps = [];
		$draftSave = $this->createMock(originalClassName: DraftSaveService::class);
		$draftSave->expects($this->exactly(count: 2))->method('save')
			->willReturnCallback(static function ($draft) use (&$steps, $dashboard): array {
				$steps[] = $draft->afterVersion;
				return ['dashboard' => $dashboard, 'placements' => []];
			});
		$publication = $this->publication(dashboard: $dashboard);

		foreach ([true, false] as $publish) {
			$this->controller(
				sessionUid: 'alice',
				userId: 'alice',
				body: ['draft' => true, 'publish' => $publish],
				draftSave: $draftSave,
				publication: $publication
			)->update(7, placements: []);
		}

		$version = new \OCA\LaunchPad\Db\DashboardVersion();
		$version->setId(15);
		$steps[1](dashboard: $dashboard, version: $version);
		$this->assertNull(actual: $dashboard->getPublishedVersionId());
		$steps[0](dashboard: $dashboard, version: $version);
		$this->assertSame(expected: 15, actual: $dashboard->getPublishedVersionId());
	}//end testSaveAndPublishPublishesTheSavedVersion()
}//end class

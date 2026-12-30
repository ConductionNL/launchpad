<?php

/**
 * DashboardApiController error-path tests
 *
 * The refusals and failure answers of the dashboard API: no effective
 * dashboard, draft saves without the draft service or with a refused
 * draft, update/delete/activate/group failures, the cascade flag, the
 * visibility-filtered tree, the quota envelope and a publication change
 * on an unknown dashboard.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Controller;

use InvalidArgumentException;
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
use OCA\LaunchPad\Exception\DashboardHasChildrenException;
use OCA\LaunchPad\Exception\ForbiddenException;
use OCA\LaunchPad\Kernel\Contracts\QuotaServiceInterface;
use OCA\LaunchPad\Service\ActionAuthService;
use OCA\LaunchPad\Service\AnalyticsService;
use OCA\LaunchPad\Service\DashboardService;
use OCA\LaunchPad\Service\DashboardTreeService;
use OCA\LaunchPad\Service\DashboardVersionService;
use OCA\LaunchPad\Service\DraftSaveService;
use OCA\LaunchPad\Service\GroupDashboardCreation;
use OCA\LaunchPad\Service\PermissionService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Error and edge paths of DashboardApiController.
 *
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
#[CoversClass(\OCA\LaunchPad\Controller\DashboardApiController::class)]
#[UsesClass(\OCA\LaunchPad\Controller\ActorResponses::class)]
#[UsesClass(\OCA\LaunchPad\Controller\DashboardApiAccess::class)]
#[UsesClass(\OCA\LaunchPad\Controller\DashboardApiHistory::class)]
#[UsesClass(\OCA\LaunchPad\Controller\DashboardApiServices::class)]
#[UsesClass(\OCA\LaunchPad\Controller\DashboardApiWidgets::class)]
#[UsesClass(\OCA\LaunchPad\Controller\DashboardPayloads::class)]
#[UsesClass(\OCA\LaunchPad\Controller\RequestActor::class)]
#[UsesClass(\OCA\LaunchPad\Controller\ResponseHelper::class)]
#[UsesClass(\OCA\LaunchPad\Controller\UserResponses::class)]
#[UsesTrait(\OCA\LaunchPad\Controller\RespondsWithErrors::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Exception\DashboardHasChildrenException::class)]
#[UsesClass(\OCA\LaunchPad\Exception\ForbiddenException::class)]
#[UsesClass(\OCA\LaunchPad\Exception\ResourceException::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardDraft::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\LaunchPad\Controller\MetadataFilterQuery::class)]
class DashboardApiControllerErrorPathsTest extends TestCase {

	/**
	 * @var IRequest&MockObject
	 */
	private $request;

	/**
	 * @var DashboardService&MockObject
	 */
	private $dashboardService;

	/**
	 * @var PermissionService&MockObject
	 */
	private $permissionService;

	/**
	 * @var DashboardTreeService&MockObject
	 */
	private $treeService;

	/**
	 * Request parameters the request mock answers.
	 *
	 * @var array<string, mixed>
	 */
	private array $params = [];

	protected function setUp(): void {
		$this->params = [];
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getParam')->willReturnCallback(
			fn (string $key, mixed $default = null): mixed => $this->params[$key] ?? $default
		);
		$this->request->method('getRequestUri')->willReturn('/apps/launchpad/api/dashboards');
		$this->dashboardService = $this->createMock(DashboardService::class);
		$this->permissionService = $this->createMock(PermissionService::class);
		$this->treeService = $this->createMock(DashboardTreeService::class);
	}//end setUp()

	/**
	 * Build the controller.
	 *
	 * @param string|null                $userId       The caller (null = anonymous).
	 * @param QuotaServiceInterface|null $quota        The quota service.
	 * @param DraftSaveService|null      $draftSave    The draft save service.
	 * @param GroupDashboardCreation|null $groupCreation Who may create group dashboards.
	 *
	 * @return DashboardApiController The controller.
	 */
	private function makeController(
		?string $userId = 'alice',
		?QuotaServiceInterface $quota = null,
		?DraftSaveService $draftSave = null,
		?GroupDashboardCreation $groupCreation = null,
	): DashboardApiController {
		$user = null;
		if ($userId !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($userId);
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new DashboardApiController(
			request: $this->request,
			services: new DashboardApiServices(
				dashboardService: $this->dashboardService,
				quotaService: $quota,
				widgets: new DashboardApiWidgets(draftSave: $draftSave)
			),
			access: new DashboardApiAccess(
				permissionService: $this->permissionService,
				history: new DashboardApiHistory(
					treeService: $this->treeService,
					versionService: $this->versionService(),
					analyticsService: $this->createMock(AnalyticsService::class),
					logger: new NullLogger()
				),
				groupCreation: $groupCreation
			),
			context: new ActorResponses(
				actor: new RequestActor(userSession: $session, actionAuth: $this->createMock(ActionAuthService::class)),
				responses: new UserResponses(userId: $userId, responseHelper: new ResponseHelper(logger: new NullLogger()))
			)
		);
	}//end makeController()

	/**
	 * A version service that runs the save it wraps (REQ-VERS-010).
	 *
	 * @return DashboardVersionService The stub.
	 */
	private function versionService(): DashboardVersionService {
		$versions = $this->createMock(DashboardVersionService::class);
		$versions->method('saveWithVersion')->willReturnCallback(
			static fn (int $dashboardId, string $createdBy, \Closure $save): Dashboard => $save()
		);
		return $versions;
	}//end versionService()

	/**
	 * A dashboard with the given UUID.
	 *
	 * @param string|null $uuid The UUID.
	 *
	 * @return Dashboard The entity.
	 */
	private function dashboard(?string $uuid): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setUuid($uuid);
		return $dashboard;
	}//end dashboard()

	/**
	 * Without an effective dashboard, getActive answers 404.
	 *
	 * @return void
	 */
	public function testGetActiveAnswers404WithoutAnEffectiveDashboard(): void {
		$this->dashboardService->expects($this->once())
			->method('getEffectiveDashboard')
			->with('alice', [])
			->willReturn(null);

		$response = $this->makeController()->getActive();

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'No dashboard available'], actual: $response->getData());
	}//end testGetActiveAnswers404WithoutAnEffectiveDashboard()

	/**
	 * Allow a layout edit of dashboard 7 and mark the request as a draft save.
	 *
	 * @return void
	 */
	private function draftRequest(): void {
		$this->params = ['draft' => true];
		$this->permissionService->method('canEditDashboard')->willReturn(true);
	}//end draftRequest()

	/**
	 * A draft save without the draft service answers 401.
	 *
	 * @return void
	 */
	public function testDraftSaveWithoutTheDraftServiceAnswers401(): void {
		$this->draftRequest();

		$response = $this->makeController()->update(id: 7, placements: []);

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
	}//end testDraftSaveWithoutTheDraftServiceAnswers401()

	/**
	 * A draft the service refuses as invalid answers 400 with its message.
	 *
	 * @return void
	 */
	public function testDraftSaveInvalidArgumentAnswers400(): void {
		$this->draftRequest();
		$draftSave = $this->createMock(DraftSaveService::class);
		$draftSave->expects($this->once())
			->method('save')
			->willThrowException(new InvalidArgumentException('bad placement'));

		$response = $this->makeController(draftSave: $draftSave)->update(id: 7, placements: [['x' => 1]]);

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: 'invalid_argument', actual: $response->getData()['error']);
		$this->assertSame(expected: 'bad placement', actual: $response->getData()['message']);
	}//end testDraftSaveInvalidArgumentAnswers400()

	/**
	 * Any other failure of a draft save answers the generic error.
	 *
	 * @return void
	 */
	public function testDraftSaveUnexpectedFailureAnswersGenericError(): void {
		$this->draftRequest();
		$draftSave = $this->createMock(DraftSaveService::class);
		$draftSave->method('save')->willThrowException(new RuntimeException('db down'));

		$response = $this->makeController(draftSave: $draftSave)->update(id: 7, placements: []);

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Operation failed'], actual: $response->getData());
	}//end testDraftSaveUnexpectedFailureAnswersGenericError()

	/**
	 * A plain update refused by the service answers 403.
	 *
	 * @return void
	 */
	public function testUpdateForbiddenAnswers403(): void {
		$this->permissionService->method('canEditDashboardMetadata')->willReturn(true);
		$this->dashboardService->method('updateDashboard')->willThrowException(new ForbiddenException());

		$response = $this->makeController()->update(id: 7, name: 'New');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Access denied'], actual: $response->getData());
	}//end testUpdateForbiddenAnswers403()

	/**
	 * A plain update failing otherwise answers the generic error.
	 *
	 * @return void
	 */
	public function testUpdateUnexpectedFailureAnswersGenericError(): void {
		$this->permissionService->method('canEditDashboardMetadata')->willReturn(true);
		$this->dashboardService->method('updateDashboard')->willThrowException(new RuntimeException('boom'));

		$response = $this->makeController()->update(id: 7, name: 'New');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Operation failed'], actual: $response->getData());
	}//end testUpdateUnexpectedFailureAnswersGenericError()

	/**
	 * Cascade spellings the flag accepts, and ones it does not.
	 *
	 * @return array<string, array{mixed, bool}>
	 */
	public static function cascadeProvider(): array {
		return [
			'absent'      => [null, false],
			'TRUE'        => ['TRUE', true],
			'1'           => ['1', true],
			'Yes'         => ['Yes', true],
			'on'          => ['on', true],
			'cascade'     => ['cascade', true],
			'false'       => ['false', false],
			'nonsense'    => ['maybe', false],
		];
	}//end cascadeProvider()

	/**
	 * Delete passes the parsed cascade flag to the service and answers ok.
	 *
	 * @param mixed $raw      The raw `cascade` parameter.
	 * @param bool  $expected The flag the service must receive.
	 *
	 * @return void
	 */
	#[DataProvider('cascadeProvider')]
	public function testDeleteParsesTheCascadeFlag(mixed $raw, bool $expected): void {
		$this->params = ['cascade' => $raw];
		$this->permissionService->method('canDeleteDashboards')->willReturn(true);
		$method = match ($expected) {
			true => 'deleteDashboardTree',
			false => 'deleteDashboard',
		};
		$this->dashboardService->expects($this->once())
			->method($method)
			->with(5, 'alice');

		$response = $this->makeController()->delete(id: 5);

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['status' => 'ok'], actual: $response->getData());
	}//end testDeleteParsesTheCascadeFlag()

	/**
	 * Delete without permission answers 403 without deleting.
	 *
	 * @return void
	 */
	public function testDeleteWithoutPermissionAnswers403(): void {
		$this->permissionService->method('canDeleteDashboards')->willReturn(false);
		$this->dashboardService->expects($this->never())->method('deleteDashboard');

		$response = $this->makeController()->delete(id: 5);

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
	}//end testDeleteWithoutPermissionAnswers403()

	/**
	 * A dashboard with children answers 409 with the child count.
	 *
	 * @return void
	 */
	public function testDeleteWithChildrenAnswers409WithTheChildCount(): void {
		$this->permissionService->method('canDeleteDashboards')->willReturn(true);
		$this->dashboardService->method('deleteDashboard')->willThrowException(new DashboardHasChildrenException(childCount: 3));

		$response = $this->makeController()->delete(id: 5);

		$this->assertSame(expected: Http::STATUS_CONFLICT, actual: $response->getStatus());
		$this->assertSame(
			expected: [
				'status'     => 'error',
				'error'      => 'dashboard_has_children',
				'message'    => 'Dashboard has 3 children. Use ?cascade=true to delete the subtree.',
				'childCount' => 3,
			],
			actual: $response->getData()
		);
	}//end testDeleteWithChildrenAnswers409WithTheChildCount()

	/**
	 * A delete the service forbids answers 403.
	 *
	 * @return void
	 */
	public function testDeleteForbiddenByTheServiceAnswers403(): void {
		$this->permissionService->method('canDeleteDashboards')->willReturn(true);
		$this->dashboardService->method('deleteDashboard')->willThrowException(new ForbiddenException());

		$response = $this->makeController()->delete(id: 5);

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
	}//end testDeleteForbiddenByTheServiceAnswers403()

	/**
	 * A delete failing otherwise answers the generic error.
	 *
	 * @return void
	 */
	public function testDeleteUnexpectedFailureAnswersGenericError(): void {
		$this->permissionService->method('canDeleteDashboards')->willReturn(true);
		$this->dashboardService->method('deleteDashboard')->willThrowException(new RuntimeException('boom'));

		$response = $this->makeController()->delete(id: 5);

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Operation failed'], actual: $response->getData());
	}//end testDeleteUnexpectedFailureAnswersGenericError()

	/**
	 * The tree is filtered to the UUIDs the caller can see, skipping blank ones.
	 *
	 * @return void
	 */
	public function testTreeIsFilteredToTheVisibleUuids(): void {
		$this->dashboardService->expects($this->once())
			->method('getVisibleToUser')
			->with('alice')
			->willReturn([
				['dashboard' => $this->dashboard(uuid: 'u-1')],
				['dashboard' => $this->dashboard(uuid: '')],
				['dashboard' => $this->dashboard(uuid: null)],
				['dashboard' => $this->dashboard(uuid: 'u-2')],
			]);
		$tree = [['uuid' => 'u-1', 'children' => []]];
		$this->treeService->expects($this->once())
			->method('getFilteredTree')
			->with(['u-1' => true, 'u-2' => true])
			->willReturn($tree);

		$response = $this->makeController()->tree();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: $tree, actual: $response->getData());
	}//end testTreeIsFilteredToTheVisibleUuids()

	/**
	 * The tree is refused for an anonymous caller.
	 *
	 * @return void
	 */
	public function testTreeRefusesAnonymous(): void {
		$this->treeService->expects($this->never())->method('getFilteredTree');

		$response = $this->makeController(userId: null)->tree();

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
	}//end testTreeRefusesAnonymous()

	/**
	 * Activation answers the activated dashboard.
	 *
	 * @return void
	 */
	public function testActivateAnswersTheActivatedDashboard(): void {
		$dashboard = $this->dashboard(uuid: 'u-9');
		$this->dashboardService->expects($this->once())
			->method('activateDashboard')
			->with(9, 'alice')
			->willReturn($dashboard);

		$response = $this->makeController()->activate(id: 9);

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['dashboard' => $dashboard->jsonSerialize()], actual: $response->getData());
	}//end testActivateAnswersTheActivatedDashboard()

	/**
	 * Activating another user's dashboard answers 403.
	 *
	 * @return void
	 */
	public function testActivateForbiddenAnswers403(): void {
		$this->dashboardService->method('activateDashboard')->willThrowException(new ForbiddenException());

		$response = $this->makeController()->activate(id: 9);

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Access denied'], actual: $response->getData());
	}//end testActivateForbiddenAnswers403()

	/**
	 * Activation failing otherwise answers the generic error.
	 *
	 * @return void
	 */
	public function testActivateUnexpectedFailureAnswersGenericError(): void {
		$this->dashboardService->method('activateDashboard')->willThrowException(new RuntimeException('boom'));

		$response = $this->makeController()->activate(id: 9);

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Operation failed'], actual: $response->getData());
	}//end testActivateUnexpectedFailureAnswersGenericError()

	/**
	 * A failing group create answers the generic error.
	 *
	 * @return void
	 */
	public function testCreateGroupFailureAnswersGenericError(): void {
		$creation = $this->createMock(GroupDashboardCreation::class);
		$creation->method('allows')->willReturn(true);
		$this->dashboardService->expects($this->once())
			->method('createGroupShared')
			->willThrowException(new RuntimeException('boom'));

		$response = $this->makeController(groupCreation: $creation)->createGroup(groupId: 'staff', name: 'Team');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Operation failed'], actual: $response->getData());
	}//end testCreateGroupFailureAnswersGenericError()

	/**
	 * A caller outside the group cannot read its dashboard.
	 *
	 * @return void
	 */
	public function testGetGroupOutsideTheGroupAnswers403(): void {
		$this->dashboardService->expects($this->once())
			->method('userCanAccessGroup')
			->with('alice', 'staff')
			->willReturn(false);
		$this->dashboardService->expects($this->never())->method('findGroupDashboard');

		$response = $this->makeController()->getGroup(groupId: 'staff', uuid: 'u-1');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
	}//end testGetGroupOutsideTheGroupAnswers403()

	/**
	 * Deleting a group dashboard anonymously answers 401.
	 *
	 * @return void
	 */
	public function testDeleteGroupAnonymousAnswers401(): void {
		$this->dashboardService->expects($this->never())->method('deleteGroupShared');

		$response = $this->makeController(userId: null)->deleteGroup(groupId: 'staff', uuid: 'u-1');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
	}//end testDeleteGroupAnonymousAnswers401()

	/**
	 * A group delete failing for another reason answers the generic error.
	 *
	 * @return void
	 */
	public function testDeleteGroupUnexpectedFailureAnswersGenericError(): void {
		$this->dashboardService->method('deleteGroupShared')->willThrowException(new RuntimeException('boom'));

		$response = $this->makeController()->deleteGroup(groupId: 'staff', uuid: 'u-1');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Operation failed'], actual: $response->getData());
	}//end testDeleteGroupUnexpectedFailureAnswersGenericError()

	/**
	 * With the quota service wired, the list carries the quota envelope.
	 *
	 * @return void
	 */
	public function testListCarriesTheQuotaEnvelope(): void {
		$dashboard = $this->dashboard(uuid: 'u-1');
		$this->dashboardService->method('getUserDashboards')->with('alice')->willReturn([$dashboard]);
		$quota = $this->createMock(QuotaServiceInterface::class);
		$quota->expects($this->once())
			->method('getQuotaStatus')
			->with('alice')
			->willReturn(['used' => 1, 'limit' => 5]);

		$response = $this->makeController(quota: $quota)->list();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$data = $response->getData();
		$this->assertSame(expected: [$dashboard->jsonSerialize()], actual: $data['items']);
		$this->assertSame(expected: ['used' => 1, 'limit' => 5], actual: $data['quota']);
	}//end testListCarriesTheQuotaEnvelope()

	/**
	 * Publishing an unknown dashboard answers 404 `not_found`.
	 *
	 * @return void
	 */
	public function testPublishUnknownDashboardAnswers404(): void {
		$this->dashboardService->method('publishDashboard')->willThrowException(new DoesNotExistException('gone'));

		$response = $this->makeController()->publish(uuid: 'u-404');

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		$this->assertSame(expected: ['status' => 'error', 'error' => 'not_found'], actual: $response->getData());
	}//end testPublishUnknownDashboardAnswers404()
}//end class

<?php

/**
 * DashboardApiController look test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-each-dashboard-can-have-its-own-look-req-thm-001
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\ActorResponses;
use OCA\LaunchPad\Controller\DashboardApiAccess;
use OCA\LaunchPad\Controller\DashboardApiController;
use OCA\LaunchPad\Controller\DashboardApiHistory;
use OCA\LaunchPad\Controller\DashboardApiServices;
use OCA\LaunchPad\Controller\RequestActor;
use OCA\LaunchPad\Controller\ResponseHelper;
use OCA\LaunchPad\Controller\UserResponses;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Exception\ContrastTooLowException;
use OCA\LaunchPad\Service\ActionAuthService;
use OCA\LaunchPad\Service\AnalyticsService;
use OCA\LaunchPad\Service\DashboardService;
use OCA\LaunchPad\Service\DashboardTreeService;
use OCA\LaunchPad\Service\DashboardVersionService;
use OCA\LaunchPad\Service\PermissionService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The look on the update route: it needs the layout permission, and a pale accent answers 400 with the ratio.
 */
#[CoversClass(\OCA\LaunchPad\Controller\DashboardApiController::class)]
#[UsesClass(\OCA\LaunchPad\Controller\ResponseHelper::class)]
#[UsesTrait(\OCA\LaunchPad\Controller\RespondsWithErrors::class)]
#[UsesClass(\OCA\LaunchPad\Controller\DashboardApiHistory::class)]
#[UsesClass(\OCA\LaunchPad\Controller\DashboardApiServices::class)]
#[UsesClass(\OCA\LaunchPad\Controller\RequestActor::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Exception\ContrastTooLowException::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardLook::class)]
#[UsesClass(\OCA\LaunchPad\Controller\ActorResponses::class)]
#[UsesClass(\OCA\LaunchPad\Controller\DashboardApiAccess::class)]
#[UsesClass(\OCA\LaunchPad\Controller\UserResponses::class)]
#[UsesClass(\OCA\LaunchPad\Controller\DashboardApiWidgets::class)]
class DashboardApiControllerLookTest extends TestCase {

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
	 * @param list<string> $admins    The administrators.
	 * @param array<string, mixed> $params The request body fields getParam answers.
	 *
	 * @return DashboardApiController
	 */
	private function controller(?string $sessionUid, ?string $userId, string $allowed='alice', bool $denyAction=false, array $admins=[], array $params=[]): DashboardApiController {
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
		foreach (['canEditDashboard', 'canEditDashboardMetadata'] as $method) {
			$permissions->method($method)->willReturnCallback(
				function (string $userId, int $dashboardId) use ($method, $allowed): bool {
					$this->asked[] = [$method, $userId, $dashboardId];
					return $userId === $allowed;
				}
			);
		}

		$service = $this->createMock(DashboardService::class);
		// The dashboard exists: a refused update stays 403 (a deleted one is 404, REQ-LOCK-008).
		$service->method('dashboardExists')->willReturn(true);
		$service->method('isAdmin')->willReturnCallback(static fn (string $userId): bool => in_array($userId, $admins, true));
		$service->method('updateDashboard')->willReturnCallback(
			function (int $dashboardId, string $userId, array $data): Dashboard {
				$this->saved[] = [$dashboardId, $userId, $data];
				if (($data['themeAccent'] ?? '') === '#f5f5dc') {
					throw new ContrastTooLowException(ratio: 1.1);
				}

				return new Dashboard();
			}
		);

		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key) => $key === 'userId' ? 'alice' : ($params[$key] ?? null)
		);

		return new DashboardApiController(
			request: $request,
			services: new DashboardApiServices(dashboardService: $service),
			access: new DashboardApiAccess(permissionService: $permissions, history: new DashboardApiHistory(
				treeService: $this->createMock(DashboardTreeService::class),
				versionService: $this->versionServiceRunningSaves(),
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

	public function testALookNeedsTheLayoutPermissionNotJustMetadata(): void {
		$response = $this->controller(sessionUid: 'alice', userId: 'alice', params: ['themeAccent' => '#1f5c3a'])->update(id: 7);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame([['canEditDashboard', 'alice', 7]], $this->asked);
		$this->assertSame(['themeAccent' => '#1f5c3a'], $this->saved[0][2], 'only the field sent is patched');
	}

	public function testARenameStaysAMetadataEdit(): void {
		$this->controller(sessionUid: 'alice', userId: 'alice')->update(id: 7, name: 'Team Groen');

		$this->assertSame([['canEditDashboardMetadata', 'alice', 7]], $this->asked);
	}

	public function testSomeoneWithoutTheLayoutPermissionCannotChangeTheLook(): void {
		$response = $this->controller(sessionUid: 'bob', userId: 'bob', params: ['themeBackgroundColor' => '#12301f'])->update(id: 7);

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame([], $this->saved);
	}

	public function testAPaleAccentAnswers400WithTheRatio(): void {
		$response = $this->controller(sessionUid: 'alice', userId: 'alice', params: ['themeAccent' => '#f5f5dc'])->update(id: 7);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(
			['status' => 'error', 'error' => 'contrast_too_low', 'ratio' => 1.1, 'message' => 'Buttons in this color are hard to see (contrast 1.1 to 1, needs 3 to 1)'],
			$response->getData()
		);
	}

	public function testAnEmptyValueIsSentOnToClearTheLook(): void {
		$this->controller(sessionUid: 'alice', userId: 'alice', params: ['themeBackgroundResource' => ''])->update(id: 7);

		$this->assertSame(['themeBackgroundResource' => ''], $this->saved[0][2]);
		$this->assertSame([['canEditDashboard', 'alice', 7]], $this->asked);
	}

	/**
	 * The spec's scenario "Non-administrator refused" (REQ-THM-003).
	 */
	public function testANonAdministratorWithFullPermissionCannotSetCustomCss(): void {
		$response = $this->controller(sessionUid: 'alice', userId: 'alice', params: ['customCss' => '.tile { color: red }'])->update(id: 7);

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame([], $this->saved, 'no CSS is stored');
		$this->assertSame([['canEditDashboard', 'alice', 7]], $this->asked, 'custom CSS is not a metadata edit');
	}

	public function testAnAdministratorsCustomCssIsPassedOnToBeCleaned(): void {
		$response = $this->controller(sessionUid: 'alice', userId: 'alice', admins: ['alice'], params: ['customCss' => '.tile { color: red }'])->update(id: 7);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['customCss' => '.tile { color: red }'], $this->saved[0][2]);
	}

	public function testALookValueThatIsNoStringLeavesTheLookAloneAndStaysAMetadataEdit(): void {
		$response = $this->controller(sessionUid: 'alice', userId: 'alice', params: ['themeAccent' => ['#1f5c3a'], 'customCss' => 7])->update(id: 7, name: 'Team Groen');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame([['canEditDashboardMetadata', 'alice', 7]], $this->asked);
		$this->assertSame(['name' => 'Team Groen'], $this->saved[0][2]);
	}

	/**
	 * A version service mock that runs the save it wraps, as the real one
	 * does (REQ-VERS-010).
	 *
	 * @return DashboardVersionService The mock.
	 */
	private function versionServiceRunningSaves(): DashboardVersionService {
		$versions = $this->createMock(DashboardVersionService::class);
		$versions->method('saveWithVersion')->willReturnCallback(
			static fn (int $dashboardId, string $createdBy, \Closure $save): \OCA\LaunchPad\Db\Dashboard => $save()
		);
		return $versions;
	}//end versionServiceRunningSaves()
}

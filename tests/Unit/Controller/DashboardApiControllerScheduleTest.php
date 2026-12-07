<?php

/**
 * The schedule endpoint takes a take-down time, alone or with a go-live
 * time (sharing-dashboard-schedule-screen REQ-SCHEDUI-001, REQ-SCHEDUI-002).
 *
 * @category Test
 * @package  Unit\Controller
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\DashboardApiServices;
use OCA\LaunchPad\Controller\DashboardApiHistory;
use OCA\LaunchPad\Controller\RequestActor;
use OCA\LaunchPad\Controller\DashboardApiController;
use OCA\LaunchPad\Db\Dashboard;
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
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\LaunchPad\Controller\ResponseHelper;
use Psr\Log\NullLogger;
use OCA\LaunchPad\Controller\ActorResponses;
use OCA\LaunchPad\Controller\DashboardApiAccess;
use OCA\LaunchPad\Controller\UserResponses;

class DashboardApiControllerScheduleTest extends TestCase {
	private $dashboardService;

	private function controller(): DashboardApiController {
		$this->dashboardService = $this->dashboardService ?? $this->createMock(DashboardService::class);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('sanne');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new DashboardApiController(
			request: $this->createMock(IRequest::class),
			services: new DashboardApiServices(
				dashboardService: $this->dashboardService
			),
			access: new DashboardApiAccess(permissionService: $this->createMock(originalClassName: PermissionService::class), history: new DashboardApiHistory(
				treeService: $this->createMock(DashboardTreeService::class),
				versionService: $this->createMock(DashboardVersionService::class),
				analyticsService: $this->createMock(AnalyticsService::class),
				logger: $this->createMock(LoggerInterface::class)
			)),
			context: new ActorResponses(actor: new RequestActor(
				userSession: $session,
				actionAuth: $this->createMock(ActionAuthService::class)
			), responses: new UserResponses(userId: 'sanne', responseHelper: new ResponseHelper(logger: new NullLogger())))
		);
	}

	public function testATakeDownTimeAloneIsPassedOn(): void {
		$this->dashboardService = $this->createMock(DashboardService::class);
		$this->dashboardService->expects($this->once())
			->method('schedule')
			->with(uuid: 'open-day', publishAt: null, userId: 'sanne', unpublishAt: '2026-10-02T17:00:00+02:00')
			->willReturn(new Dashboard());

		$response = $this->controller()->schedule(uuid: 'open-day', publishAt: null, unpublishAt: '2026-10-02T17:00:00+02:00');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	/**
	 * publication-is-a-version REQ-PUB-004: DELETE on the schedule cancels it.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-publishing-can-be-scheduled-on-the-draft-req-pub-004
	 */
	public function testCancellingTheSchedule(): void {
		$dashboard = new Dashboard();
		$dashboard->setUuid('open-day');
		$this->dashboardService = $this->createMock(DashboardService::class);
		$this->dashboardService->expects($this->once())
			->method('cancelSchedule')
			->with(uuid: 'open-day', userId: 'sanne')
			->willReturn($dashboard);

		$response = $this->controller()->cancelSchedule(uuid: 'open-day');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('open-day', $response->getData()['dashboard']['uuid'] ?? $response->getData()['data']['dashboard']['uuid'] ?? null);
	}

	/**
	 * publication-is-a-version REQ-PUB-005: a member who may not publish gets 403; a past take-down 400.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-who-may-publish-req-pub-005
	 */
	public function testPublishRefusals(): void {
		$this->dashboardService = $this->createMock(DashboardService::class);
		$this->dashboardService->method('publishDashboard')->willReturnCallback(
			static function (string $uuid, string $userId, ?string $unpublishAt) {
				if ($unpublishAt !== null) {
					throw new \InvalidArgumentException(DashboardService::ERR_SCHEDULE_PAST_DATE);
				}

				throw new \Exception(DashboardService::ERR_FORBIDDEN_NOT_OWNER_OR_ADMIN);
			}
		);

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller()->publish(uuid: 'open-day')->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller()->publish(uuid: 'open-day', unpublishAt: '2020-01-01 00:00:00')->getStatus());
	}

	public function testNeitherTimeIsRefused(): void {
		$response = $this->controller()->schedule(uuid: 'open-day');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}
}

<?php

/**
 * Unit tests for LeaverHandoverListener.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Listener;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Listener\LeaverHandoverListener;
use OCA\LaunchPad\Service\DashboardShareService;
use OCA\LaunchPad\Service\LeaverHandover;
use OCP\EventDispatcher\Event;
use OCP\IUser;
use OCP\User\Events\BeforeUserDeletedEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A leaver's own dashboards go to the handover target before the account is deleted.
 */
#[CoversClass(LeaverHandoverListener::class)]
final class LeaverHandoverListenerTest extends TestCase {

	/**
	 * Picks the handover target.
	 *
	 * @var LeaverHandover&MockObject
	 */
	private LeaverHandover&MockObject $handover;

	/**
	 * Lists, transfers and notifies dashboards.
	 *
	 * @var DashboardShareService&MockObject
	 */
	private DashboardShareService&MockObject $shares;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Set up the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->handover = $this->createMock(type: LeaverHandover::class);
		$this->shares   = $this->createMock(type: DashboardShareService::class);
		$this->logger   = $this->createMock(type: LoggerInterface::class);
	}//end setUp()

	/**
	 * The listener under test.
	 *
	 * @return LeaverHandoverListener
	 */
	private function listener(): LeaverHandoverListener {
		return new LeaverHandoverListener(handover: $this->handover, shares: $this->shares, logger: $this->logger);
	}//end listener()

	/**
	 * The event for a leaver with uid bob.
	 *
	 * @return BeforeUserDeletedEvent
	 */
	private function leaving(): BeforeUserDeletedEvent {
		$user = $this->createStub(type: IUser::class);
		$user->method('getUID')->willReturn('bob');

		return new BeforeUserDeletedEvent(user: $user);
	}//end leaving()

	/**
	 * A dashboard with an id and a name, made from a template or not.
	 *
	 * @param int      $id       The dashboard id.
	 * @param string   $name     The dashboard name.
	 * @param int|null $template The template it is based on.
	 *
	 * @return Dashboard
	 */
	private static function dashboard(int $id, string $name, ?int $template=null): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setId($id);
		$dashboard->setName($name);
		$dashboard->setBasedOnTemplate($template);

		return $dashboard;
	}//end dashboard()

	/**
	 * Each own dashboard is transferred to the target and the target is told; a template copy stays.
	 *
	 * @return void
	 */
	public function testOwnDashboardsGoToTheTargetAndTemplateCopiesStay(): void {
		$this->handover->method('targetFor')->willReturn('carol');
		$this->shares->expects($this->once())->method('ownedDashboards')->with('bob')->willReturn(
			[self::dashboard(id: 1, name: 'Sales'), self::dashboard(id: 2, name: 'From template', template: 9), self::dashboard(id: 3, name: 'Ops')]
		);

		$transfers = [];
		$this->shares->method('transferOwnership')->willReturnCallback(
			static function (int $dashboardId, string $newUserId) use (&$transfers): void {
				$transfers[] = [$dashboardId, $newUserId];
			}
		);
		$notices = [];
		$this->shares->method('notifyOwnershipTransferred')->willReturnCallback(
			static function (string $newOwnerId, int $dashboardId, string $dashboardName) use (&$notices): void {
				$notices[] = [$newOwnerId, $dashboardId, $dashboardName];
			}
		);
		$this->logger->expects($this->never())->method('error');

		$this->listener()->handle(event: $this->leaving());

		$this->assertSame(expected: [[1, 'carol'], [3, 'carol']], actual: $transfers);
		$this->assertSame(expected: [['carol', 1, 'Sales'], ['carol', 3, 'Ops']], actual: $notices);
	}//end testOwnDashboardsGoToTheTargetAndTemplateCopiesStay()

	/**
	 * Without a handover target nothing is listed or transferred.
	 *
	 * @return void
	 */
	public function testWithoutATargetNothingIsHandedOver(): void {
		$this->handover->method('targetFor')->willReturn(null);
		$this->shares->expects($this->never())->method('ownedDashboards');
		$this->shares->expects($this->never())->method('transferOwnership');

		$this->listener()->handle(event: $this->leaving());
	}//end testWithoutATargetNothingIsHandedOver()

	/**
	 * Another event is ignored.
	 *
	 * @return void
	 */
	public function testAnotherEventIsIgnored(): void {
		$this->handover->expects($this->never())->method('targetFor');
		$this->shares->expects($this->never())->method('ownedDashboards');

		$this->listener()->handle(event: new Event());
	}//end testAnotherEventIsIgnored()

	/**
	 * A failed transfer is logged and the next dashboard is still handed over, without a notice for the failed one.
	 *
	 * @return void
	 */
	public function testAFailedTransferIsLoggedAndTheRestGoOn(): void {
		$this->handover->method('targetFor')->willReturn('carol');
		$this->shares->method('ownedDashboards')->willReturn([self::dashboard(id: 1, name: 'Sales'), self::dashboard(id: 3, name: 'Ops')]);
		$this->shares->method('transferOwnership')->willReturnCallback(
			static function (int $dashboardId): void {
				if ($dashboardId === 1) {
					throw new RuntimeException(message: 'locked');
				}
			}
		);
		$this->shares->expects($this->once())->method('notifyOwnershipTransferred')->with('carol', 3, 'Ops');
		$this->logger->expects($this->once())->method('error')->with(
			$this->stringContains(string: 'could not hand over dashboard 1: locked'),
			['app' => 'launchpad']
		);

		$this->listener()->handle(event: $this->leaving());
	}//end testAFailedTransferIsLoggedAndTheRestGoOn()
}//end class

<?php

/**
 * Unit tests for StoreInstallsListener.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/store-page-board-sync/specs/dashboard-store/spec.md#requirement-req-store-011-an-installed-template-opens-instead-of-installing-again
 */

declare(strict_types=1);

namespace Unit\Listener;

use DateTimeImmutable;
use OCA\LaunchPad\Event\DashboardDeletedEvent;
use OCA\LaunchPad\Listener\StoreInstallsListener;
use OCA\LaunchPad\Service\StoreInstalls;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Deleting a dashboard forgets its marketplace install, and a failure never escapes.
 */
#[CoversClass(\OCA\LaunchPad\Listener\StoreInstallsListener::class)]
#[UsesClass(\OCA\LaunchPad\Event\DashboardDeletedEvent::class)]
class StoreInstallsListenerTest extends TestCase {

	/**
	 * A deleted-dashboard event for the given database id.
	 *
	 * @param int|null $dashboardId The dashboard's database id, or null when unknown.
	 *
	 * @return DashboardDeletedEvent The event.
	 */
	private function deleted(?int $dashboardId): DashboardDeletedEvent {
		return new DashboardDeletedEvent(
			dashboardUuid: 'uuid-1',
			ownerUserId: 'alice',
			type: 'personal',
			deletedAt: new DateTimeImmutable(datetime: '2026-12-30T09:00:00+00:00'),
			dashboardId: $dashboardId,
		);
	}//end deleted()

	/**
	 * The install records of the deleted dashboard are forgotten, and the count is logged.
	 *
	 * @return void
	 */
	public function testTheInstallOfTheDeletedDashboardIsForgotten(): void {
		$installs = $this->createMock(type: StoreInstalls::class);
		$installs->expects($this->once())->method('forget')->with(dashboardId: 17)->willReturn(2);
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with(
			'launchpad StoreInstallsListener: dropped 2 marketplace install records for dashboard uuid-1',
			['app' => 'launchpad']
		);

		(new StoreInstallsListener(installs: $installs, logger: $logger))->handle($this->deleted(dashboardId: 17));
	}//end testTheInstallOfTheDeletedDashboardIsForgotten()

	/**
	 * An event without a database id forgets nothing and still reports a count of zero.
	 *
	 * @return void
	 */
	public function testAnEventWithoutADashboardIdForgetsNothing(): void {
		$installs = $this->createMock(type: StoreInstalls::class);
		$installs->expects($this->never())->method('forget');
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with(
			'launchpad StoreInstallsListener: dropped 0 marketplace install records for dashboard uuid-1',
			['app' => 'launchpad']
		);

		(new StoreInstallsListener(installs: $installs, logger: $logger))->handle($this->deleted(dashboardId: null));
	}//end testAnEventWithoutADashboardIdForgetsNothing()

	/**
	 * A failing install record is logged as a warning and does not escape the listener.
	 *
	 * @return void
	 */
	public function testAFailureIsLoggedAndDoesNotEscape(): void {
		$installs = $this->createStub(type: StoreInstalls::class);
		$installs->method('forget')->willThrowException(new RuntimeException(message: 'db down'));
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'launchpad StoreInstallsListener: failed for dashboard uuid-1: db down',
			['app' => 'launchpad']
		);

		(new StoreInstallsListener(installs: $installs, logger: $logger))->handle($this->deleted(dashboardId: 5));
	}//end testAFailureIsLoggedAndDoesNotEscape()

	/**
	 * An event of another kind is ignored.
	 *
	 * @return void
	 */
	public function testAnotherEventIsIgnored(): void {
		$installs = $this->createMock(type: StoreInstalls::class);
		$installs->expects($this->never())->method('forget');
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->never())->method('debug');

		(new StoreInstallsListener(installs: $installs, logger: $logger))->handle(new Event());
	}//end testAnotherEventIsIgnored()
}//end class

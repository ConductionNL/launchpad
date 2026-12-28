<?php

/**
 * DashboardDiscussionListener Test
 *
 * A changed audience syncs the discussion object of the dashboard or of an
 * owner's dashboards; a deleted dashboard removes it.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Listener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/openregister-leaf-integrations/tasks.md#task-8
 */

declare(strict_types=1);

namespace Unit\Listener;

use DateTimeImmutable;
use OCA\LaunchPad\BackgroundJob\DashboardDiscussionRemovalJob;
use OCA\LaunchPad\Event\DashboardAudienceChangedEvent;
use OCA\LaunchPad\Event\DashboardDeletedEvent;
use OCA\LaunchPad\Listener\DashboardDiscussionListener;
use OCA\LaunchPad\Service\Discussion\DashboardDiscussionMirror;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for {@see DashboardDiscussionListener}.
 */
class DashboardDiscussionListenerTest extends TestCase {

	/**
	 * A changed audience syncs its dashboard, a deleted dashboard queues the
	 * removal of its object, and an unrelated event does neither.
	 *
	 * @return void
	 */
	public function testEachEventReachesItsMirrorCall(): void {
		$mirror = $this->createMock(DashboardDiscussionMirror::class);
		$mirror->expects($this->once())->method('syncDashboard')->with(7);
		$mirror->expects($this->never())->method('remove');
		$jobs = $this->createMock(IJobList::class);
		$jobs->expects($this->once())->method('add')->with(DashboardDiscussionRemovalJob::class, ['dashboardUuid' => 'uuid-7']);
		$listener = new DashboardDiscussionListener(mirror: $mirror, jobList: $jobs);

		$listener->handle(event: new DashboardAudienceChangedEvent(dashboardId: 7));
		$listener->handle(event: $this->deleted(uuid: 'uuid-7'));
		$listener->handle(event: new Event());
	}//end testEachEventReachesItsMirrorCall()

	/**
	 * A deleted dashboard without a uuid queues nothing.
	 *
	 * @return void
	 */
	public function testADeletedDashboardWithoutUuidQueuesNothing(): void {
		$jobs = $this->createMock(IJobList::class);
		$jobs->expects($this->never())->method('add');
		$listener = new DashboardDiscussionListener(mirror: $this->createStub(DashboardDiscussionMirror::class), jobList: $jobs);

		$listener->handle(event: $this->deleted(uuid: ''));
	}//end testADeletedDashboardWithoutUuidQueuesNothing()

	/**
	 * A deleted-dashboard event.
	 *
	 * @param string $uuid The dashboard's uuid.
	 *
	 * @return DashboardDeletedEvent
	 */
	private function deleted(string $uuid): DashboardDeletedEvent {
		return new DashboardDeletedEvent(
			dashboardUuid: $uuid,
			ownerUserId: 'alice',
			type: 'user',
			deletedAt: new DateTimeImmutable(),
			dashboardId: 7
		);
	}//end deleted()
}//end class

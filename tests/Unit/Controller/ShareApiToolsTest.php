<?php

/**
 * Unit tests for ShareApiTools.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/openregister-leaf-integrations/tasks.md#task-8
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\ShareApiTools;
use OCA\LaunchPad\Event\DashboardAudienceChangedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IGroupManager;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A changed share announces the dashboard whose audience changed, once per dashboard.
 */
#[CoversClass(\OCA\LaunchPad\Controller\ShareApiTools::class)]
#[UsesClass(\OCA\LaunchPad\Event\DashboardAudienceChangedEvent::class)]
class ShareApiToolsTest extends TestCase {

	/**
	 * Build the tools around a dispatcher that records every event it is handed.
	 *
	 * @param list<Event> $dispatched Receives the dispatched events.
	 *
	 * @return ShareApiTools The tools under test.
	 */
	private function toolsRecordingInto(array &$dispatched): ShareApiTools {
		$events = $this->createStub(type: IEventDispatcher::class);
		$events->method('dispatchTyped')->willReturnCallback(
			static function (Event $event) use (&$dispatched): void {
				$dispatched[] = $event;
			}
		);

		return new ShareApiTools(
			userManager: $this->createStub(type: IUserManager::class),
			groupManager: $this->createStub(type: IGroupManager::class),
			logger: new NullLogger(),
			events: $events,
		);
	}//end toolsRecordingInto()

	/**
	 * One changed audience dispatches one event naming that dashboard.
	 *
	 * @return void
	 */
	public function testAudienceChangedDispatchesTheDashboardId(): void {
		$dispatched = [];
		$this->toolsRecordingInto(dispatched: $dispatched)->audienceChanged(dashboardId: 42);

		$this->assertCount(expectedCount: 1, haystack: $dispatched);
		$this->assertInstanceOf(expected: DashboardAudienceChangedEvent::class, actual: $dispatched[0]);
		$this->assertSame(expected: 42, actual: $dispatched[0]->dashboardId);
	}//end testAudienceChangedDispatchesTheDashboardId()

	/**
	 * Several dashboards dispatch one event each, in the order given.
	 *
	 * @return void
	 */
	public function testAudiencesChangedDispatchesOneEventPerDashboardInOrder(): void {
		$dispatched = [];
		$this->toolsRecordingInto(dispatched: $dispatched)->audiencesChanged(dashboardIds: [7, 3, 9]);

		$this->$ids = array_map(static fn (DashboardAudienceChangedEvent $event): int => $event->dashboardId, $dispatched);
		$this->assertSame(expected: [7, 3, 9], actual: $ids);
	}//end testAudiencesChangedDispatchesOneEventPerDashboardInOrder()

	/**
	 * An empty list dispatches nothing.
	 *
	 * @return void
	 */
	public function testAudiencesChangedWithNoDashboardsDispatchesNothing(): void {
		$dispatched = [];
		$this->toolsRecordingInto(dispatched: $dispatched)->audiencesChanged(dashboardIds: []);

		$this->assertSame(expected: [], actual: $dispatched);
	}//end testAudiencesChangedWithNoDashboardsDispatchesNothing()

	/**
	 * Without a dispatcher the announcement is a silent no-op.
	 *
	 * @return void
	 */
	public function testAudienceChangedWithoutADispatcherDoesNothing(): void {
		$tools = new ShareApiTools(
			userManager: $this->createStub(type: IUserManager::class),
			groupManager: $this->createStub(type: IGroupManager::class),
			logger: new NullLogger(),
		);

		$tools->audienceChanged(dashboardId: 1);
		$tools->audiencesChanged(dashboardIds: [1, 2]);
		$this->assertNull(actual: $tools->events);
	}//end testAudienceChangedWithoutADispatcherDoesNothing()
}//end class

<?php

/**
 * Unit tests for TranslationsListener.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard-cascade-events/spec.md
 */

declare(strict_types=1);

namespace Unit\Listener;

use DateTimeImmutable;
use OCA\LaunchPad\Db\DashboardTranslationMapper;
use OCA\LaunchPad\Event\DashboardDeletedEvent;
use OCA\LaunchPad\Listener\TranslationsListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Deleting a dashboard deletes its translation rows, and a failure never escapes.
 */
#[CoversClass(\OCA\LaunchPad\Listener\TranslationsListener::class)]
#[UsesClass(\OCA\LaunchPad\Event\DashboardDeletedEvent::class)]
class TranslationsListenerTest extends TestCase {

	/**
	 * A deleted-dashboard event for the dashboard with uuid "uuid-9".
	 *
	 * @return DashboardDeletedEvent The event.
	 */
	private function deleted(): DashboardDeletedEvent {
		return new DashboardDeletedEvent(
			dashboardUuid: 'uuid-9',
			ownerUserId: 'alice',
			type: 'personal',
			deletedAt: new DateTimeImmutable(datetime: '2026-12-30T09:00:00+00:00'),
		);
	}//end deleted()

	/**
	 * The rows of the deleted dashboard are removed by its uuid, and the count is logged.
	 *
	 * @return void
	 */
	public function testTheTranslationRowsOfTheDeletedDashboardAreDeleted(): void {
		$mapper = $this->createMock(type: DashboardTranslationMapper::class);
		$mapper->expects($this->once())->method('deleteByDashboardUuid')->with(dashboardUuid: 'uuid-9')->willReturn(3);
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with(
			'launchpad TranslationsListener: deleted 3 translation rows for dashboard uuid-9',
			['app' => 'launchpad']
		);

		(new TranslationsListener(translationMapper: $mapper, logger: $logger))->handle($this->deleted());
	}//end testTheTranslationRowsOfTheDeletedDashboardAreDeleted()

	/**
	 * A failing mapper is logged as a warning and does not escape the listener.
	 *
	 * @return void
	 */
	public function testAFailureIsLoggedAndDoesNotEscape(): void {
		$mapper = $this->createStub(type: DashboardTranslationMapper::class);
		$mapper->method('deleteByDashboardUuid')->willThrowException(new RuntimeException(message: 'db down'));
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'launchpad TranslationsListener: failed for dashboard uuid-9: db down',
			['app' => 'launchpad']
		);

		(new TranslationsListener(translationMapper: $mapper, logger: $logger))->handle($this->deleted());
	}//end testAFailureIsLoggedAndDoesNotEscape()
}//end class

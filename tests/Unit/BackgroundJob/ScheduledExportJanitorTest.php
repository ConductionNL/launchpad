<?php

/**
 * Unit tests for ScheduledExportJanitor.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/scheduled-exports/specs/scheduled-exports/spec.md#requirement-req-sch-007-retention-policy-enforced-by-janitor
 */

declare(strict_types=1);

namespace Unit\BackgroundJob;

use OCA\LaunchPad\BackgroundJob\ScheduledExportJanitor;
use OCA\LaunchPad\Service\ScheduledExport\RetentionJanitor;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;

/**
 * The hourly job runs one retention sweep and reports what it purged.
 */
#[CoversClass(\OCA\LaunchPad\BackgroundJob\ScheduledExportJanitor::class)]
class ScheduledExportJanitorTest extends TestCase {

	/**
	 * The job runs once an hour.
	 *
	 * @return void
	 */
	public function testTheJobRunsOnceAnHour(): void {
		$job = new ScheduledExportJanitor(
			time: $this->createStub(type: ITimeFactory::class),
			janitor: $this->createStub(type: RetentionJanitor::class),
			logger: $this->createStub(type: LoggerInterface::class),
		);

		$this->assertSame(expected: 3600, actual: $job->getInterval());
	}//end testTheJobRunsOnceAnHour()

	/**
	 * One run sweeps once and logs the counts the sweep returned.
	 *
	 * @return void
	 */
	public function testARunSweepsOnceAndLogsTheCounts(): void {
		$janitor = $this->createMock(type: RetentionJanitor::class);
		$janitor->expects($this->once())->method('sweep')->willReturn(['artefactsPurged' => 4, 'runsDeleted' => 2]);

		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			'launchpad scheduled export retention: purged artefacts of 4 runs, deleted 2 runs',
			['app' => 'launchpad', 'artefactsPurged' => 4, 'runsDeleted' => 2]
		);

		$job = new ScheduledExportJanitor(time: $this->createStub(type: ITimeFactory::class), janitor: $janitor, logger: $logger);
		(new ReflectionClass(objectOrClass: $job))->getMethod(name: 'run')->invoke($job, null);
	}//end testARunSweepsOnceAndLogsTheCounts()
}//end class

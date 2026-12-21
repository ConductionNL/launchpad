<?php

/**
 * SummaryMailJob Test
 *
 * Unit tests for the hourly summary-mail job: it runs every hour and
 * hands the clock's current moment to SummaryMailService::sendDue().
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\BackgroundJob
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\BackgroundJob;

use DateTimeImmutable;
use OCA\LaunchPad\BackgroundJob\SummaryMailJob;
use OCA\LaunchPad\Service\SummaryMailService;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\LaunchPad\BackgroundJob\SummaryMailJob::class)]
class SummaryMailJobTest extends TestCase {

	/**
	 * The job runs once an hour.
	 *
	 * @return void
	 */
	public function testRunsEveryHour(): void {
		$job = new SummaryMailJob(
			time: $this->createMock(originalClassName: ITimeFactory::class),
			summary: $this->createMock(originalClassName: SummaryMailService::class)
		);

		$this->assertSame(3600, $job->getInterval());
	}//end testRunsEveryHour()

	/**
	 * A run sends the summaries due at the clock's current moment.
	 *
	 * @return void
	 */
	public function testRunSendsTheSummariesDueNow(): void {
		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getTime')->willReturn(1798000000);
		$summary = $this->createMock(originalClassName: SummaryMailService::class);
		$summary->expects($this->once())
			->method('sendDue')
			->with($this->callback(
				callback: static fn (DateTimeImmutable $now): bool => $now->getTimestamp() === 1798000000
			));
		$job = new SummaryMailJob(time: $time, summary: $summary);

		$method = new ReflectionMethod(SummaryMailJob::class, 'run');
		$method->invoke($job, null);
	}//end testRunSendsTheSummariesDueNow()
}//end class

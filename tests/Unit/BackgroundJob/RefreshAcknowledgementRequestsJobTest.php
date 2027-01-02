<?php

/**
 * Tests for the job that refreshes the acknowledgement requests.
 *
 * @category Test
 * @package  OCA\LaunchPad\Tests\Unit\BackgroundJob
 *
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace Unit\BackgroundJob;

use OCA\LaunchPad\BackgroundJob\RefreshAcknowledgementRequestsJob;
use OCA\LaunchPad\Kernel\Contracts\AcknowledgementServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;

/**
 * The hourly refresh of the acknowledgement requests.
 */
#[CoversClass(RefreshAcknowledgementRequestsJob::class)]
final class RefreshAcknowledgementRequestsJobTest extends TestCase {

	/**
	 * Build the job over a service double and a logger double.
	 *
	 * @param AcknowledgementServiceInterface $service The service double.
	 * @param LoggerInterface                 $logger  The logger double.
	 *
	 * @return RefreshAcknowledgementRequestsJob
	 */
	private function job(AcknowledgementServiceInterface $service, LoggerInterface $logger): RefreshAcknowledgementRequestsJob {
		$time = $this->createStub(ITimeFactory::class);
		$time->method('getTime')->willReturn(1000);

		return new RefreshAcknowledgementRequestsJob(time: $time, acknowledgements: $service, logger: $logger);
	}//end job()

	/**
	 * Run the protected run() method.
	 *
	 * @param RefreshAcknowledgementRequestsJob $job The job.
	 *
	 * @return void
	 */
	private function invokeRun(RefreshAcknowledgementRequestsJob $job): void {
		(new ReflectionClass($job))->getMethod('run')->invoke($job, null);
	}//end invokeRun()

	/**
	 * The job runs once an hour.
	 *
	 * @return void
	 */
	public function testRunsEveryHour(): void {
		$job = $this->job($this->createStub(AcknowledgementServiceInterface::class), $this->createStub(LoggerInterface::class));

		$this->assertSame(3600, $job->getInterval());
	}//end testRunsEveryHour()

	/**
	 * One run lists the widgets that ask for confirmation, which saves each audience, and logs the count.
	 *
	 * @return void
	 */
	public function testRunBuildsEveryReportOnceAndLogsTheCount(): void {
		$service = $this->createMock(AcknowledgementServiceInterface::class);
		$service->expects($this->once())->method('listAcknowledged')->willReturn([['announcementKey' => 'a'], ['announcementKey' => 'b']]);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with($this->stringContains('announcements=2'));
		$logger->expects($this->never())->method('warning');

		$this->invokeRun($this->job($service, $logger));
	}//end testRunBuildsEveryReportOnceAndLogsTheCount()

	/**
	 * A failing service is logged as a warning and never escapes the job.
	 *
	 * @return void
	 */
	public function testRunLogsAFailureAndDoesNotThrow(): void {
		$service = $this->createStub(AcknowledgementServiceInterface::class);
		$service->method('listAcknowledged')->willThrowException(new RuntimeException('register down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('launchpad.acknowledgements.refresh_failed', $this->callback(static fn (array $context): bool => $context['exception'] === 'register down'));
		$logger->expects($this->never())->method('debug');

		$this->invokeRun($this->job($service, $logger));
	}//end testRunLogsAFailureAndDoesNotThrow()
}//end class

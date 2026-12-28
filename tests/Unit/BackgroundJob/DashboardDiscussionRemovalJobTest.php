<?php

/**
 * DashboardDiscussionRemovalJob Test
 *
 * The queued job removes the discussion object of the dashboard it names.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\BackgroundJob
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

namespace Unit\BackgroundJob;

use OCA\LaunchPad\BackgroundJob\DashboardDiscussionRemovalJob;
use OCA\LaunchPad\Service\Discussion\DashboardDiscussionMirror;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Unit tests for {@see DashboardDiscussionRemovalJob}.
 */
#[CoversClass(DashboardDiscussionRemovalJob::class)]
class DashboardDiscussionRemovalJobTest extends TestCase {

	/**
	 * The job removes the object of the dashboard it names.
	 *
	 * @return void
	 */
	public function testTheJobRemovesTheNamedDashboardsObject(): void {
		$mirror = $this->createMock(DashboardDiscussionMirror::class);
		$mirror->expects($this->once())->method('remove')->with('uuid-7');

		$this->runJob(mirror: $mirror, argument: ['dashboardUuid' => 'uuid-7']);
	}//end testTheJobRemovesTheNamedDashboardsObject()

	/**
	 * A malformed argument names no dashboard, which the mirror ignores.
	 *
	 * @return void
	 */
	public function testAMalformedArgumentNamesNoDashboard(): void {
		$mirror = $this->createMock(DashboardDiscussionMirror::class);
		$mirror->expects($this->exactly(2))->method('remove')->with('');

		$this->runJob(mirror: $mirror, argument: ['dashboardUuid' => 7]);
		$this->runJob(mirror: $mirror, argument: 'uuid-7');
	}//end testAMalformedArgumentNamesNoDashboard()

	/**
	 * Run the job's protected run() with one argument.
	 *
	 * @param DashboardDiscussionMirror $mirror   The mirror the job writes through.
	 * @param mixed                     $argument The job argument.
	 *
	 * @return void
	 */
	private function runJob(DashboardDiscussionMirror $mirror, mixed $argument): void {
		$job = new DashboardDiscussionRemovalJob(time: $this->createMock(ITimeFactory::class), mirror: $mirror);
		(new ReflectionMethod($job, 'run'))->invoke($job, $argument);
	}//end runJob()
}//end class

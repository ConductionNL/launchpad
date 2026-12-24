<?php

/**
 * MirrorSharedDashboards repair step test
 *
 * Pins that the upgrade step mirrors every shared dashboard once and
 * reports how many it checked.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Repair
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Repair;

use OCA\LaunchPad\Repair\MirrorSharedDashboards;
use OCA\LaunchPad\Service\Discussion\DashboardDiscussionMirror;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Repair\MirrorSharedDashboards::class)]
class MirrorSharedDashboardsTest extends TestCase {

	public function testTheStepMirrorsEverySharedDashboardAndReportsTheCount(): void {
		$mirror = $this->createMock(originalClassName: DashboardDiscussionMirror::class);
		$mirror->expects($this->once())->method('syncAllShared')->willReturn(4);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')
			->with('LaunchPad: 4 shared dashboard(s) checked for a discussion object.');

		$step = new MirrorSharedDashboards(mirror: $mirror);
		$step->run($output);

		$this->assertSame(
			expected: 'Mirror shared Launchpad dashboards in OpenRegister for their discussions',
			actual: $step->getName()
		);
	}//end testTheStepMirrorsEverySharedDashboardAndReportsTheCount()
}//end class

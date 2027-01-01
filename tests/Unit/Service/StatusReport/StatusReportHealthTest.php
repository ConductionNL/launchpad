<?php

/**
 * StatusReportHealthTest
 *
 * The off-track, at-risk and on-track rating, at the edges of each rule.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service\StatusReport
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service\StatusReport;

use OCA\LaunchPad\Service\StatusReport\StatusReportHealth;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Carries the rating trait with the two constants it needs, so it is tested on its own.
 */
#[CoversTrait(StatusReportHealth::class)]
final class StatusReportHealthTest extends TestCase {

	/**
	 * Each case is: open items, overdue items, percent closed, days to the deadline, expected rating.
	 *
	 * @return array<string, array{int, int, int, int|null, string}>
	 */
	public static function ratings(): array {
		return [
			'nothing open, no deadline' => [0, 0, 100, null, 'on-track'],
			'deadline passed but nothing open' => [0, 0, 100, -3, 'on-track'],
			'deadline passed with items open' => [1, 0, 90, -1, 'off-track'],
			'deadline is today with items open and most closed' => [1, 0, 90, 0, 'on-track'],
			'exactly a quarter of the open items overdue' => [4, 1, 80, null, 'at-risk'],
			'more than a quarter of the open items overdue' => [3, 1, 80, null, 'off-track'],
			'one overdue among many open' => [20, 1, 80, null, 'at-risk'],
			'deadline on the near edge, below the done mark' => [5, 0, 74, 14, 'at-risk'],
			'deadline on the near edge, exactly at the done mark' => [5, 0, 75, 14, 'on-track'],
			'deadline just outside the near edge' => [5, 0, 10, 15, 'on-track'],
			'near deadline, items closed, nothing open' => [0, 0, 10, 3, 'on-track'],
			'near deadline with no deadline figure' => [5, 0, 10, null, 'on-track'],
		];
	}//end ratings()

	/**
	 * The rating follows the rules at their boundaries.
	 *
	 * @param int      $open    Open items.
	 * @param int      $overdue Overdue items.
	 * @param int      $closed  Percent closed.
	 * @param int|null $days    Days to the deadline.
	 * @param string   $want    The expected rating.
	 *
	 * @return void
	 */
	#[DataProvider('ratings')]
	public function testTheRatingFollowsTheRulesAtTheirEdges(int $open, int $overdue, int $closed, ?int $days, string $want): void {
		$rater = new class {
			use StatusReportHealth;

			public const NEAR_DAYS = 14;

			public const NEAR_DONE = 75;
		};

		$figures = ['open' => $open, 'overdue' => $overdue, 'percentClosed' => $closed, 'daysToDeadline' => $days];

		$this->assertSame(expected: $want, actual: $rater::health(figures: $figures));
	}//end testTheRatingFollowsTheRulesAtTheirEdges()
}//end class

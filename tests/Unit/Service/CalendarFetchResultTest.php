<?php

/**
 * Tests for CalendarFetchResult: the result shape of a calendar source fetch.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/calendar-widget/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\CalendarFetchResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The result of one fetch, and two results merged.
 */
#[CoversClass(CalendarFetchResult::class)]
class CalendarFetchResultTest extends TestCase {

	/**
	 * A fetch without a failure reports its events and no failures.
	 *
	 * @return void
	 */
	public function testAFetchWithoutAFailureHasNoFailures(): void {
		$event = ['title' => 'Standup', 'start' => '2026-12-28T09:00:00+01:00'];

		$this->assertSame(
			expected: ['events' => [$event], 'failures' => []],
			actual: CalendarFetchResult::build(events: [$event])
		);
	}

	/**
	 * A failed fetch reports its one failure message.
	 *
	 * @return void
	 */
	public function testAFailedFetchHasItsFailure(): void {
		$this->assertSame(
			expected: ['events' => [], 'failures' => ['internal: invalid date range']],
			actual: CalendarFetchResult::build(events: [], failure: 'internal: invalid date range')
		);
	}

	/**
	 * Merging keeps the order: the results so far first, then the source.
	 *
	 * @return void
	 */
	public function testMergingAppendsTheSourceAfterTheResultSoFar(): void {
		$first  = ['events' => [['title' => 'A']], 'failures' => ['internal: down']];
		$second = ['events' => [['title' => 'B'], ['title' => 'C']], 'failures' => ['https://x.test: 404']];

		$this->assertSame(
			expected: [
				'events' => [['title' => 'A'], ['title' => 'B'], ['title' => 'C']],
				'failures' => ['internal: down', 'https://x.test: 404'],
			],
			actual: CalendarFetchResult::merged(result: $first, source: $second)
		);
	}

	/**
	 * A failure is logged with the exception's message and returned as an empty result.
	 *
	 * @return void
	 */
	public function testAnInternalFailureIsLoggedAndReported(): void {
		$exception = new RuntimeException('calendar backend down');
		$logger    = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('Calendar widget internal search failed: calendar backend down', ['exception' => $exception]);

		$this->assertSame(
			expected: ['events' => [], 'failures' => ['internal: calendar backend down']],
			actual: CalendarFetchResult::internalFailure(
				exception: $exception,
				log: [
					'logger' => $logger,
					'message' => 'Calendar widget internal search failed: ',
					'context' => ['exception' => $exception],
				]
			)
		);
	}
}

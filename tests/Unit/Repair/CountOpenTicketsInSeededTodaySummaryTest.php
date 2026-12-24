<?php

/**
 * CountOpenTicketsInSeededTodaySummary test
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

use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Repair\CountOpenTicketsInSeededTodaySummary;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The seeded banner's ticket count reads the Klanttickets figure's statuses; anything else is kept.
 */
#[CoversClass(\OCA\LaunchPad\Repair\CountOpenTicketsInSeededTodaySummary::class)]
#[UsesClass(\OCA\LaunchPad\Db\ContainerChildKeys::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
class CountOpenTicketsInSeededTodaySummaryTest extends TestCase {

	/**
	 * The placements the step updated.
	 *
	 * @var array<int, WidgetPlacement>
	 */
	private array $updated = [];

	/**
	 * The shipped Dutch count gets the open statuses and the new words; the tasks count is kept.
	 *
	 * @return void
	 */
	public function testShippedCountIsRepaired(): void {
		$banner = $this->banner(id: 1, tickets: $this->ticketCount(one: '{n} klantticket dat op jou wacht', other: '{n} klanttickets die op jou wachten'));
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with('1 Today banner(s) count the open tickets.');
		$this->step(found: [$banner])->run($output);

		$counts = $banner->getContentArray()['summary']['counts'];
		$this->assertSame(expected: CountOpenTicketsInSeededTodaySummary::OPEN_STATUSES, actual: $counts[1]['filter']['status']);
		$this->assertSame(expected: '@me', actual: $counts[1]['filter']['assignee']);
		$this->assertSame(expected: ['{n} open klantticket op jouw naam', '{n} open klanttickets op jouw naam'], actual: [$counts[1]['one'], $counts[1]['other']]);
		$this->assertSame(expected: ['needs-action', 'in-process'], actual: $counts[0]['filter']['status']);
		$this->assertSame(expected: [1], actual: array_keys($this->updated));
	}//end testShippedCountIsRepaired()

	/**
	 * An English board gets the English words.
	 *
	 * @return void
	 */
	public function testEnglishWordsAreRepaired(): void {
		$banner = $this->banner(id: 1, tickets: $this->ticketCount(one: '{n} customer ticket waiting on you', other: '{n} customer tickets waiting on you'));
		$this->step(found: [$banner])->run($this->createMock(originalClassName: IOutput::class));

		$count = $banner->getContentArray()['summary']['counts'][1];
		$this->assertSame(expected: ['{n} open customer ticket assigned to you', '{n} open customer tickets assigned to you'], actual: [$count['one'], $count['other']]);
	}//end testEnglishWordsAreRepaired()

	/**
	 * Words a user wrote are kept; only the statuses change.
	 *
	 * @return void
	 */
	public function testOwnWordsAreKept(): void {
		$banner = $this->banner(id: 1, tickets: $this->ticketCount(one: '{n} ticket', other: '{n} tickets'));
		$this->step(found: [$banner])->run($this->createMock(originalClassName: IOutput::class));

		$count = $banner->getContentArray()['summary']['counts'][1];
		$this->assertSame(expected: ['{n} ticket', '{n} tickets'], actual: [$count['one'], $count['other']]);
		$this->assertSame(expected: CountOpenTicketsInSeededTodaySummary::OPEN_STATUSES, actual: $count['filter']['status']);
	}//end testOwnWordsAreKept()

	/**
	 * A count with other statuses, another assignee or no summary at all is untouched.
	 *
	 * @return void
	 */
	public function testOtherShapesAreUntouched(): void {
		$own = $this->ticketCount(one: 'a', other: 'b');
		$own['filter']['status'] = ['new'];
		$team = $this->ticketCount(one: 'a', other: 'b');
		$team['filter']['assignee'] = 'team';
		$plain = new WidgetPlacement();
		$plain->setId(3);
		$plain->setWidgetId('today-first');
		$plain->setContentArray(content: ['showDate' => true]);

		$this->step(found: [$this->banner(id: 1, tickets: $own), $this->banner(id: 2, tickets: $team), $plain])->run($this->createMock(originalClassName: IOutput::class));

		$this->assertSame(expected: [], actual: $this->updated);
	}//end testOtherShapesAreUntouched()

	/**
	 * A second run changes nothing.
	 *
	 * @return void
	 */
	public function testSecondRunIsNoOp(): void {
		$banner = $this->banner(id: 1, tickets: $this->ticketCount(one: '{n} klantticket dat op jou wacht', other: '{n} klanttickets die op jou wachten'));
		$step   = $this->step(found: [$banner]);
		$step->run($this->createMock(originalClassName: IOutput::class));
		$this->updated = [];
		$step->run($this->createMock(originalClassName: IOutput::class));

		$this->assertSame(expected: [], actual: $this->updated);
	}//end testSecondRunIsNoOp()

	/**
	 * A failure is a warning, not an exception.
	 *
	 * @return void
	 */
	public function testFailureIsAWarning(): void {
		$placements = $this->createMock(originalClassName: WidgetPlacementMapper::class);
		$placements->method('findByWidgetId')->willThrowException(new RuntimeException('db down'));
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('warning');
		(new CountOpenTicketsInSeededTodaySummary(
			placements: $placements,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		))->run($output);
	}//end testFailureIsAWarning()

	/**
	 * Build the step over the given today-first placements.
	 *
	 * @param array<int, WidgetPlacement> $found The today-first placements.
	 *
	 * @return CountOpenTicketsInSeededTodaySummary
	 */
	private function step(array $found): CountOpenTicketsInSeededTodaySummary {
		$placements = $this->createMock(originalClassName: WidgetPlacementMapper::class);
		$placements->method('findByWidgetId')->with('today-first')->willReturn($found);
		$placements->method('update')->willReturnCallback(function (WidgetPlacement $p): WidgetPlacement {
			$this->updated[$p->getId()] = $p;
			return $p;
		});

		return new CountOpenTicketsInSeededTodaySummary(
			placements: $placements,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end step()

	/**
	 * The shipped ticket count with the given words.
	 *
	 * @param string $one   The singular form.
	 * @param string $other The plural form.
	 *
	 * @return array<string, mixed>
	 */
	private function ticketCount(string $one, string $other): array {
		return [
			'name'     => 'tickets',
			'register' => 'pipelinq',
			'schema'   => 'ticket',
			'filter'   => ['assignee' => '@me', 'status' => ['new', 'in_progress']],
			'one'      => $one,
			'other'    => $other,
		];
	}//end ticketCount()

	/**
	 * A today-first placement with a tasks count and the given ticket count.
	 *
	 * @param int                  $id      The placement id.
	 * @param array<string, mixed> $tickets The ticket count.
	 *
	 * @return WidgetPlacement
	 */
	private function banner(int $id, array $tickets): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setId($id);
		$placement->setWidgetId('today-first');
		$placement->setDashboardId(1);
		$placement->setContentArray(content: [
			'summary' => [
				'text'   => 'Je hebt {tasks} en {tickets}.',
				'counts' => [
					['name' => 'tasks', 'register' => 'tasks', 'schema' => 'nc-task', 'filter' => ['status' => ['needs-action', 'in-process']]],
					$tickets,
				],
			],
		]);

		return $placement;
	}//end banner()
}//end class

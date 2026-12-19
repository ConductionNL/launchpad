<?php

/**
 * RepairSeededEnvironmentsKpi test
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

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Repair\RepairSeededEnvironmentsKpi;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The seeded Omgevingen card reads stackiq clientEnvironment, the old storing
 * table goes, a stale Issues card counts issues; what a user changed is kept.
 *
 * @covers \OCA\LaunchPad\Repair\RepairSeededEnvironmentsKpi
 * @uses \OCA\LaunchPad\Db\ContainerChildKeys
 * @uses \OCA\LaunchPad\Db\Dashboard
 * @uses \OCA\LaunchPad\Db\WidgetPlacement
 */
class RepairSeededEnvironmentsKpiTest extends TestCase {

	/**
	 * The placements the step updated, by id.
	 *
	 * @var array<int, WidgetPlacement>
	 */
	private array $updated = [];

	/**
	 * The placements the step deleted, by id.
	 *
	 * @var array<int, WidgetPlacement>
	 */
	private array $deleted = [];

	/**
	 * The Omgevingen card of the shipped template.
	 *
	 * @return array<string, mixed>
	 */
	private static function shippedOmgevingen(): array {
		$raw = (string) file_get_contents(filename: dirname(__DIR__, 3).'/data/templates/conduction.json');
		foreach (json_decode(json: $raw, associative: true, flags: JSON_THROW_ON_ERROR)['dashboard']['widgets'] as $widget) {
			if ($widget['widgetId'] === 'stat' && $widget['content']['label'] === 'Omgevingen') {
				return $widget['content'];
			}
		}

		self::fail(message: 'no Omgevingen card in the conduction template');
	}//end shippedOmgevingen()

	/**
	 * The card as seeds 11 to 15 shipped it repairs to exactly what the template ships now.
	 *
	 * @return void
	 */
	public function testTheOldCardBecomesTheShippedCard(): void {
		$old = self::shippedOmgevingen();
		$old['source']['schema'] = 'environment';
		$old['captionSource']    = RepairSeededEnvironmentsKpi::OLD_CAPTION_SOURCE;

		$this->assertSame(expected: self::shippedOmgevingen(), actual: RepairSeededEnvironmentsKpi::repairStat(content: $old));
	}//end testTheOldCardBecomesTheShippedCard()

	/**
	 * A fault count a user changed is kept; only the broken schema is fixed.
	 *
	 * @return void
	 */
	public function testAUserFaultCountIsKept(): void {
		$own = ['register' => 'stackiq', 'schema' => 'environmentCheck', 'metric' => 'count', 'filter' => ['state' => ['failed']]];
		$old = ['label' => 'Omgevingen', 'captionSource' => $own, 'source' => ['register' => 'stackiq', 'schema' => 'environment', 'metric' => 'count']];

		$repaired = RepairSeededEnvironmentsKpi::repairStat(content: $old);
		$this->assertSame(expected: 'clientEnvironment', actual: $repaired['source']['schema']);
		$this->assertSame(expected: $own, actual: $repaired['captionSource']);
	}//end testAUserFaultCountIsKept()

	/**
	 * Seed 9's Issues card, in a language map, counts open issues again.
	 *
	 * @return void
	 */
	public function testTheStaleIssuesCardCountsIssues(): void {
		$old = [
			'label'   => ['nl' => 'Issues', 'en' => 'Issues'],
			'caption' => ['nl' => 'checks met een storing', 'en' => 'checks with a fault'],
			'source'  => RepairSeededEnvironmentsKpi::OLD_CAPTION_SOURCE,
			'link'    => '/index.php/apps/stackiq/omgevingen',
		];

		$repaired = RepairSeededEnvironmentsKpi::repairStat(content: $old);
		$this->assertSame(expected: ['nl' => 'open issues', 'en' => 'open issues'], actual: $repaired['caption']);
		$this->assertSame(expected: RepairSeededEnvironmentsKpi::ISSUES_SOURCE, actual: $repaired['source']);
		$this->assertSame(expected: RepairSeededEnvironmentsKpi::ISSUES_LINK, actual: $repaired['link']);
	}//end testTheStaleIssuesCardCountsIssues()

	/**
	 * An Issues card a user re-captioned is left alone.
	 *
	 * @return void
	 */
	public function testARecaptionedCardIsKept(): void {
		$own = ['label' => 'Issues', 'caption' => 'mijn checks', 'source' => RepairSeededEnvironmentsKpi::OLD_CAPTION_SOURCE];
		$this->assertSame(expected: $own, actual: RepairSeededEnvironmentsKpi::repairStat(content: $own));
	}//end testARecaptionedCardIsKept()

	/**
	 * On a seeded board the card is updated and the storing table deleted; other widgets stay.
	 *
	 * @return void
	 */
	public function testTheSeededBoardIsRepaired(): void {
		$summary = ['summary' => ['text' => ['nl' => 'Je hebt {tasks} en {tickets}.']]];
		$checks  = ['register' => 'stackiq', 'schema' => 'environmentCheck'];
		$banner  = $this->placement(id: 1, widgetId: 'today-first', content: $summary);
		$oldList = ['_order[checkedAt]' => 'desc', 'state' => ['failed', 'warning']];
		$oldCard = ['label' => 'Omgevingen', 'source' => ['register' => 'stackiq', 'schema' => 'environment']];
		$card    = $this->placement(id: 2, widgetId: 'stat', content: $oldCard);
		$table   = $this->placement(id: 3, widgetId: 'object-list', content: $checks + ['filter' => $oldList]);
		$mine    = $this->placement(id: 4, widgetId: 'object-list', content: $checks + ['filter' => ['state' => ['failed']]]);

		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with('2 seeded Today placement(s) repaired.');
		$this->step(banners: [$banner], board: [$banner, $card, $table, $mine], slug: null)->run($output);

		$this->assertSame(expected: [2], actual: array_keys($this->updated));
		$this->assertSame(expected: 'clientEnvironment', actual: $card->getContentArray()['source']['schema']);
		$this->assertSame(expected: [3], actual: array_keys($this->deleted));
	}//end testTheSeededBoardIsRepaired()

	/**
	 * A board not seeded from conduction-boards is untouched.
	 *
	 * @return void
	 */
	public function testAnotherBoardIsUntouched(): void {
		$banner = $this->placement(id: 1, widgetId: 'today-first', content: ['summary' => ['text' => 'Goedemorgen']]);
		$card   = $this->placement(id: 2, widgetId: 'stat', content: ['source' => ['register' => 'stackiq', 'schema' => 'environment']]);
		$this->step(banners: [$banner], board: [$banner, $card], slug: 'my-board')->run($this->createMock(originalClassName: IOutput::class));

		$this->assertSame(expected: [], actual: $this->updated);
		$this->assertSame(expected: 'environment', actual: $card->getContentArray()['source']['schema']);
	}//end testAnotherBoardIsUntouched()

	/**
	 * A second run changes nothing.
	 *
	 * @return void
	 */
	public function testSecondRunIsNoOp(): void {
		$banner = $this->placement(id: 1, widgetId: 'today-first', content: []);
		$card   = $this->placement(id: 2, widgetId: 'stat', content: ['source' => ['register' => 'stackiq', 'schema' => 'environment']]);
		$step   = $this->step(banners: [$banner], board: [$banner, $card], slug: RepairSeededEnvironmentsKpi::SEED_SLUG);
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
		$step = new RepairSeededEnvironmentsKpi(
			placements: $placements,
			dashboards: $this->createMock(originalClassName: DashboardMapper::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
		$step->run($output);
		$this->assertNotSame(expected: '', actual: $step->getName());
	}//end testFailureIsAWarning()

	/**
	 * Build the step over one board.
	 *
	 * @param list<WidgetPlacement> $banners The today-first placements.
	 * @param list<WidgetPlacement> $board   Every placement of that board.
	 * @param string|null           $slug    The board's slug.
	 *
	 * @return RepairSeededEnvironmentsKpi
	 */
	private function step(array $banners, array $board, ?string $slug): RepairSeededEnvironmentsKpi {
		$placements = $this->createMock(originalClassName: WidgetPlacementMapper::class);
		$placements->method('findByWidgetId')->with('today-first')->willReturn($banners);
		$placements->method('findByDashboardId')->willReturnCallback(
			fn (int $id): array => array_values(array_filter($board, fn (WidgetPlacement $p): bool => isset($this->deleted[$p->getId()]) === false))
		);
		$placements->method('update')->willReturnCallback(function (WidgetPlacement $p): WidgetPlacement {
			$this->updated[$p->getId()] = $p;
			return $p;
		});
		$placements->method('delete')->willReturnCallback(function (WidgetPlacement $p): WidgetPlacement {
			$this->deleted[$p->getId()] = $p;
			return $p;
		});

		$dashboard = new Dashboard();
		$dashboard->setSlug($slug);
		$dashboards = $this->createMock(originalClassName: DashboardMapper::class);
		$dashboards->method('find')->willReturn($dashboard);

		return new RepairSeededEnvironmentsKpi(
			placements: $placements,
			dashboards: $dashboards,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end step()

	/**
	 * A placement on board 1.
	 *
	 * @param int                  $id       The placement id.
	 * @param string               $widgetId The widget id.
	 * @param array<string, mixed> $content  The content.
	 *
	 * @return WidgetPlacement
	 */
	private function placement(int $id, string $widgetId, array $content): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setId($id);
		$placement->setWidgetId($widgetId);
		$placement->setDashboardId(1);
		$placement->setContentArray(content: $content);

		return $placement;
	}//end placement()
}//end class

<?php

/**
 * MoveSeededViewAllLinksToFooter test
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
use OCA\LaunchPad\Repair\MoveSeededViewAllLinksToFooter;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A view-all link earlier seeds stored with placement header moves to the
 * footer; a header link a user set on purpose stays.
 */
#[CoversClass(\OCA\LaunchPad\Repair\MoveSeededViewAllLinksToFooter::class)]
#[UsesClass(\OCA\LaunchPad\Db\ContainerChildKeys::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
class MoveSeededViewAllLinksToFooterTest extends TestCase {

	/**
	 * The placements the step updated, by id.
	 *
	 * @var array<int, WidgetPlacement>
	 */
	private array $updated = [];

	/**
	 * Every widget of the shipped conduction templates whose header link draws in the footer, once per
	 * link. Since seed 18 (20 Dec 2026) Vandaag's tickets and news cards live on the Service, Sales and
	 * Development dashboards; Mail (nc-widget) arrived with seed 18 and was never seeded in the header.
	 *
	 * @return list<array{widgetId: string, content: array<string, mixed>}>
	 */
	private static function shippedFooterLinkWidgets(): array {
		$widgets = [];
		foreach (['conduction', 'conduction-sales', 'conduction-service', 'conduction-development'] as $id) {
			$raw = (string) file_get_contents(filename: dirname(__DIR__, 3).'/data/templates/'.$id.'.json');
			foreach (json_decode(json: $raw, associative: true, flags: JSON_THROW_ON_ERROR)['dashboard']['widgets'] as $widget) {
				$link = ($widget['content']['headerLink'] ?? null);
				if ($widget['widgetId'] === 'nc-widget' || is_array($link) === false || isset($link['placement']) === true) {
					continue;
				}

				$widgets[$widget['widgetId'].' '.$link['href']] = ['widgetId' => $widget['widgetId'], 'content' => $widget['content']];
			}
		}

		return array_values($widgets);
	}//end shippedFooterLinkWidgets()

	/**
	 * Every card as the earlier seeds shipped it (placement header) repairs to exactly the card the template ships now.
	 *
	 * @return void
	 */
	public function testEveryShippedCardRepairsToTheTemplateCard(): void {
		$widgets = self::shippedFooterLinkWidgets();
		$this->assertCount(expectedCount: 4, haystack: $widgets);
		foreach ($widgets as $widget) {
			$old = $widget['content'];
			$old['headerLink']['placement'] = 'header';

			$this->assertSame(
				expected: $widget['content'],
				actual: MoveSeededViewAllLinksToFooter::repairContent(widgetId: $widget['widgetId'], content: $old),
				message: $widget['widgetId'].' '.$widget['content']['headerLink']['label']
			);
		}
	}//end testEveryShippedCardRepairsToTheTemplateCard()

	/**
	 * Every view-all link the template ships in the footer is one the step knows.
	 *
	 * @return void
	 */
	public function testTheStepKnowsEveryShippedLink(): void {
		foreach (self::shippedFooterLinkWidgets() as $widget) {
			$hrefs = array_column(MoveSeededViewAllLinksToFooter::SHIPPED_LINKS[$widget['widgetId']] ?? [], 'href');
			$this->assertContains(needle: $widget['content']['headerLink']['href'], haystack: $hrefs);
		}
	}//end testTheStepKnowsEveryShippedLink()

	/**
	 * An English or language-map label of a shipped link moves too.
	 *
	 * @return void
	 */
	public function testLanguageMapAndEnglishLabelsMove(): void {
		$map = self::link(label: ['nl' => 'Alle tickets', 'en' => 'All tickets'], href: '/index.php/apps/pipelinq/tickets');
		$en  = self::link(label: 'All messages', href: '/index.php/apps/launchpad/');

		$map = MoveSeededViewAllLinksToFooter::repairContent(widgetId: 'object-list', content: $map);
		$en  = MoveSeededViewAllLinksToFooter::repairContent(widgetId: 'announcements', content: $en);
		$this->assertArrayNotHasKey(key: 'placement', array: $map['headerLink']);
		$this->assertArrayNotHasKey(key: 'placement', array: $en['headerLink']);
	}//end testLanguageMapAndEnglishLabelsMove()

	/**
	 * A header link a user set on purpose (another label, link or widget type) stays in the header.
	 *
	 * @return void
	 */
	public function testAUserHeaderLinkStays(): void {
		$label  = self::link(label: 'Mijn taken', href: '/index.php/apps/tasks/');
		$href   = self::link(label: 'Alle taken', href: '/index.php/apps/deck/');
		$people = self::link(label: 'Werkbord', href: '/index.php/apps/deck/');
		$title  = self::link(label: 'Alle taken', href: '/index.php/apps/tasks/', placement: 'title');

		$this->assertSame(expected: $label, actual: MoveSeededViewAllLinksToFooter::repairContent(widgetId: 'object-list', content: $label));
		$this->assertSame(expected: $href, actual: MoveSeededViewAllLinksToFooter::repairContent(widgetId: 'object-list', content: $href));
		$this->assertSame(expected: $people, actual: MoveSeededViewAllLinksToFooter::repairContent(widgetId: 'people', content: $people));
		$this->assertSame(expected: $title, actual: MoveSeededViewAllLinksToFooter::repairContent(widgetId: 'object-list', content: $title));
		$noLink = ['label' => 'x'];
		$this->assertSame(expected: $noLink, actual: MoveSeededViewAllLinksToFooter::repairContent(widgetId: 'calendar', content: $noLink));
	}//end testAUserHeaderLinkStays()

	/**
	 * The step updates only the shipped placements, and a second run changes nothing.
	 *
	 * @return void
	 */
	public function testRunUpdatesShippedPlacementsOnce(): void {
		$tasks   = $this->placement(id: 1, widgetId: 'object-list', content: self::link(label: 'Alle taken', href: '/index.php/apps/tasks/'));
		$mine    = $this->placement(id: 2, widgetId: 'object-list', content: self::link(label: 'Bekijk', href: '/x'));
		$agenda  = $this->placement(id: 3, widgetId: 'calendar', content: self::link(label: 'Agenda', href: '/index.php/apps/calendar/'));
		$byType  = ['object-list' => [$tasks, $mine], 'calendar' => [$agenda], 'announcements' => []];
		$mapper  = $this->createMock(originalClassName: WidgetPlacementMapper::class);
		$mapper->method('findByWidgetId')->willReturnCallback(fn (string $widgetId): array => $byType[$widgetId] ?? []);
		$mapper->method('update')->willReturnCallback(function (WidgetPlacement $p): WidgetPlacement {
			$this->updated[$p->getId()] = $p;
			return $p;
		});
		$step = new MoveSeededViewAllLinksToFooter(placements: $mapper);

		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with('2 seeded view-all link(s) moved into the footer.');
		$step->run($output);
		$this->assertSame(expected: [1, 3], actual: array_keys($this->updated));
		$this->assertArrayNotHasKey(key: 'placement', array: $tasks->getContentArray()['headerLink']);
		$this->assertSame(expected: 'header', actual: $mine->getContentArray()['headerLink']['placement']);

		$this->updated = [];
		$step->run($this->createMock(originalClassName: IOutput::class));
		$this->assertSame(expected: [], actual: $this->updated);
	}//end testRunUpdatesShippedPlacementsOnce()

	/**
	 * A failure is a warning, not an exception.
	 *
	 * @return void
	 */
	public function testFailureIsAWarning(): void {
		$mapper = $this->createMock(originalClassName: WidgetPlacementMapper::class);
		$mapper->method('findByWidgetId')->willThrowException(new RuntimeException('db down'));
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('warning');
		$step = new MoveSeededViewAllLinksToFooter(placements: $mapper);
		$step->run($output);
		$this->assertNotSame(expected: '', actual: $step->getName());
	}//end testFailureIsAWarning()

	/**
	 * A content holding one header link.
	 *
	 * @param string|array<string, string> $label     The link's label.
	 * @param string                       $href      The link.
	 * @param string                       $placement Where the link sits.
	 *
	 * @return array<string, mixed>
	 */
	private static function link(string|array $label, string $href, string $placement='header'): array {
		return ['headerLink' => ['label' => $label, 'href' => $href, 'placement' => $placement]];
	}//end link()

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

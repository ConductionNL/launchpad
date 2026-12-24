<?php
/**
 * ConvertMarkdownWidgetsToText test
 *
 * @category Test
 * @package  OCA\LaunchPad\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Repair;

use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Repair\ConvertMarkdownWidgetsToText;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Every Markdown widget becomes a Text widget in Markdown mode with the same
 * text (#3777).
 *
 * @spec openspec/specs/widgets/spec.md
 */
#[CoversClass(\OCA\LaunchPad\Repair\ConvertMarkdownWidgetsToText::class)]
#[UsesClass(\OCA\LaunchPad\Db\ContainerChildKeys::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
class ConvertMarkdownWidgetsToTextTest extends TestCase {

	/**
	 * The placements the step updated, by id.
	 *
	 * @var array<int, WidgetPlacement>
	 */
	private array $updated = [];

	/**
	 * A Markdown widget keeps its text, translated or not, as a Text widget
	 * in Markdown mode; the rest of its content stays.
	 *
	 * @return void
	 */
	public function testAMarkdownWidgetBecomesTextInMarkdownMode(): void {
		$plain      = $this->markdown(id: 1, content: ['markdown' => '# Welkom', 'title' => 'Intro', 'showTitle' => false]);
		$translated = $this->markdown(id: 2, content: ['markdown' => ['nl' => 'Hallo', 'en' => 'Hello']]);
		$empty      = $this->markdown(id: 3, content: []);

		$this->step(found: [$plain, $translated, $empty])->run($this->createMock(originalClassName: IOutput::class));

		$this->assertSame(expected: [1, 2, 3], actual: array_keys($this->updated));
		$this->assertSame(expected: 'text', actual: $plain->getWidgetId());
		$this->assertSame(
			expected: ['title' => 'Intro', 'showTitle' => false, 'text' => '# Welkom', 'contentMode' => 'markdown'],
			actual: $plain->getContentArray()
		);
		$this->assertSame(expected: ['nl' => 'Hallo', 'en' => 'Hello'], actual: $translated->getContentArray()['text']);
		$this->assertSame(expected: ['text' => '', 'contentMode' => 'markdown'], actual: $empty->getContentArray());
	}//end testAMarkdownWidgetBecomesTextInMarkdownMode()

	/**
	 * Without Markdown widgets nothing changes, so a second run is a no-op.
	 *
	 * @return void
	 */
	public function testWithoutMarkdownWidgetsNothingChanges(): void {
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with('0 Markdown widget(s) are Text widgets in Markdown mode.');

		$this->step(found: [])->run($output);

		$this->assertSame(expected: [], actual: $this->updated);
	}//end testWithoutMarkdownWidgetsNothingChanges()

	/**
	 * A failure is a warning, never a failed upgrade.
	 *
	 * @return void
	 */
	public function testAFailureIsAWarning(): void {
		$placements = $this->createMock(originalClassName: WidgetPlacementMapper::class);
		$placements->method('findByWidgetId')->willThrowException(new RuntimeException(message: 'db gone'));
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('warning');
		$step = new ConvertMarkdownWidgetsToText(
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			placements: $placements
		);

		$step->run($output);
		$this->assertSame(expected: 'Turn Markdown widgets into Text widgets in Markdown mode', actual: $step->getName());
	}//end testAFailureIsAWarning()

	/**
	 * The step over the given Markdown placements.
	 *
	 * @param array<int, WidgetPlacement> $found The Markdown placements.
	 *
	 * @return ConvertMarkdownWidgetsToText
	 */
	private function step(array $found): ConvertMarkdownWidgetsToText {
		$placements = $this->createMock(originalClassName: WidgetPlacementMapper::class);
		$placements->method('findByWidgetId')->with('markdown')->willReturn($found);
		$placements->method('update')->willReturnCallback(function (WidgetPlacement $p): WidgetPlacement {
			$this->updated[$p->getId()] = $p;
			return $p;
		});

		return new ConvertMarkdownWidgetsToText(
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			placements: $placements
		);
	}//end step()

	/**
	 * A Markdown placement with the given content.
	 *
	 * @param int                  $id      The placement id.
	 * @param array<string, mixed> $content The content.
	 *
	 * @return WidgetPlacement
	 */
	private function markdown(int $id, array $content): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setId($id);
		$placement->setDashboardId(9);
		$placement->setWidgetId('markdown');
		$placement->setContentArray(content: $content);

		return $placement;
	}//end markdown()
}//end class

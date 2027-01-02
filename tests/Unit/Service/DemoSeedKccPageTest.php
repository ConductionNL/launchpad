<?php

/**
 * DemoSeedKccPageTest
 *
 * The facts of the kvk-boards seed's `kcc` dashboard that the demo-data
 * showcases scenarios name: the greeting header and the two rows of cards.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2027 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use PHPUnit\Framework\TestCase;

/**
 * Reads the `kcc` dashboard of the kvk-boards seed.
 */
class DemoSeedKccPageTest extends TestCase {

	/**
	 * The placements of the `kcc` dashboard, in the order the seed lists them.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function placements(): array {
		$file = __DIR__ . '/../../../data/demo-seed/kvk-boards.json';
		$data = json_decode(json: (string)file_get_contents($file), associative: true);
		foreach ($data['dashboards'] as $dashboard) {
			if ($dashboard['key'] === 'kcc') {
				return $dashboard['widgets'];
			}
		}

		self::fail(message: 'No kcc dashboard in kvk-boards');
	}//end placements()

	/**
	 * The titles of the cards on one grid row, left to right.
	 *
	 * @param int $row The grid row the cards start on.
	 *
	 * @return array<int, string>
	 */
	private static function titlesOnRow(int $row): array {
		$cards = array_filter(
			self::placements(),
			static fn (array $widget): bool => $widget['gridY'] === $row && isset($widget['customTitle'])
		);
		usort($cards, static fn (array $left, array $right): int => $left['gridX'] <=> $right['gridX']);

		return array_map(static fn (array $widget): string => $widget['customTitle'], $cards);
	}//end titlesOnRow()

	/**
	 * The first row holds Mijn werk (cases), Vragen van het KCC (tickets) and Agenda; the second Nieuws, Mail and files.
	 *
	 * @return void
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	public function testTheKccPageHasTwoRowsOfThreeCards(): void {
		$this->assertSame(expected: ['Mijn werk', 'Vragen van het KCC', 'Agenda'], actual: self::titlesOnRow(row: 2));
		$this->assertSame(expected: ['Nieuws van KVK', 'Mail', 'Recente bestanden'], actual: self::titlesOnRow(row: 8));

		$first = array_values(array_filter(self::placements(), static fn (array $widget): bool => $widget['gridY'] === 2));
		$this->assertSame(expected: 'dossiq', actual: $first[0]['content']['register']);
		$this->assertSame(expected: 'case', actual: $first[0]['content']['schema']);
		$this->assertSame(expected: 'pipelinq', actual: $first[1]['content']['register']);
	}//end testTheKccPageHasTwoRowsOfThreeCards()

	/**
	 * The page opens with a header that greets with today's date, and the cards start directly under it.
	 *
	 * @return void
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	public function testTheKccPageGreetsWithTheDateAndTheCardsStartUnderIt(): void {
		$header = self::placements()[0];

		$this->assertSame(expected: 'title', actual: $header['widgetId']);
		$this->assertSame(expected: 'greeting', actual: $header['content']['heading']);
		$this->assertTrue(condition: $header['content']['greeting']);
		$this->assertTrue(condition: $header['content']['showDate']);
		$this->assertSame(expected: 0, actual: $header['showTitle']);
		$this->assertSame(expected: ($header['gridY'] + $header['gridHeight']), actual: 2);
		$this->assertSame(expected: ['Mijn werk', 'Vragen van het KCC', 'Agenda'], actual: self::titlesOnRow(row: 2));
	}//end testTheKccPageGreetsWithTheDateAndTheCardsStartUnderIt()
}//end class

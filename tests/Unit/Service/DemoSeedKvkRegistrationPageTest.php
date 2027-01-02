<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use PHPUnit\Framework\TestCase;

/**
 * Reads the start page the kvk-boards seed gives the registratie colleague sanne.verhoeven.
 */
class DemoSeedKvkRegistrationPageTest extends TestCase {

	/**
	 * The placements of sanne.verhoeven's default page, keyed by title.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function placements(): array {
		$data = json_decode(json: (string)file_get_contents(__DIR__ . '/../../../data/demo-seed/kvk-boards.json'), associative: true);
		foreach ($data['dashboards'] as $dashboard) {
			if (in_array(needle: 'sanne.verhoeven', haystack: ($dashboard['defaultFor'] ?? []), strict: true) === false) {
				continue;
			}

			$byTitle = [];
			foreach ($dashboard['widgets'] as $widget) {
				$byTitle[($widget['customTitle'] ?? ($widget['content']['title'] ?? $widget['widgetId']))] = $widget;
			}

			return $byTitle;
		}

		self::fail(message: 'No default page for sanne.verhoeven in kvk-boards');
	}//end placements()

	/**
	 * The column spans give the proportions of the board, whatever the window width.
	 *
	 * @return void
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	public function testTheStartPageColumnsKeepTheBoardsProportions(): void {
		$cards = self::placements();

		$this->assertEqualsWithDelta(expected: 1.2, actual: $cards['Vandaag eerst']['gridWidth'] / $cards['Mijn werkvoorraad']['gridWidth'], delta: 0.0001);
		$this->assertEqualsWithDelta(expected: 1.2, actual: $cards['Vandaag eerst']['gridWidth'] / $cards['Agenda']['gridWidth'], delta: 0.0001);
		$this->assertEqualsWithDelta(expected: 2.0, actual: $cards['Nieuws van KVK']['gridWidth'] / $cards['Werkinstructies']['gridWidth'], delta: 0.0001);
	}//end testTheStartPageColumnsKeepTheBoardsProportions()

	/**
	 * The team strip card has a 1px top line and 8px corners.
	 *
	 * @return void
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	public function testTheTeamStripHasAHairlineTopAndRoundedCorners(): void {
		$vars = self::placements()['Team registratie Utrecht']['styleConfig']['cssVars'];

		$this->assertSame(expected: '1px', actual: $vars['--cn-widget-accent-width']);
		$this->assertSame(expected: '8px', actual: $vars['--cn-widget-radius']);
	}//end testTheTeamStripHasAHairlineTopAndRoundedCorners()
}//end class

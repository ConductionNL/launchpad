<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use PHPUnit\Framework\TestCase;

/**
 * Reads the team lead's title widget of the voorbeeldzaken-boards seed.
 */
class DemoSeedVoorbeeldzakenTeamLeadTest extends TestCase {

	/**
	 * The content of hans.koster's title widget.
	 *
	 * @return array<string, mixed>
	 */
	private static function titleContent(): array {
		$data = json_decode(json: (string)file_get_contents(__DIR__ . '/../../../data/demo-seed/voorbeeldzaken-boards.json'), associative: true);
		foreach ($data['dashboards'] as $dashboard) {
			if (in_array(needle: 'hans.koster', haystack: ($dashboard['defaultFor'] ?? []), strict: true) === true) {
				return $dashboard['widgets'][0]['content'];
			}
		}

		self::fail(message: 'No default page for hans.koster in voorbeeldzaken-boards');
	}//end titleContent()

	/**
	 * The header holds the date line, the greeting and the summary, and the figure tiles sit below the summary.
	 *
	 * @return void
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	public function testTheTitleHoldsItsFiguresBelowTheSummary(): void {
		$content = self::titleContent();

		$this->assertTrue(condition: $content['showDate']);
		$this->assertTrue(condition: $content['greeting']);
		$this->assertNotEmpty(actual: $content['summary']['text']);
		$this->assertTrue(condition: $content['figuresBelow']);
		$this->assertTrue(condition: $content['figuresWrap']);
	}//end testTheTitleHoldsItsFiguresBelowTheSummary()

	/**
	 * The summary and at least three figure tiles count live over the registers; the rest carry fixed values.
	 *
	 * @return void
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	public function testTheSummaryAndFiguresCountLive(): void {
		$content = self::titleContent();

		$this->assertNotEmpty(actual: $content['summary']['counts']);
		foreach ($content['summary']['counts'] as $count) {
			$this->assertNotEmpty(actual: $count['register']);
			$this->assertNotEmpty(actual: $count['schema']);
		}

		$live = array_filter(array: $content['figures'], callback: static fn (array $figure): bool => isset($figure['source']) === true);
		$this->assertGreaterThanOrEqual(3, count($live));
		foreach ($live as $figure) {
			$this->assertSame(expected: 'count', actual: $figure['source']['metric']);
			$this->assertNotEmpty(actual: $figure['source']['register']);
		}
	}//end testTheSummaryAndFiguresCountLive()

	/**
	 * The at-risk figure of the team lead and of the director's page falls back to Nextcloud's error text colour.
	 *
	 * @return void
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	public function testTheAtRiskFigureFallsBackToTheErrorTextColour(): void {
		$data = json_decode(json: (string)file_get_contents(__DIR__ . '/../../../data/demo-seed/voorbeeldzaken-boards.json'), associative: true);
		$checked = [];
		foreach ($data['dashboards'] as $dashboard) {
			$owners = array_intersect(['hans.koster', 'wouter.dijkstra'], ($dashboard['defaultFor'] ?? []));
			if ($owners === []) {
				continue;
			}

			foreach ($dashboard['widgets'][0]['content']['figures'] as $figure) {
				if (str_contains(haystack: $figure['valueColor'], needle: 'negative-500') === true) {
					$this->assertSame(
						expected: 'var(--rijkshuisstijl-color-negative-500, var(--color-text-error, var(--color-error-text)))',
						actual: $figure['valueColor']
					);
					$checked[] = array_values($owners)[0];
				}
			}
		}

		$this->assertSame(expected: ['wouter.dijkstra', 'hans.koster'], actual: $checked);
	}//end testTheAtRiskFigureFallsBackToTheErrorTextColour()
}//end class

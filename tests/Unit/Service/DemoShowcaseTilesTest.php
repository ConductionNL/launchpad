<?php

/**
 * The tiles of every bundled showcase sit on the boards' grid: one column
 * wide, two 52 px rows plus one 16 px gap high (120 px), the height of the
 * counters beside the title.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Tests\Unit\Service;

use OCA\LaunchPad\Service\DemoShowcasesService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * Reads the tile placements of the shipped showcase archives.
 */
class DemoShowcaseTilesTest extends TestCase {

	/**
	 * Every bundled showcase id.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function showcaseIds(): array {
		$ids = [];
		foreach (DemoShowcasesService::BUNDLED_IDS as $id) {
			$ids[$id] = [$id];
		}

		return $ids;
	}//end showcaseIds()

	/**
	 * Every tile placement in a showcase is one column by two rows.
	 *
	 * @param string $showcaseId The showcase id.
	 *
	 * @return void
	 */
	#[DataProvider('showcaseIds')]
	public function testTilesAreOneColumnByTwoRows(string $showcaseId): void {
		$path = dirname(path: __DIR__, levels: 3) . '/data/demo-showcases/' . $showcaseId . '/' . $showcaseId . '.zip';
		$zip  = new ZipArchive();
		$this->assertTrue(condition: $zip->open(filename: $path) === true);

		$sizes = [];
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$name = (string)$zip->getNameIndex(index: $i);
			if (str_starts_with(haystack: $name, needle: 'dashboards/') === false) {
				continue;
			}

			$dashboard = json_decode(json: (string)$zip->getFromName(name: $name), associative: true);
			foreach ($dashboard['widgets'] as $widget) {
				if (($widget['widgetId'] ?? '') === 'tile') {
					$sizes[] = [$widget['tileTitle'], $widget['gridWidth'], $widget['gridHeight']];
				}
			}
		}

		$zip->close();
		foreach ($sizes as [$title, $width, $height]) {
			$this->assertSame(expected: [1, 2], actual: [$width, $height], message: $showcaseId . ': ' . $title);
		}

		$this->addToAssertionCount(count: 1);
	}//end testTilesAreOneColumnByTwoRows()
}//end class

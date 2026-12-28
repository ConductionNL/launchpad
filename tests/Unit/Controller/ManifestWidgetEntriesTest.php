<?php

/**
 * ManifestWidgetEntriesTest
 *
 * Unit tests for ManifestWidgetEntries: which stored widgets become v2
 * widget entries, how their grid is fitted into the body slot and when
 * their props come along.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * @spec openspec/specs/runtime-shell/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\ManifestWidgetEntries;
use PHPUnit\Framework\TestCase;

/**
 * A page's stored widgets as manifest widget entries.
 */
class ManifestWidgetEntriesTest extends TestCase {

	/**
	 * A v2 entry and a placement row both become a body-slot entry; props come along only as an object.
	 *
	 * @return void
	 */
	public function testEntriesAndPlacementRowsBecomeBodyEntries(): void {
		$entries = (new ManifestWidgetEntries())->forPage(
			widgets: [
				['widgetKey' => 'kpi', 'gridX' => 0, 'gridY' => 0, 'gridWidth' => 4, 'gridHeight' => 2, 'props' => ['metric' => 'open']],
				['widgetId' => 'news', 'gridX' => '4', 'gridY' => '1', 'gridWidth' => '8', 'gridHeight' => '3', 'props' => ['a', 'b']],
			]
		);

		$this->assertSame(
			expected: [
				['widgetKey' => 'kpi', 'slot' => 'body', 'gridX' => 0, 'gridY' => 0, 'gridWidth' => 4, 'gridHeight' => 2, 'props' => ['metric' => 'open']],
				['widgetKey' => 'news', 'slot' => 'body', 'gridX' => 4, 'gridY' => 1, 'gridWidth' => 8, 'gridHeight' => 3],
			],
			actual: $entries
		);
	}//end testEntriesAndPlacementRowsBecomeBodyEntries()

	/**
	 * A widget without a key, without a usable grid, or that is not an array is left out.
	 *
	 * @return void
	 */
	public function testAWidgetWithoutAKeyOrGridIsLeftOut(): void {
		$entries = (new ManifestWidgetEntries())->forPage(
			widgets: [
				['gridX' => 0, 'gridY' => 0, 'gridWidth' => 1, 'gridHeight' => 1],
				['widgetKey' => '', 'gridX' => 0, 'gridY' => 0, 'gridWidth' => 1, 'gridHeight' => 1],
				['widgetKey' => 'no-height', 'gridX' => 0, 'gridY' => 0, 'gridWidth' => 1],
				['widgetKey' => 'zero-width', 'gridX' => 0, 'gridY' => 0, 'gridWidth' => 0, 'gridHeight' => 1],
				['widgetKey' => 'negative-x', 'gridX' => -1, 'gridY' => 0, 'gridWidth' => 1, 'gridHeight' => 1],
				['widgetKey' => 'text-y', 'gridX' => 0, 'gridY' => 'top', 'gridWidth' => 1, 'gridHeight' => 1],
				'not-a-widget',
			]
		);

		$this->assertSame(expected: [], actual: $entries);
		$this->assertSame(expected: [], actual: (new ManifestWidgetEntries())->forPage(widgets: 'not-a-list'));
	}//end testAWidgetWithoutAKeyOrGridIsLeftOut()

	/**
	 * A grid wider than the body slot is cut to 12 columns, and its x moves left so it still fits.
	 *
	 * @return void
	 */
	public function testTheGridIsFittedIntoTwelveColumns(): void {
		$entries = (new ManifestWidgetEntries())->forPage(
			widgets: [
				['widgetKey' => 'wide', 'gridX' => 3, 'gridY' => 0, 'gridWidth' => 20, 'gridHeight' => 1],
				['widgetKey' => 'right', 'gridX' => 10, 'gridY' => 0, 'gridWidth' => 4, 'gridHeight' => 1, 'props' => []],
			]
		);

		$this->assertSame(expected: [0, 12], actual: [$entries[0]['gridX'], $entries[0]['gridWidth']]);
		$this->assertSame(expected: [8, 4], actual: [$entries[1]['gridX'], $entries[1]['gridWidth']]);
		$this->assertArrayNotHasKey(key: 'props', array: $entries[1]);
	}//end testTheGridIsFittedIntoTwelveColumns()
}//end class

<?php

/**
 * MultiTileWellTest
 *
 * A multi-tile's content becomes the content of the app well that replaces
 * it: fixed apps become App or link tiles, otherwise its app-list settings
 * carry over, and malformed stored values are dropped rather than kept.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\MultiTileWell;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for MultiTileWell.
 */
#[CoversClass(\OCA\LaunchPad\Service\MultiTileWell::class)]
class MultiTileWellTest extends TestCase {

	/**
	 * A pinned or excluded value that is not a list becomes an empty list.
	 *
	 * @return void
	 */
	public function testAStoredValueThatIsNotAListBecomesEmpty(): void {
		$well = (new MultiTileWell())->wellContent(content: ['pinned' => 'files', 'exclude' => ['mail', ''], 'showFilter' => false, 'showMostUsed' => false]);

		$this->assertSame(
			['pinned' => [], 'exclude' => ['mail'], 'mostUsedLimit' => 0, 'showFilter' => false],
			$well['appList']
		);
		$this->assertSame([], $well['placements']);
	}//end testAStoredValueThatIsNotAListBecomesEmpty()

	/**
	 * A fixed-app entry that is neither an object nor an id is skipped, and
	 * the tiles that remain close up.
	 *
	 * @return void
	 */
	public function testAFixedAppEntryOfAnotherShapeIsSkipped(): void {
		$well = (new MultiTileWell())->wellContent(content: ['apps' => [['id' => 'files'], 42, null, 'deck']]);

		$this->assertArrayNotHasKey('appList', $well);
		$this->assertSame(
			[['files', 0, 'app-tiles-0-files'], ['deck', 1, 'app-tiles-3-deck']],
			array_map(static fn (array $tile): array => [$tile['content']['appId'], $tile['gridX'], $tile['uuid']], $well['placements'])
		);
	}//end testAFixedAppEntryOfAnotherShapeIsSkipped()
}//end class

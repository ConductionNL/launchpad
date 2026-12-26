<?php

/**
 * StrayLanguageMapsTest
 *
 * @category  Test
 * @package   Unit\Support
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Support;

use OCA\LaunchPad\Support\StrayLanguageMaps;
use PHPUnit\Framework\TestCase;

/**
 * A language map outside the declared text paths is found; one on a declared
 * path, or an object of non-language keys, is not.
 *
 * @covers \OCA\LaunchPad\Support\StrayLanguageMaps
 * @uses   \OCA\LaunchPad\Support\TextPaths
 * @uses   \OCA\LaunchPad\Support\WidgetTexts
 *
 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-a-widget-text-is-stored-per-language-in-the-one-tree-req-wtl-001
 */
class StrayLanguageMapsTest extends TestCase {

	/**
	 * A map on an undeclared path is named; on a declared one it is fine.
	 *
	 * @return void
	 */
	public function testAMapOnAnUndeclaredPathIsNamed(): void {
		$content = ['title' => ['nl' => 'Welkom', 'en' => 'Welcome'], 'url' => ['nl' => 'a', 'en' => 'b']];

		$this->assertSame(expected: 'url', actual: StrayLanguageMaps::first(content: $content, paths: ['title']));
		$this->assertNull(actual: StrayLanguageMaps::first(content: $content, paths: ['title', 'url']));
	}//end testAMapOnAnUndeclaredPathIsNamed()

	/**
	 * A declared path over every item of a list covers the map in each item,
	 * and the root object itself is never a stray map.
	 *
	 * @return void
	 */
	public function testListItemsAndTheRootAreNotStray(): void {
		$content = ['nl' => 'root', 'links' => [['label' => ['nl' => 'a', 'en' => 'b']]]];

		$this->assertNull(actual: StrayLanguageMaps::first(content: $content, paths: ['links[].label']));
		$this->assertSame(expected: 'links.label', actual: StrayLanguageMaps::first(content: $content, paths: []));
	}//end testListItemsAndTheRootAreNotStray()

	/**
	 * Two-letter keys that are no languages (a filter's `lt`, an `id`) make
	 * no map, but one real language key among them does.
	 *
	 * @return void
	 */
	public function testNonLanguageKeysAreNoMap(): void {
		$filters = ['filter' => ['due' => ['lt' => '@now', 'ge' => 'x']], 'route' => ['id' => 'x']];
		$this->assertNull(actual: StrayLanguageMaps::first(content: $filters, paths: []));

		$mixed = ['filter' => ['due' => ['lt' => '@now', 'nl' => 'b']]];
		$this->assertSame(expected: 'filter.due', actual: StrayLanguageMaps::first(content: $mixed, paths: []));
	}//end testNonLanguageKeysAreNoMap()
}//end class

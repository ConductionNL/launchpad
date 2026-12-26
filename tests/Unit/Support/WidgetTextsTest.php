<?php

/**
 * WidgetTextsTest
 *
 * The value shape and resolution of translatable widget texts on the server
 * (widget-texts-per-language REQ-WTL-001, REQ-WTL-003, REQ-WTL-008).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/widget-texts-per-language/tasks.md#task-1
 */

declare(strict_types=1);

namespace Unit\Support;

use OCA\LaunchPad\Support\WidgetTexts;
use OCA\LaunchPad\Support\WidgetTypeList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for WidgetTexts.
 */
#[CoversClass(\OCA\LaunchPad\Support\WidgetTexts::class)]
#[UsesClass(\OCA\LaunchPad\Support\WidgetTypeList::class)]
#[UsesClass(\OCA\LaunchPad\Support\StrayLanguageMaps::class)]
#[UsesClass(\OCA\LaunchPad\Support\TextPaths::class)]
class WidgetTextsTest extends TestCase {

	/**
	 * The reader's language, else the primary, else the first filled entry.
	 *
	 * @return void
	 */
	public function testResolveFallsBack(): void {
		$this->assertSame('Welcome', WidgetTexts::resolve(value: ['nl' => 'Welkom', 'en' => 'Welcome'], language: 'en_GB', primary: 'nl'));
		$this->assertSame('Welkom', WidgetTexts::resolve(value: ['nl' => 'Welkom', 'en' => ''], language: 'de', primary: 'nl'));
		$this->assertSame('Bonjour', WidgetTexts::resolve(value: ['fr' => 'Bonjour'], language: 'de', primary: 'nl'));
		$this->assertSame('Welkom', WidgetTexts::resolve(value: 'Welkom', language: 'en', primary: 'nl'));
	}//end testResolveFallsBack()

	/**
	 * Content resolves along nested and array paths and leaves the rest alone.
	 *
	 * @return void
	 */
	public function testResolveContent(): void {
		$content = [
			'title' => ['nl' => 'Welkom', 'en' => 'Welcome'],
			'cta' => ['label' => ['nl' => 'Meer', 'en' => 'More'], 'url' => 'https://example.org'],
			'links' => [['label' => ['nl' => 'Een', 'en' => 'One']], ['label' => 'Twee']],
		];
		$resolved = WidgetTexts::resolveContent(content: $content, paths: ['title', 'cta.label', 'links[].label'], language: 'en', primary: 'nl');

		$this->assertSame(
			['title' => 'Welcome', 'cta' => ['label' => 'More', 'url' => 'https://example.org'], 'links' => [['label' => 'One'], ['label' => 'Twee']]],
			$resolved
		);
	}//end testResolveContent()

	/**
	 * A map outside the declared paths is found; an ordinary object is not a map.
	 *
	 * @return void
	 */
	public function testStrayMapPath(): void {
		$this->assertSame('url', WidgetTexts::strayMapPath(content: ['url' => ['nl' => 'a', 'en' => 'b']], paths: ['label']));
		$this->assertNull(WidgetTexts::strayMapPath(content: ['links' => [['label' => ['nl' => 'a', 'en' => 'b']]]], paths: ['links[].label']));
		$this->assertNull(WidgetTexts::strayMapPath(content: ['route' => ['id' => 'x'], 'format' => ['style' => 'number']], paths: []));
		// A filter's comparison operators are no language codes: `lt` is not Lithuanian here.
		$filter = ['captionSource' => ['filter' => ['slaDeadline' => ['lt' => '@now'], 'dueDate' => ['gt' => '@now', 'ne' => '']]]];
		$this->assertNull(WidgetTexts::strayMapPath(content: $filter, paths: []));
		// A map that carries a real language beside an operator key is still a stray map.
		$this->assertSame('filter.slaDeadline', WidgetTexts::strayMapPath(content: ['filter' => ['slaDeadline' => ['lt' => 'a', 'nl' => 'b']]], paths: []));
	}//end testStrayMapPath()

	/**
	 * A container's child keyed by `type` resolves along its own type's paths.
	 *
	 * @return void
	 */
	public function testResolvePlacementResolvesAChildKeyedByType(): void {
		$placement = [
			'widgetId' => 'container',
			'content'  => ['placements' => [['type' => 'stat', 'content' => ['label' => ['nl' => 'Ontvangen', 'en' => 'Received'], 'icon' => 'Inbox']]]],
		];

		$resolved = (new WidgetTexts())->resolvePlacement(placement: $placement, language: 'nl', primary: 'en');

		$this->assertSame(expected: ['label' => 'Ontvangen', 'icon' => 'Inbox'], actual: $resolved['content']['placements'][0]['content']);
	}//end testResolvePlacementResolvesAChildKeyedByType()

	/**
	 * Every LaunchPad widget type is in the path list.
	 *
	 * @return void
	 */
	public function testEveryTypeIsDeclared(): void {
		$declared = array_keys((new WidgetTexts())->all());
		sort($declared);
		$types = (new WidgetTypeList())->types();
		sort($types);

		$this->assertSame($types, $declared);
		$this->assertSame(['title', 'subtitle', 'cta.label', 'figures[].label', 'figures[].caption'], (new WidgetTexts())->paths(type: 'header'));
	}//end testEveryTypeIsDeclared()
	/**
	 * A path list file is read once: only string types with list values
	 * count, and empty or non-string paths are dropped.
	 *
	 * @return void
	 */
	public function testAllReadsAndFiltersThePathFile(): void {
		$file = tempnam(sys_get_temp_dir(), 'wtl');
		file_put_contents($file, (string) json_encode(['paths' => ['stat' => ['label', '', 5, 'caption'], 'bad' => 'label', '7' => ['x']]]));

		$texts = new WidgetTexts(path: $file);
		$this->assertSame(expected: ['stat' => ['label', 'caption']], actual: $texts->all());
		$this->assertSame(expected: ['label', 'caption'], actual: $texts->paths(type: 'stat'));
		$this->assertSame(expected: [], actual: $texts->paths(type: 'unknown'));

		// Cached per file: a change on disk is not read again.
		file_put_contents($file, (string) json_encode(['paths' => ['other' => ['a']]]));
		$this->assertSame(expected: ['stat' => ['label', 'caption']], actual: (new WidgetTexts(path: $file))->all());
		unlink($file);
	}//end testAllReadsAndFiltersThePathFile()

	/**
	 * A missing file or one without a `paths` object declares nothing.
	 *
	 * @return void
	 */
	public function testAllIsEmptyForAMissingOrMalformedFile(): void {
		$this->assertSame(expected: [], actual: (new WidgetTexts(path: sys_get_temp_dir() . '/wtl-missing-' . uniqid() . '.json'))->all());

		$file = tempnam(sys_get_temp_dir(), 'wtl');
		file_put_contents($file, '{"paths": "nope"}');
		$this->assertSame(expected: [], actual: (new WidgetTexts(path: $file))->all());
		unlink($file);
	}//end testAllIsEmptyForAMissingOrMalformedFile()

	/**
	 * hasPath and valueAt walk a dot path and stop at a missing key or a scalar.
	 *
	 * @return void
	 */
	public function testHasPathAndValueAt(): void {
		$content = ['cta' => ['label' => 'More', 'url' => null], 'title' => 'Hi'];

		$this->assertTrue(WidgetTexts::hasPath(content: $content, path: 'cta.label'));
		$this->assertTrue(WidgetTexts::hasPath(content: $content, path: 'cta.url'));
		$this->assertFalse(WidgetTexts::hasPath(content: $content, path: 'cta.missing'));
		$this->assertFalse(WidgetTexts::hasPath(content: $content, path: 'title.deeper'));

		$this->assertSame(expected: 'More', actual: WidgetTexts::valueAt(content: $content, path: 'cta.label'));
		$this->assertSame(expected: ['label' => 'More', 'url' => null], actual: WidgetTexts::valueAt(content: $content, path: 'cta'));
		$this->assertNull(WidgetTexts::valueAt(content: $content, path: 'cta.missing'));
		$this->assertNull(WidgetTexts::valueAt(content: $content, path: 'title.deeper'));
	}//end testHasPathAndValueAt()

	/**
	 * setAt creates the missing levels and replaces a scalar in the way.
	 *
	 * @return void
	 */
	public function testSetAtReplacesAScalarInTheWay(): void {
		$this->assertSame(
			expected: ['title' => ['nl' => 'Hoi'], 'keep' => 1],
			actual: WidgetTexts::setAt(content: ['title' => 'Hi', 'keep' => 1], path: 'title.nl', value: 'Hoi')
		);
		$this->assertSame(
			expected: ['cta' => ['label' => ['en' => 'More']]],
			actual: WidgetTexts::setAt(content: [], path: 'cta.label.en', value: 'More')
		);
	}//end testSetAtReplacesAScalarInTheWay()

	/**
	 * A map with only the primary language keeps no map; one with another
	 * language, or without the primary, keeps it.
	 *
	 * @return void
	 */
	public function testSplitColumnTextKeepsAMapOnlyWhenItHoldsMore(): void {
		$this->assertSame(expected: ['Welkom', null], actual: WidgetTexts::splitColumnText(value: ['nl' => 'Welkom'], primary: 'nl_NL'));
		$this->assertSame(expected: ['Welkom', ['nl' => 'Welkom', 'en' => 'Welcome']], actual: WidgetTexts::splitColumnText(value: ['nl' => 'Welkom', 'en' => 'Welcome'], primary: 'nl'));
		$this->assertSame(expected: ['Welcome', ['en' => 'Welcome']], actual: WidgetTexts::splitColumnText(value: ['en' => 'Welcome'], primary: 'nl'));
		$this->assertSame(expected: [null, null], actual: WidgetTexts::splitColumnText(value: null, primary: 'nl'));
	}//end testSplitColumnTextKeepsAMapOnlyWhenItHoldsMore()

	/**
	 * leaves collects along nested, list and empty segments, skipping what
	 * is not there or not a list.
	 *
	 * @return void
	 */
	public function testLeavesCollectsAlongThePaths(): void {
		$content = [
			'title' => 'T',
			'cta' => ['label' => 'L'],
			'links' => [['label' => 'One'], ['url' => 'x'], ['label' => 'Three']],
			'map' => ['a' => ['label' => 'not a list']],
		];

		$this->assertSame(
			expected: ['T', 'L', 'One', 'Three'],
			actual: WidgetTexts::leaves(content: $content, paths: ['title', 'cta..label', 'links[].label', 'map[].label', 'missing', 'title.deeper'])
		);
		$this->assertSame(expected: [], actual: WidgetTexts::leaves(content: $content, paths: []));
	}//end testLeavesCollectsAlongThePaths()
}//end class

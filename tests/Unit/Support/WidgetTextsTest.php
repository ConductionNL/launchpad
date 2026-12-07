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
use PHPUnit\Framework\TestCase;

/**
 * Tests for WidgetTexts.
 *
 * @covers \OCA\LaunchPad\Support\WidgetTexts
 * @uses \OCA\LaunchPad\Support\WidgetTypeList
 */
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
}//end class

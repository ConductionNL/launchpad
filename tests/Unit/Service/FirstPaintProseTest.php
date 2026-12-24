<?php

/**
 * FirstPaintProseTest
 *
 * A text widget's simple prose for the first-paint shell: strong, emphasis
 * and `- ` lists drawn after escaping; every other form, look or alignment
 * left to the placeholder.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\FirstPaintProse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for FirstPaintProse.
 */
#[CoversClass(\OCA\LaunchPad\Service\FirstPaintProse::class)]
class FirstPaintProseTest extends TestCase {

	/**
	 * Strong, emphasis and `- ` lists are drawn, escaped first; every other
	 * form, look or alignment is left to the placeholder.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
	 */
	public function testItDrawsOnlyWhatTheWidgetDrawsTheSameWay(): void {
		$md = ['contentMode' => 'markdown', 'fontSize' => '14px', 'textAlign' => 'left'];
		$cases = [
			"We vieren de **1.000e vergunning**.\n\n*Marieke*" => '<p>We vieren de <strong>1.000e vergunning</strong>.</p><p><em>Marieke</em></p>',
			"- Soep\n- Broodje 'gezond'"                        => '<ul><li>Soep</li><li>Broodje &#039;gezond&#039;</li></ul>',
			'Mail info@zuiddrecht.nl'                            => '<p>Mail info@zuiddrecht.nl</p>',
		];
		foreach ($cases as $text => $html) {
			$this->assertSame(expected: $html, actual: (new FirstPaintProse())->html(widgetId: 'text', content: $md + ['text' => $text]), message: $text);
		}

		$left = ['# Kop', 'Zie [de link](https://x)', '1. Eerst', '> quote', 'a <b>vet</b>', 'a & b', 'a_b', '   ', 'a | b', 'a ** b', "- a\nb", '* ster'];
		foreach ($left as $text) {
			$this->assertSame(expected: '', actual: (new FirstPaintProse())->html(widgetId: 'text', content: $md + ['text' => $text]), message: $text);
		}

		foreach ([['fontSize' => '20px'], ['textAlign' => 'center'], ['tableMode' => true], ['monospace' => true]] as $look) {
			$this->assertSame(expected: '', actual: (new FirstPaintProse())->html(widgetId: 'text', content: $look + $md + ['text' => 'Woorden']));
		}

		$this->assertSame(expected: '', actual: (new FirstPaintProse())->html(widgetId: 'text', content: $md + ['text' => ['not a string']]));
		$this->assertSame(expected: '', actual: (new FirstPaintProse())->html(widgetId: 'text', content: ['text' => 'Geen modus']));
	}//end testItDrawsOnlyWhatTheWidgetDrawsTheSameWay()
	/**
	 * A list whose item keeps a stray star is left to the placeholder.
	 *
	 * @return void
	 */
	public function testAListItemWithAStrayStarIsLeftToThePlaceholder(): void {
		$md = ['contentMode' => 'markdown'];

		$this->assertSame(expected: '', actual: (new FirstPaintProse())->html(widgetId: 'text', content: $md + ['text' => "- Soep\n- 3 * 4"]));
		$this->assertSame(expected: '<ul><li><em>Soep</em></li></ul>', actual: (new FirstPaintProse())->html(widgetId: 'text', content: $md + ['text' => '- *Soep*']));
	}//end testAListItemWithAStrayStarIsLeftToThePlaceholder()
	/**
	 * When the paragraph split fails the widget is left to the placeholder
	 * instead of drawing half its text.
	 *
	 * @return void
	 */
	#[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
	public function testAFailedParagraphSplitIsLeftToThePlaceholder(): void {
		$md        = ['contentMode' => 'markdown', 'fontSize' => '14px', 'textAlign' => 'left', 'text' => "Eerst\n\nDan"];
		$jit       = ini_get('pcre.jit');
		$backtrack = ini_get('pcre.backtrack_limit');
		ini_set('pcre.jit', '0');
		ini_set('pcre.backtrack_limit', '1');
		try {
			$html = (new FirstPaintProse())->html(widgetId: 'text', content: $md);
		} finally {
			ini_set('pcre.jit', (string) $jit);
			ini_set('pcre.backtrack_limit', (string) $backtrack);
		}

		$this->assertSame(expected: '', actual: $html);
		$this->assertSame(expected: '<p>Eerst</p><p>Dan</p>', actual: (new FirstPaintProse())->html(widgetId: 'text', content: $md));
	}//end testAFailedParagraphSplitIsLeftToThePlaceholder()
}//end class


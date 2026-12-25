<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\FirstPaintTitleHeading;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Where the shell puts the title's greeting heading, as the mounted TitleWidget does.
 *
 *
 * @spec openspec/specs/first-paint-shell/spec.md#requirement-the-page-takes-over-without-a-layout-shift-req-fps-003
 */
#[CoversClass(\OCA\LaunchPad\Service\FirstPaintTitleHeading::class)]
class FirstPaintTitleHeadingTest extends TestCase {

	/**
	 * Only content.heading 'greeting' is a greeting heading.
	 *
	 * @return void
	 */
	public function testOnlyTheGreetingIsAGreetingHeading(): void {
		$this->assertTrue(condition: FirstPaintTitleHeading::applies(content: ['heading' => 'greeting']));
		$this->assertFalse(condition: FirstPaintTitleHeading::applies(content: ['heading' => 'title']));
		$this->assertFalse(condition: FirstPaintTitleHeading::applies(content: []));
	}//end testOnlyTheGreetingIsAGreetingHeading()

	/**
	 * kvk/LpStart: figures below without notes, no controls, inset 16 (8 past the card's own) and offset -6.
	 *
	 * @return void
	 */
	public function testTheRoleStartBand(): void {
		$this->assertSame(
			expected: ['below' => true, 'figureRowPx' => 74.8, 'controls' => false, 'padding' => '--gi:8px;--ge:12px;'],
			actual: FirstPaintTitleHeading::layout(
				content: [
					'figuresBelow' => true,
					'showControls' => false,
					'inlineInset'  => 16,
					'blockOffset'  => -6,
					'figures'      => [['caption' => 'a'], ['caption' => 'b']],
				]
			)
		);
	}//end testTheRoleStartBand()

	/**
	 * A note line adds to the figures' row by its size (12 px by default); an offset down pads the top.
	 *
	 * @return void
	 */
	public function testANoteLineAndAnOffsetDown(): void {
		$figures = [['caption' => 'open zaken', 'note' => '+3 sinds vrijdag'], ['caption' => 'termijnen']];
		$this->assertSame(expected: 91.8, actual: FirstPaintTitleHeading::layout(content: ['figuresBelow' => true, 'figures' => $figures])['figureRowPx']);
		$this->assertSame(
			expected: 97.5,
			actual: FirstPaintTitleHeading::layout(content: ['figuresBelow' => true, 'figureNoteSize' => 16, 'figures' => $figures])['figureRowPx']
		);
		$this->assertSame(expected: '--gs:7.6px;', actual: FirstPaintTitleHeading::layout(content: ['blockOffset' => 3.8])['padding']);
	}//end testANoteLineAndAnOffsetDown()

	/**
	 * Figures beside the text, no figures, or values out of range: no reserved row, no padding, controls shown.
	 *
	 * @return void
	 */
	public function testNothingToReserve(): void {
		$none = ['below' => false, 'figureRowPx' => 0.0, 'controls' => true, 'padding' => ''];
		$this->assertSame(expected: $none, actual: FirstPaintTitleHeading::layout(content: ['figures' => [['caption' => 'a']]]));
		$this->assertSame(expected: $none, actual: FirstPaintTitleHeading::layout(content: ['figuresBelow' => true, 'figures' => []]));
		$this->assertSame(expected: $none, actual: FirstPaintTitleHeading::layout(content: ['inlineInset' => 8, 'blockOffset' => 0]));
		$this->assertSame(expected: $none, actual: FirstPaintTitleHeading::layout(content: ['inlineInset' => 99, 'blockOffset' => 'x']));
	}//end testNothingToReserve()
}//end class

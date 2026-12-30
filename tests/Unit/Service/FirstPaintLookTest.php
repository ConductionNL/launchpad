<?php

/**
 * FirstPaintLookTest
 *
 * @category  Test
 * @package   Unit\Service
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

namespace Unit\Service;

use OCA\LaunchPad\Service\DashboardLook;
use OCA\LaunchPad\Service\FirstPaintLook;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The inline style of the first-paint shell's region: the dashboard's accent,
 * background colour with readable text, and a checked background image.
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/tasks.md#task-3
 */
#[CoversClass(FirstPaintLook::class)]
#[UsesClass(DashboardLook::class)]
class FirstPaintLookTest extends TestCase {

	private const URL = '/apps/launchpad/resource/';

	/**
	 * A dashboard that follows the theme has no inline style.
	 *
	 * @return void
	 */
	public function testAFollowingDashboardHasNoStyle(): void {
		$this->assertSame(expected: '', actual: (new FirstPaintLook())->style(dashboard: [], resourceUrl: self::URL));
		$this->assertSame(
			expected: '',
			actual: (new FirstPaintLook())->style(
				dashboard: ['themeAccent' => '  ', 'themeBackgroundColor' => null, 'themeBackgroundResource' => ''],
				resourceUrl: self::URL
			)
		);
	}//end testAFollowingDashboardHasNoStyle()

	/**
	 * A dark accent sets both primary variables with white text on it.
	 *
	 * @return void
	 */
	public function testADarkAccentGetsWhiteText(): void {
		$style = (new FirstPaintLook())->style(dashboard: ['themeAccent' => '#1F5C3A'], resourceUrl: self::URL);

		$this->assertSame(expected: '--color-primary-element:#1f5c3a;--color-primary-element-text:#ffffff;', actual: $style);
	}//end testADarkAccentGetsWhiteText()

	/**
	 * A light accent gets black text, and a three digit colour is expanded.
	 *
	 * @return void
	 */
	public function testALightAccentGetsBlackTextAndShortHexIsExpanded(): void {
		$style = (new FirstPaintLook())->style(dashboard: ['themeAccent' => '#ff0'], resourceUrl: self::URL);

		$this->assertSame(expected: '--color-primary-element:#ffff00;--color-primary-element-text:#000000;', actual: $style);
	}//end testALightAccentGetsBlackTextAndShortHexIsExpanded()

	/**
	 * The background colour carries readable text and the main text variable.
	 *
	 * @return void
	 */
	public function testTheBackgroundColourCarriesReadableText(): void {
		$look = new FirstPaintLook();

		$this->assertSame(
			expected: 'background-color:#ffffff;color:#000000;--color-main-text:#000000;',
			actual: $look->style(dashboard: ['themeBackgroundColor' => '#FFFFFF'], resourceUrl: self::URL)
		);
		$this->assertSame(
			expected: 'background-color:#000000;color:#ffffff;--color-main-text:#ffffff;',
			actual: $look->style(dashboard: ['themeBackgroundColor' => '#000'], resourceUrl: self::URL)
		);
	}//end testTheBackgroundColourCarriesReadableText()

	/**
	 * A value that is not a hex colour is dropped, never written into the attribute.
	 *
	 * @return void
	 */
	public function testAnInvalidColourIsDropped(): void {
		$style = (new FirstPaintLook())->style(
			dashboard: [
				'themeAccent'          => 'red;background:url(x)',
				'themeBackgroundColor' => 12345,
			],
			resourceUrl: self::URL
		);

		$this->assertSame(expected: '', actual: $style);
	}//end testAnInvalidColourIsDropped()

	/**
	 * A checked resource name becomes a cover background after the colours.
	 *
	 * @return void
	 */
	public function testAResourceBecomesTheBackgroundImage(): void {
		$style = (new FirstPaintLook())->style(
			dashboard: ['themeAccent' => '#1f5c3a', 'themeBackgroundResource' => 'hero-1.png'],
			resourceUrl: self::URL
		);

		$this->assertSame(
			expected: '--color-primary-element:#1f5c3a;--color-primary-element-text:#ffffff;'
				.'background-image:url("/apps/launchpad/resource/hero-1.png");background-size:cover;background-position:center;',
			actual: $style
		);
	}//end testAResourceBecomesTheBackgroundImage()

	/**
	 * A name that is not a plain image file name, or no route, draws no image.
	 *
	 * @return void
	 */
	public function testAnUncheckedResourceDrawsNoImage(): void {
		$look = new FirstPaintLook();

		foreach (['notes.txt', 'a..b.png', '../secret.png', 'x" onload="y.png', '.hidden.png'] as $name) {
			$this->assertSame(
				expected: '',
				actual: $look->style(dashboard: ['themeBackgroundResource' => $name], resourceUrl: self::URL),
				message: $name
			);
		}

		$this->assertSame(
			expected: '',
			actual: $look->style(dashboard: ['themeBackgroundResource' => 'hero.png'], resourceUrl: ''),
			message: 'no resource route'
		);
	}//end testAnUncheckedResourceDrawsNoImage()
}//end class

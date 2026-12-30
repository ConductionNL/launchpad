<?php

/**
 * SeedTileBrandsTest
 *
 * The seeded brand tiles: every brand has its white logo file and a hex
 * colour, and every brand has legacy icon patterns to recognise unchanged tiles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-007-a-default-tile-is-the-brands-white-logo-on-the-brands-colour
 */

declare(strict_types=1);

namespace Unit\Support;

use OCA\LaunchPad\Support\SeedTileBrands;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SeedTileBrands.
 */
#[CoversClass(\OCA\LaunchPad\Support\SeedTileBrands::class)]
class SeedTileBrandsTest extends TestCase {

	/**
	 * The tile text is white and the brands are the three the default bundle seeds.
	 *
	 * @return void
	 */
	public function testTheTextIsWhiteAndTheBrandsAreTheSeededThree(): void {
		$this->assertSame('#ffffff', SeedTileBrands::TEXT_COLOR);
		$this->assertSame(['Conduction', 'Sendent', 'Nextcloud'], array_keys(SeedTileBrands::BRANDS));
	}//end testTheTextIsWhiteAndTheBrandsAreTheSeededThree()

	/**
	 * Every brand names a white logo that ships under img/ and a hex brand colour.
	 *
	 * @return void
	 */
	public function testEveryBrandHasAShippedWhiteLogoAndAHexColour(): void {
		$imgDirectory = dirname(__DIR__, 3) . '/img/';

		foreach (SeedTileBrands::BRANDS as $title => $brand) {
			$this->assertFileExists($imgDirectory . $brand['icon'], $title . ' logo');
			$this->assertStringContainsString('white', $brand['icon'], $title . ' uses the white logo');
			$this->assertMatchesRegularExpression('/^#[0-9A-Fa-f]{6}$/', $brand['backgroundColor'], $title . ' colour');
		}
	}//end testEveryBrandHasAShippedWhiteLogoAndAHexColour()

	/**
	 * Every brand lists the icons older versions seeded, and none is the current icon.
	 *
	 * @return void
	 */
	public function testEveryBrandHasLegacyIconsThatDifferFromTheCurrentOne(): void {
		$this->assertSame(array_keys(SeedTileBrands::BRANDS), array_keys(SeedTileBrands::LEGACY_ICONS));

		foreach (SeedTileBrands::LEGACY_ICONS as $title => $patterns) {
			$this->assertNotEmpty($patterns, $title);
			foreach ($patterns as $pattern) {
				$this->assertStringNotContainsString(
					SeedTileBrands::BRANDS[$title]['icon'],
					$pattern,
					$title . ' legacy pattern must not match the current icon'
				);
			}
		}
	}//end testEveryBrandHasLegacyIconsThatDifferFromTheCurrentOne()
}//end class

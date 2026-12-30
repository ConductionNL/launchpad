<?php

/**
 * DemoSeedTilePayloadsTest
 *
 * A tile entry becomes an app tile, a launcher tile, or nothing, from the
 * seed's tile catalogue.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\DemoSeedTilePayloads;
use OCA\LaunchPad\Service\DemoSeedWidgets;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for DemoSeedTilePayloads.
 */
#[CoversClass(\OCA\LaunchPad\Service\DemoSeedTilePayloads::class)]
#[UsesClass(\OCA\LaunchPad\Service\DemoSeedWidgets::class)]
#[UsesClass(\OCA\LaunchPad\Support\SeedCountSource::class)]
class DemoSeedTilePayloadsTest extends TestCase {
	private const TILES = [
		'talk' => ['name' => 'Talk', 'icon' => 'Chat', 'colour' => 'work-ink', 'appId' => 'spreed', 'url' => '/index.php/apps/spreed/'],
		'desk' => ['name' => 'Desk', 'icon' => 'Phone', 'colour' => 'accent', 'url' => 'https://desk.example/'],
	];

	/**
	 * A payloads builder with the given enabled apps and known types.
	 *
	 * @param array<int, string> $apps  The enabled apps.
	 * @param array<int, string> $types The renderable types.
	 *
	 * @return DemoSeedTilePayloads The builder.
	 */
	private function builder(array $apps = [], array $types = []): DemoSeedTilePayloads {
		return new DemoSeedTilePayloads(
			tiles: self::TILES,
			knownTypes: array_fill_keys(keys: $types, value: true),
			enabledApps: array_fill_keys(keys: $apps, value: true)
		);
	}//end builder()

	/**
	 * A tile key the catalogue does not hold places nothing.
	 *
	 * @return void
	 */
	public function testAnUnknownTileKeyPlacesNothing(): void {
		$this->assertNull($this->builder()->payload(entry: ['tile' => 'missing']));
	}//end testAnUnknownTileKeyPlacesNothing()

	/**
	 * A tile of an enabled app is an app tile when that type exists, with the entry's grid.
	 *
	 * @return void
	 */
	public function testAnEnabledAppTileIsAnAppTile(): void {
		$payload = $this->builder(apps: ['spreed'], types: [DemoSeedWidgets::APP_TILE_TYPE])->payload(entry: ['tile' => 'talk', 'gridX' => 3, 'gridY' => 1, 'pinned' => true, 'iconOnly' => 'yes']);

		$this->assertSame(3, $payload['gridX']);
		$this->assertSame(1, $payload['gridY']);
		$this->assertSame(2, $payload['gridWidth']);
		$this->assertSame('app', $payload['content']['mode']);
		$this->assertSame('spreed', $payload['content']['appId']);
		$this->assertTrue($payload['content']['pinned']);
		$this->assertArrayNotHasKey('iconOnly', $payload['content']);
	}//end testAnEnabledAppTileIsAnAppTile()

	/**
	 * A tile that opens an app that is not enabled is left out.
	 *
	 * @return void
	 */
	public function testATileOpeningAMissingAppIsLeftOut(): void {
		$this->assertNull($this->builder(apps: [], types: [DemoSeedWidgets::APP_TILE_TYPE])->payload(entry: ['tile' => 'talk']));
	}//end testATileOpeningAMissingAppIsLeftOut()

	/**
	 * A tile without an app is a launcher tile in its colour, which the entry may override.
	 *
	 * @return void
	 */
	public function testALauncherTileTakesItsColourToken(): void {
		$payload = $this->builder()->payload(entry: ['tile' => 'desk', 'colour' => 'primary']);

		$this->assertSame('mdi', $payload['tileIconType']);
		$this->assertSame(DemoSeedWidgets::TOKEN_FALLBACKS['primary'], $payload['tileBackgroundColor']);
		$this->assertSame('--sc-primary', $payload['content']['colourToken']);
		$this->assertSame('https://desk.example/', $payload['tileLinkValue']);
	}//end testALauncherTileTakesItsColourToken()
}//end class

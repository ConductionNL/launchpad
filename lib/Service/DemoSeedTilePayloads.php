<?php

/**
 * DemoSeedTilePayloads
 *
 * Turns one `tile` entry of a demo seed dashboard into a placement payload
 * from the seed's shared tile catalogue: an `app-tile` when the app is
 * enabled and that widget type exists, a brand or coloured launcher tile
 * otherwise.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 * @spec      openspec/specs/demo-data-showcases/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use Closure;
use OCA\LaunchPad\Support\SeedCountSource;
use OCA\LaunchPad\Support\SeedTileBrands;

/**
 * Expands a tile entry of a demo seed into its placement payload.
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 */
class DemoSeedTilePayloads {
	/**
	 * Settings a tile entry may carry into its placement's content, with the
	 * type each must have: a tile that shows only its glyph, one whose rows
	 * take its own size on a dashboard that fills the screen, its pin, its
	 * count and its outage dot (LpToday, LpWorkspace).
	 *
	 * @var array<string, string>
	 */
	private const TILE_CONTENT_SETTINGS = [
		'iconOnly' => 'boolean',
		'fitRows'  => 'boolean',
		'pinned'   => 'boolean',
	];

	/**
	 * Constructor.
	 *
	 * @param array<string, array<string, mixed>> $tiles       The seed's tile catalogue, keyed by tile key.
	 * @param array<string, true>                 $knownTypes  The widget types this instance renders.
	 * @param array<string, true>                 $enabledApps The app ids enabled on this instance.
	 * @param Closure|null                        $imagePath   Turns a file under launchpad's `img/` into its web path
	 *                                                         (a brand tile's logo); null for `/apps/launchpad/img/<file>`.
	 */
	public function __construct(
		private readonly array $tiles,
		private readonly array $knownTypes,
		private readonly array $enabledApps,
		private readonly ?Closure $imagePath = null,
	) {
	}//end __construct()

	/**
	 * The payload of a tile entry: an app tile for an enabled app, a
	 * coloured launcher tile otherwise.
	 *
	 * @param array<string, mixed> $entry The seed entry, `{tile, gridX, gridY, colour?}`.
	 *
	 * @return array<string, mixed>|null The payload, null for an unknown tile key.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	public function payload(array $entry): ?array {
		$tile = $this->entryTile(entry: $entry);
		if ($tile === null) {
			return null;
		}

		$fields = $this->tileFields(tile: $tile);
		if ($fields === null) {
			return null;
		}

		return self::withContentSettings(payload: [...self::layout(entry: $entry), ...$fields], entry: $entry);
	}//end payload()

	/**
	 * The catalogue tile an entry names, in the entry's colour when it gives
	 * a known token: a board may draw a catalogue tile in another colour
	 * (LpIntranet's Verlof en rooster and Declaraties).
	 *
	 * @param array<string, mixed> $entry The seed entry.
	 *
	 * @return array<string, mixed>|null The tile, null for an unknown tile key.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	private function entryTile(array $entry): ?array {
		$tile = $this->tiles[(string)$entry['tile']] ?? null;
		if (is_array($tile) === false) {
			return null;
		}

		$colour = $entry['colour'] ?? null;
		if (is_string($colour) === true && isset(DemoSeedWidgets::TOKEN_FALLBACKS[$colour]) === true) {
			$tile['colour'] = $colour;
		}

		return $tile;
	}//end entryTile()

	/**
	 * The grid position and size of an entry, with the title hidden.
	 *
	 * @param array<string, mixed> $entry The seed entry.
	 *
	 * @return array<string, int> The layout fields.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	private static function layout(array $entry): array {
		return [
			'gridX'      => (int)($entry['gridX'] ?? 0),
			'gridY'      => (int)($entry['gridY'] ?? 0),
			'gridWidth'  => (int)($entry['gridWidth'] ?? 2),
			'gridHeight' => (int)($entry['gridHeight'] ?? 2),
			'showTitle'  => 0,
		];
	}//end layout()

	/**
	 * The payload with the entry's tile settings of the right type in its content.
	 *
	 * @param array<string, mixed> $payload The placement payload.
	 * @param array<string, mixed> $entry   The seed entry.
	 *
	 * @return array<string, mixed> The payload.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	private static function withContentSettings(array $payload, array $entry): array {
		foreach (self::TILE_CONTENT_SETTINGS as $key => $type) {
			if (isset($entry[$key]) === true && gettype($entry[$key]) === $type) {
				$payload['content'][$key] = $entry[$key];
			}
		}

		return $payload;
	}//end withContentSettings()

	/**
	 * The type-specific fields of a tile: an app tile for an enabled app when
	 * that type exists, a launcher tile otherwise.
	 *
	 * A tile whose address opens an app that is not enabled is left out: as a
	 * launcher tile it would link to a page that does not exist, and as an app
	 * tile it would show "not available" on a demo dashboard.
	 *
	 * @param array<string, mixed> $tile The catalogue tile.
	 *
	 * @return array<string, mixed>|null The placement fields, null when the tile cannot work here.
	 */
	private function tileFields(array $tile): ?array {
		$brand = $tile['brand'] ?? null;
		if (is_string($brand) === true && isset(SeedTileBrands::BRANDS[$brand]) === true) {
			return $this->brandTileFields(tile: $tile, brand: $brand);
		}

		$colour = (string)($tile['colour'] ?? 'primary');
		$appId  = (string)($tile['appId'] ?? '');
		if ($this->opensAMissingApp(tile: $tile, appId: $appId) === true) {
			return null;
		}

		if ($appId !== '' && isset($this->enabledApps[$appId]) === true && isset($this->knownTypes[DemoSeedWidgets::APP_TILE_TYPE]) === true) {
			return $this->appTileFields(tile: $tile, appId: $appId, colour: $colour);
		}

		return $this->launcherTileFields(tile: $tile, colour: $colour);
	}//end tileFields()

	/**
	 * Whether a tile's address opens an app that is not enabled here.
	 *
	 * @param array<string, mixed> $tile  The catalogue tile.
	 * @param string               $appId The tile's app id, '' when it has none.
	 *
	 * @return bool True when the tile would link to a page that does not exist.
	 */
	private function opensAMissingApp(array $tile, string $appId): bool {
		if ($appId === '' || isset($this->enabledApps[$appId]) === true) {
			return false;
		}

		return str_contains((string)($tile['url'] ?? ''), '/apps/' . $appId . '/');
	}//end opensAMissingApp()

	/**
	 * The fields of an App or link tile in app mode for an enabled app
	 * (REQ-APPTILE-001), with the board's glyph and the app's own counter
	 * (LpToday) when the catalogue tile names them.
	 *
	 * @param array<string, mixed> $tile   The catalogue tile.
	 * @param string               $appId  The enabled app's id.
	 * @param string               $colour The tile's colour name.
	 *
	 * @return array<string, mixed> The placement fields.
	 */
	private function appTileFields(array $tile, string $appId, string $colour): array {
		$content = [
			'mode'        => 'app',
			'appId'       => $appId,
			'colour'      => $colour,
			'colourToken' => '--sc-' . $colour,
			'textColour'  => 'white',
			'showCount'   => true,
		];
		if (is_string($tile['icon'] ?? null) === true) {
			$content['icon'] = $tile['icon'];
		}

		if (is_array($tile['countSource'] ?? null) === true) {
			$content['countSource'] = $tile['countSource'];
		}

		return [
			'widgetId'    => TileModeNode::TILE,
			'customTitle' => (string)$tile['name'],
			'content'     => $content,
		];
	}//end appTileFields()

	/**
	 * The fields of a brand tile: the brand's white logo on the brand's own
	 * colour, as the default bundle seeds the Conduction, Sendent and
	 * Nextcloud tiles (REQ-DWB-007), so a seed draws the same tiles as the
	 * start page beside its welcome banner (board LpToday).
	 *
	 * @param array<string, mixed> $tile  The catalogue tile, with `brand` one of SeedTileBrands::BRANDS.
	 * @param string               $brand The brand.
	 *
	 * @return array<string, mixed> The placement fields.
	 *
	 * @spec openspec/changes/archive/2026-12-05-demo-seed-brand-tiles/specs/demo-data-showcases/spec.md
	 */
	private function brandTileFields(array $tile, string $brand): array {
		$look = SeedTileBrands::BRANDS[$brand];
		$icon = '/apps/launchpad/img/' . $look['icon'];
		if ($this->imagePath !== null) {
			$icon = (string)($this->imagePath)($look['icon']);
		}

		// A seed may put a brand tile on one of its colour tokens (board
		// LpToday draws the Sendent tile on --sc-work-text): the tile then
		// stores that token's hex and keeps the token in its content, as a
		// launcher tile does, so another house style recolours it.
		$background = $look['backgroundColor'];
		$content    = [];
		$colour     = $tile['colour'] ?? null;
		if (is_string($colour) === true && isset(DemoSeedWidgets::TOKEN_FALLBACKS[$colour]) === true) {
			$background = DemoSeedWidgets::TOKEN_FALLBACKS[$colour];
			$content    = ['colour' => $colour, 'colourToken' => '--sc-' . $colour];
		}

		return [
			'widgetId'            => 'tile',
			'tileType'            => 'custom',
			'tileTitle'           => (string)($tile['name'] ?? $brand),
			'tileIcon'            => $icon,
			'tileIconType'        => 'url',
			'tileBackgroundColor' => $background,
			'tileTextColor'       => SeedTileBrands::TEXT_COLOR,
			'tileLinkType'        => 'url',
			'tileLinkValue'       => (string)($tile['url'] ?? ''),
			'content'             => $content,
		];
	}//end brandTileFields()

	/**
	 * The fields of a launcher tile in the tile's colour.
	 *
	 * @param array<string, mixed> $tile   The catalogue tile.
	 * @param string               $colour The colour token.
	 *
	 * @return array<string, mixed> The placement fields.
	 */
	private function launcherTileFields(array $tile, string $colour): array {
		// REQ-ICT-004: the tile renders through its theme token; REQ-ICT-002:
		// it reads its count live from its source, never a static value.
		$content = ['colour' => $colour, 'colourToken' => '--sc-' . $colour];
		$source  = (new SeedCountSource())->resolve(source: $tile['countSource'] ?? null);
		if ($source !== null) {
			$content['countSource'] = $source;
		}

		return [
			'widgetId'            => 'tile',
			'tileType'            => 'custom',
			'tileTitle'           => (string)$tile['name'],
			'tileIcon'            => (string)($tile['icon'] ?? ''),
			'tileIconType'        => 'mdi',
			'tileBackgroundColor' => DemoSeedWidgets::TOKEN_FALLBACKS[$colour] ?? DemoSeedWidgets::TOKEN_FALLBACKS['primary'],
			'tileTextColor'       => '#ffffff',
			'tileLinkType'        => 'url',
			'tileLinkValue'       => (string)($tile['url'] ?? ''),
			'content'             => $content,
		];
	}//end launcherTileFields()
}//end class

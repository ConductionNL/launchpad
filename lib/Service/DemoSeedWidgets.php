<?php

/**
 * DemoSeedWidgets
 *
 * Turns the widget entries of a demo seed dashboard into placement
 * payloads. A `tile` entry expands from the seed's shared tile catalogue:
 * an `app-tile` when the app is enabled and that widget type exists, a
 * coloured launcher tile otherwise. An entry whose type is not registered
 * falls back to its `fallback` entry, or is skipped and reported.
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

/**
 * Expand demo seed widget entries into placement payloads.
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 */
class DemoSeedWidgets {
	/**
	 * The widget type of a single app tile.
	 *
	 * @var string
	 */
	public const APP_TILE_TYPE = 'app-tile';

	/**
	 * The Zuiddrecht colour of each tile colour token. A launcher tile stores
	 * a hex colour (seven characters), so it gets this value and keeps the
	 * token in its content.
	 *
	 * @var array<string, string>
	 */
	public const TOKEN_FALLBACKS = [
		'primary'      => '#3669a5',
		'primary-deep' => '#234a78',
		'accent'       => '#cc0000',
		'accent-deep'  => '#a30000',
		'work-ink'     => '#1b1c1d',
		'work-text'    => '#3d4047',
		'work-muted'   => '#5e6168',
		'work-field'   => '#828a95',
	];

	/**
	 * Builds the payload of a tile entry from the catalogue.
	 *
	 * @var DemoSeedTilePayloads
	 */
	private readonly DemoSeedTilePayloads $tilePayloads;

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
		array $tiles,
		private readonly array $knownTypes,
		array $enabledApps,
		?Closure $imagePath = null,
	) {
		$this->tilePayloads = new DemoSeedTilePayloads(tiles: $tiles, knownTypes: $knownTypes, enabledApps: $enabledApps, imagePath: $imagePath);
	}//end __construct()

	/**
	 * Expand a dashboard's widget entries.
	 *
	 * Sort order follows the entry order, so a re-run places the same
	 * widgets in the same order.
	 *
	 * @param array<int, array<string, mixed>> $entries The seed entries.
	 *
	 * @return array{placed: array<int, array<string, mixed>>, skipped: array<int, string>, fallbacks: array<int, string>}
	 *
	 * @spec openspec/changes/archive/2026-11-25-launchpad-demo-seed/specs/demo-data-showcases/spec.md
	 */
	public function expand(array $entries): array {
		$placed    = [];
		$skipped   = [];
		$fallbacks = [];
		$gaps      = [];
		$tiles     = [];
		foreach (array_values(array: $entries) as $order => $entry) {
			$payload = $this->resolve(entry: $entry);
			if ($payload === null) {
				$skipped[] = $this->labelOf(entry: $entry);
				if (isset($entry['tile']) === true) {
					$gaps[] = ['x' => (int)($entry['gridX'] ?? 0), 'y' => (int)($entry['gridY'] ?? 0), 'w' => (int)($entry['gridWidth'] ?? 2)];
				}

				continue;
			}

			if (isset($entry['tile']) === true) {
				$tiles[] = count($placed);
			}

			if ($payload['widgetId'] !== ($entry['widgetId'] ?? $payload['widgetId'])) {
				$fallbacks[] = (string)$entry['widgetId'] . ' -> ' . $payload['widgetId'];
			}

			$payload['sortOrder'] = $order;
			$placed[] = $payload;
		}

		$placed = (new DemoSeedTileGaps())->close(placed: $placed, tiles: $tiles, gaps: $gaps);

		return ['placed' => $placed, 'skipped' => $skipped, 'fallbacks' => $fallbacks];
	}//end expand()

	/**
	 * The payload one entry places, null when nothing it names can render.
	 *
	 * @param array<string, mixed> $entry The seed entry.
	 *
	 * @return array<string, mixed>|null The payload.
	 */
	private function resolve(array $entry): ?array {
		if (isset($entry['tile']) === true) {
			return $this->tilePayloads->payload(entry: $entry);
		}

		if ($this->isRenderable(entry: $entry) === true) {
			unset($entry['fallback']);
			return $entry;
		}

		$fallback = $entry['fallback'] ?? null;
		if (is_array($fallback) === true && $this->isRenderable(entry: $fallback) === true) {
			return $fallback;
		}

		return null;
	}//end resolve()

	/**
	 * Whether an entry's widget type is registered. An `nc-widget` also needs
	 * the Nextcloud dashboard widget it shows, otherwise it only says that
	 * the widget is unavailable.
	 *
	 * @param array<string, mixed> $entry The seed entry.
	 *
	 * @return bool True when the entry can render.
	 */
	private function isRenderable(array $entry): bool {
		$widgetId = (string)($entry['widgetId'] ?? '');
		if (isset($this->knownTypes[$widgetId]) === false) {
			return false;
		}

		if ($widgetId !== 'nc-widget') {
			return true;
		}

		return isset($this->knownTypes[(string)($entry['content']['widgetId'] ?? '')]) === true;
	}//end isRenderable()

	/**
	 * A readable name for a skipped entry.
	 *
	 * @param array<string, mixed> $entry The seed entry.
	 *
	 * @return string The widget type, with its title when it has one.
	 */
	private function labelOf(array $entry): string {
		if (isset($entry['tile']) === true) {
			return 'tile ' . (string)$entry['tile'];
		}

		$label = (string)($entry['widgetId'] ?? '?');
		if (isset($entry['customTitle']) === true) {
			$label .= ' (' . (string)$entry['customTitle'] . ')';
		}

		return $label;
	}//end labelOf()
}//end class

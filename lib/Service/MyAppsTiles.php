<?php

/**
 * MyAppsTiles
 *
 * "My apps" as board LpVandaag draws it: one row of square App or link tiles,
 * each its own widget, never a well. Builds the tile seeds for the start page
 * and the starter set, and unpacks a seeded "My apps" well into those tiles at
 * the well's place, the widgets a person added to it included.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

/**
 * The single tiles of "My apps", and the unpacking of the well they replace.
 *
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 */
final class MyAppsTiles {

	/**
	 * A square app tile: one column wide, two rows high.
	 */
	public const TILE_WIDTH = 1;

	/**
	 * A square app tile: one column wide, two rows high.
	 */
	public const TILE_HEIGHT = 2;

	/**
	 * LaunchPad itself never gets a tile.
	 */
	private const SELF = 'launchpad';

	/**
	 * The apps of "My apps": the pinned ones first, then the default apps,
	 * without the excluded ones and LaunchPad, only those that are enabled,
	 * at most `$limit` beyond the pinned ones.
	 *
	 * @param array<int, string>          $pinned    The apps that always get a tile.
	 * @param array<int, string>          $exclude   The apps that never get one.
	 * @param int                         $limit     How many default apps follow the pinned ones.
	 * @param callable(string): bool|null $isEnabled Whether an app is enabled, null to take every app.
	 *
	 * @return array<int, string> The app ids, in order.
	 *
	 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
	 */
	public static function appIds(array $pinned, array $exclude, int $limit, ?callable $isEnabled=null): array {
		$skip = array_merge($exclude, [self::SELF]);
		$keep = static fn (string $id): bool => $id !== ''
			&& in_array($id, $skip, true) === false
			&& ($isEnabled === null || $isEnabled($id) === true);

		$pinnedIds = array_values(array_filter(array_unique(array_map('strval', $pinned)), $keep));
		$defaults  = array_values(array_filter(array_diff(StarterWidgetSeeds::MOST_USED_APPS, $pinnedIds), $keep));

		return array_merge($pinnedIds, array_slice($defaults, 0, max(0, $limit)));
	}//end appIds()

	/**
	 * One App or link tile seed per app, side by side from `$gridX` on one row.
	 *
	 * @param array<int, string> $appIds The apps.
	 * @param int                $gridX  The first tile's column.
	 * @param int                $gridY  The row.
	 *
	 * @return array<int, array<string, mixed>> The seeds.
	 *
	 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
	 */
	public static function tileSeeds(array $appIds, int $gridX, int $gridY): array {
		$seeds = [];
		foreach (array_values($appIds) as $index => $appId) {
			$seeds[] = [
				'widgetId'   => 'tile',
				'gridX'      => ($gridX + ($index * self::TILE_WIDTH)),
				'gridY'      => $gridY,
				'gridWidth'  => self::TILE_WIDTH,
				'gridHeight' => self::TILE_HEIGHT,
				'sortOrder'  => 0,
				'tile'       => null,
				'showTitle'  => 0,
				'content'    => self::appTileContent(appId: $appId),
			];
		}

		return $seeds;
	}//end tileSeeds()

	/**
	 * The content of an App or link tile in app mode (REQ-APPTILE-001).
	 *
	 * @param string $appId The app.
	 *
	 * @return array<string, mixed> The content.
	 *
	 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
	 */
	public static function appTileContent(string $appId): array {
		return ['mode' => 'app', 'appId' => $appId, 'colour' => '', 'textColour' => 'white', 'showCount' => true];
	}//end appTileContent()

	/**
	 * Whether a stored well is a seeded "My apps" well: a well without a title
	 * that lists the viewer's apps and leaves LaunchPad out, as the start page
	 * and the starter set seeded it.
	 *
	 * @param string               $widgetId The placement's widget type.
	 * @param array<string, mixed> $content  The placement's content.
	 *
	 * @return bool True for a seeded "My apps" well.
	 *
	 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
	 */
	public static function isSeededWell(string $widgetId, array $content): bool {
		if ($widgetId !== 'container' || is_array($content['appList'] ?? null) === false) {
			return false;
		}

		if (trim((string) ($content['title'] ?? '')) !== '') {
			return false;
		}

		$exclude = $content['appList']['exclude'] ?? [];
		return is_array($exclude) === true && in_array(self::SELF, $exclude, true) === true;
	}//end isSeededWell()

	/**
	 * The widgets a seeded "My apps" well becomes, at the well's place: a tile
	 * for each app it listed (its pinned apps, then the default apps up to its
	 * limit), then every widget a person added to the well, in order. They
	 * fill the well's width row by row from its top left cell.
	 *
	 * @param array<string, mixed>        $content   The well's content.
	 * @param array<int, int>             $grid      The well's x, y and width.
	 * @param callable(string): bool|null $isEnabled Whether an app is enabled.
	 *
	 * @return array<int, array<string, mixed>> The widgets as `{widgetId, gridX, gridY, gridWidth, gridHeight, content}`.
	 *
	 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
	 */
	public static function unpack(array $content, array $grid, ?callable $isEnabled=null): array {
		$appList = $content['appList'];
		$appIds  = self::appIds(
			pinned: self::ids(value: $appList['pinned'] ?? []),
			exclude: self::ids(value: $appList['exclude'] ?? []),
			limit: (int) ($appList['mostUsedLimit'] ?? 0),
			isEnabled: $isEnabled
		);

		$widgets = [];
		foreach ($appIds as $appId) {
			$widgets[] = self::squareTile(content: self::appTileContent(appId: $appId));
		}

		$added = $content['placements'] ?? [];
		if (is_array($added) === false) {
			$added = [];
		}

		foreach ($added as $child) {
			if (is_array($child) === false) {
				continue;
			}

			$widgets[] = self::promotedChild(child: $child, wellWidth: $grid[2]);
		}

		return self::flow(widgets: $widgets, grid: $grid);
	}//end unpack()

	/**
	 * A widget a person added to the well, as a widget of its own: a tile is
	 * a square, any other widget keeps its size within the well's width.
	 *
	 * @param array<string, mixed> $child     The child placement.
	 * @param int                  $wellWidth The well's width in columns.
	 *
	 * @return array<string, mixed> The widget.
	 */
	private static function promotedChild(array $child, int $wellWidth): array {
		$type    = (string) ($child['type'] ?? $child['widgetId'] ?? 'tile');
		$content = $child['content'] ?? [];
		if (is_array($content) === false) {
			$content = [];
		}

		if ($type === 'tile') {
			return self::squareTile(content: $content);
		}

		return [
			'widgetId'   => $type,
			'gridWidth'  => max(1, min($wellWidth, (int) ($child['gridWidth'] ?? 1))),
			'gridHeight' => max(1, (int) ($child['gridHeight'] ?? self::TILE_HEIGHT)),
			'content'    => $content,
		];
	}//end promotedChild()

	/**
	 * A square App or link tile widget, not yet placed.
	 *
	 * @param array<string, mixed> $content The tile's content.
	 *
	 * @return array<string, mixed> The widget.
	 */
	private static function squareTile(array $content): array {
		return ['widgetId' => 'tile', 'gridWidth' => self::TILE_WIDTH, 'gridHeight' => self::TILE_HEIGHT, 'content' => $content];
	}//end squareTile()

	/**
	 * Place the widgets left to right within the well's width, a new row when
	 * the next one does not fit.
	 *
	 * @param array<int, array<string, mixed>> $widgets The widgets with their sizes.
	 * @param array<int, int>                  $grid    The well's x, y and width.
	 *
	 * @return array<int, array<string, mixed>> The widgets with their place.
	 */
	private static function flow(array $widgets, array $grid): array {
		[$left, $top, $width] = $grid;
		$width     = max(1, $width);
		$column    = 0;
		$rowHeight = 0;
		$placed    = [];
		foreach ($widgets as $widget) {
			if ($column > 0 && ($column + $widget['gridWidth']) > $width) {
				$top      += $rowHeight;
				$column    = 0;
				$rowHeight = 0;
			}

			$placed[]  = array_merge($widget, ['gridX' => ($left + $column), 'gridY' => $top]);
			$column   += $widget['gridWidth'];
			$rowHeight = max($rowHeight, $widget['gridHeight']);
		}

		return $placed;
	}//end flow()

	/**
	 * A stored list of app ids.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return array<int, string> The ids.
	 */
	private static function ids(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		return array_values(array_filter(array_map('strval', $value), static fn (string $id): bool => $id !== ''));
	}//end ids()
}//end class

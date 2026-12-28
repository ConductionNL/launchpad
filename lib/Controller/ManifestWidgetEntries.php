<?php

/**
 * ManifestWidgetEntries
 *
 * Turns a dashboard's stored widgets into the v2 manifest's `widgetEntry`
 * list for the body slot. ManifestController calls it for every page.
 *
 * @category  Controller
 * @package   OCA\LaunchPad\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * @spec openspec/specs/runtime-shell/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

/**
 * A page's widget entries: each with a key, a grid in the 12-column body slot and its props.
 *
 * @spec openspec/specs/runtime-shell/spec.md
 */
final class ManifestWidgetEntries {

	/**
	 * Columns of the manifest's body slot (v2 `widgetEntry`: gridX + gridWidth <= 12).
	 *
	 * @var integer
	 */
	private const BODY_COLUMNS = 12;

	/**
	 * The v2 `widgetEntry` list of a page (#319). A stored dashboard's
	 * `widgets` can hold placement rows (`widgetId`, `gridX`, ...), not the
	 * v2 shape, and one entry outside the shape made the frontend reject the
	 * whole runtime manifest and keep the bundled stub. Each entry becomes
	 * `{widgetKey, slot, gridX, gridY, gridWidth, gridHeight}` (plus a
	 * `props` object it carries); an entry without a key or a usable grid
	 * position is left out.
	 *
	 * @param mixed $widgets The dashboard's stored widgets.
	 *
	 * @return array<int, array<string, mixed>> The widget entries.
	 *
	 * @spec openspec/specs/runtime-shell/spec.md
	 */
	public function forPage(mixed $widgets): array {
		if (is_array(value: $widgets) === false) {
			return [];
		}

		$entries = array_map(fn (mixed $widget): ?array => $this->entryOf(widget: $widget), $widgets);

		return array_values(array_filter($entries, static fn (?array $entry): bool => $entry !== null));
	}//end forPage()

	/**
	 * One stored widget as an entry, or NULL when it is not an array or has no key or grid.
	 *
	 * @param mixed $widget The stored widget.
	 *
	 * @return array<string, mixed>|null The entry, or NULL.
	 */
	private function entryOf(mixed $widget): ?array {
		if (is_array(value: $widget) === false) {
			return null;
		}

		return $this->widgetEntry(widget: $widget);
	}//end entryOf()

	/**
	 * One stored widget as a v2 `widgetEntry` in the body slot, or NULL.
	 *
	 * @param array<string, mixed> $widget The stored widget (v2 entry or placement row).
	 *
	 * @return array<string, mixed>|null The entry, or NULL when it has no key or grid.
	 */
	private function widgetEntry(array $widget): ?array {
		$key = $widget['widgetKey'] ?? ($widget['widgetId'] ?? null);
		if (is_string(value: $key) === false || $key === '') {
			return null;
		}

		$grid = $this->bodyGrid(widget: $widget);
		if ($grid === null) {
			return null;
		}

		return array_merge(['widgetKey' => $key, 'slot' => 'body'], $grid, $this->objectProps(widget: $widget));
	}//end widgetEntry()

	/**
	 * The widget's grid in the 12-column body slot, or NULL when a field is
	 * missing or below its minimum.
	 *
	 * @param array<string, mixed> $widget The stored widget.
	 *
	 * @return array{gridX: int, gridY: int, gridWidth: int, gridHeight: int}|null
	 */
	private function bodyGrid(array $widget): ?array {
		$grid = [];
		foreach (['gridX' => 0, 'gridY' => 0, 'gridWidth' => 1, 'gridHeight' => 1] as $field => $minimum) {
			$value = $widget[$field] ?? null;
			if (is_numeric(value: $value) === false || (int) $value < $minimum) {
				return null;
			}

			$grid[$field] = (int) $value;
		}

		// The body slot has 12 columns: gridX + gridWidth <= 12.
		$grid['gridWidth'] = min($grid['gridWidth'], self::BODY_COLUMNS);
		$grid['gridX']     = min($grid['gridX'], self::BODY_COLUMNS - $grid['gridWidth']);

		return $grid;
	}//end bodyGrid()

	/**
	 * `['props' => …]` when the widget carries a non-empty props object, else [].
	 *
	 * @param array<string, mixed> $widget The stored widget.
	 *
	 * @return array<string, mixed>
	 */
	private function objectProps(array $widget): array {
		$props = $widget['props'] ?? null;
		if (is_array(value: $props) === false || $props === [] || array_is_list(array: $props) === true) {
			return [];
		}

		return ['props' => $props];
	}//end objectProps()
}//end class

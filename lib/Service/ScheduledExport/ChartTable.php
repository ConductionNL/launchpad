<?php
/**
 * ChartTable
 *
 * A chart widget's own figures as an export table (scheduled-exports, 'CSV
 * of a chart widget contains tabular data'): one row per category, a column
 * per series.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service\ScheduledExport
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/scheduled-exports/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service\ScheduledExport;

/**
 * The table behind a chart placement's inline series.
 *
 * @spec openspec/specs/scheduled-exports/spec.md#requirement-req-sch-003-multi-format-render-from-a-single-fire
 */
final class ChartTable {
	/**
	 * A chart's own figures as a table, or null when the content carries no
	 * series and no rows/data: one row per category (or label), a column per
	 * series. A donut's series is a flat list of numbers, one per label. The
	 * series sit in the content or in its `props` (apexcharts overrides).
	 *
	 * @param array<string, mixed> $content The placement's content.
	 *
	 * @return array{headers: list<string>, rows: list<list<mixed>>}|null
	 *
	 * @spec openspec/specs/scheduled-exports/spec.md#requirement-req-sch-003-multi-format-render-from-a-single-fire
	 */
	public function fromContent(array $content): ?array {
		$inner  = (array)($content['props'] ?? []);
		$series = self::seriesOf(content: $content, inner: $inner);
		if ($series === null) {
			return null;
		}

		$columns = self::columns(series: $series);
		$headers = array_merge(['Category'], array_map(static fn (array $column): string => (string)($column['name'] ?? 'Value'), $columns));

		return ['headers' => $headers, 'rows' => self::rows(names: self::names(content: $content, inner: $inner), columns: $columns)];
	}//end fromContent()

	/**
	 * The chart's series, or null when there are none or the content has
	 * its own rows/data (those take the rows path).
	 *
	 * @param array<string, mixed> $content The placement's content.
	 * @param array<string, mixed> $inner   Its apexcharts overrides.
	 *
	 * @return array<mixed>|null
	 */
	private static function seriesOf(array $content, array $inner): ?array {
		$series = $content['series'] ?? $inner['series'] ?? null;
		if (is_array($series) === false || $series === []) {
			return null;
		}

		if (array_intersect_key(array_filter($content, static fn (mixed $value): bool => $value !== null), ['rows' => true, 'data' => true]) !== []) {
			return null;
		}

		return $series;
	}//end seriesOf()

	/**
	 * One row per category: its name, then each column's value there.
	 *
	 * @param list<string>               $names   The category names.
	 * @param list<array<string, mixed>> $columns The series.
	 *
	 * @return list<list<mixed>>
	 */
	private static function rows(array $names, array $columns): array {
		$length = max(array_merge([count($names)], array_map(static fn (array $entry): int => count((array)($entry['data'] ?? [])), $columns)));
		$rows   = [];
		for ($index = 0; $index < $length; $index++) {
			$row = [$names[$index] ?? (string)($index + 1)];
			foreach ($columns as $column) {
				$row[] = self::pointValue(point: array_values((array)($column['data'] ?? []))[$index] ?? null);
			}

			$rows[] = $row;
		}

		return $rows;
	}//end rows()

	/**
	 * The category (or label) names of a chart, as cell texts.
	 *
	 * @param array<string, mixed> $content The placement's content.
	 * @param array<string, mixed> $inner   Its apexcharts overrides.
	 *
	 * @return list<string>
	 */
	private static function names(array $content, array $inner): array {
		$names = (array)($content['categories'] ?? $inner['categories'] ?? $content['labels'] ?? $inner['labels'] ?? []);

		return array_values(array_map(static fn (mixed $name): string => self::nameText(name: $name), $names));
	}//end names()

	/**
	 * The text of one name (`{text}`, or a bare value).
	 *
	 * @param mixed $name The name.
	 *
	 * @return string
	 */
	private static function nameText(mixed $name): string {
		if (is_array($name) === true) {
			$name = $name['text'] ?? '';
		}

		return trim((string)$name);
	}//end nameText()

	/**
	 * The series as columns: a donut's flat list of numbers is one column.
	 *
	 * @param array<mixed> $series The series.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function columns(array $series): array {
		if (array_is_list($series) === true && array_filter($series, 'is_array') === []) {
			return [['name' => 'Value', 'data' => $series]];
		}

		return array_values(array_filter($series, 'is_array'));
	}//end columns()

	/**
	 * The value of one chart point: a number, or the `y` of an `{x, y}` point.
	 *
	 * @param mixed $point The point.
	 *
	 * @return mixed
	 */
	private static function pointValue(mixed $point): mixed {
		if (is_array($point) === true) {
			return $point['y'] ?? null;
		}

		return $point;
	}//end pointValue()
}//end class

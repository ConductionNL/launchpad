<?php

/**
 * The layout of the title widget's greeting heading in the first-paint shell.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\LaunchPad
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * @spec openspec/specs/first-paint-shell/spec.md#requirement-the-page-takes-over-without-a-layout-shift-req-fps-003
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

/**
 * Where the mounted TitleWidget puts its greeting heading (content.heading 'greeting'), for the shell: the
 * root's padding from content.inlineInset and content.blockOffset, the row of figures under the text
 * (content.figuresBelow) with its height, and whether the page's controls show (content.showControls).
 *
 * @spec openspec/specs/first-paint-shell/spec.md#requirement-the-page-takes-over-without-a-layout-shift-req-fps-003
 */
class FirstPaintTitleHeading {

	/**
	 * The height of the title's row of figures on the page (board look, one-line captions): nextcloud-vue's KPI
	 * tile is as tall loading as loaded, so the shell reserves it and the heading is centred where the mounted
	 * one is (measured on kvk/LpStart, nextcloud-vue 2.312).
	 */
	public const FIGURE_ROW_PX = 74.8;

	/**
	 * A note line under a figure's caption adds its font size times this (measured on kvk/LpTeamLead: 12 px
	 * notes, a 91.8 px row).
	 */
	public const FIGURE_NOTE_LINE = 17 / 12;

	/**
	 * The note's font size when the placement sets none.
	 */
	public const FIGURE_NOTE_PX = 12.0;

	/**
	 * Whether the title's content asks for the greeting as its heading.
	 *
	 * @param array<string, mixed> $content The title content the shell carries.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/first-paint-shell/spec.md#requirement-the-server-renders-the-page-header-as-text-req-fps-001
	 */
	public static function applies(array $content): bool {
		return ($content['heading'] ?? '') === 'greeting';
	}//end applies()

	/**
	 * The heading's layout: `below` (the figures sit in a row of their own under the text), `figureRowPx` (that
	 * row's height, 0 without it), `controls` (the page's controls show) and `padding` (custom properties for the
	 * frame, '' for none).
	 *
	 * @param array<string, mixed> $content The title content the shell carries.
	 *
	 * @return array{below: bool, figureRowPx: float, controls: bool, padding: string}
	 *
	 * @spec openspec/specs/first-paint-shell/spec.md#requirement-the-page-takes-over-without-a-layout-shift-req-fps-003
	 */
	public static function layout(array $content): array {
		$figures   = array_values(array_filter((array) ($content['figures'] ?? []), 'is_array'));
		$below     = ($content['figuresBelow'] ?? false) === true && $figures !== [];
		$figureRow = 0.0;
		if ($below === true) {
			$figureRow = self::FIGURE_ROW_PX + self::noteLine(content: $content, figures: $figures);
		}

		return [
			'below'       => $below,
			'figureRowPx' => $figureRow,
			'controls'    => ($content['showControls'] ?? true) !== false,
			'padding'     => self::padding(content: $content),
		];
	}//end layout()

	/**
	 * The note line a figure row adds when any figure carries a note: the note's font size times the line factor.
	 *
	 * @param array<string, mixed>       $content The title content.
	 * @param list<array<string, mixed>> $figures The figures.
	 *
	 * @return float
	 *
	 * @spec openspec/specs/first-paint-shell/spec.md#requirement-the-page-takes-over-without-a-layout-shift-req-fps-003
	 */
	private static function noteLine(array $content, array $figures): float {
		foreach ($figures as $figure) {
			if (trim((string) ($figure['note'] ?? '')) !== '') {
				$size = self::inRange(value: $content['figureNoteSize'] ?? null, min: 8, max: 24) ?? self::FIGURE_NOTE_PX;

				return round($size * (float) self::FIGURE_NOTE_LINE, 1);
			}
		}

		return 0.0;
	}//end noteLine()

	/**
	 * The title root's padding on the page as custom properties: the inline inset less the 8 px the page's widget
	 * card already gives (launchpad's page rule for the title: `max(0, inset - 8)`), and the block offset as
	 * TitleWidget writes it (twice the offset at the other end).
	 *
	 * @param array<string, mixed> $content The title content.
	 *
	 * @return string The declarations, '' for none.
	 *
	 * @spec openspec/specs/first-paint-shell/spec.md#requirement-the-page-takes-over-without-a-layout-shift-req-fps-003
	 */
	private static function padding(array $content): string {
		$style = '';
		$inset = self::inRange(value: $content['inlineInset'] ?? null, min: 0, max: 64);
		if ($inset !== null && $inset > 8) {
			$style .= '--gi:'.(string) ($inset - 8.0).'px;';
		}

		$offset = self::inRange(value: $content['blockOffset'] ?? null, min: -32, max: 32);
		if ($offset !== null && $offset !== 0.0) {
			$property = '--gs:';
			if ($offset < 0) {
				$property = '--ge:';
			}

			$style .= $property.(string) (abs($offset) * 2.0).'px;';
		}

		return $style;
	}//end padding()

	/**
	 * A number from the content when it lies in range, else null (TitleWidget ignores it then too).
	 *
	 * @param mixed     $value The content value.
	 * @param int|float $min   The smallest accepted value.
	 * @param int|float $max   The largest accepted value.
	 *
	 * @return float|null
	 *
	 * @spec openspec/specs/first-paint-shell/spec.md#requirement-the-page-takes-over-without-a-layout-shift-req-fps-003
	 */
	private static function inRange(mixed $value, int|float $min, int|float $max): ?float {
		if (is_int($value) === false && is_float($value) === false && (is_string($value) === false || is_numeric($value) === false)) {
			return null;
		}

		$number = (float) $value;
		if ($number < $min || $number > $max) {
			return null;
		}

		return $number;
	}//end inRange()
}//end class

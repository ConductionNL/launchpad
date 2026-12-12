<?php

/**
 * FirstPaintPhoneNotice
 *
 * The sentence of the phone's hidden-widgets notice as the first-paint shell
 * prints it, word for word what src/utils/phoneHiddenWidgets.js
 * `phoneHiddenSentence()` writes: how many widgets a phone hides, and up to
 * three of their titles.
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-12-first-paint-phone-notices-in-title/specs/first-paint-shell/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCP\IL10N;

/**
 * Writes the hidden-widgets notice's sentence.
 *
 * @spec openspec/changes/archive/2026-12-12-first-paint-phone-notices-in-title/specs/first-paint-shell/spec.md
 */
class FirstPaintPhoneNotice {

	/**
	 * How many titles the sentence names before it counts the rest
	 * (phoneHiddenWidgets.js NAMED_MAX).
	 */
	public const NAMED_MAX = 3;

	/**
	 * The title the notice uses for a hidden widget: its own title, else the
	 * title in its content, else the type's name, else the type
	 * (phoneHiddenWidgets.js `hiddenWidgetTitle()`).
	 *
	 * @param array<string, mixed> $placement The placement.
	 * @param array<string, mixed> $entry     The type's catalogue entry.
	 *
	 * @return string The title.
	 *
	 * @spec openspec/changes/archive/2026-12-12-first-paint-phone-notices-in-title/specs/first-paint-shell/spec.md
	 */
	public static function title(array $placement, array $entry): string {
		$content    = (array) ($placement['content'] ?? []);
		$candidates = [
			$placement['customTitle'] ?? null,
			$placement['title'] ?? null,
			$content['title'] ?? null,
			$entry['title'] ?? null,
			$placement['widgetId'] ?? null,
		];
		foreach ($candidates as $candidate) {
			if (is_string($candidate) === true && trim($candidate) !== '') {
				return trim($candidate);
			}
		}

		return '';
	}//end title()

	/**
	 * The sentence, or '' when nothing is hidden.
	 *
	 * @param IL10N        $l      Translates.
	 * @param list<string> $titles The titles of the hidden widgets.
	 *
	 * @return string The sentence.
	 *
	 * @spec openspec/changes/archive/2026-12-12-first-paint-phone-notices-in-title/specs/first-paint-shell/spec.md
	 */
	public static function sentence(IL10N $l, array $titles): string {
		$count = count($titles);
		if ($count === 0) {
			return '';
		}

		$names = self::names(l: $l, titles: $titles);
		if ($count === 1) {
			return strtr($l->t('One widget does not work on a phone and is hidden: {names}.'), ['{names}' => $names]);
		}

		return strtr(
			$l->t('{count} widgets do not work on a phone and are hidden: {names}.'),
			['{count}' => (string) $count, '{names}' => $names]
		);
	}//end sentence()

	/**
	 * Up to three titles joined with "and", or three and "and N more".
	 *
	 * @param IL10N        $l      Translates.
	 * @param list<string> $titles The titles.
	 *
	 * @return string The names.
	 */
	private static function names(IL10N $l, array $titles): string {
		$list = array_values(array_filter($titles, static fn (string $title): bool => $title !== ''));
		if (count($list) <= 1) {
			return $list[0] ?? '';
		}

		if (count($list) <= self::NAMED_MAX) {
			return strtr($l->t('{list} and {last}'), ['{list}' => implode(', ', array_slice($list, 0, -1)), '{last}' => end($list)]);
		}

		return strtr(
			$l->t('{list} and {count} more'),
			['{list}' => implode(', ', array_slice($list, 0, self::NAMED_MAX)), '{count}' => (string) (count($list) - self::NAMED_MAX)]
		);
	}//end names()
}//end class

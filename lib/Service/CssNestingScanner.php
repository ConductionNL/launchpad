<?php

/**
 * CssNestingScanner
 *
 * Finds positions and splits CSS text outside strings, parentheses and
 * brackets. Used by the custom CSS sanitiser to read rules and selectors.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-administrators-add-custom-css-cleaned-and-scoped-req-thm-003
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

/**
 * Reads CSS text with a notion of nesting: a string, a parenthesis or a
 * bracket hides what is inside it from the top level.
 *
 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-administrators-add-custom-css-cleaned-and-scoped-req-thm-003
 */
final class CssNestingScanner {

	/**
	 * Whether the first combinator after the scope's compound is a sibling
	 * combinator. The compound may go on with classes, ids, attributes and
	 * pseudo-classes (their brackets and quotes are skipped); it ends at the
	 * first top-level space or combinator.
	 *
	 * @param string $rest The selector after the scope.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-administrators-add-custom-css-cleaned-and-scoped-req-thm-003
	 */
	public function leavesTheCompoundBySibling(string $rest): bool {
		$nesting = ['depth' => 0, 'quote' => null];
		$length  = strlen($rest);
		for ($i = 0; $i < $length; $i++) {
			$char = $rest[$i];
			if ($this->nestingStep(char: $char, nesting: $nesting) === true || $nesting['depth'] > 0) {
				continue;
			}

			if (strpos(' >+~', $char) !== false) {
				return in_array(ltrim(substr($rest, $i))[0] ?? '', ['+', '~'], true);
			}
		}

		return false;
	}//end leavesTheCompoundBySibling()


	/**
	 * The first position of one of the stop characters outside strings,
	 * parentheses and brackets, or the length of the text when there is none.
	 *
	 * @param string $css   The text.
	 * @param int    $from  Where to start.
	 * @param string $stops The stop characters.
	 *
	 * @return int The position.
	 *
	 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-administrators-add-custom-css-cleaned-and-scoped-req-thm-003
	 */
	public function findTopLevel(string $css, int $from, string $stops): int {
		$length  = strlen($css);
		$nesting = ['depth' => 0, 'quote' => null];
		for ($pos = $from; $pos < $length; $pos++) {
			$char = $css[$pos];
			if ($this->nestingStep(char: $char, nesting: $nesting) === true) {
				continue;
			}

			if ($nesting['depth'] === 0 && str_contains($stops, $char) === true) {
				return $pos;
			}
		}

		return $length;
	}//end findTopLevel()

	/**
	 * Track one character's effect on string and bracket nesting.
	 *
	 * @param string                                $char    The character.
	 * @param array{depth: int, quote: string|null} $nesting The parenthesis and bracket depth and the
	 *                                                       quote of the open string; updated.
	 *
	 * @return bool True when the character belongs to the nesting (inside a
	 *              string, a quote, or a bracket that opens or closes one), so
	 *              it is no stop character.
	 */
	private function nestingStep(string $char, array &$nesting): bool {
		return $this->quoteStep(char: $char, nesting: $nesting) === true
			|| $this->bracketStep(char: $char, nesting: $nesting) === true;
	}//end nestingStep()

	/**
	 * Track a character inside a string, or a quote that opens one.
	 *
	 * @param string                                $char    The character.
	 * @param array{depth: int, quote: string|null} $nesting The nesting; its quote is updated.
	 *
	 * @return bool True when the character is inside a string or a quote.
	 */
	private function quoteStep(string $char, array &$nesting): bool {
		if ($nesting['quote'] !== null) {
			if ($char === $nesting['quote']) {
				$nesting['quote'] = null;
			}

			return true;
		}

		if ($char === '"' || $char === "'") {
			$nesting['quote'] = $char;
			return true;
		}

		return false;
	}//end quoteStep()

	/**
	 * Track a bracket that opens, or closes an open one.
	 *
	 * @param string                                $char    The character.
	 * @param array{depth: int, quote: string|null} $nesting The nesting; its depth is updated.
	 *
	 * @return bool True when the character opens a parenthesis or bracket, or closes an open one.
	 */
	private function bracketStep(string $char, array &$nesting): bool {
		$delta = (['(' => 1, '[' => 1, ')' => -1, ']' => -1][$char] ?? 0);
		if ($delta === 0 || ($nesting['depth'] + $delta) < 0) {
			return false;
		}

		$nesting['depth'] += $delta;
		return true;
	}//end bracketStep()

	/**
	 * The position of the brace that closes the one at `$open`, or the length when it is never closed.
	 *
	 * @param string $css  The text.
	 * @param int    $open The position of the opening brace.
	 *
	 * @return int The position.
	 *
	 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-administrators-add-custom-css-cleaned-and-scoped-req-thm-003
	 */
	public function matchingBrace(string $css, int $open): int {
		$length = strlen($css);
		$depth  = 0;
		$pos    = $open;
		while ($pos < $length) {
			$pos = $this->findTopLevel(css: $css, from: $pos, stops: '{}');
			if ($pos >= $length) {
				return $length;
			}

			if ($css[$pos] === '{') {
				$depth++;
			}

			if ($css[$pos] === '}') {
				$depth--;
				if ($depth === 0) {
					return $pos;
				}
			}

			$pos++;
		}

		return $length;
	}//end matchingBrace()

	/**
	 * Split text on a separator outside strings, parentheses and brackets.
	 *
	 * @param string $text      The text.
	 * @param string $separator The separator character.
	 *
	 * @return list<string> The parts.
	 *
	 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-administrators-add-custom-css-cleaned-and-scoped-req-thm-003
	 */
	public function splitTopLevel(string $text, string $separator): array {
		$parts  = [];
		$length = strlen($text);
		$start  = 0;
		while ($start <= $length) {
			$end     = $this->findTopLevel(css: $text, from: $start, stops: $separator);
			$parts[] = substr($text, $start, ($end - $start));
			$start   = ($end + 1);
		}

		return $parts;
	}//end splitTopLevel()
}//end class

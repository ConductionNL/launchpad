<?php

/**
 * LiveTileValuePath
 *
 * Reads one value out of a decoded JSON answer with the live data tile's
 * JSONPath-lite expression (`$.a.b`, `$.a[0].b`).
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

/**
 * The live data tile's JSONPath-lite reader. No code is evaluated.
 *
 * Split out of LiveTileService so that class stays within phpmd's method count.
 *
 * @spec openspec/specs/live-data-tile-widget/spec.md
 */
class LiveTileValuePath {

	/**
	 * Extract a value from a decoded JSON structure via a JSONPath-lite
	 * expression — supports `$.a.b` (property access) and `$.a[0].b`
	 * (numeric index access). No arbitrary code is evaluated. Returns
	 * `null` on any malformed expression, missing key, or out-of-range
	 * index.
	 *
	 * @param mixed $data The decoded JSON value (array/scalar tree).
	 * @param string $expr The JSONPath-lite expression, e.g. `$.data.open_count`.
	 *
	 * @return mixed|null The extracted value, or `null`.
	 *
	 * @spec openspec/specs/live-data-tile-widget/spec.md
	 */
	public function extract(mixed $data, string $expr): mixed {
		$expr = trim(string: $expr);
		if ($expr === '' || $expr[0] !== '$') {
			return null;
		}

		$rest = substr(string: $expr, offset: 1);
		if ($rest === '') {
			return $data;
		}

		$tokens = $this->tokenisePath(path: $rest);
		if ($tokens === null) {
			return null;
		}

		return $this->walkPath(data: $data, tokens: $tokens);
	}//end extract()

	/**
	 * Follow path tokens down a decoded JSON tree; null as soon as a step
	 * meets a non-array or a missing key.
	 *
	 * @param mixed                          $data   The decoded JSON value.
	 * @param array<int, array<int, string>> $tokens The tokenised path.
	 *
	 * @return mixed The value at the end of the path, or null.
	 */
	private function walkPath(mixed $data, array $tokens): mixed {
		$current = $data;
		foreach ($tokens as $token) {
			$key = $this->tokenKey(token: $token);
			if (is_array(value: $current) === false || array_key_exists(key: $key, array: $current) === false) {
				return null;
			}

			$current = $current[$key];
		}

		return $current;
	}//end walkPath()

	/**
	 * The array key one path token addresses: the integer of a `[123]`
	 * token, or the property name of a `.prop` token.
	 *
	 * @param array<int, string> $token One PREG_SET_ORDER match set.
	 *
	 * @return int|string The key.
	 */
	private function tokenKey(array $token): int|string {
		// Alternation: a `[123]` match leaves group 1 as the empty
		// string and fills group 2; a `.prop` match matches group 1
		// and omits group 2 entirely. Discriminate on group 2 — its
		// presence is what actually distinguishes the two forms.
		$indexToken = ($token[2] ?? '');
		if ($indexToken !== '') {
			return (int)$indexToken;
		}

		return $token[1];
	}//end tokenKey()

	/**
	 * Split a JSONPath-lite path body into its `.prop` / `[index]` tokens.
	 *
	 * Rejects the whole expression when the tokens do not account for every
	 * character of `$path` — defence-in-depth, so a partially-matched
	 * trailing garbage segment can never be silently ignored.
	 *
	 * @param string $path The expression body (the part after the leading `$`).
	 *
	 * @return array<int, array<int, string>>|null The PREG_SET_ORDER match
	 *                                             sets, or null when the path
	 *                                             is not fully recognised.
	 */
	private function tokenisePath(string $path): ?array {
		$tokens = [];
		$matched = preg_match_all(
			pattern: '/\.([A-Za-z0-9_]+)|\[(\d+)\]/',
			subject: $path,
			matches: $tokens,
			flags: PREG_SET_ORDER
		);

		if ($matched === false || $matched === 0) {
			return null;
		}

		$consumed = implode(
			separator: '',
			array: array_map(
				callback: static fn (array $token): string => $token[0],
				array: $tokens
			)
		);

		if ($consumed !== $path) {
			return null;
		}

		return $tokens;
	}//end tokenisePath()
}//end class

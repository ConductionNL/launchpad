<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every `@`-token a demo seed puts in a widget filter is one nextcloud-vue
 * resolves (resolveFilterTokens), so no tile filters on a literal string
 * such as `@thisWeek` and always counts 0.
 *
 * @spec openspec/changes/seed-filters-use-resolvable-tokens/tasks.md#task-1
 */
class DemoSeedFilterTokensTest extends TestCase {

	/**
	 * The tokens nextcloud-vue's resolveFilterTokens knows, whole or as a prefix.
	 */
	private const RESOLVABLE = '/^@(me|myGroups|myTeam|now|today([+-]\d+d)?|monthStart|monthEnd|nextMonthStart|weekStart|nextWeekStart|quarterStart|yearStart'
		. '|currentFiscalYear|objectId)$|^@(range|object|workspace|config|context|resolved)\./';

	/**
	 * One case per shipped demo seed file.
	 *
	 * @return array<string, array{string}>
	 */
	public static function seeds(): array {
		$cases = [];
		foreach (glob(pattern: __DIR__ . '/../../../data/demo-seed/*.json') as $file) {
			$cases[basename(path: $file, suffix: '.json')] = [$file];
		}

		return $cases;
	}//end seeds()

	/**
	 * The string values under every `filter` key of a decoded seed, with their path.
	 *
	 * @param mixed  $node   The decoded JSON node.
	 * @param string $path   Where the node sits.
	 * @param bool   $inside Whether the node is inside a `filter`.
	 *
	 * @return array<string, string>
	 */
	private static function filterValues(mixed $node, string $path='', bool $inside=false): array {
		if (is_array(value: $node) === false) {
			if ($inside === true && is_string(value: $node) === true) {
				return [$path => $node];
			}

			return [];
		}

		$values = [];
		foreach ($node as $key => $child) {
			$values += self::filterValues(node: $child, path: $path . '/' . $key, inside: $inside === true || $key === 'filter');
		}

		return $values;
	}//end filterValues()

	/**
	 * No filter value in the seed is a token nextcloud-vue leaves as it is.
	 *
	 * @param string $file The seed file.
	 *
	 * @return void
	 */
	#[DataProvider('seeds')]
	public function testEveryFilterTokenIsResolvable(string $file): void {
		$seed = json_decode(json: (string)file_get_contents(filename: $file), associative: true, flags: JSON_THROW_ON_ERROR);
		$unknown = array_filter(
			array: self::filterValues(node: $seed),
			callback: static fn (string $value): bool => str_starts_with(haystack: $value, needle: '@') === true
				&& preg_match(pattern: self::RESOLVABLE, subject: $value) !== 1
		);

		self::assertSame(expected: [], actual: $unknown);
	}//end testEveryFilterTokenIsResolvable()
}//end class

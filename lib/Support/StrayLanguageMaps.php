<?php

/**
 * StrayLanguageMaps: finds a language map stored where a widget type declares
 * no translatable text (REQ-WTL-001). A save carrying one is refused, so a
 * reader never gets a map where the widget expects a plain value.
 *
 * @category  Support
 * @package   OCA\LaunchPad\Support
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

namespace OCA\LaunchPad\Support;

/**
 * Walks widget content for a language map outside the declared paths.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) WidgetTexts is a stateless helper of pure functions over the text value shape.
 *
 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-a-widget-text-is-stored-per-language-in-the-one-tree-req-wtl-001
 */
final class StrayLanguageMaps {

	/**
	 * Two-letter content keys that are not languages; an object made of only
	 * these is never taken for a stray language map. The comparison
	 * operators of a source filter belong here too: `{"lt": "@now"}` is a
	 * filter on a date, not a Lithuanian text (cloud's Klanttickets stat,
	 * 20 Dec 2026, was refused with HTTP 400 on its `slaDeadline` filter).
	 *
	 * @var list<string>
	 */
	private const NOT_LANGUAGES = ['id', 'to', 'at', 'by', 'on', 'or', 'if', 'is', 'as', 'up', 'x', 'y', 'lt', 'gt', 'le', 'ge', 'eq', 'ne', 'in'];

	/**
	 * The dot path of the first language map outside the declared paths, or
	 * null when every map sits on a translatable path.
	 *
	 * @param array<string, mixed> $content The content.
	 * @param list<string>         $paths   The declared paths.
	 *
	 * @return string|null The offending path.
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-a-widget-text-is-stored-per-language-in-the-one-tree-req-wtl-001
	 */
	public static function first(array $content, array $paths): ?string {
		$allowed = array_map(static fn (string $path): string => str_replace('[]', '', $path), $paths);
		return self::findStray(node: $content, prefix: '', allowed: $allowed);
	}//end first()

	/**
	 * Walk a node for a map outside the allowed paths.
	 *
	 * @param mixed        $node    The node.
	 * @param string       $prefix  The node's path, array indexes left out.
	 * @param list<string> $allowed The allowed paths without `[]`.
	 *
	 * @return string|null The offending path.
	 */
	private static function findStray(mixed $node, string $prefix, array $allowed): ?string {
		if (is_array($node) === false) {
			return null;
		}

		if (self::isLanguageMap(node: $node, prefix: $prefix) === true) {
			return self::strayPath(prefix: $prefix, allowed: $allowed);
		}

		foreach ((new TextPaths())->ofChildren(node: $node, prefix: $prefix) as $key => $childPath) {
			$found = self::findStray(node: $node[$key], prefix: $childPath, allowed: $allowed);
			if ($found !== null) {
				return $found;
			}
		}

		return null;
	}//end findStray()

	/**
	 * Whether a node below the root is a language map (keys beyond the
	 * non-language ones).
	 *
	 * @param array<mixed> $node   The node.
	 * @param string       $prefix The node's path.
	 *
	 * @return bool
	 */
	private static function isLanguageMap(array $node, string $prefix): bool {
		return $prefix !== '' && WidgetTexts::isMap(value: $node) === true
			&& array_diff(array_keys($node), self::NOT_LANGUAGES) !== [];
	}//end isLanguageMap()

	/**
	 * The path of a language map when it is not an allowed one, else null.
	 *
	 * @param string       $prefix  The map's path.
	 * @param list<string> $allowed The allowed paths without `[]`.
	 *
	 * @return string|null
	 */
	private static function strayPath(string $prefix, array $allowed): ?string {
		if (in_array($prefix, $allowed, true) === true) {
			return null;
		}

		return $prefix;
	}//end strayPath()
}//end class

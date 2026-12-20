<?php

/**
 * TextPaths
 *
 * The dot paths WidgetTexts walks a widget's content by: a list's items share
 * the list's path, a map's children add their key.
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
 * Child paths of a content node.
 *
 * @spec openspec/specs/widget-texts-per-language/spec.md
 */
final class TextPaths {
	/**
	 * Each child's path, array indexes left out.
	 *
	 * @param array<mixed> $node   The node.
	 * @param string       $prefix The node's path.
	 *
	 * @return array<array-key, string> The path per child key.
	 *
	 * @spec openspec/specs/widget-texts-per-language/spec.md
	 */
	public static function ofChildren(array $node, string $prefix): array {
		if (array_is_list($node) === true) {
			return array_fill_keys(array_keys($node), $prefix);
		}

		$paths = [];
		foreach (array_keys($node) as $key) {
			$paths[$key] = ltrim($prefix.'.'.$key, '.');
		}

		return $paths;
	}//end ofChildren()
}//end class

<?php

/**
 * FoldTexts: how the language fold reads a widget tree copy and merges one
 * of its texts into a live value (REQ-WTL-004).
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
 * Pure helpers of the language fold.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) WidgetTexts is a stateless helper of pure functions over the text value shape.
 *
 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-per-language-tree-copies-are-folded-into-the-one-tree-req-wtl-004
 */
final class FoldTexts {
	/**
	 * The placements of a tree copy: a list, or `{placements: [...]}`.
	 *
	 * @param string $json The stored tree.
	 *
	 * @return list<array<string, mixed>> The copied placements.
	 */
	public static function copies(string $json): array {
		$decoded = json_decode(json: $json, associative: true);
		if (is_array($decoded) === true && array_is_list($decoded) === false) {
			$decoded = $decoded['placements'] ?? $decoded['widgets'] ?? [];
		}

		if (is_array($decoded) === false) {
			return [];
		}

		return array_values(array_filter($decoded, static fn (mixed $item): bool => is_array($item) === true));
	}//end copies()

	/**
	 * The content blob of a copied placement, [] when it has none.
	 *
	 * @param array<string, mixed> $copy The copied placement.
	 *
	 * @return array<string, mixed>
	 */
	public static function contentOf(array $copy): array {
		if (is_array($copy['content'] ?? null) === true) {
			return $copy['content'];
		}

		return [];
	}//end contentOf()

	/**
	 * The text a copy holds for its language: a plain string, or that
	 * language's entry of a map.
	 *
	 * @param mixed  $value    The copied value.
	 * @param string $language The copy's language.
	 *
	 * @return string The text, '' for none.
	 */
	public static function copiedText(mixed $value, string $language): string {
		if (is_string($value) === true) {
			return trim($value);
		}

		return trim(WidgetTexts::textIn(value: $value, language: $language, primary: ''));
	}//end copiedText()

	/**
	 * Whether the live value already reads the copied text: as the primary
	 * value (identical texts add nothing) or as the language's value.
	 *
	 * @param mixed  $value    The live value.
	 * @param string $text     The copied text.
	 * @param string $language The copy's language.
	 * @param string $primary  The primary language.
	 *
	 * @return bool
	 */
	public static function alreadyThere(mixed $value, string $text, string $language, string $primary): bool {
		return trim(WidgetTexts::textIn(value: $value, language: $primary, primary: $primary)) === $text
			|| trim(WidgetTexts::textIn(value: $value, language: $language, primary: $primary)) === $text;
	}//end alreadyThere()

	/**
	 * The live value with the language's text added.
	 *
	 * @param mixed  $value    The live value.
	 * @param string $language The language.
	 * @param string $primary  The primary language.
	 * @param string $text     The text.
	 *
	 * @return array<string, string> The map.
	 */
	public static function withLanguage(mixed $value, string $language, string $primary, string $text): array {
		$map = [];
		if (is_string($value) === true && $value !== '' && $primary !== '') {
			$map[$primary] = $value;
		} else if (WidgetTexts::isMap(value: $value) === true) {
			$map = WidgetTexts::normaliseMap(map: $value);
		}

		$map[$language] = $text;
		return $map;
	}//end withLanguage()
}//end class

<?php

/**
 * ShowcaseTexts
 *
 * Picks a showcase's name and description in the reader's language from
 * its manifest.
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
 *
 * @spec openspec/changes/wizard-sample-cards/specs/demo-data-showcases/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

/**
 * A manifest carries its own-language texts in `showcaseName` and
 * `showcaseDescription`, and may carry other languages under
 * `showcaseTranslations.<lang>.name|description`. The reader's language
 * wins, then its base language (`en` for `en_GB`), then the manifest's own
 * texts, so a showcase without translations reads as it always did.
 *
 * @spec openspec/changes/wizard-sample-cards/specs/demo-data-showcases/spec.md
 */
final class ShowcaseTexts {
	/**
	 * The name and description to list for a reader.
	 *
	 * @param array<string, mixed> $manifest     The decoded showcase manifest.
	 * @param string|null          $language     The reader's language code, null when unknown.
	 * @param string               $fallbackName The name when the manifest has none (the showcase id).
	 *
	 * @return array{name:string, description:string} The texts.
	 *
	 * @spec openspec/changes/wizard-sample-cards/specs/demo-data-showcases/spec.md
	 */
	public static function forLanguage(array $manifest, ?string $language, string $fallbackName): array {
		$texts = [
			'name' => (string)($manifest['showcaseName'] ?? $fallbackName),
			'description' => (string)($manifest['showcaseDescription'] ?? ''),
		];

		$translation = self::translation(manifest: $manifest, language: $language);
		foreach (array_keys($texts) as $key) {
			if (is_string($translation[$key] ?? null) === true && $translation[$key] !== '') {
				$texts[$key] = $translation[$key];
			}
		}

		return $texts;
	}//end forLanguage()

	/**
	 * The manifest's translation block for a language or its base
	 * language, an empty array when there is none.
	 *
	 * @param array<string, mixed> $manifest The decoded showcase manifest.
	 * @param string|null          $language The reader's language code.
	 *
	 * @return array<string, mixed> The translation block.
	 */
	private static function translation(array $manifest, ?string $language): array {
		$translations = $manifest['showcaseTranslations'] ?? null;
		if ($language === null || is_array($translations) === false) {
			return [];
		}

		$base = explode(separator: '_', string: str_replace(search: '-', replace: '_', subject: $language))[0];
		foreach ([$language, $base] as $candidate) {
			if (is_array($translations[$candidate] ?? null) === true) {
				return $translations[$candidate];
			}
		}

		return [];
	}//end translation()
}//end class

<?php

/**
 * DemoSeedCatalogue
 *
 * Reads the shipped demo seed files in `data/demo-seed/`: a seed's
 * definition (`<id>.json`, with its translation applied), the translation
 * file that best matches a language (`<id>.<lang>.json`), and every
 * translation a seed ships.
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

use InvalidArgumentException;
use OCA\LaunchPad\Support\WidgetTexts;

/**
 * The shipped demo seed files, read from DemoSeedFolder.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) WidgetTexts' language-code helpers and DemoSeedFolder are pure static functions.
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 */
class DemoSeedCatalogue {

	/**
	 * A seed's definition with its translation for the language applied.
	 *
	 * @param string $seedId   The seed id, one of DemoSeedFolder::seedIds().
	 * @param string $language The language to apply, or '' for the seed's own.
	 *
	 * @return array<string, mixed> The decoded seed.
	 *
	 * @throws InvalidArgumentException When the seed is unknown, missing or not valid JSON.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	public function definition(string $seedId, string $language = ''): array {
		$known = self::knownSeedId(seedId: $seedId);
		if ($known === null) {
			throw new InvalidArgumentException(
				message: 'Unknown demo seed ' . $seedId . '. Known: ' . implode(separator: ', ', array: DemoSeedFolder::seedIds())
			);
		}

		$decoded = self::readJson(path: DemoSeedFolder::directory() . $known . '.json');
		if ($decoded === null) {
			throw new InvalidArgumentException(message: 'Demo seed ' . $seedId . ' is missing or not valid JSON');
		}

		$translation = $this->translation(seedId: $seedId, language: $language);
		return (new DemoSeedTranslation())->apply(seed: $decoded, strings: $translation['strings']);
	}//end definition()

	/**
	 * The translation file that best matches the language.
	 *
	 * @param string $seedId   The seed id.
	 * @param string $language The requested language.
	 *
	 * @return array{language: string, strings: array<string, string>} The matched language and its strings, or '' and none.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	public function translation(string $seedId, string $language): array {
		$known = self::knownSeedId(seedId: $seedId);
		if ($known === null) {
			return ['language' => '', 'strings' => []];
		}

		foreach ((new DemoSeedTranslation())->candidates(language: $language) as $candidate) {
			$decoded = self::readJson(path: DemoSeedFolder::directory() . $known . '.' . $candidate . '.json');
			if ($decoded !== null && is_array($decoded['strings'] ?? null) === true) {
				return [
					'language' => $candidate,
					'strings'  => array_map(callback: 'strval', array: $decoded['strings']),
				];
			}
		}

		return ['language' => '', 'strings' => []];
	}//end translation()

	/**
	 * Every translation the seed ships, by base language, without the source language.
	 *
	 * @param string $seedId The seed id.
	 * @param string $source The seed's source language.
	 *
	 * @return array<string, array<string, string>> Strings by base language, sorted by language.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	public function shippedTranslations(string $seedId, string $source): array {
		$shipped = [];
		foreach ((array)glob(pattern: DemoSeedFolder::directory() . $seedId . '.*.json') as $path) {
			$tag      = substr(string: basename(path: (string)$path, suffix: '.json'), offset: strlen(string: $seedId) + 1);
			$language = WidgetTexts::baseLanguage(code: (new DemoSeedTranslation())->candidates(language: $tag)[0] ?? '');
			if ($language === '' || $language === $source || isset($shipped[$language]) === true) {
				continue;
			}

			$strings = $this->translation(seedId: $seedId, language: $tag)['strings'];
			if ($strings !== []) {
				$shipped[$language] = $strings;
			}
		}

		ksort(array: $shipped);
		return $shipped;
	}//end shippedTranslations()

	/**
	 * The seed id as DemoSeedFolder lists it, or null when it is not one.
	 *
	 * @param string $seedId The requested seed id.
	 *
	 * @return string|null The known id.
	 */
	private static function knownSeedId(string $seedId): ?string {
		foreach (DemoSeedFolder::seedIds() as $known) {
			if ($known === $seedId) {
				return $known;
			}
		}

		return null;
	}//end knownSeedId()

	/**
	 * A readable JSON file decoded to an array, or null.
	 *
	 * @param string $path The file path.
	 *
	 * @return array<mixed>|null The decoded array.
	 */
	private static function readJson(string $path): array|null {
		if (is_readable(filename: $path) === false) {
			return null;
		}

		$decoded = json_decode(json: (string)file_get_contents(filename: $path), associative: true);
		if (is_array($decoded) === false) {
			return null;
		}

		return $decoded;
	}//end readJson()
}//end class

<?php

/**
 * DemoSeedShipped
 *
 * Reads the seed and translation files that ship in `data/demo-seed/`: which
 * seed an id names, the translation file that fits a language, and every
 * translation a seed ships.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 * @spec      openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-013-the-demo-seed-installs-every-language-it-ships
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Support\WidgetTexts;

/**
 * The shipped seed and translation files, read from the seed folder.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) DemoSeedFolder and WidgetTexts are pure static functions.
 *
 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-013-the-demo-seed-installs-every-language-it-ships
 */
final class DemoSeedShipped {
	/**
	 * The shipped seed id equal to the given one, taken from the seed folder
	 * itself so no caller's text reaches a file path; null when unknown.
	 *
	 * @param string $seedId The seed id asked for.
	 *
	 * @return string|null The shipped id, or null.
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
	 * The shipped seed an id names, decoded.
	 *
	 * @param string $seedId The seed id.
	 *
	 * @return array<string, mixed> The seed as written.
	 *
	 * @throws InvalidArgumentException When the seed is unknown or unreadable.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	public static function seed(string $seedId): array {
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

		return $decoded;
	}//end seed()

	/**
	 * The translation of a seed for a language: the most specific translation
	 * file that exists, or none.
	 *
	 * @param string $seedId   The seed id.
	 * @param string $language The requested language, '' for none.
	 *
	 * @return array{language: string, strings: array<string, string>} The language applied ('' for none) and its texts.
	 *
	 * @spec openspec/changes/archive/2026-11-25-launchpad-demo-seed/specs/demo-data-showcases/spec.md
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
	 * Every translation a seed ships other than its source language, by base
	 * language code: `<seed>.<lang>.json` with a `strings` map.
	 *
	 * @param string $seedId The seed id.
	 * @param string $source The seed's source language.
	 *
	 * @return array<string, array<string, string>> Per language, each source text and its translation.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-013-the-demo-seed-installs-every-language-it-ships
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
	 * Decode a JSON file that holds an object or a list.
	 *
	 * @param string $path The file.
	 *
	 * @return array<string, mixed>|null The content, or null when unreadable or not an array.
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

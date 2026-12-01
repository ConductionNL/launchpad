<?php

/**
 * DemoSeedFolder
 *
 * The seeds that ship with LaunchPad: every `data/demo-seed/<id>.json`, so a
 * story ships as data without its name in the code.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 * @spec      openspec/changes/demo-seed-from-data-folder/specs/demo-data-showcases/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

/**
 * Where the demo seeds live and which there are.
 *
 * @spec openspec/changes/demo-seed-from-data-folder/specs/demo-data-showcases/spec.md
 */
final class DemoSeedFolder {
	/**
	 * The seed `occ launchpad:demo:load` loads when none is named.
	 *
	 * @var string
	 */
	public const DEFAULT_SEED_ID = 'zuiddrecht-boards';

	/**
	 * The seed ids: every `<id>.json` in the folder. A file with a language
	 * suffix (`<id>.<lang>.json`) is a translation, not a seed.
	 *
	 * @return array<int, string> The seed ids, sorted.
	 *
	 * @spec openspec/changes/demo-seed-from-data-folder/specs/demo-data-showcases/spec.md
	 */
	public static function seedIds(): array {
		$ids = [];
		foreach ((array) glob(pattern: self::directory() . '*.json') as $file) {
			$name = basename(path: (string) $file, suffix: '.json');
			if (str_contains(haystack: $name, needle: '.') === false) {
				$ids[] = $name;
			}
		}

		sort(array: $ids);
		return $ids;
	}//end seedIds()

	/**
	 * The directory that holds the seed files, with a trailing slash.
	 *
	 * @return string The directory.
	 *
	 * @spec openspec/changes/demo-seed-from-data-folder/specs/demo-data-showcases/spec.md
	 */
	public static function directory(): string {
		return dirname(path: __DIR__, levels: 2) . '/data/demo-seed/';
	}//end directory()
}//end class

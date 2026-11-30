<?php

/**
 * ShowcaseTranslations
 *
 * The translation rows of an installed showcase dashboard, from the
 * `showcaseTranslations` its manifest names.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 * @spec      openspec/specs/demo-data-showcases/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Db\Dashboard;

/**
 * Write a showcase dashboard's translation rows from its manifest.
 *
 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-013-the-demo-seed-installs-every-language-it-ships
 */
class ShowcaseTranslations {
	/**
	 * Constructor.
	 *
	 * @param DemoSeedVariants $variants Writes the translation rows.
	 */
	public function __construct(
		private readonly DemoSeedVariants $variants,
	) {
	}//end __construct()

	/**
	 * Give the installed dashboard one translation row per language the
	 * manifest names in `showcaseTranslations`: the showcase's own language
	 * (`showcaseLanguage`) as the primary row with the dashboard's name, the
	 * others from the manifest. A reader then sees the title and the
	 * dashboard list in their language, and the language maps in the widget
	 * texts fall back to the showcase's own language. A manifest without
	 * translations writes nothing.
	 *
	 * @param array<string, mixed> $manifest  The decoded showcase manifest.
	 * @param Dashboard            $dashboard The persisted dashboard.
	 * @param string               $lang      The install's source language, used when the manifest names none.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-013-the-demo-seed-installs-every-language-it-ships
	 */
	public function write(array $manifest, Dashboard $dashboard, string $lang): void {
		$translations = $manifest['showcaseTranslations'] ?? null;
		if (is_array($translations) === false || $translations === []) {
			return;
		}

		$primary  = (string)($manifest['showcaseLanguage'] ?? $lang);
		$variants = [
			$primary => [
				'name' => (string)$dashboard->getName(),
				'description' => $dashboard->getDescription(),
				'isPrimary' => true,
			],
		];
		foreach ($translations as $code => $texts) {
			$variant = self::variant(code: $code, texts: $texts);
			if ($variant !== null && $code !== $primary) {
				$variants[$code] = $variant;
			}
		}

		$this->variants->write(uuid: (string)$dashboard->getUuid(), variants: $variants);
	}//end write()

	/**
	 * One manifest translation as a translation row's values, null when it
	 * names no language or no name.
	 *
	 * @param mixed $code  The language code.
	 * @param mixed $texts The translation: `name` and optionally `description`.
	 *
	 * @return array{name: string, description: string|null, isPrimary: bool}|null The row values.
	 */
	private static function variant(mixed $code, mixed $texts): ?array {
		$name = $texts['name'] ?? null;
		if (is_string($code) === false || is_string($name) === false || $name === '') {
			return null;
		}

		$description = $texts['description'] ?? null;
		if (is_string($description) === false) {
			$description = null;
		}

		return ['name' => $name, 'description' => $description, 'isPrimary' => false];
	}//end variant()
}//end class

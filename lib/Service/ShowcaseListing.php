<?php

/**
 * ShowcaseListing
 *
 * What the showcase list adds on top of a manifest: the listing order with
 * the wizard samples first, the name and description in the reader's
 * language, and the dashboard and widget counts read from the archive.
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
 * @spec openspec/changes/archive/2026-11-29-wizard-sample-cards/specs/demo-data-showcases/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\AppInfo\Application;
use OCP\L10N\IFactory;
use ZipArchive;

/**
 * A manifest carries its own-language texts in `showcaseName` and
 * `showcaseDescription`, and may carry other languages under
 * `showcaseTranslations.<lang>.name|description`. The reader's language
 * wins, then its base language (`en` for `en_GB`), then the manifest's own
 * texts, so a showcase without translations reads as it always did.
 *
 * @spec openspec/changes/archive/2026-11-29-wizard-sample-cards/specs/demo-data-showcases/spec.md
 */
final class ShowcaseListing {
	/**
	 * Constructor.
	 *
	 * @param IFactory|null $l10nFactory Resolves the reader's language; null keeps the manifest's own texts.
	 */
	public function __construct(
		private readonly ?IFactory $l10nFactory=null,
	) {
	}//end __construct()

	/**
	 * The bundled ids in listing order: the wizard samples first, in their
	 * drawn order, then every other showcase in bundled order.
	 *
	 * @param array<int, string> $bundled Every bundled showcase id.
	 * @param array<int, string> $samples The wizard samples, in drawn order.
	 *
	 * @return array<int, string> The ordered ids.
	 *
	 * @spec openspec/changes/archive/2026-11-29-wizard-sample-cards/specs/demo-data-showcases/spec.md
	 */
	public function order(array $bundled, array $samples): array {
		$first = array_values(array: array_intersect($samples, $bundled));
		$rest = array_values(array: array_diff($bundled, $samples));
		return array_merge($first, $rest);
	}//end order()

	/**
	 * The name and description to list for the reader.
	 *
	 * @param array<string, mixed> $manifest     The decoded showcase manifest.
	 * @param string               $fallbackName The name when the manifest has none (the showcase id).
	 *
	 * @return array{name:string, description:string} The texts.
	 *
	 * @spec openspec/changes/archive/2026-11-29-wizard-sample-cards/specs/demo-data-showcases/spec.md
	 */
	public function texts(array $manifest, string $fallbackName): array {
		$texts = [
			'name' => (string)($manifest['showcaseName'] ?? $fallbackName),
			'description' => (string)($manifest['showcaseDescription'] ?? ''),
		];

		$translation = $this->translation(manifest: $manifest);
		foreach (array_keys($texts) as $key) {
			if (is_string($translation[$key] ?? null) === true && $translation[$key] !== '') {
				$texts[$key] = $translation[$key];
			}
		}

		return $texts;
	}//end texts()

	/**
	 * Count the dashboards and widget placements an archive holds, read
	 * from the archive itself on every listing (REQ-DEMO-002): a stored
	 * number could drift from what an install actually creates.
	 *
	 * @param string $zipPath The ZIP path.
	 *
	 * @return array{dashboardCount:int, widgetCount:int} The counts; zero when unreadable.
	 *
	 * @spec openspec/changes/archive/2026-11-29-wizard-sample-cards/specs/demo-data-showcases/spec.md
	 */
	public function counts(string $zipPath): array {
		$counts = ['dashboardCount' => 0, 'widgetCount' => 0];
		$zip = new ZipArchive();
		if ($zip->open(filename: $zipPath, flags: ZipArchive::RDONLY) !== true) {
			return $counts;
		}

		try {
			for ($i = 0; $i < $zip->numFiles; $i++) {
				$payload = $this->dashboardEntryAt(zip: $zip, index: $i);
				if ($payload === null) {
					continue;
				}

				$counts['dashboardCount']++;
				$counts['widgetCount'] += $this->widgetCountOf(payload: $payload);
			}
		} finally {
			$zip->close();
		}

		return $counts;
	}//end counts()

	/**
	 * The manifest's translation block for the reader's language or its
	 * base language, an empty array when there is none.
	 *
	 * @param array<string, mixed> $manifest The decoded showcase manifest.
	 *
	 * @return array<string, mixed> The translation block.
	 */
	private function translation(array $manifest): array {
		$translations = $manifest['showcaseTranslations'] ?? null;
		if ($this->l10nFactory === null || is_array($translations) === false) {
			return [];
		}

		$language = $this->l10nFactory->findLanguage(Application::APP_ID);
		$base = explode(separator: '_', string: str_replace(search: '-', replace: '_', subject: $language))[0];
		foreach ([$language, $base] as $candidate) {
			if (is_array($translations[$candidate] ?? null) === true) {
				return $translations[$candidate];
			}
		}

		return [];
	}//end translation()

	/**
	 * The decoded dashboard payload at an archive index, null when the
	 * entry is not a `dashboards/*.json` entry or does not decode to an
	 * object.
	 *
	 * @param ZipArchive $zip   The open archive.
	 * @param integer    $index The entry index.
	 *
	 * @return array<string, mixed>|null The payload, or null.
	 */
	private function dashboardEntryAt(ZipArchive $zip, int $index): ?array {
		$name = (string)$zip->getNameIndex(index: $index);
		if (str_starts_with(haystack: $name, needle: 'dashboards/') === false
			|| str_ends_with(haystack: $name, needle: '.json') === false
		) {
			return null;
		}

		$decoded = json_decode(json: (string)$zip->getFromIndex(index: $index), associative: true);
		if (is_array($decoded) === false) {
			return null;
		}

		return $decoded;
	}//end dashboardEntryAt()

	/**
	 * The number of widget placements in one dashboard payload.
	 *
	 * @param array<string, mixed> $payload The decoded dashboard payload.
	 *
	 * @return integer The placement count.
	 */
	private function widgetCountOf(array $payload): int {
		$widgets = $payload['widgets'] ?? [];
		if (is_array($widgets) === false) {
			return 0;
		}

		return count($widgets);
	}//end widgetCountOf()
}//end class

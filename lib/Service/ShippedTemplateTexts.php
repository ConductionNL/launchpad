<?php

/**
 * ShippedTemplateTexts
 *
 * Reads the translations shipped beside a template and writes them into the
 * widgets of its definition as language maps.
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
 * @spec openspec/changes/template-texts-per-language/specs/admin-templates/spec.md#requirement-req-tmpl-030-a-shipped-template-installs-its-texts-in-every-language-it-ships
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Support\WidgetTexts;

/**
 * The translated texts of a shipped template.
 *
 * @spec openspec/changes/template-texts-per-language/specs/admin-templates/spec.md#requirement-req-tmpl-030-a-shipped-template-installs-its-texts-in-every-language-it-ships
 */
class ShippedTemplateTexts {

	/**
	 * Constructor.
	 *
	 * @param WidgetTexts $widgetTexts The widget text helper.
	 */
	public function __construct(
		private readonly WidgetTexts $widgetTexts=new WidgetTexts(),
	) {
	}//end __construct()

	/**
	 * The definition with every translatable text of its widgets as a
	 * language map of the languages shipped beside it, so a reader sees the
	 * texts in their own Nextcloud language and the template's language where
	 * no translation exists.
	 *
	 * @param array<string, mixed> $definition The shipped definition.
	 * @param string               $dir        The directory the definitions are read from.
	 *
	 * @return array<string, mixed> The definition to import.
	 *
	 * @spec openspec/changes/template-texts-per-language/specs/admin-templates/spec.md#requirement-req-tmpl-030-a-shipped-template-installs-its-texts-in-every-language-it-ships
	 */
	public function withLanguages(array $definition, string $dir): array {
		$translations = $this->readTranslations(templateId: (string)($definition['templateId'] ?? ''), dir: $dir);
		if ($translations === [] || is_array($definition['dashboard']['widgets'] ?? null) === false) {
			return $definition;
		}

		$languages = new DemoSeedLanguages(
			source: $this->widgetTexts->languageOf(code: ($definition['language'] ?? 'en')),
			translations: $translations
		);
		foreach ($definition['dashboard']['widgets'] as $index => $widget) {
			if (is_array($widget) === true) {
				$definition['dashboard']['widgets'][$index] = $languages->placement(payload: $widget, display: []);
			}
		}

		return $definition;
	}//end withLanguages()

	/**
	 * The translations shipped beside a template: `<id>.<language>.json`,
	 * each a `language` and a `strings` map of every source text to its
	 * translation.
	 *
	 * @param string $templateId The shipped template id.
	 * @param string $dir        The directory the definitions are read from.
	 *
	 * @return array<string, array<string, string>> Per language, each source text and its translation.
	 */
	private function readTranslations(string $templateId, string $dir): array {
		$translations = [];
		if ($templateId === '') {
			return $translations;
		}

		$files = glob(pattern: $dir . '/' . $templateId . '.*.json');
		if ($files === false) {
			$files = [];
		}

		foreach ($files as $path) {
			$decoded  = json_decode(json: (string)file_get_contents(filename: $path), associative: true);
			$language = $this->widgetTexts->languageOf(code: ($decoded['language'] ?? ''));
			if ($language === '' || is_array($decoded['strings'] ?? null) === false) {
				continue;
			}

			$translations[$language] = array_filter(
				array: $decoded['strings'],
				callback: static fn (mixed $text, mixed $source): bool => is_string($text) === true && $text !== '' && is_string($source) === true,
				mode: ARRAY_FILTER_USE_BOTH
			);
		}

		return $translations;
	}//end readTranslations()
}//end class

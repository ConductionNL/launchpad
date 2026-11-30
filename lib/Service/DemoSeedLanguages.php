<?php

/**
 * DemoSeedLanguages
 *
 * Every language a demo seed ships: its source language and each
 * `data/demo-seed/<seed>.<lang>.json`. Turns a widget text into a language
 * map of all of them and gives each dashboard one translation per language.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 * @spec      openspec/changes/demo-seed-every-language/specs/demo-data-showcases/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Support\WidgetTexts;

/**
 * The languages of a demo seed, merged into language maps.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) WidgetTexts' path helpers are pure static functions.
 *
 * @spec openspec/changes/demo-seed-every-language/specs/demo-data-showcases/spec.md#requirement-req-demo-013-the-demo-seed-installs-every-language-it-ships
 */
final class DemoSeedLanguages {
	/**
	 * Constructor.
	 *
	 * @param string                               $source       The language the seed is written in.
	 * @param array<string, array<string, string>> $translations Per other language, each source text and its translation.
	 * @param WidgetTexts                          $texts        The translatable content paths per widget type.
	 */
	public function __construct(
		private readonly string $source,
		private readonly array $translations=[],
		private readonly WidgetTexts $texts=new WidgetTexts(),
	) {
	}//end __construct()

	/**
	 * The languages written, the source language first.
	 *
	 * @return list<string> The language codes.
	 *
	 * @spec openspec/changes/demo-seed-every-language/specs/demo-data-showcases/spec.md#requirement-req-demo-013-the-demo-seed-installs-every-language-it-ships
	 */
	public function languages(): array {
		return array_values(array_unique([$this->source, ...array_map('strval', array_keys($this->translations))]));
	}//end languages()

	/**
	 * A source text as a language map of every language that translates it,
	 * the source first; a text no language translates stays as it is.
	 *
	 * @param mixed $value The source value.
	 *
	 * @return mixed The map, or the value.
	 *
	 * @spec openspec/changes/demo-seed-every-language/specs/demo-data-showcases/spec.md#requirement-req-demo-013-the-demo-seed-installs-every-language-it-ships
	 */
	public function text(mixed $value): mixed {
		if (is_string($value) === false || $value === '') {
			return $value;
		}

		$map = [$this->source => $value];
		foreach ($this->translations as $language => $strings) {
			if (($strings[$value] ?? '') !== '') {
				$map[(string)$language] = $strings[$value];
			}
		}

		if (count($map) === 1) {
			return $value;
		}

		return $map;
	}//end text()

	/**
	 * A placement payload with every translatable text as a language map:
	 * the column texts, the content paths of its widget type and those of its
	 * child placements. Every other text is translated by the display strings.
	 *
	 * @param array<string, mixed>  $payload The payload as the seed writes it.
	 * @param array<string, string> $display The strings of the language single texts are written in.
	 *
	 * @return array<string, mixed> The payload.
	 *
	 * @spec openspec/changes/demo-seed-every-language/specs/demo-data-showcases/spec.md#requirement-req-demo-013-the-demo-seed-installs-every-language-it-ships
	 */
	public function placement(array $payload, array $display): array {
		$out = (new DemoSeedTranslation())->apply(seed: $payload, strings: $display);
		foreach (WidgetTexts::COLUMN_FIELDS as $field) {
			$text = $this->text(value: $payload[$field] ?? null);
			if (is_array($text) === true) {
				$out[$field] = $text;
			}
		}

		if (is_array($payload['content'] ?? null) === true && is_array($out['content'] ?? null) === true) {
			$out['content'] = $this->content(
				source: $payload['content'],
				translated: $out['content'],
				type: (string)($payload['widgetId'] ?? ''),
				display: $display
			);
		}

		return $out;
	}//end placement()

	/**
	 * One translation per language of a seeded dashboard: its name and
	 * description in that language, the source language primary.
	 *
	 * @param array<string, mixed> $definition The seed dashboard as written.
	 *
	 * @return array<string, array{name: string, description: string|null, isPrimary: bool}> The translations by language.
	 *
	 * @spec openspec/changes/demo-seed-every-language/specs/demo-data-showcases/spec.md#requirement-req-demo-013-the-demo-seed-installs-every-language-it-ships
	 */
	public function variants(array $definition): array {
		$name        = (string)($definition['name'] ?? '');
		$description = $definition['description'] ?? null;
		$variants    = [];
		foreach ($this->languages() as $language) {
			$strings = $this->translations[$language] ?? [];
			$text    = null;
			if ($description !== null) {
				$text = $strings[(string)$description] ?? (string)$description;
			}

			$variants[$language] = [
				'name'        => $strings[$name] ?? $name,
				'description' => $text,
				'isPrimary'   => $language === $this->source,
			];
		}

		return $variants;
	}//end variants()

	/**
	 * A content blob with the declared paths of its type as language maps,
	 * and its child placements (`placements`, `tabs[].placements`) likewise.
	 *
	 * @param array<string, mixed>  $source     The content as the seed writes it.
	 * @param array<string, mixed>  $translated The same content in the display language.
	 * @param string                $type       The widget type.
	 * @param array<string, string> $display    The display strings.
	 *
	 * @return array<string, mixed> The content.
	 */
	private function content(array $source, array $translated, string $type, array $display): array {
		foreach (WidgetTexts::concreteLeaves(content: $source, paths: $this->texts->paths(type: $type)) as $path => $leaf) {
			$text = $this->text(value: $leaf);
			if (is_array($text) === true) {
				$translated = WidgetTexts::setAt(content: $translated, path: (string)$path, value: $text);
			}
		}

		if (is_array($source['placements'] ?? null) === true) {
			$translated['placements'] = $this->children(list: $source['placements'], display: $display);
		}

		foreach ((array)($source['tabs'] ?? []) as $index => $tab) {
			if (is_array($tab) === true && is_array($tab['placements'] ?? null) === true) {
				$translated['tabs'][$index]['placements'] = $this->children(list: $tab['placements'], display: $display);
			}
		}

		return $translated;
	}//end content()

	/**
	 * A list of child placements, each with its texts as language maps.
	 *
	 * @param array<array-key, mixed> $list    The children as the seed writes them.
	 * @param array<string, string>   $display The display strings.
	 *
	 * @return array<array-key, mixed> The children.
	 */
	private function children(array $list, array $display): array {
		foreach ($list as $index => $child) {
			if (is_array($child) === true) {
				$list[$index] = $this->placement(payload: $child, display: $display);
			}
		}

		return $list;
	}//end children()
}//end class

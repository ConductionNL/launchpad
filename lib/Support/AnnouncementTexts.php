<?php

/**
 * AnnouncementTexts
 *
 * An announcement's title and body per language (REQ-ATL-001..004): the
 * columns keep the primary language's value, `text_translations` holds the
 * whole map per field when there is more than the primary, and a reader gets
 * their language, else the primary, else the first non-empty value
 * (WidgetTexts::resolve, the rule of widget texts).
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
 *
 * @spec openspec/specs/announcement-texts-per-language/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Support;

use InvalidArgumentException;
use OCA\LaunchPad\Db\Announcement;

/**
 * Reads and writes an announcement's texts per language.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) WidgetTexts is a stateless helper of pure functions over the text value shape.
 *
 * @spec openspec/specs/announcement-texts-per-language/spec.md
 */
final class AnnouncementTexts {
	/**
	 * The translatable fields (REQ-ATL-001).
	 *
	 * @var list<string>
	 */
	public const FIELDS = ['title', 'body'];

	/**
	 * The `text_translations` key of the category's names per language. The category column stays the key a
	 * reader filters and follows by; the names are only what a reader sees.
	 *
	 * @var string
	 */
	public const CATEGORY = 'category';

	/**
	 * The language an announcement without one is read in.
	 *
	 * @var string
	 */
	public const FALLBACK_LANGUAGE = 'en';

	/**
	 * The announcement's primary language.
	 *
	 * @param Announcement $announcement The announcement.
	 *
	 * @return string A base language code.
	 *
	 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-the-primary-language-is-a-field-of-the-announcement-req-atl-003
	 */
	public static function primary(Announcement $announcement): string {
		$code = WidgetTexts::baseLanguage(code: $announcement->getLanguage());
		if ($code === '') {
			return self::FALLBACK_LANGUAGE;
		}

		return $code;
	}//end primary()

	/**
	 * Every field's whole language map, the primary entry included.
	 *
	 * @param Announcement $announcement The announcement.
	 *
	 * @return array{title: array<string, string>, body: array<string, string>}
	 *
	 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-the-column-keeps-the-primary-value-and-the-map-sits-beside-it-req-atl-002
	 */
	public static function maps(Announcement $announcement): array {
		$stored  = self::stored(announcement: $announcement);
		$primary = self::primary(announcement: $announcement);
		$columns = ['title' => $announcement->getTitle(), 'body' => $announcement->getBody()];
		$maps    = [];
		foreach (self::FIELDS as $field) {
			$map = $stored[$field] ?? [];
			if (($columns[$field] ?? '') !== '') {
				$map[$primary] = (string)$columns[$field];
			}

			$maps[$field] = $map;
		}

		return $maps;
	}//end maps()

	/**
	 * A field as the manager API answers it: the map when the field has more
	 * than the primary language, else the column value.
	 *
	 * @param Announcement $announcement The announcement.
	 * @param string       $field        `title` or `body`.
	 *
	 * @return string|array<string, string>|null The value.
	 *
	 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-the-column-keeps-the-primary-value-and-the-map-sits-beside-it-req-atl-002
	 */
	public static function managerValue(Announcement $announcement, string $field): string|array|null {
		$stored = self::stored(announcement: $announcement);
		if (isset($stored[$field]) === true) {
			return self::maps(announcement: $announcement)[$field];
		}

		if ($field === 'title') {
			return $announcement->getTitle();
		}

		return $announcement->getBody();
	}//end managerValue()

	/**
	 * The languages that hold a title or a body, the primary first.
	 *
	 * @param Announcement $announcement The announcement.
	 *
	 * @return list<string> Base language codes.
	 *
	 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-the-primary-language-is-a-field-of-the-announcement-req-atl-003
	 */
	public static function languages(Announcement $announcement): array {
		$languages = [self::primary(announcement: $announcement)];
		foreach (self::maps(announcement: $announcement) as $map) {
			array_push($languages, ...array_map('strval', array_keys($map)));
		}

		return array_values(array_unique($languages));
	}//end languages()

	/**
	 * One field in a reader's language, else the primary, else the first
	 * non-empty value.
	 *
	 * @param Announcement $announcement The announcement.
	 * @param string       $field        `title` or `body`.
	 * @param string       $language     The reader's language, '' for the primary.
	 *
	 * @return string The text, '' when the field is empty.
	 *
	 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-every-path-shows-the-readers-language-with-the-primary-as-fallback-req-atl-004
	 */
	public static function textFor(Announcement $announcement, string $field, string $language): string {
		$map = self::maps(announcement: $announcement)[$field] ?? [];
		if ($map === []) {
			return '';
		}

		return WidgetTexts::resolve(value: $map, language: $language, primary: self::primary(announcement: $announcement));
	}//end textFor()

	/**
	 * The announcement as a reader's payload: every field of the API, with
	 * the title and body in the reader's language, the category's name in it
	 * as `categoryLabel`, the `language` the title is shown in and
	 * `isFallback` when a text is not in the reader's language. No other
	 * language is in it.
	 *
	 * @param Announcement $announcement The announcement.
	 * @param string       $language     The reader's language.
	 *
	 * @return array<string, mixed> The payload.
	 *
	 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-every-path-shows-the-readers-language-with-the-primary-as-fallback-req-atl-004
	 */
	public static function forReader(Announcement $announcement, string $language): array {
		$out    = $announcement->jsonSerialize();
		$maps   = self::maps(announcement: $announcement);
		$reader = WidgetTexts::baseLanguage(code: $language);
		$shown  = [];
		foreach (self::FIELDS as $field) {
			$text  = self::textFor(announcement: $announcement, field: $field, language: $reader);
			$found = array_search($text, $maps[$field], true);
			if ($text !== '' && $found !== false) {
				$shown[$field] = (string)$found;
			}

			$out[$field] = $text;
		}

		if ($announcement->getBody() === null && $out['body'] === '') {
			$out['body'] = null;
		}

		$out['categoryLabel'] = self::categoryLabel(announcement: $announcement, language: $reader);
		$out['language']      = $shown['title'] ?? self::primary(announcement: $announcement);
		$out['isFallback'] = array_filter($shown, static fn (string $code): bool => $code !== $reader) !== [];
		unset($out['languages']);

		return $out;
	}//end forReader()

	/**
	 * Write the texts: the primary language's value into the columns and
	 * every field with another language into `text_translations`, whole.
	 *
	 * @param Announcement                         $announcement The announcement.
	 * @param array<string, array<string, string>> $maps         The whole maps, per field.
	 * @param string                               $primary      The primary language.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-the-column-keeps-the-primary-value-and-the-map-sits-beside-it-req-atl-002
	 */
	public static function write(Announcement $announcement, array $maps, string $primary): void {
		$stored = [];
		foreach (self::FIELDS as $field) {
			$map = WidgetTexts::normaliseMap(map: $maps[$field] ?? []);
			if (array_diff(array_keys($map), [$primary]) !== []) {
				$stored[$field] = $map;
			}
		}

		// Entity setters resolve through __call, which reads $args[0].
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$announcement->setLanguage($primary);
		$announcement->setTitle((string)($maps['title'][$primary] ?? ''));
		$announcement->setBody($maps['body'][$primary] ?? null);
		$category = self::categoryNames(announcement: $announcement);
		if ($category !== []) {
			$stored[self::CATEGORY] = $category;
		}

		$announcement->setTextTranslations(WidgetTexts::encodeColumnMaps(maps: $stored));
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
	}//end write()

	/**
	 * Write the category's names per language beside the title and body maps; a map with one language or none
	 * removes them. The category column is not changed.
	 *
	 * @param Announcement          $announcement The announcement.
	 * @param array<string, string> $names        The category's name per language.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-the-category-reads-in-the-readers-language-req-atl-007
	 */
	public static function writeCategoryNames(Announcement $announcement, array $names): void {
		$stored = self::stored(announcement: $announcement);
		$names  = WidgetTexts::normaliseMap(map: $names);
		if (count($names) > 1) {
			$stored[self::CATEGORY] = $names;
		}

		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$announcement->setTextTranslations(WidgetTexts::encodeColumnMaps(maps: $stored));
	}//end writeCategoryNames()

	/**
	 * The category as a reader sees it: its name in the reader's language when the stored names still hold the
	 * category column's value, else the column as written.
	 *
	 * @param Announcement $announcement The announcement.
	 * @param string       $language     The reader's language.
	 *
	 * @return string The category's name, '' without a category.
	 *
	 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-the-category-reads-in-the-readers-language-req-atl-007
	 */
	public static function categoryLabel(Announcement $announcement, string $language): string {
		$category = (string)$announcement->getCategory();
		$names    = self::categoryNames(announcement: $announcement);
		$primary  = array_search($category, $names, true);
		if ($category === '' || $primary === false) {
			return $category;
		}

		return WidgetTexts::resolve(value: $names, language: $language, primary: (string)$primary);
	}//end categoryLabel()

	/**
	 * The category's stored names per language, normalised; [] when none are stored.
	 *
	 * @param Announcement $announcement The announcement.
	 *
	 * @return array<string, string> The names.
	 */
	private static function categoryNames(Announcement $announcement): array {
		$json    = $announcement->getTextTranslations();
		$decoded = null;
		if ($json !== null && $json !== '') {
			$decoded = json_decode(json: $json, associative: true);
		}

		$names = null;
		if (is_array($decoded) === true) {
			$names = ($decoded[self::CATEGORY] ?? null);
		}

		if (is_array($names) === false) {
			return [];
		}

		return WidgetTexts::normaliseMap(map: $names);
	}//end categoryNames()

	/**
	 * One text as a language map: a plain string is the primary language's
	 * value, a map is taken as sent.
	 *
	 * @param mixed  $value   The sent value.
	 * @param string $field   `title` or `body`.
	 * @param string $primary The primary language.
	 *
	 * @return array<string, string> The map, trimmed titles, without empty values.
	 *
	 * @throws InvalidArgumentException When the value is neither a string nor a language map.
	 *
	 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-the-column-keeps-the-primary-value-and-the-map-sits-beside-it-req-atl-002
	 */
	public static function textMap(mixed $value, string $field, string $primary): array {
		if ($value === null) {
			return [];
		}

		if (is_array($value) === true && WidgetTexts::isMap(value: $value) === false) {
			throw new InvalidArgumentException($field . ' must be a text or a map from language code to text');
		}

		$map = $value;
		if (is_array($value) === false) {
			$map = [$primary => (string)$value];
		}

		if ($field === 'title') {
			$map = array_map(static fn (?string $text): string => trim((string)$text), $map);
		}

		return WidgetTexts::normaliseMap(map: $map);
	}//end textMap()

	/**
	 * Refuse a language map on any field but the title and the text (REQ-ATL-002).
	 *
	 * @param array<string, mixed> $input The fields.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException Naming the field.
	 *
	 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-the-column-keeps-the-primary-value-and-the-map-sits-beside-it-req-atl-002
	 */
	public static function refuseStrayMaps(array $input): void {
		foreach ($input as $field => $value) {
			if (in_array($field, AnnouncementTexts::FIELDS, true) === false && WidgetTexts::isMap(value: $value) === true) {
				throw new InvalidArgumentException((string)$field . ' is not translatable: send one value');
			}
		}
	}//end refuseStrayMaps()

	/**
	 * The stored maps of `text_translations`, normalised, per field.
	 *
	 * @param Announcement $announcement The announcement.
	 *
	 * @return array<string, array<string, string>> The maps.
	 */
	private static function stored(Announcement $announcement): array {
		$json    = $announcement->getTextTranslations();
		$decoded = null;
		if ($json !== null && $json !== '') {
			$decoded = json_decode(json: $json, associative: true);
		}

		$maps = [];
		foreach ((array)$decoded as $field => $map) {
			if (in_array($field, self::FIELDS, true) === true && is_array($map) === true && WidgetTexts::normaliseMap(map: $map) !== []) {
				$maps[$field] = WidgetTexts::normaliseMap(map: $map);
			}
		}

		return $maps;
	}//end stored()
}//end class

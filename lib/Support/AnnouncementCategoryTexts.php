<?php

/**
 * AnnouncementCategoryTexts
 *
 * An announcement's category in the reader's language (REQ-ATL-007): the
 * names per language sit in `text_translations` beside the title and body
 * maps, and a reader sees the name in their language while those names still
 * hold the category column's value.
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

use OCA\LaunchPad\Db\Announcement;

/**
 * Reads an announcement's category per language.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) WidgetTexts is a stateless helper of pure functions over the text value shape.
 *
 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-the-category-reads-in-the-readers-language-req-atl-007
 */
final class AnnouncementCategoryTexts {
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
		$names    = self::names(announcement: $announcement);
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
	 *
	 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-the-category-reads-in-the-readers-language-req-atl-007
	 */
	public static function names(Announcement $announcement): array {
		$json    = $announcement->getTextTranslations();
		$decoded = null;
		if ($json !== null && $json !== '') {
			$decoded = json_decode(json: $json, associative: true);
		}

		$names = null;
		if (is_array($decoded) === true) {
			$names = ($decoded[AnnouncementTexts::CATEGORY] ?? null);
		}

		if (is_array($names) === false) {
			return [];
		}

		return WidgetTexts::normaliseMap(map: $names);
	}//end names()
}//end class

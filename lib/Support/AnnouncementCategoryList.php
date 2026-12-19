<?php

/**
 * AnnouncementCategoryList
 *
 * An announcement's categories as an author sends them (REQ-ANN-020): a list
 * of names, each trimmed and at most AnnouncementCategoryList::MAX_NAME long,
 * without blanks or doubles, and at most AnnouncementCategoryList::MAX of them.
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
 * @spec openspec/changes/announcement-multiple-categories/specs/announcements/spec.md#requirement-an-announcement-has-several-categories-req-ann-020
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Support;

use InvalidArgumentException;

/**
 * Checks an announcement's list of categories.
 *
 * @spec openspec/changes/announcement-multiple-categories/specs/announcements/spec.md#requirement-an-announcement-has-several-categories-req-ann-020
 */
final class AnnouncementCategoryList {
	/**
	 * The longest category name.
	 */
	public const MAX_NAME = 64;

	/**
	 * The most categories one announcement takes.
	 */
	public const MAX = 10;

	/**
	 * A category name, trimmed.
	 *
	 * @param string $value The name.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When it is empty or longer than MAX_NAME.
	 *
	 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-readers-follow-categories-req-ann-003
	 */
	public static function name(string $value): string {
		$category = trim($value);
		if ($category === '' || mb_strlen($category) > self::MAX_NAME) {
			throw new InvalidArgumentException('A category of 1 to ' . self::MAX_NAME . ' characters is required');
		}

		return $category;
	}//end name()

	/**
	 * A list of category names, trimmed, without blanks or doubles.
	 *
	 * @param mixed $value The list, or null for none.
	 *
	 * @return list<string>
	 *
	 * @throws InvalidArgumentException When it is not a list of names, a name is too long, or there are too many.
	 *
	 * @spec openspec/changes/announcement-multiple-categories/specs/announcements/spec.md#requirement-an-announcement-has-several-categories-req-ann-020
	 */
	public static function parse(mixed $value): array {
		if ($value === null) {
			return [];
		}

		if (is_array($value) === false) {
			throw new InvalidArgumentException('categories must be a list of names');
		}

		$list = [];
		foreach ($value as $name) {
			if (is_string($name) === false) {
				throw new InvalidArgumentException('categories must be a list of names');
			}

			if (trim($name) !== '') {
				$list[] = self::name(value: $name);
			}
		}

		$list = array_values(array_unique($list));
		if (count($list) > self::MAX) {
			throw new InvalidArgumentException('An announcement has at most ' . self::MAX . ' categories');
		}

		return $list;
	}//end parse()
}//end class

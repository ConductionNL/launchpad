<?php

/**
 * MenuService
 *
 * Server-side validator for the `menu` widget content blob. Enforces the
 * 3-level nesting cap and the closed enums for `style`, `orientation`, and
 * `activeItemHighlight` documented in REQ-MENU-001 / REQ-MENU-002.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use InvalidArgumentException;

/**
 * Validates `menu` widget content before placement save.
 *
 * REQ-MENU-002 mandates a hard cap of 3 levels of nesting (top-level + 2
 * child levels) and closed-enum validation of `style`, `orientation`, and
 * `activeItemHighlight`. The matching renderer never recurses past 3 levels,
 * so violating placements MUST be rejected at save time rather than letting
 * unrenderable rows persist.
 */
class MenuService {
	/**
	 * Maximum item nesting depth permitted (top + 2 child levels).
	 *
	 * @var integer
	 */
	public const MAX_DEPTH = 3;

	/**
	 * Allowed values for the `style` field.
	 *
	 * @var string[]
	 */
	public const ALLOWED_STYLES = ['dropdown', 'megamenu', 'tree'];

	/**
	 * Allowed values for the `orientation` field.
	 *
	 * @var string[]
	 */
	public const ALLOWED_ORIENTATIONS = ['horizontal', 'vertical'];

	/**
	 * Allowed values for the `activeItemHighlight` field.
	 *
	 * @var string[]
	 */
	public const ALLOWED_HIGHLIGHTS = ['background', 'underline', 'left-bar', 'none'];

	/**
	 * Validate the `items` array recursively.
	 *
	 * REQ-MENU-002: rejects any tree where an item's `children` list pushes
	 * the depth beyond 3 levels. The error message is fixed so the API
	 * response (HTTP 400) and form-side error remain in lock-step.
	 *
	 * @param array $items Top-level menu items.
	 *
	 * @return void
	 * @throws InvalidArgumentException When depth exceeds 3 or an item is malformed.
	 *
	 * @spec openspec/specs/menu-widget/spec.md
	 */
	public function validateMenuItems(array $items): void {
		$this->validateLevel(items: $items, depth: 1);
	}//end validateMenuItems()

	/**
	 * Validate the closed-enum fields on the menu content blob.
	 *
	 * Each call short-circuits on the first illegal value so the caller
	 * sees the most specific error possible. Defaults supplied by the
	 * renderer are accepted unconditionally — only explicit overrides are
	 * checked.
	 *
	 * @param array $content Full widget content (`style`, `orientation`,
	 *                       `activeItemHighlight`, ...).
	 *
	 * @return void
	 * @throws InvalidArgumentException When a field value is outside its allowed set.
	 *
	 * @spec openspec/specs/menu-widget/spec.md
	 * @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-1
	 */
	public function validateMenuConfig(array $content): void {
		if (array_key_exists(key: 'title', array: $content) === true && is_string($content['title']) === false) {
			throw new InvalidArgumentException(message: 'Menu title must be a string');
		}

		if (isset($content['style']) === true
			&& in_array(needle: $content['style'], haystack: self::ALLOWED_STYLES, strict: true) === false
		) {
			throw new InvalidArgumentException(
				message: 'Menu style must be one of: dropdown, megamenu, tree'
			);
		}

		if (isset($content['orientation']) === true
			&& in_array(
				needle: $content['orientation'],
				haystack: self::ALLOWED_ORIENTATIONS,
				strict: true
			) === false
		) {
			throw new InvalidArgumentException(
				message: 'Menu orientation must be one of: horizontal, vertical'
			);
		}

		if (isset($content['activeItemHighlight']) === true
			&& in_array(
				needle: $content['activeItemHighlight'],
				haystack: self::ALLOWED_HIGHLIGHTS,
				strict: true
			) === false
		) {
			throw new InvalidArgumentException(
				message: 'Menu activeItemHighlight must be one of: background, underline, left-bar, none'
			);
		}
	}//end validateMenuConfig()

	/**
	 * Validate one level of the items tree.
	 *
	 * @param array $items Items at the current depth.
	 * @param integer $depth Current depth (1-indexed).
	 *
	 * @return void
	 * @throws InvalidArgumentException When the depth cap is exceeded or an item field has the wrong type.
	 *
	 * @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-1
	 */
	private function validateLevel(array $items, int $depth): void {
		if ($depth > self::MAX_DEPTH) {
			throw new InvalidArgumentException(
				message: 'Menu items can nest at most 3 levels deep'
			);
		}

		foreach ($items as $item) {
			if (is_array($item) === false) {
				throw new InvalidArgumentException(
					message: 'Menu item must be an object'
				);
			}

			$this->validateItemFields(item: $item);

			if (isset($item['children']) === true && is_array($item['children']) === true
				&& count($item['children']) > 0
			) {
				$this->validateLevel(items: $item['children'], depth: ($depth + 1));
			}
		}
	}//end validateLevel()

	/**
	 * Validate the per-item fields of REQ-MENU-001: `id` a non-empty
	 * string, `openInNewTab` a boolean, `groupVisibility` null or a list
	 * of group ids. A field that is absent is accepted, so content saved
	 * before these fields existed keeps validating.
	 *
	 * @param array $item One menu item.
	 *
	 * @return void
	 * @throws InvalidArgumentException When a field has the wrong type.
	 *
	 * @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-1
	 */
	private function validateItemFields(array $item): void {
		if (array_key_exists(key: 'id', array: $item) === true
			&& (is_string($item['id']) === false || trim(string: $item['id']) === '')
		) {
			throw new InvalidArgumentException(message: 'Menu item id must be a non-empty string');
		}

		if (array_key_exists(key: 'openInNewTab', array: $item) === true && is_bool($item['openInNewTab']) === false) {
			throw new InvalidArgumentException(message: 'Menu item openInNewTab must be true or false');
		}

		if (self::isGroupList(groups: ($item['groupVisibility'] ?? null)) === false) {
			throw new InvalidArgumentException(message: 'Menu item groupVisibility must be null or a list of group ids');
		}
	}//end validateItemFields()

	/**
	 * Whether a `groupVisibility` value is null or a list of non-empty group ids.
	 *
	 * @param mixed $groups The value.
	 *
	 * @return bool True when the value is valid.
	 *
	 * @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-1
	 */
	private static function isGroupList(mixed $groups): bool {
		if ($groups === null) {
			return true;
		}

		if (is_array($groups) === false || array_is_list($groups) === false) {
			return false;
		}

		foreach ($groups as $groupId) {
			if (is_string($groupId) === false || $groupId === '') {
				return false;
			}
		}

		return true;
	}//end isGroupList()
}//end class

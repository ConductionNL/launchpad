<?php

/**
 * MenuItemFilter
 *
 * Drops the items of a `menu` widget that the reader's groups do not see,
 * before a render payload leaves the server (REQ-MENU-012).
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
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;


/**
 * Filters menu widget items by the reader's groups.
 *
 * An item whose `groupVisibility` is a list of group ids is kept only when
 * the reader is in one of them; its children go with it. A reader without
 * an account (screen link, public share, embed) keeps only the items whose
 * `groupVisibility` is null or empty. A heading whose children were all dropped is
 * dropped too. Menu widgets inside a container's placements or tabs are
 * filtered the same way.
 *
 * @spec openspec/specs/menu-widget/spec.md#requirement-req-menu-012-items-are-filtered-by-the-readers-groups-on-the-server
 */
class MenuItemFilter {
	/**
	 * The widget type whose content this filter reads.
	 *
	 * @var string
	 */
	public const MENU_WIDGET = 'menu';

	/**
	 * Constructor
	 *
	 * @param AdminTemplateService $templates Resolves the reader's groups (the one group resolver, REQ-TMPL-013).
	 */
	public function __construct(
		private readonly AdminTemplateService $templates,
	) {
	}//end __construct()

	/**
	 * Filter every menu widget among serialised placements for a reader.
	 *
	 * @param array<int, array<string, mixed>> $placements The serialised placements.
	 * @param string                           $userId     The reader, '' for a visitor without an account.
	 *
	 * @return array<int, array<string, mixed>> The placements, menu items filtered.
	 *
	 * @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-2
	 */
	public function filterPlacements(array $placements, string $userId): array {
		$groupIds = $this->groupIdsOf(userId: $userId);
		foreach ($placements as $at => $placement) {
			if (is_array($placement) === true) {
				$placements[$at] = $this->filterPlacement(placement: $placement, groupIds: $groupIds);
			}
		}

		return $placements;
	}//end filterPlacements()

	/**
	 * The menu items a reader sees.
	 *
	 * @param array<int, mixed> $items  The full item tree.
	 * @param string            $userId The reader, '' for a visitor without an account.
	 *
	 * @return array<int, array<string, mixed>> The items the reader sees.
	 *
	 * @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-2
	 */
	public function forUser(array $items, string $userId): array {
		return self::filterItems(items: $items, groupIds: $this->groupIdsOf(userId: $userId));
	}//end forUser()

	/**
	 * The items whose groups meet the given group ids, recursively.
	 *
	 * @param array<int, mixed>  $items    The item tree.
	 * @param array<int, string>|null $groupIds The reader's group ids, null for a visitor without an account.
	 *
	 * @return array<int, array<string, mixed>> The kept items, re-indexed.
	 *
	 * @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-2
	 */
	public static function filterItems(array $items, ?array $groupIds): array {
		$kept = [];
		foreach ($items as $item) {
			if (is_array($item) === false || self::sees(item: $item, groupIds: $groupIds) === false) {
				continue;
			}

			$children = $item['children'] ?? null;
			if (is_array($children) === true && $children !== []) {
				$item['children'] = self::filterItems(items: $children, groupIds: $groupIds);
				if ($item['children'] === [] && trim(string: (string) ($item['url'] ?? '')) === '') {
					continue;
				}
			}

			$kept[] = $item;
		}

		return $kept;
	}//end filterItems()

	/**
	 * Whether any item of a tree carries a group restriction.
	 *
	 * @param array<int, mixed> $items The item tree.
	 *
	 * @return bool True when one item or descendant has a non-null `groupVisibility`.
	 *
	 * @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-2
	 */
	public static function hasGroupItems(array $items): bool {
		foreach ($items as $item) {
			if (is_array($item) === false) {
				continue;
			}

			if (self::restriction(item: $item) !== null
				|| self::hasGroupItems(items: (array) ($item['children'] ?? [])) === true
			) {
				return true;
			}
		}

		return false;
	}//end hasGroupItems()

	/**
	 * Filter one serialised placement: a menu widget's items, or the
	 * placements a container holds.
	 *
	 * @param array<string, mixed>    $placement The serialised placement.
	 * @param array<int, string>|null $groupIds  The reader's group ids, null for a visitor.
	 *
	 * @return array<string, mixed> The placement, filtered.
	 */
	private function filterPlacement(array $placement, ?array $groupIds): array {
		$content = $placement['content'] ?? null;
		if (is_array($content) === false) {
			return $placement;
		}

		if (($placement['widgetId'] ?? null) === self::MENU_WIDGET) {
			$content = self::withMenuItems(content: $content, groupIds: $groupIds);
		}

		$placement['content'] = $this->withChildren(content: $content, groupIds: $groupIds);
		return $placement;
	}//end filterPlacement()

	/**
	 * A menu widget's content with its items filtered for the reader and
	 * whether it had items for groups.
	 *
	 * @param array<string, mixed>    $content  The menu widget's content.
	 * @param array<int, string>|null $groupIds The reader's group ids, null for a visitor.
	 *
	 * @return array<string, mixed>
	 */
	private static function withMenuItems(array $content, ?array $groupIds): array {
		if (is_array($content['items'] ?? null) === false) {
			return $content;
		}

		$content['hasGroupItems'] = self::hasGroupItems(items: $content['items']);
		$content['items']         = self::filterItems(items: $content['items'], groupIds: $groupIds);
		return $content;
	}//end withMenuItems()

	/**
	 * A content with the placements it holds, directly or per tab, filtered.
	 *
	 * @param array<string, mixed>    $content  The placement's content.
	 * @param array<int, string>|null $groupIds The reader's group ids, null for a visitor.
	 *
	 * @return array<string, mixed>
	 */
	private function withChildren(array $content, ?array $groupIds): array {
		if (is_array($content['placements'] ?? null) === true) {
			$content['placements'] = $this->filterChildren(children: $content['placements'], groupIds: $groupIds);
		}

		if (is_array($content['tabs'] ?? null) === true) {
			$content['tabs'] = $this->withTabChildren(tabs: $content['tabs'], groupIds: $groupIds);
		}

		return $content;
	}//end withChildren()

	/**
	 * Tabs with the placements of each tab filtered.
	 *
	 * @param array<mixed>            $tabs     The tabs.
	 * @param array<int, string>|null $groupIds The reader's group ids, null for a visitor.
	 *
	 * @return array<mixed>
	 */
	private function withTabChildren(array $tabs, ?array $groupIds): array {
		foreach ($tabs as $at => $tab) {
			if (is_array($tab) === true && is_array($tab['placements'] ?? null) === true) {
				$tabs[$at]['placements'] = $this->filterChildren(children: $tab['placements'], groupIds: $groupIds);
			}
		}

		return $tabs;
	}//end withTabChildren()

	/**
	 * Filter the child placements of a container or a tab.
	 *
	 * @param array<int|string, mixed> $children The child placements.
	 * @param array<int, string>|null  $groupIds The reader's group ids, null for a visitor.
	 *
	 * @return array<int|string, mixed> The children, filtered.
	 */
	private function filterChildren(array $children, ?array $groupIds): array {
		foreach ($children as $at => $child) {
			if (is_array($child) === true) {
				$children[$at] = $this->filterPlacement(placement: $child, groupIds: $groupIds);
			}
		}

		return $children;
	}//end filterChildren()

	/**
	 * Whether the reader sees one item.
	 *
	 * @param array<string, mixed>    $item     The item.
	 * @param array<int, string>|null $groupIds The reader's group ids, null for a visitor.
	 *
	 * @return bool True when the item has no group restriction or shares a group with the reader.
	 */
	private static function sees(array $item, ?array $groupIds): bool {
		$allowed = self::restriction(item: $item);
		if ($allowed === null) {
			return true;
		}

		if ($groupIds === null) {
			return false;
		}

		return array_intersect(array_map(callback: 'strval', array: $allowed), $groupIds) !== [];
	}//end sees()

	/**
	 * The group ids an item is restricted to; null or an empty list means everyone.
	 *
	 * @param array<string, mixed> $item The item.
	 *
	 * @return array<int, mixed>|null The group ids, null when everyone sees the item.
	 */
	private static function restriction(array $item): ?array {
		$allowed = $item['groupVisibility'] ?? null;
		if (is_array($allowed) === false || $allowed === []) {
			return null;
		}

		return $allowed;
	}//end restriction()

	/**
	 * The group ids of a reader.
	 *
	 * @param string $userId The reader, '' for a visitor without an account.
	 *
	 * @return array<int, string>|null The group ids, null for a visitor without an account.
	 */
	private function groupIdsOf(string $userId): ?array {
		if ($userId === '') {
			return null;
		}

		return array_values(array_map(callback: 'strval', array: $this->templates->getUserGroupIdsFor(userId: $userId)));
	}//end groupIdsOf()
}//end class

<?php

/**
 * FirstPaintAnnouncement
 *
 * The announcement a placement in the announcement frame shows first
 * (`content.frame: 'announcement'`, REQ-ACK-012; LpToday's top right), for
 * the first-paint shell. Drawn as text in the shell, the mounted card paints
 * the same box and the page's first useful content stays the shell's paint
 * (first-paint-shell REQ-FPS-012). It comes from the reads the page's initial
 * state already carries (`/api/announcements` and
 * `/api/announcements/read-state`, WorkspaceApiReads), chosen as
 * AnnouncementsWidget chooses its list.
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/first-paint-announcement-card/specs/first-paint-shell/spec.md#requirement-req-fps-012-the-shell-draws-an-announcement-cards-text
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

/**
 * Picks the announcement the shell draws in an announcement frame.
 *
 * @spec openspec/changes/first-paint-announcement-card/tasks.md#task-1.1
 */
class FirstPaintAnnouncement {

	/**
	 * The first announcement the placement's widget shows, or null when the
	 * shell keeps the frame's placeholder: not the announcements widget, not
	 * the announcement frame, a compact or cards display, a toolbar above
	 * the list, or nothing to show.
	 *
	 * @param string                     $widgetId The placement's widget type.
	 * @param array<string, mixed>       $content  The placement's content.
	 * @param list<array<string, mixed>> $reads    The page's API reads (path, params, data), or none.
	 *
	 * @return array{category: string, title: string, body: string}|null
	 *
	 * @spec openspec/changes/first-paint-announcement-card/tasks.md#task-1.1
	 */
	public function card(string $widgetId, array $content, array $reads): ?array {
		if (self::applies(widgetId: $widgetId, content: $content) === false) {
			return null;
		}

		$notices = new FirstPaintNotices();
		$state   = $notices->dataOf(reads: $reads, path: '/api/announcements/read-state');
		$closed  = array_values(array_filter((array) ($state['closed'] ?? []), 'is_string'));
		foreach ((array) ($notices->dataOf(reads: $reads, path: '/api/announcements')['announcements'] ?? []) as $item) {
			if (is_array($item) === true && self::shows(item: $item, content: $content, closed: $closed) === true) {
				return [
					'category' => (string) ($item['category'] ?? ''),
					'title'    => (string) ($item['title'] ?? ''),
					'body'     => (string) ($item['body'] ?? ''),
				];
			}
		}

		return null;
	}//end card()

	/**
	 * Whether the placement is the announcements widget in the announcement
	 * frame, showing its list in full without a toolbar.
	 *
	 * @param string               $widgetId The placement's widget type.
	 * @param array<string, mixed> $content  The placement's content.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/first-paint-announcement-card/tasks.md#task-1.1
	 */
	private static function applies(string $widgetId, array $content): bool {
		return $widgetId === 'announcements'
			&& ($content['frame'] ?? '') === 'announcement'
			&& in_array((string) ($content['display'] ?? ''), ['', 'full'], true) === true
			&& ($content['showFilter'] ?? true) === false;
	}//end applies()

	/**
	 * Whether the widget lists this announcement: no notice, not closed by the
	 * reader, of the placement's category when it names one, of no excluded
	 * category (AnnouncementsWidget `shown`).
	 *
	 * @param array<string, mixed> $item    The announcement.
	 * @param array<string, mixed> $content The placement's content.
	 * @param list<string>         $closed  The uuids the reader closed.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/first-paint-announcement-card/tasks.md#task-1.1
	 */
	private static function shows(array $item, array $content, array $closed): bool {
		$category = (string) ($content['category'] ?? '');
		$excluded = array_filter((array) ($content['excludeCategories'] ?? []), 'is_string');
		$itemOf   = array_values(
			array_filter(
				(array) ($item['categories'] ?? [($item['category'] ?? '')]),
				static fn (mixed $name): bool => is_string($name) && $name !== ''
			)
		);

		// Excluded only when every category it has is excluded (REQ-ANN-020).
		return ($item['kind'] ?? '') !== 'notice'
			&& in_array((string) ($item['uuid'] ?? ''), $closed, true) === false
			&& ($category === '' || in_array($category, $itemOf, true) === true)
			&& ($itemOf === [] || array_diff($itemOf, $excluded) !== []);
	}//end shows()
}//end class

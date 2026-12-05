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
		if ($widgetId !== 'announcements'
			|| ($content['frame'] ?? '') !== 'announcement'
			|| in_array((string) ($content['display'] ?? ''), ['', 'full'], true) === false
			|| ($content['showFilter'] ?? true) !== false
		) {
			return null;
		}

		$closed   = $this->closed(data: $this->dataOf(reads: $reads, path: '/api/announcements/read-state'));
		$category = (string) ($content['category'] ?? '');
		$excluded = array_filter((array) ($content['excludeCategories'] ?? []), static fn (mixed $name): bool => is_string($name) === true && $name !== '');
		foreach ((array) ($this->dataOf(reads: $reads, path: '/api/announcements')['announcements'] ?? []) as $item) {
			if (is_array($item) === false || ($item['kind'] ?? '') === 'notice') {
				continue;
			}

			$itemCategory = (string) ($item['category'] ?? '');
			if (in_array((string) ($item['uuid'] ?? ''), $closed, true) === true
				|| ($category !== '' && $itemCategory !== $category)
				|| in_array($itemCategory, $excluded, true) === true
			) {
				continue;
			}

			return [
				'category' => $itemCategory,
				'title'    => (string) ($item['title'] ?? ''),
				'body'     => (string) ($item['body'] ?? ''),
			];
		}//end foreach

		return null;
	}//end card()

	/**
	 * The data of one carried read, or an empty array.
	 *
	 * @param list<array<string, mixed>> $reads The page's API reads.
	 * @param string                     $path  The read's path.
	 *
	 * @return array<string, mixed>
	 */
	private function dataOf(array $reads, string $path): array {
		foreach ($reads as $read) {
			if (is_array($read) === true && ($read['path'] ?? '') === $path) {
				return (array) ($read['data'] ?? []);
			}
		}

		return [];
	}//end dataOf()

	/**
	 * The uuids the reader closed, from the read state.
	 *
	 * @param array<string, mixed> $data The read state.
	 *
	 * @return list<string>
	 */
	private function closed(array $data): array {
		return array_values(array_filter((array) ($data['closed'] ?? []), 'is_string'));
	}//end closed()
}//end class

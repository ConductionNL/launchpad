<?php

/**
 * FirstPaintAnnouncementTest
 *
 * The first-paint shell draws the announcement an announcement-frame
 * placement shows first, chosen as AnnouncementsWidget chooses its list
 * (first-paint-shell REQ-FPS-012).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/first-paint-announcement-card/specs/first-paint-shell/spec.md#requirement-req-fps-012-the-shell-draws-an-announcement-cards-text
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\FirstPaintAnnouncement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for FirstPaintAnnouncement.
 */
#[CoversClass(\OCA\LaunchPad\Service\FirstPaintAnnouncement::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintNotices::class)]
class FirstPaintAnnouncementTest extends TestCase {

	/**
	 * Board LpToday's announcement placement content.
	 *
	 * @var array<string, mixed>
	 */
	private const TODAY = ['category' => 'Announcement', 'limit' => 1, 'showFilter' => false, 'frame' => 'announcement', 'showActions' => false];

	/**
	 * The page's reads with these announcements and closed uuids.
	 *
	 * @param list<array<string, mixed>> $announcements The announcements, newest first.
	 * @param list<string>               $closed        The uuids the reader closed.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function reads(array $announcements, array $closed=[]): array {
		return [
			['path' => '/api/announcements', 'params' => [], 'data' => ['announcements' => $announcements]],
			['path' => '/api/announcements/read-state', 'params' => [], 'data' => ['seen' => [], 'confirmed' => [], 'closed' => $closed]],
		];
	}//end reads()

	/**
	 * The newest announcement of the placement's category that is no notice
	 * and not closed; its category, title and body.
	 *
	 * @return void
	 */
	public function testTheWidgetsFirstItem(): void {
		$reads = self::reads(
			announcements: [
				['uuid' => 'n', 'kind' => 'notice', 'category' => 'Announcement', 'title' => 'Maintenance'],
				['uuid' => 'c', 'kind' => 'news', 'category' => 'Announcement', 'title' => 'Closed one'],
				['uuid' => 'o', 'kind' => 'news', 'category' => 'Other', 'title' => 'Other category'],
				['uuid' => 'w', 'kind' => 'news', 'category' => 'Announcement', 'title' => 'New way of working', 'body' => "From 1 November.\nThe team checks."],
			],
			closed: ['c']
		);

		$this->assertSame(
			expected: ['category' => 'Announcement', 'title' => 'New way of working', 'body' => "From 1 November.\nThe team checks."],
			actual: (new FirstPaintAnnouncement())->card(widgetId: 'announcements', content: self::TODAY, reads: $reads)
		);
	}//end testTheWidgetsFirstItem()

	/**
	 * Without a category the newest item wins, unless its category is excluded.
	 *
	 * @return void
	 */
	public function testAllCategoriesLessTheExcluded(): void {
		$reads   = self::reads(
			announcements: [
				['uuid' => 'a', 'kind' => 'news', 'category' => 'Intern', 'title' => 'Internal'],
				['uuid' => 'b', 'kind' => 'news', 'category' => '', 'title' => 'Plain'],
			]
		);
		$content = ['category' => '', 'excludeCategories' => ['Intern'], 'showFilter' => false, 'frame' => 'announcement'];

		$this->assertSame(
			expected: ['category' => '', 'title' => 'Plain', 'body' => ''],
			actual: (new FirstPaintAnnouncement())->card(widgetId: 'announcements', content: $content, reads: $reads)
		);
	}//end testAllCategoriesLessTheExcluded()

	/**
	 * Another type, no announcement frame, a compact or cards display, a
	 * toolbar, nothing to show or no reads: the frame keeps its placeholder.
	 *
	 * @return void
	 */
	public function testThePlaceholderStays(): void {
		$card  = new FirstPaintAnnouncement();
		$reads = self::reads(announcements: [['uuid' => 'w', 'kind' => 'news', 'category' => 'Announcement', 'title' => 'Woo']]);

		$this->assertNull(actual: $card->card(widgetId: 'text', content: self::TODAY, reads: $reads));
		$this->assertNull(actual: $card->card(widgetId: 'announcements', content: ['frame' => ''] + self::TODAY, reads: $reads));
		$this->assertNull(actual: $card->card(widgetId: 'announcements', content: ['display' => 'compact'] + self::TODAY, reads: $reads));
		$this->assertNull(actual: $card->card(widgetId: 'announcements', content: ['display' => 'cards'] + self::TODAY, reads: $reads));
		$this->assertNull(actual: $card->card(widgetId: 'announcements', content: ['showFilter' => true] + self::TODAY, reads: $reads));
		$this->assertNull(actual: $card->card(widgetId: 'announcements', content: array_diff_key(self::TODAY, ['showFilter' => 0]), reads: $reads));
		$items  = $reads[0]['data']['announcements'];
		$closed = self::reads(announcements: $items, closed: ['w']);
		$this->assertNull(actual: $card->card(widgetId: 'announcements', content: self::TODAY, reads: $closed));
		$this->assertNull(actual: $card->card(widgetId: 'announcements', content: self::TODAY, reads: []));
	}//end testThePlaceholderStays()
}//end class

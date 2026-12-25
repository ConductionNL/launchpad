<?php

/**
 * AnnouncementLikesTest
 *
 * The reader's likes of a list of announcements, in one query.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Db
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

namespace Unit\Db;

use OCA\LaunchPad\Db\AnnouncementLikes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Db\AnnouncementLikes::class)]
class AnnouncementLikesTest extends TestCase {

	/**
	 * One query over the reader's likes on the given announcements; no announcements, no query.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-readers-like-and-comment-through-nextcloud-comments-req-ann-002
	 */
	public function testTheReadersLikesAreOneQuery(): void {
		$recorder = new QueryRecorder(test: $this);
		$recorder->rows = [['object_id' => 'u-1']];

		$likes = new AnnouncementLikes($recorder->connection());
		$liked = $likes->likedBy(objectType: 'launchpad_announcement', verb: 'like', userId: 'pieter', uuids: ['u-1', 'u-2', 'u-1']);

		$this->assertSame(expected: ['u-1' => true], actual: $liked);
		$this->assertContains(needle: 'qb1.from("comments", null)', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.andWhere("eq(\"actor_id\", \":p4\", null)")', haystack: $recorder->calls);
		$this->assertContains(needle: 'qb1.createNamedParameter(["u-1","u-2"], 102, null)', haystack: $recorder->calls);
		$this->assertSame(expected: [], actual: preg_grep('/^qb2\./', $recorder->calls), message: 'one query');

		$empty = new QueryRecorder(test: $this);
		$none = new AnnouncementLikes($empty->connection());
		$this->assertSame(expected: [], actual: $none->likedBy(objectType: 'x', verb: 'like', userId: 'pieter', uuids: []));
		$this->assertSame(expected: [], actual: $empty->calls);
	}//end testTheReadersLikesAreOneQuery()
}//end class

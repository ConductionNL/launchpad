<?php

/**
 * AnnouncementReaderView Test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-every-path-shows-the-readers-language-with-the-primary-as-fallback-req-atl-004
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\AnnouncementReaderView;
use OCA\LaunchPad\Db\Announcement;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * An announcement as its reader gets it.
 */
#[CoversClass(AnnouncementReaderView::class)]
#[UsesClass(Announcement::class)]
#[UsesClass(\OCA\LaunchPad\Support\AnnouncementTexts::class)]
#[UsesClass(\OCA\LaunchPad\Support\WidgetTexts::class)]
#[UsesClass(\OCA\LaunchPad\Support\AnnouncementCategoryTexts::class)]
class AnnouncementReaderViewTest extends TestCase {

	/**
	 * A published announcement by the given author.
	 *
	 * @param string $authorId The author.
	 *
	 * @return Announcement
	 */
	private static function announcement(string $authorId): Announcement {
		$announcement = new Announcement();
		$announcement->setUuid('11111111-2222-4333-8444-555555555555');
		$announcement->setKind('news');
		$announcement->setTitle('Inloopspreekuur privacy');
		$announcement->setStatus('published');
		$announcement->setAuthorId($authorId);
		return $announcement;
	}//end announcement()

	/**
	 * The payload carries the title, the reader's language is asked, and the author's display name is added.
	 *
	 * @return void
	 */
	public function testTheReaderGetsTheTextsAndTheAuthorsName(): void {
		$l10n = $this->createMock(IFactory::class);
		$l10n->expects($this->once())->method('findLanguage')->willReturn('nl');
		$users = $this->createMock(IUserManager::class);
		$users->method('getDisplayName')->with('iris.brouwer')->willReturn('Iris Brouwer');

		$payload = (new AnnouncementReaderView(l10nFactory: $l10n, users: $users))->forReader(announcement: self::announcement(authorId: 'iris.brouwer'));

		$this->assertSame('Inloopspreekuur privacy', $payload['title']);
		$this->assertSame('Iris Brouwer', $payload['authorName']);
	}//end testTheReaderGetsTheTextsAndTheAuthorsName()

	/**
	 * Without an author, or without a user manager, the author's name is null.
	 *
	 * @return void
	 */
	public function testNoAuthorGivesNoName(): void {
		$users = $this->createMock(IUserManager::class);
		$users->expects($this->never())->method('getDisplayName');

		$this->assertNull((new AnnouncementReaderView(users: $users))->forReader(announcement: self::announcement(authorId: ''))['authorName']);
		$this->assertNull((new AnnouncementReaderView())->forReader(announcement: self::announcement(authorId: 'iris.brouwer'))['authorName']);
	}//end testNoAuthorGivesNoName()
}//end class

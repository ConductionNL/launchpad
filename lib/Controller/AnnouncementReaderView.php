<?php

/**
 * AnnouncementReaderView
 *
 * An announcement as its reader gets it, for AnnouncementController: the
 * texts in the reader's Nextcloud language and the author's display name.
 *
 * @category  Controller
 * @package   OCA\LaunchPad\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-every-path-shows-the-readers-language-with-the-primary-as-fallback-req-atl-004
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use OCA\LaunchPad\Db\Announcement;
use OCA\LaunchPad\Support\AnnouncementTexts;
use OCP\IUserManager;
use OCP\L10N\IFactory;

/**
 * The reader's payload of an announcement.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) AnnouncementTexts is a stateless helper of pure functions over the text value shape.
 *
 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-every-path-shows-the-readers-language-with-the-primary-as-fallback-req-atl-004
 */
class AnnouncementReaderView {
	/**
	 * Constructor.
	 *
	 * @param IFactory|null     $l10nFactory The reader's language (REQ-ATL-004).
	 * @param IUserManager|null $users       The author's display name for the reader.
	 */
	public function __construct(
		private readonly ?IFactory $l10nFactory = null,
		private readonly ?IUserManager $users = null,
	) {
	}//end __construct()

	/**
	 * An announcement as its reader gets it: title and text in the reader's
	 * Nextcloud language, else the primary (REQ-ATL-004), with the author's
	 * display name (`authorName`, null when the account is gone) for a meta line.
	 *
	 * @param Announcement $announcement The announcement.
	 *
	 * @return array<string, mixed> The payload.
	 *
	 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-every-path-shows-the-readers-language-with-the-primary-as-fallback-req-atl-004
	 * @spec openspec/changes/archive/2026-12-04-announcement-meta-author-and-time/specs/announcements/spec.md
	 */
	public function forReader(Announcement $announcement): array {
		$payload  = AnnouncementTexts::forReader(announcement: $announcement, language: (string)$this->l10nFactory?->findLanguage());
		$authorId = (string)$announcement->getAuthorId();

		$payload['authorName'] = null;
		if ($authorId !== '') {
			$payload['authorName'] = $this->users?->getDisplayName(uid: $authorId);
		}

		return $payload;
	}//end forReader()
}//end class

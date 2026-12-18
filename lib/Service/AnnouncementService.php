<?php

/**
 * AnnouncementService
 *
 * News items and notices (engagement-announcements). Who may author, who sees
 * what, and the rules a notice must meet, all decided on the server:
 *
 * - Authors are administrators and members of the `announcement_editor_groups`
 *   admin setting (design D6).
 * - A reader sees a published announcement whose target groups are empty or
 *   include one of theirs, from its publish time until its end time (D3).
 *   Anything else, drafts included, is "not found" to them, so an id reveals
 *   nothing.
 * - A draft is visible to its author and to administrators.
 * - A notice needs an end time before it is published (REQ-ANN-005).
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
 *
 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Support\AnnouncementTexts;
use OCA\LaunchPad\Support\WidgetTexts;
use OCP\L10N\IFactory;
use DateTime;
use InvalidArgumentException;
use OCA\LaunchPad\Db\AdminSettingKey;
use OCA\LaunchPad\Db\Announcement;
use OCA\LaunchPad\Db\AnnouncementMapper;
use OCA\LaunchPad\Exception\ForbiddenException;
use OCA\LaunchPad\Kernel\Contracts\AnnouncementServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IGroupManager;
use OCP\IUserManager;

/**
 * Authoring, targeting and following of announcements.
 *
 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
 * @SuppressWarnings(PHPMD.StaticAccess) AnnouncementTexts and WidgetTexts are stateless helpers of pure functions over the text value shape.
 */
class AnnouncementService implements AnnouncementServiceInterface {

	/**
	 * The admin setting naming the editor groups; the value of
	 * {@see \OCA\LaunchPad\Db\AdminSettingKey::ANNOUNCEMENT_EDITOR_GROUPS}.
	 */
	public const EDITOR_GROUPS_SETTING = AdminSettingKey::ANNOUNCEMENT_EDITOR_GROUPS->value;

	/**
	 * Constructor.
	 *
	 * @param AnnouncementMapper       $announcements The announcements.
	 * @param AnnouncementInput        $input         Checks and copies an author's fields.
	 * @param AnnouncementManagers     $managers      Who manages announcements by delegation (REQ-ADM-034).
	 * @param AdminTemplateService     $userGroups    The reader's groups (the one place that asks Nextcloud).
	 * @param IGroupManager            $groupManager  Administrators and group sizes.
	 * @param ITimeFactory             $time          The clock.
	 * @param IUserManager             $userManager   Counts everyone, for an announcement without target groups.
	 * @param AnnouncementFollowNotifier|null $followNotifier Tells followers at once when the publish time is already here (D5).
	 * @param IFactory|null            $l10nFactory   The author's language, a new announcement's primary language (REQ-ATL-003).
	 */
	public function __construct(
		private readonly AnnouncementMapper $announcements,
		private readonly AnnouncementInput $input,
		private readonly AnnouncementManagers $managers,
		private readonly AdminTemplateService $userGroups,
		private readonly IGroupManager $groupManager,
		private readonly ITimeFactory $time,
		private readonly IUserManager $userManager,
		private readonly ?AnnouncementFollowNotifier $followNotifier = null,
		private readonly ?IFactory $l10nFactory = null,
	) {
	}//end __construct()

	/**
	 * Whether a user manages announcements: an administrator, a holder of
	 * Launchpad's admin settings or of the delegated announcements setting
	 * (REQ-ADM-034), see {@see AnnouncementManagers}.
	 *
	 * @param string $userId The user.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
	 */
	#[\Override]
	public function isAuthor(string $userId): bool {
		if ($this->groupManager->isAdmin($userId) === true) {
			return true;
		}

		return $this->managers->manages(userId: $userId);
	}//end isAuthor()

	/**
	 * The published announcements a reader sees now, newest first.
	 *
	 * @param string $userId The reader.
	 *
	 * @return list<Announcement>
	 *
	 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
	 */
	#[\Override]
	public function visibleTo(string $userId): array {
		$groups = $this->userGroups->getUserGroupIdsFor($userId);

		return array_values(
			array_filter(
				$this->announcements->findLive(now: $this->now()),
				fn (Announcement $announcement): bool => $this->targets(announcement: $announcement, groups: $groups)
			)
		);
	}//end visibleTo()

	/**
	 * Every announcement for the Announcements tab (REQ-ANN-008): active,
	 * scheduled, ended and drafts, news and notices.
	 *
	 * @param string $userId The manager.
	 *
	 * @return list<Announcement>
	 *
	 * @throws ForbiddenException When the user does not manage announcements.
	 *
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-tab-lists-every-announcement-req-ann-008
	 */
	#[\Override]
	public function allFor(string $userId): array {
		if ($this->isAuthor(userId: $userId) === false) {
			throw new ForbiddenException(message: 'Only an announcements manager may list every announcement');
		}

		return $this->announcements->findAllForManagers();
	}//end allFor()

	/**
	 * One announcement as a user may see it; anything they may not see is not found.
	 *
	 * @param string $userId The user.
	 * @param string $uuid   The announcement.
	 *
	 * @return Announcement
	 *
	 * @throws DoesNotExistException When it does not exist or the user may not see it.
	 *
	 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
	 */
	#[\Override]
	public function findFor(string $userId, string $uuid): Announcement {
		$announcement = $this->announcements->findByUuid(uuid: $uuid);
		if ($this->mayManage(userId: $userId) === true) {
			return $announcement;
		}

		if ($announcement->getStatus() === Announcement::STATUS_PUBLISHED
			&& $this->isLive(announcement: $announcement) === true
			&& $this->targets(announcement: $announcement, groups: $this->userGroups->getUserGroupIdsFor($userId)) === true
		) {
			return $announcement;
		}

		throw new DoesNotExistException('Announcement not found');
	}//end findFor()

	/**
	 * Write a new draft.
	 *
	 * @param string               $userId The author.
	 * @param array<string, mixed> $input  The fields.
	 *
	 * @return Announcement
	 *
	 * @throws ForbiddenException       When the user may not author.
	 * @throws InvalidArgumentException When a field is not valid, the end time is missing or it ends before it starts.
	 *
	 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
	 * @spec openspec/changes/archive/2026-11-24-announcement-show-until/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
	 */
	#[\Override]
	public function create(string $userId, array $input): Announcement {
		if ($this->isAuthor(userId: $userId) === false) {
			throw new ForbiddenException(message: 'Only announcement editors may write announcements');
		}

		$announcement = new Announcement();
		$announcement->setUuid($this->uuid());
		$announcement->setStatus(Announcement::STATUS_DRAFT);
		$announcement->setAuthorId($userId);
		$announcement->setKind(Announcement::KIND_NEWS);
		$announcement->setTargetGroupList([]);
		$announcement->setCreatedAt($this->now());
		$announcement->setLanguage($this->authorLanguage(userId: $userId));
		$this->input->apply(announcement: $announcement, input: $input);
		$this->input->assertEndTime(announcement: $announcement);
		$announcement->setUpdatedAt($this->now());

		return $this->announcements->insert(entity: $announcement);
	}//end create()

	/**
	 * The language an author writes in: their Nextcloud language, the
	 * instance default without one (REQ-ATL-003).
	 *
	 * @param string $userId The author.
	 *
	 * @return string A base language code.
	 */
	private function authorLanguage(string $userId): string {
		$user = $this->userManager->get($userId);
		if ($this->l10nFactory === null || $user === null) {
			return AnnouncementTexts::FALLBACK_LANGUAGE;
		}

		$code = WidgetTexts::baseLanguage(code: $this->l10nFactory->getUserLanguage($user));
		if ($code === '') {
			return AnnouncementTexts::FALLBACK_LANGUAGE;
		}

		return $code;
	}//end authorLanguage()

	/**
	 * Change an announcement.
	 *
	 * @param string               $userId The user.
	 * @param string               $uuid   The announcement.
	 * @param array<string, mixed> $input  The fields to change.
	 *
	 * @return Announcement
	 *
	 * @throws DoesNotExistException    When the user may not see it.
	 * @throws ForbiddenException       When the user may see it but not change it.
	 * @throws InvalidArgumentException When a field is not valid, the end time is cleared or it ends before it starts.
	 *
	 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
	 * @spec openspec/changes/archive/2026-11-24-announcement-show-until/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
	 */
	#[\Override]
	public function update(string $userId, string $uuid, array $input): Announcement {
		$announcement = $this->managed(userId: $userId, uuid: $uuid);
		$this->input->apply(announcement: $announcement, input: $input);
		// End now (REQ-ANN-006): a published announcement whose end is set to now, or to a moment the request
		// already passed on its way here, ends at the server's now. Refusing it as "already passed" left End now
		// unusable: the client's now is always behind the server's.
		$endsNow = $this->endsNow(announcement: $announcement, input: $input);
		if ($endsNow === true) {
			$announcement->setExpiresAt($this->now());
		}

		// A row stored before the end time was required keeps working until an author sets one.
		if ($announcement->getExpiresAt() !== null || array_key_exists('expiresAt', $input) === true) {
			$this->input->assertEndTime(announcement: $announcement);
		}

		if ($announcement->getStatus() === Announcement::STATUS_PUBLISHED && $endsNow === false) {
			$this->assertPublishable(announcement: $announcement);
		}

		$announcement->setUpdatedAt($this->now());

		return $this->announcements->update(entity: $announcement);
	}//end update()

	/**
	 * Publish an announcement; without a publish time it is published now.
	 *
	 * @param string $userId The user.
	 * @param string $uuid   The announcement.
	 *
	 * @return Announcement
	 *
	 * @throws DoesNotExistException    When the user may not see it.
	 * @throws ForbiddenException       When the user may see it but not publish it.
	 * @throws InvalidArgumentException When a notice has no end time.
	 *
	 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-notices-show-above-every-targeted-dashboard-for-their-period-req-ann-005
	 */
	#[\Override]
	public function publish(string $userId, string $uuid): Announcement {
		$announcement = $this->managed(userId: $userId, uuid: $uuid);
		$this->assertPublishable(announcement: $announcement);
		if ($announcement->getPublishAt() === null) {
			$announcement->setPublishAt($this->now());
		}

		$announcement->setStatus(Announcement::STATUS_PUBLISHED);
		$announcement->setUpdatedAt($this->now());
		$published = $this->announcements->update(entity: $announcement);
		// A publish time that has come notifies at once; a later one is left to AnnouncementNotifyJob.
		$this->followNotifier?->notify(announcement: $published);

		return $published;
	}//end publish()

	/**
	 * Delete an announcement.
	 *
	 * @param string $userId The user.
	 * @param string $uuid   The announcement.
	 *
	 * @return void
	 *
	 * @throws DoesNotExistException When the user may not see it.
	 * @throws ForbiddenException    When the user may see it but not delete it.
	 *
	 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
	 */
	#[\Override]
	public function delete(string $userId, string $uuid): void {
		$this->announcements->delete(entity: $this->managed(userId: $userId, uuid: $uuid));
	}//end delete()

	/**
	 * About how many people the target groups reach: everyone when there are none.
	 *
	 * @param list<string> $groups The target groups.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-authors-preview-before-publishing-req-ann-004
	 */
	#[\Override]
	public function reach(array $groups): int {
		if ($groups === []) {
			$total = $this->userManager->countUsersTotal();
			if ($total === false) {
				return 0;
			}

			return $total;
		}

		$members = [];
		foreach ($groups as $groupId) {
			$group = $this->groupManager->get($groupId);
			if ($group === null) {
				continue;
			}

			foreach ($group->getUsers() as $user) {
				$members[$user->getUID()] = true;
			}
		}

		return count($members);
	}//end reach()

	/**
	 * "Preview as": whether target groups reach one person (D4).
	 *
	 * @param list<string> $groups The target groups; none means everyone.
	 * @param string       $userId The person to check.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-authors-preview-before-publishing-req-ann-004
	 */
	#[\Override]
	public function reachesUser(array $groups, string $userId): bool {
		if ($this->userManager->userExists($userId) === false) {
			return false;
		}

		return $groups === [] || array_intersect($groups, $this->userGroups->getUserGroupIdsFor($userId)) !== [];
	}//end reachesUser()

	/**
	 * An announcement the user may change.
	 *
	 * @param string $userId The user.
	 * @param string $uuid   The announcement.
	 *
	 * @return Announcement
	 *
	 * @throws DoesNotExistException When the user may not see it.
	 * @throws ForbiddenException    When the user may see it but not change it.
	 */
	private function managed(string $userId, string $uuid): Announcement {
		$announcement = $this->findFor(userId: $userId, uuid: $uuid);
		if ($this->mayManage(userId: $userId) === false) {
			throw new ForbiddenException(message: 'Only an announcements manager may change this announcement');
		}

		return $announcement;
	}//end managed()

	/**
	 * Whether a user may change an announcement: every manager may, since the
	 * Announcements tab manages all of them (announcements-managed-in-settings D2).
	 *
	 * @param string $userId The user.
	 *
	 * @return bool
	 */
	private function mayManage(string $userId): bool {
		return $this->isAuthor(userId: $userId);
	}//end mayManage()

	/**
	 * Whether an announcement targets someone in these groups (no targets: everyone).
	 *
	 * @param Announcement $announcement The announcement.
	 * @param list<string> $groups       The reader's groups.
	 *
	 * @return bool
	 */
	private function targets(Announcement $announcement, array $groups): bool {
		$targets = $announcement->getTargetGroupList();

		return $targets === [] || array_intersect($targets, $groups) !== [];
	}//end targets()

	/**
	 * Whether an announcement is inside its time window now.
	 *
	 * @param Announcement $announcement The announcement.
	 *
	 * @return bool
	 */
	private function isLive(Announcement $announcement): bool {
		$now = $this->now();
		$publishAt = $announcement->getPublishAt();
		$expiresAt = $announcement->getExpiresAt();

		return ($publishAt === null || $publishAt <= $now) && ($expiresAt === null || $expiresAt > $now);
	}//end isLive()

	/**
	 * Whether this change ends a published announcement now: the input sets the end time, the announcement is
	 * published, and the new end is not in the future.
	 *
	 * @param Announcement         $announcement The announcement, with the input applied.
	 * @param array<string, mixed> $input        The fields to change.
	 *
	 * @return bool True for End now.
	 *
	 * @spec openspec/specs/announcements/spec.md#requirement-the-announcement-form-as-lpannouncements-draws-it-req-ann-006
	 */
	private function endsNow(Announcement $announcement, array $input): bool {
		if (array_key_exists('expiresAt', $input) === false || $announcement->getStatus() !== Announcement::STATUS_PUBLISHED) {
			return false;
		}

		$expiresAt = $announcement->getExpiresAt();

		return $expiresAt !== null && $expiresAt <= $this->now();
	}//end endsNow()

	/**
	 * Refuse to publish what may not be published.
	 *
	 * @param Announcement $announcement The announcement.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a notice has no end time, or it ends before it starts or before now.
	 *
	 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-notices-show-above-every-targeted-dashboard-for-their-period-req-ann-005
	 */
	private function assertPublishable(Announcement $announcement): void {
		if ($announcement->getKind() === Announcement::KIND_NOTICE && $announcement->getExpiresAt() === null) {
			throw new InvalidArgumentException('A notice needs an end time');
		}

		$publishAt = $announcement->getPublishAt();
		$expiresAt = $announcement->getExpiresAt();
		if ($expiresAt !== null && $publishAt !== null && $expiresAt <= $publishAt) {
			throw new InvalidArgumentException('The end time must be after the publish time');
		}

		if ($expiresAt !== null && $expiresAt <= $this->now()) {
			throw new InvalidArgumentException('The end time has already passed');
		}
	}//end assertPublishable()

	/**
	 * Now.
	 *
	 * @return DateTime
	 */
	private function now(): DateTime {
		return $this->time->getDateTime();
	}//end now()

	/**
	 * A v4 uuid.
	 *
	 * @return string
	 */
	private function uuid(): string {
		$data = random_bytes(16);
		$data[6] = chr((ord($data[6]) & 0x0F) | 0x40);
		$data[8] = chr((ord($data[8]) & 0x3F) | 0x80);

		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
	}//end uuid()
}//end class

<?php

/**
 * AnnouncementServiceTest
 *
 * Who may author, who sees what and when, the notice rules and the input
 * checks (engagement-announcements task 3; REQ-ANN-001, -004, -005).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
 */

declare(strict_types=1);

namespace Unit\Service;

use DateTime;
use InvalidArgumentException;
use OCA\LaunchPad\Db\Announcement;
use OCA\LaunchPad\Db\AnnouncementMapper;
use OCA\LaunchPad\Exception\ForbiddenException;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\AnnouncementFollowNotifier;
use OCA\LaunchPad\Service\AnnouncementInput;
use OCA\LaunchPad\Service\AnnouncementManagers;
use OCA\LaunchPad\Service\AnnouncementPeople;
use OCA\LaunchPad\Service\AnnouncementSchedule;
use OCA\LaunchPad\Service\AnnouncementService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for AnnouncementService.
 */
#[CoversClass(\OCA\LaunchPad\Service\AnnouncementService::class)]
#[UsesClass(\OCA\LaunchPad\Db\Announcement::class)]
#[UsesClass(\OCA\LaunchPad\Service\AnnouncementInput::class)]
#[UsesClass(\OCA\LaunchPad\Service\AnnouncementPeople::class)]
#[UsesClass(\OCA\LaunchPad\Service\AnnouncementSchedule::class)]
#[UsesClass(\OCA\LaunchPad\Exception\ForbiddenException::class)]
#[UsesClass(\OCA\LaunchPad\Support\AnnouncementTexts::class)]
#[UsesClass(\OCA\LaunchPad\Support\WidgetTexts::class)]
#[UsesClass(\OCA\LaunchPad\Support\AnnouncementCategoryTexts::class)]
#[UsesClass(\OCA\LaunchPad\Support\AnnouncementCategoryList::class)]
class AnnouncementServiceTest extends TestCase {

	/**
	 * Now, for every test: Friday 18:00.
	 */
	private const NOW = '2026-11-13T18:00:00+00:00';

	/**
	 * The "Show until" every new announcement carries.
	 */
	private const UNTIL = '2026-11-20T17:00:00+00:00';

	/**
	 * Group memberships by user.
	 *
	 * @var array<string, list<string>>
	 */
	private array $groupsOf = [
		'admin' => ['admin'],
		'karin' => ['redactie', 'Medewerkers'],
		'pieter' => ['Medewerkers', 'Burgerzaken'],
		'sanne' => [],
	];

	/**
	 * The stored announcements, by uuid.
	 *
	 * @var array<string, Announcement>
	 */
	private array $stored = [];

	/**
	 * The clock the service reads.
	 *
	 * @var string
	 */
	private string $now = self::NOW;

	/**
	 * The service over in-memory mappers.
	 *
	 * @param list<string> $editorGroups The editor groups setting.
	 * @param int|false    $userTotal    What the user manager counts in total.
	 *
	 * @return AnnouncementService
	 */
	private function service(
		array $editorGroups = ['redactie'],
		?AnnouncementFollowNotifier $notifier = null,
		?AnnouncementManagers $managers = null,
		?IFactory $l10n = null,
		int|false $userTotal = 4
	): AnnouncementService {
		$mapper = $this->createMock(AnnouncementMapper::class);
		$mapper->method('insert')->willReturnCallback(function (Announcement $entity): Announcement {
			$this->stored[$entity->getUuid()] = $entity;
			return $entity;
		});
		$mapper->method('update')->willReturnCallback(function (Announcement $entity): Announcement {
			$this->stored[$entity->getUuid()] = $entity;
			return $entity;
		});
		$mapper->method('delete')->willReturnCallback(function (Announcement $entity): Announcement {
			unset($this->stored[$entity->getUuid()]);
			return $entity;
		});
		$mapper->method('findByUuid')->willReturnCallback(function (string $uuid): Announcement {
			if (isset($this->stored[$uuid]) === false) {
				throw new DoesNotExistException('none');
			}

			return $this->stored[$uuid];
		});
		$mapper->method('findLive')->willReturnCallback(fn (DateTime $now): array => array_values(array_filter(
			$this->stored,
			static fn (Announcement $item): bool => $item->getStatus() === 'published'
				&& ($item->getPublishAt() === null || $item->getPublishAt() <= $now)
				&& ($item->getExpiresAt() === null || $item->getExpiresAt() > $now)
		)));
		$mapper->method('findAllForManagers')->willReturnCallback(fn (): array => array_values($this->stored));
		$mapper->method('findDrafts')->willReturnCallback(fn (?string $authorId): array => array_values(array_filter(
			$this->stored,
			static fn (Announcement $item): bool => $item->getStatus() === 'draft' && ($authorId === null || $item->getAuthorId() === $authorId)
		)));

		$userGroups = $this->createMock(AdminTemplateService::class);
		$userGroups->method('getUserGroupIdsFor')->willReturnCallback(fn (string $userId): array => ($this->groupsOf[$userId] ?? []));

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturnCallback(static fn (string $userId): bool => $userId === 'admin');
		$groupManager->method('get')->willReturnCallback(function (string $groupId): ?IGroup {
			$members = array_keys(array_filter($this->groupsOf, static fn (array $groups): bool => in_array($groupId, $groups, true)));
			if ($members === []) {
				return null;
			}

			$group = $this->createMock(IGroup::class);
			$group->method('getUsers')->willReturn(array_map(function (string $uid): IUser {
				$user = $this->createMock(IUser::class);
				$user->method('getUID')->willReturn($uid);
				return $user;
			}, $members));
			return $group;
		});

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturnCallback(fn (): DateTime => new DateTime($this->now));

		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('countUsersTotal')->willReturn($userTotal);
		$userManager->method('get')->willReturnCallback(fn (string $uid): IUser => $this->createMock(IUser::class));
		$userManager->method('userExists')->willReturnCallback(fn (string $uid): bool => array_key_exists($uid, $this->groupsOf));

		if ($managers === null) {
			// The former editor groups, as AnnouncementManagers reads them until the move to the delegation.
			$managers = $this->createMock(AnnouncementManagers::class);
			$managers->method('manages')->willReturnCallback(
				fn (string $userId): bool => array_intersect($editorGroups, $this->groupsOf[$userId] ?? []) !== []
			);
		}

		$people = new AnnouncementPeople($groupManager, $userManager, $userGroups, $l10n);

		return new AnnouncementService($mapper, new AnnouncementInput(), $managers, $userGroups, $groupManager, new AnnouncementSchedule($time), $people, $notifier);
	}//end service()

	/**
	 * REQ-ATL-003: a new announcement takes its author's Nextcloud language
	 * as primary, unless the form sends another.
	 *
	 * @return void
	 */
	public function testANewAnnouncementTakesTheAuthorsLanguage(): void {
		$l10n = $this->createMock(IFactory::class);
		$l10n->method('getUserLanguage')->willReturn('nl_NL');
		$service = $this->service(l10n: $l10n);

		$dutch   = $service->create(userId: 'karin', input: ['title' => 'Onderhoud', 'expiresAt' => self::UNTIL]);
		$english = $service->create(userId: 'karin', input: ['title' => 'Maintenance', 'language' => 'en', 'expiresAt' => self::UNTIL]);

		$this->assertSame(expected: 'nl', actual: $dutch->getLanguage());
		$this->assertSame(expected: 'en', actual: $english->getLanguage());
		$this->assertSame(expected: 'Maintenance', actual: $english->getTitle());
	}//end testANewAnnouncementTakesTheAuthorsLanguage()

	/**
	 * An anonymous reader (no user) sees only the published news for everyone, never news for a group.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-public-live-widgets/specs/dashboard-public-share/spec.md#requirement-live-widgets-on-a-public-link-and-a-kiosk-screen-req-pshr-011
	 */
	public function testAnAnonymousReaderSeesOnlyNewsForEveryone(): void {
		$service = $this->service();
		$forAll = $service->create(userId: 'karin', input: ['title' => 'Stadskantoor open', 'expiresAt' => self::UNTIL]);
		$forGroup = $service->create(
			userId: 'karin',
			input: ['title' => 'Inloopspreekuur privacy', 'targetGroups' => ['Medewerkers'], 'expiresAt' => self::UNTIL]
		);
		$service->publish(userId: 'karin', uuid: $forAll->getUuid());
		$service->publish(userId: 'karin', uuid: $forGroup->getUuid());

		$this->assertSame(
			expected: ['Stadskantoor open'],
			actual: array_map(static fn (Announcement $a): string => $a->getTitle(), $service->visibleTo(userId: ''))
		);
	}//end testAnAnonymousReaderSeesOnlyNewsForEveryone()

	/**
	 * Karin publishes news for Medewerkers: Pieter sees it, Sanne neither lists nor reads it.
	 *
	 * @return void
	 */
	public function testNewsForOneGroupReachesOnlyThatGroup(): void {
		$service = $this->service();
		$draft = $service->create(
			userId: 'karin',
			input: ['title' => 'Inloopspreekuur privacy', 'category' => 'Privacy', 'targetGroups' => ['Medewerkers'], 'expiresAt' => self::UNTIL]
		);
		$this->assertSame('draft', $draft->getStatus());
		$this->assertSame([], $service->visibleTo('pieter'));

		$published = $service->publish('karin', $draft->getUuid());
		$this->assertSame('published', $published->getStatus());
		$this->assertSame(self::NOW, $published->getPublishAt()->format(DATE_ATOM));

		$this->assertSame(['Inloopspreekuur privacy'], array_map(static fn (Announcement $a): string => $a->getTitle(), $service->visibleTo('pieter')));
		$this->assertSame([], $service->visibleTo('sanne'));
		$this->assertSame('Inloopspreekuur privacy', $service->findFor('pieter', $draft->getUuid())->getTitle());

		$this->expectException(DoesNotExistException::class);
		$service->findFor('sanne', $draft->getUuid());
	}//end testNewsForOneGroupReachesOnlyThatGroup()

	/**
	 * Without target groups an announcement reaches everyone.
	 *
	 * @return void
	 */
	public function testNoTargetGroupsReachesEveryone(): void {
		$service = $this->service();
		$service->publish('karin', $service->create('karin', ['title' => 'Nieuwe werkplekken op de 3e verdieping', 'expiresAt' => self::UNTIL])->getUuid());

		$this->assertCount(1, $service->visibleTo('sanne'));
		$this->assertSame(4, $service->reach([]));
	}//end testNoTargetGroupsReachesEveryone()

	/**
	 * A reader cannot author, and an author cannot change someone else's announcement.
	 *
	 * @return void
	 */
	public function testOnlyEditorsAuthorTheirOwn(): void {
		$service = $this->service();
		$this->assertTrue($service->isAuthor('karin'));
		$this->assertTrue($service->isAuthor('admin'));
		$this->assertFalse($service->isAuthor('pieter'));
		$this->assertFalse($this->service(editorGroups: [])->isAuthor('karin'));

		try {
			$service->create('pieter', ['title' => 'Mag ik dit?', 'expiresAt' => self::UNTIL]);
			$this->fail('A reader wrote an announcement.');
		} catch (ForbiddenException $e) {
			$this->assertSame([], $this->stored);
		}

		// Every manager manages every announcement (announcements-managed-in-settings D2).
		$adminNews = $service->create('admin', ['title' => 'Van de beheerder', 'expiresAt' => self::UNTIL]);
		$service->publish('admin', $adminNews->getUuid());
		$updated = $service->update(userId: 'karin', uuid: $adminNews->getUuid(), input: ['title' => 'Overschreven']);
		$this->assertSame(expected: 'Overschreven', actual: $updated->getTitle());
		$this->assertCount(expectedCount: 1, haystack: $service->allFor(userId: 'karin'));
		$this->expectException(ForbiddenException::class);
		$service->allFor(userId: 'pieter');
	}//end testOnlyEditorsAuthorTheirOwn()

	/**
	 * A person Nextcloud's admin delegation gives the announcements setting
	 * manages announcements without being in an editor group (REQ-ADM-034).
	 *
	 * @return void
	 */
	public function testADelegatedManagerAuthors(): void {
		$managers = $this->createMock(AnnouncementManagers::class);
		$managers->method('manages')->willReturnCallback(static fn (string $userId): bool => $userId === 'femke');
		$service = $this->service(editorGroups: [], managers: $managers);

		$this->assertTrue(condition: $service->isAuthor(userId: 'femke'));
		$this->assertFalse(condition: $service->isAuthor(userId: 'karin'));
		$created = $service->create(userId: 'femke', input: ['title' => 'Van Femke', 'expiresAt' => self::UNTIL]);
		$this->assertSame(expected: 'Van Femke', actual: $created->getTitle());
	}//end testADelegatedManagerAuthors()

	/**
	 * A draft is visible to its author and to administrators only.
	 *
	 * @return void
	 */
	public function testDraftsAreHiddenFromReaders(): void {
		$service = $this->service();
		$draft = $service->create('karin', ['title' => 'Concept', 'expiresAt' => self::UNTIL]);

		$this->assertSame(expected: [$draft], actual: $service->allFor(userId: 'karin'));
		$this->assertSame(expected: [$draft], actual: $service->allFor(userId: 'admin'));
		$this->assertSame('Concept', $service->findFor('admin', $draft->getUuid())->getTitle());

		$this->expectException(DoesNotExistException::class);
		$service->findFor('pieter', $draft->getUuid());
	}//end testDraftsAreHiddenFromReaders()

	/**
	 * A scheduled announcement is hidden until its publish time and after its end time.
	 *
	 * @return void
	 */
	public function testTheTimeWindowIsRespected(): void {
		$service = $this->service();
		$later = $service->create('karin', ['title' => 'Later', 'publishAt' => '2026-11-14T08:00:00+00:00', 'expiresAt' => self::UNTIL]);
		$past = $service->create('karin', ['title' => 'Voorbij', 'publishAt' => '2026-11-01T08:00:00+00:00', 'expiresAt' => '2026-11-13T12:00:00+00:00']);
		$service->publish('karin', $later->getUuid());

		$this->assertSame([], $service->visibleTo('pieter'));

		try {
			$service->publish('karin', $past->getUuid());
			$this->fail('An announcement that already ended was published.');
		} catch (InvalidArgumentException $e) {
			$this->assertSame('The end time has already passed', $e->getMessage());
		}

		try {
			$service->update('karin', $later->getUuid(), ['expiresAt' => '2026-11-14T07:00:00+00:00']);
			$this->fail('A published announcement was given an end before its start.');
		} catch (InvalidArgumentException $e) {
			$this->assertSame('The end time must be after the publish time', $e->getMessage());
		}

		$this->expectException(DoesNotExistException::class);
		$service->findFor('pieter', $later->getUuid());
	}//end testTheTimeWindowIsRespected()

	/**
	 * End now (REQ-ANN-006): the client sends its now, which is already past by the time the server checks; the
	 * announcement ends at the server's now and leaves every dashboard. A draft still refuses a past end.
	 *
	 * @return void
	 */
	public function testEndNowEndsAPublishedAnnouncementAtTheServersNow(): void {
		$service = $this->service();
		$live = $service->create('karin', ['title' => 'Nu', 'publishAt' => '2026-11-13T08:00:00+00:00', 'expiresAt' => self::UNTIL]);
		$service->publish('karin', $live->getUuid());
		$this->assertCount(1, $service->visibleTo('pieter'));

		$ended = $service->update('karin', $live->getUuid(), ['expiresAt' => '2026-11-13T17:59:58+00:00']);

		$this->assertEquals(new DateTime(self::NOW), $ended->getExpiresAt());
		$this->assertSame([], $service->visibleTo('pieter'));

		$draft = $service->create('karin', ['title' => 'Concept', 'publishAt' => '2026-11-13T08:00:00+00:00', 'expiresAt' => self::UNTIL]);
		$kept = $service->update('karin', $draft->getUuid(), ['expiresAt' => '2026-11-13T17:59:58+00:00']);
		$this->assertEquals(new DateTime('2026-11-13T17:59:58+00:00'), $kept->getExpiresAt());
	}//end testEndNowEndsAPublishedAnnouncementAtTheServersNow()

	/**
	 * A notice needs an end time, takes a level, and shows only in its period.
	 *
	 * @return void
	 */
	public function testANoticeNeedsAnEndTime(): void {
		$service = $this->service();
		$notice = $service->create(
			userId: 'karin',
			input: [
				'kind' => 'notice',
				'title' => 'Onderhoud zaaksysteem zaterdag 08:00 tot 12:00',
				'targetGroups' => ['Burgerzaken'],
				'expiresAt' => self::UNTIL,
			]
		);
		$this->assertSame('info', $notice->getLevel());
		// A draft stored before the end time was required.
		$this->stored[$notice->getUuid()]->setExpiresAt(null);

		try {
			$service->publish('karin', $notice->getUuid());
			$this->fail('A notice without an end time was published.');
		} catch (InvalidArgumentException $e) {
			$this->assertSame('A notice needs an end time', $e->getMessage());
			$this->assertSame('draft', $this->stored[$notice->getUuid()]->getStatus());
		}

		$service->update('karin', $notice->getUuid(), ['level' => 'warning', 'dismissible' => false, 'expiresAt' => '2026-11-14T12:00:00+00:00']);
		$published = $service->publish('karin', $notice->getUuid());

		$this->assertSame('warning', $published->getLevel());
		$this->assertSame(0, $published->getDismissible());
		$this->assertCount(1, $service->visibleTo('pieter'));
		$this->assertSame([], $service->visibleTo('karin'));

		$this->expectException(InvalidArgumentException::class);
		$service->update('karin', $notice->getUuid(), ['expiresAt' => null]);
	}//end testANoticeNeedsAnEndTime()

	/**
	 * Invalid input is refused with a message.
	 *
	 * @return void
	 */
	public function testInvalidInputIsRefused(): void {
		$service = $this->service();
		$cases = [
			[[], 'A title of 1 to 255 characters is required'],
			[['title' => '  '], 'A title of 1 to 255 characters is required'],
			[['title' => 'x', 'kind' => 'poster'], 'kind must be news or notice'],
			[['title' => 'x', 'level' => 'red'], 'level must be info or warning'],
			[['title' => 'x', 'targetGroups' => 'Medewerkers'], 'targetGroups must be a list of group ids'],
			[['title' => 'x', 'publishAt' => 'tomorrow-ish'], 'publishAt must be an ISO 8601 date'],
			[['title' => 'x', 'category' => str_repeat('c', 65)], 'A category of 1 to 64 characters is required'],
		];
		foreach ($cases as [$input, $message]) {
			try {
				$service->create('karin', $input + ['expiresAt' => self::UNTIL]);
				$this->fail('Accepted ' . json_encode($input));
			} catch (InvalidArgumentException $e) {
				$this->assertSame($message, $e->getMessage());
			}
		}

		$this->assertSame([], $this->stored);
	}//end testInvalidInputIsRefused()

	/**
	 * The reach of target groups counts each person once.
	 *
	 * @return void
	 */
	public function testReachCountsEachPersonOnce(): void {
		$service = $this->service();

		$this->assertSame(2, $service->reach(['Medewerkers', 'Burgerzaken']));
		$this->assertSame(0, $service->reach(['Bestaat-niet']));
	}//end testReachCountsEachPersonOnce()

	/**
	 * Deleting needs the author or an administrator; afterwards it is gone.
	 *
	 * @return void
	 */
	public function testDelete(): void {
		$service = $this->service();
		$news = $service->create('karin', ['title' => 'Weg ermee', 'expiresAt' => self::UNTIL]);
		$service->publish('karin', $news->getUuid());

		try {
			$service->delete('pieter', $news->getUuid());
			$this->fail('A reader deleted an announcement.');
		} catch (ForbiddenException) {
			$this->assertArrayHasKey($news->getUuid(), $this->stored);
		}

		$service->delete('karin', $news->getUuid());
		$this->assertSame([], $this->stored);
	}//end testDelete()
	/**
	 * D5: publishing hands the published announcement to the follow notifier,
	 * which tells followers at once when its publish time has come.
	 *
	 * @return void
	 */
	public function testPublishingHandsTheAnnouncementToTheFollowNotifier(): void {
		$notifier = $this->createMock(AnnouncementFollowNotifier::class);
		$notifier->expects($this->once())->method('notify')->with(
			$this->callback(static fn (Announcement $announcement): bool => $announcement->getStatus() === 'published' && $announcement->getTitle() === 'Nieuwe privacyverklaring')
		)->willReturn(1);
		$service = $this->service(notifier: $notifier);

		$news = $service->create(userId: 'karin', input: ['title' => 'Nieuwe privacyverklaring', 'category' => 'Privacy', 'expiresAt' => self::UNTIL]);
		$service->publish(userId: 'karin', uuid: $news->getUuid());
	}//end testPublishingHandsTheAnnouncementToTheFollowNotifier()
	/**
	 * D4 "Preview as": targeting reaches a member of a target group, not an
	 * outsider, everyone when no group is set, and never an unknown account.
	 *
	 * @return void
	 */
	public function testPreviewAsTellsWhetherTheTargetingReachesOnePerson(): void {
		$service = $this->service();
		$memberOf = array_key_first(array_filter($this->groupsOf, static fn (array $groups): bool => $groups !== []));
		$group = $this->groupsOf[$memberOf][0];

		$this->assertTrue($service->reachesUser([$group], $memberOf));
		$this->assertFalse($service->reachesUser(['niemand-zit-hier'], $memberOf));
		$this->assertTrue($service->reachesUser([], $memberOf));
		$this->assertFalse($service->reachesUser([], 'onbekend'));
	}//end testPreviewAsTellsWhetherTheTargetingReachesOnePerson()
	/**
	 * A new announcement needs a "Show until", after its publish time; the request is refused (HTTP 400) otherwise.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-announcement-show-until/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
	 */
	public function testANewAnnouncementNeedsAnEndTimeAfterItsPublishTime(): void {
		$service = $this->service();
		$cases = [
			[['title' => 'Zonder einde'], 'expiresAt is required: an announcement needs a "Show until" end time'],
			[['title' => 'Leeg einde', 'expiresAt' => ''], 'expiresAt is required: an announcement needs a "Show until" end time'],
			[
				['title' => 'Verkeerd om', 'publishAt' => '2026-11-16T08:00:00+00:00', 'expiresAt' => '2026-11-15T17:00:00+00:00'],
				'The end time must be after the publish time',
			],
			[['title' => 'Even lang', 'publishAt' => self::UNTIL, 'expiresAt' => self::UNTIL], 'The end time must be after the publish time'],
		];
		foreach ($cases as [$input, $message]) {
			try {
				$service->create(userId: 'karin', input: $input);
				$this->fail(message: 'Accepted ' . json_encode($input));
			} catch (InvalidArgumentException $e) {
				$this->assertSame(expected: $message, actual: $e->getMessage());
			}
		}

		$this->assertSame(expected: [], actual: $this->stored);
		$created = $service->create(userId: 'karin', input: ['title' => 'Met einde', 'expiresAt' => self::UNTIL]);
		$this->assertSame(expected: self::UNTIL, actual: $created->jsonSerialize()['expiresAt']);
	}//end testANewAnnouncementNeedsAnEndTimeAfterItsPublishTime()

	/**
	 * An announcement stored before the end time was required keeps showing and can be edited, but an end time once
	 * set cannot be cleared, and a new publish time must lie before it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-announcement-show-until/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
	 */
	public function testAnAnnouncementStoredWithoutAnEndTimeKeepsShowing(): void {
		$service = $this->service();
		$legacy = $service->create(userId: 'karin', input: ['title' => 'Van voor de regel', 'expiresAt' => self::UNTIL]);
		$uuid = $legacy->getUuid();
		$service->publish(userId: 'karin', uuid: $uuid);
		$this->stored[$uuid]->setExpiresAt(null);

		$this->assertCount(expectedCount: 1, haystack: $service->visibleTo(userId: 'pieter'));
		$edited = $service->update(userId: 'karin', uuid: $uuid, input: ['title' => 'Nieuwe titel', 'publishAt' => '2026-11-13T08:00:00+00:00']);
		$this->assertSame(expected: 'Nieuwe titel', actual: $edited->getTitle());
		$this->assertNull(actual: $this->stored[$uuid]->getExpiresAt());
		$this->assertCount(expectedCount: 1, haystack: $service->visibleTo(userId: 'pieter'));

		try {
			$service->update(userId: 'karin', uuid: $uuid, input: ['expiresAt' => null]);
			$this->fail(message: 'An end time of null was accepted.');
		} catch (InvalidArgumentException $e) {
			$this->assertSame(expected: 'expiresAt is required: an announcement needs a "Show until" end time', actual: $e->getMessage());
		}

		$service->update(userId: 'karin', uuid: $uuid, input: ['expiresAt' => self::UNTIL]);

		try {
			$service->update(userId: 'karin', uuid: $uuid, input: ['publishAt' => '2026-11-21T08:00:00+00:00']);
			$this->fail(message: 'A publish time after the end time was accepted.');
		} catch (InvalidArgumentException $e) {
			$this->assertSame(expected: 'The end time must be after the publish time', actual: $e->getMessage());
		}
	}//end testAnAnnouncementStoredWithoutAnEndTimeKeepsShowing()

	/**
	 * Shown until 30 October 17:00, the announcement is gone at 17:01.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-announcement-show-until/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
	 */
	public function testTheAnnouncementDisappearsAfterItsEndTime(): void {
		$this->now = '2026-10-30T09:00:00+00:00';
		$service = $this->service();
		$news = $service->create(
			userId: 'karin',
			input: ['title' => 'Inloopspreekuur privacy', 'targetGroups' => ['Medewerkers'], 'expiresAt' => '2026-10-30T17:00:00+00:00']
		);
		$service->publish(userId: 'karin', uuid: $news->getUuid());

		$this->now = '2026-10-30T16:59:00+00:00';
		$this->assertCount(expectedCount: 1, haystack: $service->visibleTo(userId: 'pieter'));

		$this->now = '2026-10-30T17:01:00+00:00';
		$this->assertSame(expected: [], actual: $service->visibleTo(userId: 'pieter'));
	}//end testTheAnnouncementDisappearsAfterItsEndTime()

	/**
	 * An author without a Nextcloud language writes in the fallback language.
	 *
	 * @return void
	 */
	public function testAnAuthorWithoutALanguageWritesInTheFallback(): void {
		$l10n = $this->createMock(IFactory::class);
		$l10n->method('getUserLanguage')->willReturn('');

		$created = $this->service(l10n: $l10n)->create(userId: 'karin', input: ['title' => 'Onderhoud', 'expiresAt' => self::UNTIL]);

		$this->assertSame(expected: 'en', actual: $created->getLanguage());
	}//end testAnAuthorWithoutALanguageWritesInTheFallback()

	/**
	 * When the user total cannot be counted, news for everyone reaches nobody countable.
	 *
	 * @return void
	 */
	public function testReachOfEveryoneWithoutAUserTotalIsZero(): void {
		$this->assertSame(expected: 0, actual: $this->service(userTotal: false)->reach(groups: []));
		$this->assertSame(expected: 4, actual: $this->service()->reach(groups: []));
	}//end testReachOfEveryoneWithoutAUserTotalIsZero()

	/**
	 * A draft that ends before it starts is not published.
	 *
	 * @return void
	 */
	public function testADraftEndingBeforeItStartsIsNotPublished(): void {
		$service = $this->service();
		$draft   = $service->create(userId: 'karin', input: ['title' => 'Verhuizing', 'expiresAt' => self::UNTIL]);
		$this->stored[$draft->getUuid()]->setPublishAt(new DateTime('2026-11-25T09:00:00+00:00'));

		try {
			$service->publish('karin', $draft->getUuid());
			$this->fail('A draft that ends before it starts was published.');
		} catch (InvalidArgumentException $e) {
			$this->assertSame('The end time must be after the publish time', $e->getMessage());
			$this->assertSame('draft', $this->stored[$draft->getUuid()]->getStatus());
		}
	}//end testADraftEndingBeforeItStartsIsNotPublished()
}//end class

<?php

/**
 * AnnouncementPeopleTest: reach and author language
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-authors-preview-before-publishing-req-ann-004
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\AnnouncementPeople;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for AnnouncementPeople.
 */
#[CoversClass(\OCA\LaunchPad\Service\AnnouncementPeople::class)]
#[UsesClass(\OCA\LaunchPad\Support\AnnouncementTexts::class)]
#[UsesClass(\OCA\LaunchPad\Support\WidgetTexts::class)]
class AnnouncementPeopleTest extends TestCase {

	/**
	 * @param array<string, list<string>> $groups Members by group id.
	 */
	private function people(array $groups = [], int|false $total = 4, ?string $language = null): AnnouncementPeople {
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('get')->willReturnCallback(function (string $id) use ($groups): ?IGroup {
			if (isset($groups[$id]) === false) {
				return null;
			}

			$group = $this->createMock(IGroup::class);
			$group->method('getUsers')->willReturn(array_map(function (string $uid): IUser {
				$user = $this->createMock(IUser::class);
				$user->method('getUID')->willReturn($uid);

				return $user;
			}, $groups[$id]));

			return $group;
		});

		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('countUsersTotal')->willReturn($total);
		$userManager->method('userExists')->willReturnCallback(static fn (string $uid): bool => $uid !== 'ghost');
		$userManager->method('get')->willReturnCallback(fn (string $uid): ?IUser => $uid === 'ghost' ? null : $this->createMock(IUser::class));

		$userGroups = $this->createMock(AdminTemplateService::class);
		$userGroups->method('getUserGroupIdsFor')->willReturn(['Medewerkers']);

		$factory = null;
		if ($language !== null) {
			$factory = $this->createMock(IFactory::class);
			$factory->method('getUserLanguage')->willReturn($language);
		}

		return new AnnouncementPeople($groupManager, $userManager, $userGroups, $factory);
	}

	public function testNoGroupsReachEveryone(): void {
		$this->assertSame(4, $this->people()->reach([]));
		$this->assertSame(0, $this->people(total: false)->reach([]));
	}

	public function testGroupsReachEachPersonOnce(): void {
		$people = $this->people(['a' => ['x', 'y'], 'b' => ['y', 'z']]);

		$this->assertSame(3, $people->reach(['a', 'b', 'unknown']));
	}

	public function testReachesAUserInATargetGroupOrWithoutTargets(): void {
		$people = $this->people();

		$this->assertTrue($people->reachesUser([], 'sanne'));
		$this->assertTrue($people->reachesUser(['Medewerkers'], 'sanne'));
		$this->assertFalse($people->reachesUser(['Burgerzaken'], 'sanne'));
		$this->assertFalse($people->reachesUser([], 'ghost'));
	}

	public function testAuthorLanguageIsTheBaseOfTheirNextcloudLanguage(): void {
		$this->assertSame('nl', $this->people(language: 'nl_NL')->authorLanguage('karin'));
	}

	public function testAuthorLanguageFallsBackWithoutAFactoryUserOrCode(): void {
		$fallback = \OCA\LaunchPad\Support\AnnouncementTexts::FALLBACK_LANGUAGE;

		$this->assertSame($fallback, $this->people()->authorLanguage('karin'));
		$this->assertSame($fallback, $this->people(language: 'nl_NL')->authorLanguage('ghost'));
		$this->assertSame($fallback, $this->people(language: '')->authorLanguage('karin'));
	}
}

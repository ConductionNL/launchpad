<?php

/**
 * ActivityPublisher Test
 *
 * The dashboard deep link and the global fan-out that leaves out the
 * actor of a row that does not tell its actor (REQ-ACT-008).
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Activity
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Activity;

use OCA\LaunchPad\Activity\ActivityPublisher;
use OCA\LaunchPad\Activity\ActivityRow;
use OCA\LaunchPad\Activity\ActivitySubject;
use OCA\LaunchPad\Activity\DebounceHelper;
use OCA\LaunchPad\Activity\Extension;
use OCA\LaunchPad\Activity\PublisherTools;
use OCP\Activity\IEvent;
use OCP\Activity\IManager;
use OCP\IGroupManager;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\LaunchPad\Activity\ActivityPublisher::class)]
#[UsesClass(\OCA\LaunchPad\Activity\DebounceHelper::class)]
#[UsesClass(\OCA\LaunchPad\Activity\ActivityRow::class)]
#[UsesClass(\OCA\LaunchPad\Activity\ActivitySubject::class)]
#[UsesClass(\OCA\LaunchPad\Activity\PublisherTools::class)]
class ActivityPublisherTest extends TestCase {

	/**
	 * A publisher over the given collaborators.
	 *
	 * @param IManager           $manager      The activity manager.
	 * @param IUserManager       $users        The user manager.
	 * @param IURLGenerator|null $urlGenerator The URL generator, if any.
	 *
	 * @return ActivityPublisher
	 */
	private function publisher(IManager $manager, IUserManager $users, ?IURLGenerator $urlGenerator = null): ActivityPublisher {
		return new ActivityPublisher(
			manager: $manager,
			groupManager: $this->createMock(IGroupManager::class),
			userManager: $users,
			tools: new PublisherTools(
				debounce: new DebounceHelper(clock: static fn (): int => 1000),
				logger: $this->createMock(LoggerInterface::class),
				urlGenerator: $urlGenerator
			)
		);
	}//end publisher()

	/**
	 * The link is empty without a URL generator or a uuid, and otherwise
	 * opens the page on the dashboard.
	 *
	 * @return void
	 */
	public function testDashboardLink(): void {
		$manager = $this->createMock(IManager::class);
		$users = $this->createMock(IUserManager::class);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->expects($this->once())
			->method('linkToRouteAbsolute')
			->with('launchpad.page.index')
			->willReturn('https://nc.example/apps/launchpad/');

		$this->assertSame('', $this->publisher(manager: $manager, users: $users)->dashboardLink(uuid: 'uuid-1'));
		$withUrls = $this->publisher(manager: $manager, users: $users, urlGenerator: $urls);
		$this->assertSame('', $withUrls->dashboardLink(uuid: ''));
		$this->assertSame('https://nc.example/apps/launchpad/?dashboard=a+b', $withUrls->dashboardLink(uuid: 'a b'));
	}//end testDashboardLink()

	/**
	 * A global row that does not tell its actor reaches everyone else.
	 *
	 * @return void
	 */
	public function testGlobalFanOutWithoutActorSkipsTheActor(): void {
		if (function_exists('apcu_clear_cache') === true) {
			apcu_clear_cache();
		}

		$affected = [];
		$manager = $this->createMock(IManager::class);
		$manager->method('generateEvent')->willReturnCallback(static fn (): IEvent => new RecordingEvent());
		$manager->method('publish')->willReturnCallback(
			static function (IEvent $event) use (&$affected): void {
				$affected[] = $event->getAffectedUser();
			}
		);
		$users = $this->createMock(IUserManager::class);
		$users->method('callForAllUsers')->willReturnCallback(
			function (callable $callback): void {
				foreach (['alice', 'bob', 'carol'] as $uid) {
					$user = $this->createMock(IUser::class);
					$user->method('getUID')->willReturn($uid);
					$callback($user);
				}
			}
		);
		$row = (new ActivityRow(
			type: Extension::EVENT_PUBLISHED,
			actorUserId: 'bob',
			dashboard: new ActivitySubject(uuid: 'uuid-skip-actor', name: 'Home', link: '')
		))->withoutActor();

		$count = $this->publisher(manager: $manager, users: $users)->publishGlobal(row: $row);

		$this->assertSame(2, $count);
		$this->assertSame(['alice', 'carol'], $affected);
	}//end testGlobalFanOutWithoutActorSkipsTheActor()
}//end class

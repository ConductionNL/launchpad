<?php

/**
 * DashboardPublicationServiceTest
 *
 * Publication is a version (REQ-PUB-001..005): publish, take offline,
 * schedule, cancel, the go-live and take-down moments, publish on save
 * without readers, and the payload fields. The version and dashboard rows
 * live in memory; the mappers are doubles over them.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-exactly-one-version-of-a-dashboard-is-published-req-pub-001
 */

declare(strict_types=1);

namespace Unit\Service;

use DateTime;
use Exception;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardVersion;
use OCA\LaunchPad\Db\DashboardVersionMapper;
use OCA\LaunchPad\Service\DashboardAudience;
use OCA\LaunchPad\Service\DashboardPublicationGuard;
use OCA\LaunchPad\Service\DashboardPublicationService;
use OCA\LaunchPad\Service\DashboardService;
use OCA\LaunchPad\Service\DashboardVersionService;
use OCA\LaunchPad\Service\PublicationPayload;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IGroupManager;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

/**
 * The publication transitions over in-memory versions.
 */
class DashboardPublicationServiceTest extends TestCase {

	/**
	 * Versions by id.
	 *
	 * @var array<int, DashboardVersion>
	 */
	private array $rows = [];

	/**
	 * How many times the dashboard row was written.
	 *
	 * @var int
	 */
	private int $dashboardWrites = 0;

	/**
	 * Whether the dashboard has readers.
	 *
	 * @var bool
	 */
	private bool $readers = true;

	/**
	 * Versions written because the dashboard had none.
	 *
	 * @var int
	 */
	private int $captured = 0;

	/**
	 * Whether a first version cannot be written (no UUID to key it to).
	 *
	 * @var bool
	 */
	private bool $captureNothing = false;

	/**
	 * The dashboards the mapper names as having a scheduled version.
	 *
	 * @var list<Dashboard>
	 */
	private array $withScheduled = [];

	/**
	 * A dashboard owned by femke.
	 *
	 * @return Dashboard
	 */
	private static function dashboard(): Dashboard {
		$d = new Dashboard();
		$d->setId(1);
		$d->setUuid('intranet');
		$d->setUserId('femke');
		$d->setPublicationStatus(Dashboard::STATUS_DRAFT);
		return $d;
	}//end dashboard()

	/**
	 * Store a version.
	 *
	 * @param int $number Its number, also its id.
	 *
	 * @return DashboardVersion
	 */
	private function version(int $number): DashboardVersion {
		$v = new DashboardVersion();
		$v->setId($number);
		$v->setDashboardUuid('intranet');
		$v->setVersionNumber($number);
		$v->setCreatedBy('pieter');
		$v->setCreatedAt('2026-10-0' . min($number, 9) . ' 10:00:00');
		$this->rows[$number] = $v;
		return $v;
	}//end version()

	/**
	 * The service over the in-memory rows.
	 *
	 * @return DashboardPublicationService
	 */
	private function service(): DashboardPublicationService {
		$versions = $this->createMock(originalClassName: DashboardVersionMapper::class);
		$versions->method('findById')->willReturnCallback(function (int $id): DashboardVersion {
			if (isset($this->rows[$id]) === false) {
				throw new DoesNotExistException('gone');
			}

			return $this->rows[$id];
		});
		$versions->method('findLatestByDashboard')->willReturnCallback(function (): array {
			krsort($this->rows);
			return array_slice(array_values($this->rows), 0, 1);
		});
		$versions->method('update')->willReturnArgument(0);

		$dashboards = $this->createMock(originalClassName: DashboardMapper::class);
		$dashboards->method('findWithScheduledVersion')->willReturnCallback(fn (): array => $this->withScheduled);
		$dashboards->method('update')->willReturnCallback(function (Dashboard $d): Dashboard {
			$this->dashboardWrites++;
			return $d;
		});

		$versioning = $this->createMock(originalClassName: DashboardVersionService::class);
		$versioning->method('captureSnapshot')->willReturnCallback(function (): ?DashboardVersion {
			if ($this->captureNothing === true) {
				return null;
			}

			$this->captured++;
			return $this->version(number: 1);
		});

		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $userId): bool => $userId === 'admin');

		$audience = $this->createMock(originalClassName: DashboardAudience::class);
		$audience->method('hasReaders')->willReturnCallback(fn (): bool => $this->readers);

		$users = $this->createMock(originalClassName: IUserManager::class);
		$names = ['femke' => 'Femke de Wit', 'pieter' => 'Pieter Jansen'];
		$users->method('getDisplayName')->willReturnCallback(static fn (string $uid): ?string => $names[$uid] ?? null);

		return new DashboardPublicationService(
			dashboards: $dashboards,
			versions: $versions,
			versioning: $versioning,
			guard: new DashboardPublicationGuard(groupManager: $groups),
			audience: $audience,
			payload: new PublicationPayload(users: $users)
		);
	}//end service()

	/**
	 * Publishing points at the draft, stamps it, and is idempotent.
	 *
	 * @return void
	 */
	public function testPublishingPointsAtTheDraft(): void {
		$this->version(number: 14);
		$this->version(number: 15);
		$d = self::dashboard();
		$d->setPublishedVersionId(14);
		$service = $this->service();

		$service->publish(dashboard: $d, userId: 'femke');

		$this->assertSame(expected: 15, actual: $d->getPublishedVersionId());
		$this->assertSame(expected: 'femke', actual: $this->rows[15]->getPublishedBy());
		$this->assertNotNull(actual: $this->rows[15]->getPublishedAt());
		$this->assertSame(expected: Dashboard::STATUS_PUBLISHED, actual: $d->getPublicationStatus());

		$stamp = $this->rows[15]->getPublishedAt();
		$service->publish(dashboard: $d, userId: 'admin');
		$this->assertSame(expected: 'femke', actual: $this->rows[15]->getPublishedBy());
		$this->assertSame(expected: $stamp, actual: $this->rows[15]->getPublishedAt());
	}//end testPublishingPointsAtTheDraft()

	/**
	 * A dashboard without versions gets one before it is published.
	 *
	 * @return void
	 */
	public function testPublishingWithoutVersionsWritesOne(): void {
		$d = self::dashboard();
		$this->service()->publish(dashboard: $d, userId: 'femke', unpublishAt: '2099-01-01 00:00:00');

		$this->assertSame(expected: 1, actual: $this->captured);
		$this->assertSame(expected: 1, actual: $d->getPublishedVersionId());
		$this->assertSame(expected: '2099-01-01 00:00:00', actual: $d->getUnpublishAt());
	}//end testPublishingWithoutVersionsWritesOne()

	/**
	 * Taking offline clears the published version and the schedule; the history stays.
	 *
	 * @return void
	 */
	public function testTakingOfflineKeepsTheHistory(): void {
		$this->version(number: 14)->setPublishedAt('2026-10-02 15:00:00');
		$this->version(number: 15)->setPublishAt('2099-10-12 06:00:00');
		$d = self::dashboard();
		$d->setPublishedVersionId(14);
		$d->setScheduledVersionId(15);

		$this->service()->unpublish(dashboard: $d);

		$this->assertNull(actual: $d->getPublishedVersionId());
		$this->assertNull(actual: $d->getScheduledVersionId());
		$this->assertNull(actual: $this->rows[15]->getPublishAt());
		$this->assertSame(expected: '2026-10-02 15:00:00', actual: $this->rows[14]->getPublishedAt());
		$this->assertSame(expected: Dashboard::STATUS_DRAFT, actual: $d->getPublicationStatus());
	}//end testTakingOfflineKeepsTheHistory()

	/**
	 * Taking a draft offline that has nothing live or scheduled changes nothing.
	 *
	 * @return void
	 */
	public function testTakingADraftOfflineChangesNothing(): void {
		$this->version(number: 14);
		$d = self::dashboard();
		$d->setUpdatedAt('2026-10-02 15:00:00');

		$this->service()->unpublish(dashboard: $d);

		$this->assertSame(expected: 0, actual: $this->dashboardWrites);
		$this->assertSame(expected: '2026-10-02 15:00:00', actual: $d->getUpdatedAt());
		$this->assertSame(expected: Dashboard::STATUS_DRAFT, actual: $d->getPublicationStatus());
	}//end testTakingADraftOfflineChangesNothing()

	/**
	 * Only one scheduled version: scheduling again moves the pointer and clears the old moment.
	 *
	 * @return void
	 */
	public function testOnlyOneScheduledVersion(): void {
		$this->version(number: 14);
		$this->version(number: 15);
		$d = self::dashboard();
		$d->setPublishedVersionId(14);
		$service = $this->service();
		$service->schedule(dashboard: $d, userId: 'femke', publishAt: '2099-10-12 06:00:00', unpublishAt: null);
		$this->assertSame(expected: 15, actual: $d->getScheduledVersionId());
		$this->assertSame(expected: Dashboard::STATUS_PUBLISHED, actual: $d->getPublicationStatus());

		$this->version(number: 16);
		$service->schedule(dashboard: $d, userId: 'femke', publishAt: '2099-10-13 06:00:00', unpublishAt: '2099-11-01 00:00:00');

		$this->assertSame(expected: 16, actual: $d->getScheduledVersionId());
		$this->assertNull(actual: $this->rows[15]->getPublishAt());
		$this->assertSame(expected: '2099-10-13 06:00:00', actual: $this->rows[16]->getPublishAt());
		$this->assertSame(expected: '2099-11-01 00:00:00', actual: $this->rows[16]->getUnpublishAt());
		$this->assertSame(expected: 14, actual: $d->getPublishedVersionId());
	}//end testOnlyOneScheduledVersion()

	/**
	 * A take-down time alone goes on the live version.
	 *
	 * @return void
	 */
	public function testATakeDownAloneGoesOnTheLiveVersion(): void {
		$this->version(number: 14);
		$d = self::dashboard();
		$d->setPublishedVersionId(14);
		$this->service()->schedule(dashboard: $d, userId: 'femke', publishAt: null, unpublishAt: '2099-01-01 00:00:00');

		$this->assertSame(expected: '2099-01-01 00:00:00', actual: $this->rows[14]->getUnpublishAt());
		$this->assertSame(expected: '2099-01-01 00:00:00', actual: $d->getUnpublishAt());
		$this->assertNull(actual: $d->getScheduledVersionId());
	}//end testATakeDownAloneGoesOnTheLiveVersion()

	/**
	 * Cancelling the schedule keeps the draft and the published version.
	 *
	 * @return void
	 */
	public function testCancellingTheSchedule(): void {
		$this->version(number: 14);
		$this->version(number: 15)->setPublishAt('2099-10-12 06:00:00');
		$d = self::dashboard();
		$d->setPublishedVersionId(14);
		$d->setScheduledVersionId(15);

		$this->service()->cancelSchedule(dashboard: $d);

		$this->assertNull(actual: $d->getScheduledVersionId());
		$this->assertNull(actual: $this->rows[15]->getPublishAt());
		$this->assertSame(expected: 14, actual: $d->getPublishedVersionId());
	}//end testCancellingTheSchedule()

	/**
	 * The go-live passes: the scheduled version becomes the published one; before it nothing changes.
	 *
	 * @return void
	 */
	public function testTheGoLiveMomentPasses(): void {
		$this->version(number: 14);
		$this->version(number: 15)->setPublishAt('2026-10-12 06:00:00');
		$d = self::dashboard();
		$d->setPublishedVersionId(14);
		$d->setScheduledVersionId(15);
		$service = $this->service();

		$this->assertFalse(condition: $service->materialise(dashboard: $d, now: new DateTime('2026-10-11 23:00:00')));
		$this->assertSame(expected: 14, actual: $d->getPublishedVersionId());
		$this->assertSame(expected: 0, actual: $this->dashboardWrites);

		$this->assertTrue(condition: $service->materialise(dashboard: $d, now: new DateTime('2026-10-12 06:05:00')));
		$this->assertSame(expected: 15, actual: $d->getPublishedVersionId());
		$this->assertNull(actual: $d->getScheduledVersionId());
		$this->assertSame(expected: '2026-10-12 06:00:00', actual: $this->rows[15]->getPublishedAt());
		$this->assertNull(actual: $this->rows[15]->getPublishAt());
	}//end testTheGoLiveMomentPasses()

	/**
	 * The take-down passes: nothing is published and nothing older comes back.
	 *
	 * @return void
	 */
	public function testTheTakeDownMomentPasses(): void {
		$this->version(number: 13);
		$this->version(number: 14)->setUnpublishAt('2026-10-01 17:00:00');
		$d = self::dashboard();
		$d->setPublishedVersionId(14);

		$this->service()->materialise(dashboard: $d, now: new DateTime('2026-10-02 08:00:00'));

		$this->assertNull(actual: $d->getPublishedVersionId());
		$this->assertSame(expected: Dashboard::STATUS_DRAFT, actual: $d->getPublicationStatus());
	}//end testTheTakeDownMomentPasses()

	/**
	 * A save without readers publishes; with readers it stays a draft unless asked.
	 *
	 * @return void
	 */
	public function testASaveWithoutReadersPublishes(): void {
		$this->version(number: 3);
		$d = self::dashboard();
		$d->setPublishedVersionId(3);
		$version = $this->version(number: 4);

		$this->readers = false;
		$this->service()->afterSave(dashboard: $d, version: $version, userId: 'femke', publish: false);
		$this->assertSame(expected: 4, actual: $d->getPublishedVersionId());

		$this->readers = true;
		$next = $this->version(number: 5);
		$this->service()->afterSave(dashboard: $d, version: $next, userId: 'femke', publish: false);
		$this->assertSame(expected: 4, actual: $d->getPublishedVersionId());

		$this->service()->afterSave(dashboard: $d, version: $next, userId: 'femke', publish: true);
		$this->assertSame(expected: 5, actual: $d->getPublishedVersionId());
	}//end testASaveWithoutReadersPublishes()

	/**
	 * The payload names the published version, the draft, who can publish, and the owner.
	 *
	 * @return void
	 */
	public function testThePayloadDescribesTheVersions(): void {
		$this->version(number: 14)->setPublishedAt('2026-10-02 15:00:00');
		$this->version(number: 15);
		$d = self::dashboard();
		$d->setPublishedVersionId(14);
		$service = $this->service();

		$owner = $service->describe(dashboard: $d, viewerId: 'femke');
		$this->assertSame(expected: 'published', actual: $owner['publicationStatus']);
		$this->assertSame(expected: 14, actual: $owner['publishedVersion']['versionNumber']);
		$this->assertSame(expected: 15, actual: $owner['draftVersion']['versionNumber']);
		$this->assertSame(expected: 'Pieter Jansen', actual: $owner['draftVersion']['createdByName']);
		$this->assertNull(actual: $owner['scheduledVersion']);
		$this->assertTrue(condition: $owner['hasDraft']);
		$this->assertTrue(condition: $owner['canPublish']);
		$this->assertSame(expected: 'Femke de Wit', actual: $owner['ownerDisplayName']);

		$member = $service->describe(dashboard: $d, viewerId: 'pieter');
		$this->assertFalse(condition: $member['canPublish']);
		$this->assertTrue(condition: $service->describe(dashboard: $d, viewerId: 'admin')['canPublish']);

		$this->readers = false;
		$this->assertFalse(condition: $service->describe(dashboard: $d, viewerId: 'femke')['hasDraft']);
	}//end testThePayloadDescribesTheVersions()

	/**
	 * The newest version that is published is no draft; a pruned pointer reads as nothing.
	 *
	 * @return void
	 */
	public function testNoDraftWhenTheNewestIsPublished(): void {
		$this->version(number: 15);
		$d = self::dashboard();
		$d->setPublishedVersionId(15);
		$d->setScheduledVersionId(99);

		$described = $this->service()->describe(dashboard: $d, viewerId: 'femke');

		$this->assertNull(actual: $described['draftVersion']);
		$this->assertFalse(condition: $described['hasDraft']);
		$this->assertNull(actual: $described['scheduledVersion']);
	}//end testNoDraftWhenTheNewestIsPublished()

	/**
	 * The guard refuses a member and an empty actor before anything is written.
	 *
	 * @return void
	 */
	public function testTheGuardRefusesAMember(): void {
		$guard = $this->service()->guard;
		$guard->assertMayPublish(dashboard: self::dashboard(), actorUserId: 'femke');
		$this->assertFalse(condition: $guard->mayPublish(dashboard: self::dashboard(), actorUserId: ''));

		$this->expectException(exception: Exception::class);
		$this->expectExceptionMessage(message: DashboardService::ERR_FORBIDDEN_NOT_OWNER_OR_ADMIN);
		$guard->assertMayPublish(dashboard: self::dashboard(), actorUserId: 'pieter');
	}//end testTheGuardRefusesAMember()

	/**
	 * Without a version and without a way to write one, publishing and
	 * scheduling leave the dashboard as it was.
	 *
	 * @return void
	 */
	public function testWithoutAnyVersionNothingIsPublishedOrScheduled(): void {
		$this->captureNothing = true;
		$d       = self::dashboard();
		$service = $this->service();

		$this->assertSame(expected: $d, actual: $service->publish(dashboard: $d, userId: 'femke'));
		$this->assertSame(expected: $d, actual: $service->schedule(dashboard: $d, userId: 'femke', publishAt: '2099-10-12 06:00:00', unpublishAt: null));
		$this->assertNull(actual: $d->getPublishedVersionId());
		$this->assertNull(actual: $d->getScheduledVersionId());
		$this->assertSame(expected: 0, actual: $this->dashboardWrites);
	}//end testWithoutAnyVersionNothingIsPublishedOrScheduled()

	/**
	 * A first publication scheduled while nothing is live carries its times on the dashboard.
	 *
	 * @return void
	 */
	public function testAFirstScheduledPublicationCarriesItsTimes(): void {
		$this->version(number: 15);
		$d = self::dashboard();

		$this->service()->schedule(dashboard: $d, userId: 'femke', publishAt: '2099-10-12 06:00:00', unpublishAt: '2099-12-31 00:00:00');

		$this->assertSame(expected: 15, actual: $d->getScheduledVersionId());
		$this->assertSame(expected: '2099-10-12 06:00:00', actual: $d->getPublishAt());
		$this->assertSame(expected: '2099-12-31 00:00:00', actual: $d->getUnpublishAt());
	}//end testAFirstScheduledPublicationCarriesItsTimes()

	/**
	 * The due run answers only the dashboards whose scheduled version went live.
	 *
	 * @return void
	 */
	public function testMaterialiseDueAnswersTheDashboardsThatWentLive(): void {
		$this->version(number: 15)->setPublishAt('2026-01-01 06:00:00');
		$this->version(number: 16)->setPublishAt('2099-01-01 06:00:00');
		$due = self::dashboard();
		$due->setScheduledVersionId(15);
		$later = self::dashboard();
		$later->setScheduledVersionId(16);
		$this->withScheduled = [$due, $later];

		$this->assertSame(expected: [$due], actual: $this->service()->materialiseDue());
		$this->assertSame(expected: 15, actual: $due->getPublishedVersionId());
		$this->assertSame(expected: 16, actual: $later->getScheduledVersionId());
	}//end testMaterialiseDueAnswersTheDashboardsThatWentLive()
}//end class

<?php

/**
 * MapPublicationOntoVersionsTest
 *
 * REQ-PUB-006: the upgrade gives every dashboard a version and maps the old
 * publication status onto the published or scheduled pointer, once.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Repair
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-upgrade-keeps-every-dashboard-as-readers-saw-it-req-pub-006
 */

declare(strict_types=1);

namespace Unit\Repair;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardVersion;
use OCA\LaunchPad\Db\DashboardVersionMapper;
use OCA\LaunchPad\Repair\MapPublicationOntoVersions;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\DashboardVersionService;
use OCA\LaunchPad\Service\VersionStores;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Published, scheduled, draft and version-less dashboards, and the marker.
 */
class MapPublicationOntoVersionsTest extends TestCase {

	/**
	 * Versions per dashboard uuid, newest first.
	 *
	 * @var array<string, array<int, DashboardVersion>>
	 */
	private array $stored = [];

	/**
	 * The versions written by the step: [uuid, createdBy, note].
	 *
	 * @var array<int, array>
	 */
	private array $captured = [];

	/**
	 * The updated rows, as their ids.
	 *
	 * @var array<int, string>
	 */
	private array $updated = [];

	/**
	 * App config values.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * A dashboard row as the old columns hold it.
	 *
	 * @param string      $uuid   Its uuid.
	 * @param string      $status Its publication_status.
	 * @param string|null $at     Its publish_at / published_at.
	 *
	 * @return Dashboard The row.
	 */
	private static function dashboard(string $uuid, string $status, ?string $at=null): Dashboard {
		$d = new Dashboard();
		$d->setId(crc32($uuid) % 100000);
		$d->setUuid($uuid);
		$d->setUserId('jan');
		$d->setPublicationStatus($status);
		$d->setUpdatedAt('2026-11-01 08:00:00');
		$d->setUnpublishAt('2027-01-01 00:00:00');
		if ($status === Dashboard::STATUS_PUBLISHED) {
			$d->setPublishedAt($at);
		}

		if ($status === Dashboard::STATUS_SCHEDULED) {
			$d->setPublishAt($at);
		}

		return $d;
	}//end dashboard()

	/**
	 * A stored version.
	 *
	 * @param string $uuid   Dashboard uuid.
	 * @param int    $number Its number (also its id).
	 *
	 * @return DashboardVersion The row.
	 */
	private static function version(string $uuid, int $number): DashboardVersion {
		$v = new DashboardVersion();
		$v->setId($number);
		$v->setDashboardUuid($uuid);
		$v->setVersionNumber($number);
		return $v;
	}//end version()

	/**
	 * The step over the given dashboards.
	 *
	 * @param array<int, Dashboard> $dashboards The dashboards.
	 * @param bool                  $failRead   Whether reading the dashboards fails.
	 * @param array<int, int>       $broken     Dashboard ids whose row cannot be read.
	 *
	 * @return MapPublicationOntoVersions The step.
	 */
	private function step(array $dashboards, bool $failRead=false, array $broken=[]): MapPublicationOntoVersions {
		$byId = [];
		foreach ($dashboards as $d) {
			$byId[$d->getId()] = $d;
		}

		$rows = array_map(static fn (int $id): array => ['id' => (string)$id], array_merge(array_keys($byId), $broken));
		$result = $this->createMock(originalClassName: IResult::class);
		$result->method('fetchAll')->willReturn($rows);
		$qb = $this->createMock(originalClassName: IQueryBuilder::class);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('orderBy')->willReturnSelf();
		if ($failRead === true) {
			$qb->method('executeQuery')->willThrowException(new RuntimeException('db gone'));
		} else {
			$qb->method('executeQuery')->willReturn($result);
		}

		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		$mapper = $this->createMock(originalClassName: DashboardMapper::class);
		$mapper->method('find')->willReturnCallback(
			static fn (int $id): Dashboard => $byId[$id] ?? throw new RuntimeException('row ' . $id . ' unreadable')
		);

		$mapper->method('update')->willReturnCallback(function (Dashboard $d) {
			$this->updated[] = 'dashboard:' . $d->getUuid();
			return $d;
		});

		$versions = $this->createMock(originalClassName: DashboardVersionMapper::class);
		$versions->method('findLatestByDashboard')->willReturnCallback(
			fn (string $dashboardUuid, int $limit): array => array_slice($this->stored[$dashboardUuid] ?? [], 0, $limit)
		);
		$versions->method('update')->willReturnCallback(function (DashboardVersion $v) {
			$this->updated[] = 'version:' . $v->getId();
			return $v;
		});

		$versioning = $this->createMock(originalClassName: DashboardVersionService::class);
		$versioning->method('captureSnapshot')->willReturnCallback(
			function (Dashboard $dashboard, string $createdBy, array $options): DashboardVersion {
				$uuid = (string)$dashboard->getUuid();
				$next = (count($this->stored[$uuid] ?? []) + 100);
				$this->captured[] = [$uuid, $createdBy, $options['note'], $options['explicit']];
				$v = self::version(uuid: $uuid, number: $next);
				array_unshift($this->stored[$uuid], $v);
				return $v;
			}
		);

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default=''): string => $this->config[$key] ?? $default
		);
		$appConfig->method('setValueString')->willReturnCallback(function (string $app, string $key, string $value): bool {
			$this->config[$key] = $value;
			return true;
		});

		return new MapPublicationOntoVersions(
			stores: new VersionStores(
				versionMapper: $versions,
				dashboardMapper: $mapper,
				placementMapper: $this->createMock(originalClassName: WidgetPlacementMapper::class),
				db: $db
			),
			versioning: $versioning,
			appConfig: $appConfig,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end step()

	/**
	 * A published dashboard with versions gets a fresh version of its working
	 * copy as the published version, with the old moments on it.
	 *
	 * @return void
	 */
	public function testAPublishedDashboardPointsAtItsWorkingCopy(): void {
		$this->stored = ['intranet' => [self::version(uuid: 'intranet', number: 3), self::version(uuid: 'intranet', number: 2)]];
		$d = self::dashboard(uuid: 'intranet', status: Dashboard::STATUS_PUBLISHED, at: '2026-10-01 09:00:00');
		$this->step(dashboards: [$d])->run(output: $this->createMock(originalClassName: IOutput::class));

		$this->assertSame(expected: [['intranet', 'jan', 'Saved at upgrade', true]], actual: $this->captured);
		$published = $this->stored['intranet'][0];
		$this->assertSame(expected: $published->getId(), actual: $d->getPublishedVersionId());
		$this->assertNull(actual: $d->getScheduledVersionId());
		$this->assertSame(expected: '2026-10-01 09:00:00', actual: $published->getPublishedAt());
		$this->assertSame(expected: 'jan', actual: $published->getPublishedBy());
		$this->assertSame(expected: '2027-01-01 00:00:00', actual: $published->getUnpublishAt());
		$this->assertCount(expectedCount: 3, haystack: $this->stored['intranet'], message: 'no version is deleted');
	}//end testAPublishedDashboardPointsAtItsWorkingCopy()

	/**
	 * A published dashboard without published_at takes its updated_at.
	 *
	 * @return void
	 */
	public function testPublishedAtFallsBackToUpdatedAt(): void {
		$this->stored = ['x' => []];
		$d = self::dashboard(uuid: 'x', status: Dashboard::STATUS_PUBLISHED);
		$this->step(dashboards: [$d])->run(output: $this->createMock(originalClassName: IOutput::class));
		$this->assertSame(expected: '2026-11-01 08:00:00', actual: $this->stored['x'][0]->getPublishedAt());
	}//end testPublishedAtFallsBackToUpdatedAt()

	/**
	 * A scheduled dashboard points its scheduled pointer at the new version,
	 * with the old publish_at and unpublish_at on it.
	 *
	 * @return void
	 */
	public function testAScheduledDashboardKeepsItsMoment(): void {
		$this->stored = ['agenda' => [self::version(uuid: 'agenda', number: 1)]];
		$d = self::dashboard(uuid: 'agenda', status: Dashboard::STATUS_SCHEDULED, at: '2026-12-01 07:00:00');
		$this->step(dashboards: [$d])->run(output: $this->createMock(originalClassName: IOutput::class));

		$scheduled = $this->stored['agenda'][0];
		$this->assertNull(actual: $d->getPublishedVersionId());
		$this->assertSame(expected: $scheduled->getId(), actual: $d->getScheduledVersionId());
		$this->assertSame(expected: '2026-12-01 07:00:00', actual: $scheduled->getPublishAt());
		$this->assertSame(expected: '2027-01-01 00:00:00', actual: $scheduled->getUnpublishAt());
		$this->assertNull(actual: $scheduled->getPublishedAt());
	}//end testAScheduledDashboardKeepsItsMoment()

	/**
	 * A draft with versions is left alone; a draft without one gets one
	 * "Saved at upgrade" and no pointer.
	 *
	 * @return void
	 */
	public function testDraftsGetAVersionOnlyWhenTheyHaveNone(): void {
		$this->stored = ['kept' => [self::version(uuid: 'kept', number: 4)], 'bare' => []];
		$kept = self::dashboard(uuid: 'kept', status: Dashboard::STATUS_DRAFT);
		$bare = self::dashboard(uuid: 'bare', status: Dashboard::STATUS_DRAFT);
		$this->step(dashboards: [$kept, $bare])->run(output: $this->createMock(originalClassName: IOutput::class));

		$this->assertSame(expected: [['bare', 'jan', 'Saved at upgrade', true]], actual: $this->captured);
		$this->assertCount(expectedCount: 1, haystack: $this->stored['bare']);
		foreach ([$kept, $bare] as $d) {
			$this->assertNull(actual: $d->getPublishedVersionId());
			$this->assertNull(actual: $d->getScheduledVersionId());
		}

		$this->assertSame(expected: [], actual: $this->updated, message: 'a draft writes no pointer');
	}//end testDraftsGetAVersionOnlyWhenTheyHaveNone()

	/**
	 * The step runs once: the marker stops a second run, which would otherwise
	 * republish what was taken offline since.
	 *
	 * @return void
	 */
	public function testItRunsOnce(): void {
		$this->stored = ['intranet' => []];
		$d    = self::dashboard(uuid: 'intranet', status: Dashboard::STATUS_PUBLISHED);
		$step = $this->step(dashboards: [$d]);
		$step->run(output: $this->createMock(originalClassName: IOutput::class));
		$this->assertSame(expected: '1', actual: $this->config[MapPublicationOntoVersions::DONE_KEY]);
		$this->assertNotSame(expected: '', actual: $step->getName());

		$this->captured = [];
		$step->run(output: $this->createMock(originalClassName: IOutput::class));
		$this->assertSame(expected: [], actual: $this->captured);
	}//end testItRunsOnce()

	/**
	 * When the dashboards cannot be read the step warns and sets no marker.
	 *
	 * @return void
	 */
	public function testAFailedReadWarnsAndRunsAgainNextTime(): void {
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('warning');
		$this->step(dashboards: [], failRead: true)->run(output: $output);
		$this->assertArrayNotHasKey(key: MapPublicationOntoVersions::DONE_KEY, array: $this->config);
	}//end testAFailedReadWarnsAndRunsAgainNextTime()

	/**
	 * A dashboard without a uuid is skipped.
	 *
	 * @return void
	 */
	public function testADashboardWithoutUuidIsSkipped(): void {
		$d = self::dashboard(uuid: '', status: Dashboard::STATUS_PUBLISHED);
		$this->step(dashboards: [$d])->mapDashboard(dashboard: $d);
		$this->assertSame(expected: [], actual: $this->captured);
	}//end testADashboardWithoutUuidIsSkipped()

	/**
	 * A rerun after a partial failure leaves a dashboard that already points
	 * at a version alone, so publishing done since is not undone.
	 *
	 * @return void
	 */
	public function testARerunLeavesMappedDashboardsAlone(): void {
		$published = self::dashboard(uuid: 'p', status: Dashboard::STATUS_DRAFT);
		$published->setPublishedVersionId(7);
		$scheduled = self::dashboard(uuid: 's', status: Dashboard::STATUS_PUBLISHED);
		$scheduled->setScheduledVersionId(8);
		$this->stored = ['p' => [self::version(uuid: 'p', number: 7)], 's' => [self::version(uuid: 's', number: 8)]];

		$this->step(dashboards: [$published, $scheduled])->run(output: $this->createMock(originalClassName: IOutput::class));

		$this->assertSame(expected: [], actual: $this->captured);
		$this->assertSame(expected: [], actual: $this->updated);
		$this->assertSame(expected: 7, actual: $published->getPublishedVersionId());
		$this->assertNull(actual: $scheduled->getPublishedVersionId());
		$this->assertSame(expected: '1', actual: $this->config[MapPublicationOntoVersions::DONE_KEY]);
	}//end testARerunLeavesMappedDashboardsAlone()

	/**
	 * A dashboard that cannot be mapped is a warning; the others are still
	 * mapped and the marker is not set, so the step runs again.
	 *
	 * @return void
	 */
	public function testAFailingDashboardWarnsAndLeavesTheMarkerUnset(): void {
		$this->stored = ['ok' => []];
		$ok = self::dashboard(uuid: 'ok', status: Dashboard::STATUS_DRAFT);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())
			->method('warning')
			->with('1 dashboard(s) could not be tied to a version; the step runs again on the next upgrade.');

		$this->step(dashboards: [$ok], broken: [999999])->run(output: $output);

		$this->assertSame(expected: [['ok', 'jan', 'Saved at upgrade', true]], actual: $this->captured);
		$this->assertArrayNotHasKey(key: MapPublicationOntoVersions::DONE_KEY, array: $this->config);
	}//end testAFailingDashboardWarnsAndLeavesTheMarkerUnset()

	/**
	 * Without a database the dashboards cannot be read: a warning, and no marker.
	 *
	 * @return void
	 */
	public function testWithoutADatabaseTheStepWarns(): void {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');
		$appConfig->expects($this->never())->method('setValueString');
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('warning')->with('Publication was not tied to versions: no database');
		$step = new MapPublicationOntoVersions(
			stores: new VersionStores(
				versionMapper: $this->createMock(originalClassName: DashboardVersionMapper::class),
				dashboardMapper: $this->createMock(originalClassName: DashboardMapper::class),
				placementMapper: $this->createMock(originalClassName: WidgetPlacementMapper::class)
			),
			versioning: $this->createMock(originalClassName: DashboardVersionService::class),
			appConfig: $appConfig,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$step->run(output: $output);
	}//end testWithoutADatabaseTheStepWarns()
}//end class

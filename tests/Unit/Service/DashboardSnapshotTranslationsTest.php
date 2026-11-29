<?php

/**
 * DashboardSnapshotTranslationsTest
 *
 * Publication-is-a-version: a snapshot holds every language variant of the
 * dashboard, so a version is the whole dashboard in each language.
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
 * @spec openspec/changes/publication-is-a-version/specs/dashboards/spec.md#requirement-exactly-one-version-of-a-dashboard-is-published-req-pub-001
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardTranslation;
use OCA\LaunchPad\Db\DashboardTranslationMapper;
use OCA\LaunchPad\Db\DashboardVersion;
use OCA\LaunchPad\Db\DashboardVersionMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\DashboardVersionService;
use OCA\LaunchPad\Service\VersionStores;
use OCP\ICacheFactory;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Two languages in the snapshot; none when the store is missing or fails.
 */
class DashboardSnapshotTranslationsTest extends TestCase {

	/**
	 * The snapshot an explicit capture writes, decoded.
	 *
	 * @param DashboardTranslationMapper|null $translations The translations store.
	 *
	 * @return array The decoded snapshot.
	 */
	private function snapshot(?DashboardTranslationMapper $translations): array {
		$written  = null;
		$versions = $this->createMock(originalClassName: DashboardVersionMapper::class);
		$versions->method('findMaxVersionNumber')->willReturn(0);
		$versions->method('insert')->willReturnCallback(static function (DashboardVersion $v) use (&$written): DashboardVersion {
			$written = $v->getSnapshotJson();
			return $v;
		});
		$placements = $this->createMock(originalClassName: WidgetPlacementMapper::class);
		$placements->method('findByDashboardId')->willReturn([]);

		$stores = new class(
			versionMapper: $versions,
			dashboardMapper: $this->createMock(originalClassName: DashboardMapper::class),
			placementMapper: $placements
		) extends VersionStores {
			/**
			 * The store under test.
			 *
			 * @var DashboardTranslationMapper|null
			 */
			public ?DashboardTranslationMapper $store = null;

			/**
			 * The mapper the test hands in.
			 *
			 * @return DashboardTranslationMapper|null The mapper.
			 */
			protected function translationMapper(): ?DashboardTranslationMapper {
				return $this->store;
			}//end translationMapper()
		};
		$stores->store = $translations;

		$service = new DashboardVersionService(
			stores: $stores,
			groupManager: $this->createMock(originalClassName: IGroupManager::class),
			cacheFactory: $this->createMock(originalClassName: ICacheFactory::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$dashboard = new Dashboard();
		$dashboard->setId(3);
		$dashboard->setUuid('intranet');
		$dashboard->setName('Intranet');
		$service->captureSnapshot(dashboard: $dashboard, createdBy: 'jan', options: ['explicit' => true]);

		return json_decode((string)$written, true);
	}//end snapshot()

	/**
	 * A translation row.
	 *
	 * @param string $language Its language.
	 * @param string $name     Its name.
	 * @param int    $primary  Whether it is the primary language.
	 *
	 * @return DashboardTranslation The row.
	 */
	private static function translation(string $language, string $name, int $primary): DashboardTranslation {
		$t = new DashboardTranslation();
		$t->setDashboardUuid('intranet');
		$t->setLanguageCode($language);
		$t->setName($name);
		$t->setDescription(null);
		$t->setWidgetTreeJson('[]');
		$t->setIsPrimary($primary);
		return $t;
	}//end translation()

	/**
	 * Both languages are in the snapshot, with which one is primary.
	 *
	 * @return void
	 */
	public function testASnapshotHoldsEveryLanguage(): void {
		$mapper = $this->createMock(originalClassName: DashboardTranslationMapper::class);
		$mapper->method('findByDashboardUuid')->with('intranet')->willReturn([
			self::translation(language: 'nl', name: 'Intranet', primary: 1),
			self::translation(language: 'en', name: 'Intranet EN', primary: 0),
		]);

		$this->assertSame(
			expected: [
				['language' => 'nl', 'name' => 'Intranet', 'description' => null, 'widgetTreeJson' => '[]', 'isPrimary' => true],
				['language' => 'en', 'name' => 'Intranet EN', 'description' => null, 'widgetTreeJson' => '[]', 'isPrimary' => false],
			],
			actual: $this->snapshot(translations: $mapper)['translations']
		);
	}//end testASnapshotHoldsEveryLanguage()

	/**
	 * Without the store, or when it fails, the snapshot still writes, with no
	 * variants.
	 *
	 * @return void
	 */
	public function testNoStoreOrAFailingStoreGivesNoVariants(): void {
		$this->assertSame(expected: [], actual: $this->snapshot(translations: null)['translations']);

		$failing = $this->createMock(originalClassName: DashboardTranslationMapper::class);
		$failing->method('findByDashboardUuid')->willThrowException(new RuntimeException('gone'));
		$snapshot = $this->snapshot(translations: $failing);
		$this->assertSame(expected: [], actual: $snapshot['translations']);
		$this->assertSame(expected: [], actual: $snapshot['placements']);
	}//end testNoStoreOrAFailingStoreGivesNoVariants()
}//end class

<?php

/**
 * DemoSeedDashboards failure test
 *
 * Pins that a seeded dashboard is written in one transaction: any failure,
 * including invalid hierarchies, rolls it back and is rethrown naming the
 * dashboard.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\CssDeclarationJudge;
use OCA\LaunchPad\Service\CssNestingScanner;
use OCA\LaunchPad\Service\DashboardShareService;
use OCA\LaunchPad\Service\DemoSeedDashboards;
use OCA\LaunchPad\Service\DemoSeedPreferences;
use OCA\LaunchPad\Service\ShowcaseStores;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\Lock\ILockingProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\LaunchPad\Service\DemoSeedDashboards::class)]
#[UsesClass(CssDeclarationJudge::class)]
#[UsesClass(CssNestingScanner::class)]
#[UsesClass(\OCA\LaunchPad\Service\ShowcaseStores::class)]
#[UsesClass(\OCA\LaunchPad\Service\DemoSeedPreferences::class)]
#[UsesClass(\OCA\LaunchPad\Service\PlacementPayloadHydrator::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardHierarchies::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardLook::class)]
#[UsesClass(\OCA\LaunchPad\Service\CustomCssSanitiser::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\LaunchPad\Service\SeedPlacementBuilder::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\LaunchPad\Service\SeededDashboardSettings::class)]
class DemoSeedDashboardsTest extends TestCase {

	private DashboardMapper&MockObject $dashboardMapper;

	private WidgetPlacementMapper&MockObject $placementMapper;

	private IDBConnection&MockObject $db;

	private DashboardShareService&MockObject $shares;

	private DemoSeedDashboards $writer;

	protected function setUp(): void {
		$this->dashboardMapper = $this->createMock(DashboardMapper::class);
		$this->dashboardMapper->method('findByUuid')->willThrowException(new DoesNotExistException('new'));
		$this->placementMapper = $this->createMock(WidgetPlacementMapper::class);
		$this->db              = $this->createMock(IDBConnection::class);
		$this->shares          = $this->createMock(DashboardShareService::class);

		$this->writer = new DemoSeedDashboards(
			stores: new ShowcaseStores(
				dashboardMapper: $this->dashboardMapper,
				placementMapper: $this->placementMapper,
				db: $this->db,
				lockingProvider: $this->createMock(ILockingProvider::class)
			),
			shares: $this->shares,
			preferences: new DemoSeedPreferences(config: $this->createMock(IConfig::class))
		);
	}//end setUp()

	private static function definition(array $more = []): array {
		return ['uuid' => 'seed-uuid', 'key' => 'start', 'name' => 'Start'] + $more;
	}//end definition()

	public function testAFailedInsertRollsBackAndNamesTheDashboard(): void {
		$cause = new RuntimeException('disk full');
		$this->dashboardMapper->method('insert')->willThrowException($cause);
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('rollBack');
		$this->db->expects($this->never())->method('commit');
		$this->shares->expects($this->never())->method($this->anything());

		try {
			$this->writer->write(definition: self::definition(), payloads: []);
			$this->fail('The write should have failed');
		} catch (RuntimeException $e) {
			$this->assertSame(expected: 'Could not seed dashboard Start: disk full', actual: $e->getMessage());
			$this->assertSame(expected: $cause, actual: $e->getPrevious());
		}
	}//end testAFailedInsertRollsBackAndNamesTheDashboard()

	public function testInvalidHierarchiesAreRefusedBeforeAnythingIsWritten(): void {
		$this->dashboardMapper->expects($this->never())->method('insert');
		$this->db->expects($this->once())->method('rollBack');

		try {
			$this->writer->write(definition: self::definition(more: ['hierarchies' => ['dimension' => 'x']]), payloads: []);
			$this->fail('The write should have failed');
		} catch (RuntimeException $e) {
			$this->assertSame(
				expected: 'Could not seed dashboard Start: Seed dashboard start: hierarchies must be a list',
				actual: $e->getMessage()
			);
			$this->assertInstanceOf(expected: InvalidArgumentException::class, actual: $e->getPrevious()->getPrevious());
		}
	}//end testInvalidHierarchiesAreRefusedBeforeAnythingIsWritten()

	/**
	 * A seed's look (background colour, own CSS, conversation switch) is
	 * written onto the dashboard; a seed without those keys writes none of them.
	 *
	 * @return void
	 */
	public function testTheSeededLookIsWrittenOnlyWhenTheSeedNamesIt(): void {
		$inserted = [];
		$this->dashboardMapper->method('insert')->willReturnCallback(
			static function ($entity) use (&$inserted) {
				$inserted[] = $entity;
				return $entity;
			}
		);

		$this->writer->write(definition: self::definition(more: [
			'themeBackgroundColor' => '#efefef',
			'customCss'            => 'h2 { color: red; }',
			'conversationEnabled'  => true,
		]), payloads: []);
		$this->writer->write(definition: self::definition(more: ['uuid' => 'plain-uuid', 'key' => 'plain']), payloads: []);

		$this->assertCount(expectedCount: 2, haystack: $inserted);
		$this->assertSame(expected: '#efefef', actual: $inserted[0]->getThemeBackgroundColor());
		$this->assertStringContainsString(needle: 'color', haystack: (string)$inserted[0]->getCustomCss());
		$this->assertStringContainsString(needle: 'seed-uuid', haystack: (string)$inserted[0]->getCustomCss());
		$this->assertSame(expected: 1, actual: (int)$inserted[0]->getConversationEnabled());
		$this->assertNull(actual: $inserted[1]->getThemeBackgroundColor());
		$this->assertNull(actual: $inserted[1]->getCustomCss());
	}//end testTheSeededLookIsWrittenOnlyWhenTheSeedNamesIt()
}//end class

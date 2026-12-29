<?php

/**
 * PlacementPairingPlanTest
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\PlacementPairing;
use OCA\LaunchPad\Service\ShippedTemplateStores;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests the pairing of installed and wanted placements and how a plan is applied.
 */
#[CoversClass(\OCA\LaunchPad\Service\PlacementPairing::class)]
#[UsesClass(\OCA\LaunchPad\Service\ShippedTemplateStores::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[UsesClass(\OCA\LaunchPad\Db\ContainerChildKeys::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
class PlacementPairingPlanTest extends TestCase {
	private DashboardMapper&MockObject $dashboards;

	private WidgetPlacementMapper&MockObject $placements;

	private IDBConnection&MockObject $db;

	private PlacementPairing $pairing;

	protected function setUp(): void {
		$this->dashboards = $this->createMock(DashboardMapper::class);
		$this->placements = $this->createMock(WidgetPlacementMapper::class);
		$this->db = $this->createMock(IDBConnection::class);
		$this->pairing = new PlacementPairing(
			stores: new ShippedTemplateStores(
				dashboardMapper: $this->dashboards,
				placementMapper: $this->placements,
				db: $this->db,
				appConfig: $this->createMock(IAppConfig::class)
			)
		);
	}//end setUp()

	private static function placement(string $type, int $x=0, ?string $title=null, array $content=[]): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setWidgetId($type);
		$placement->setGridX($x);
		$placement->setCustomTitle($title);
		$placement->setContentArray(content: $content);

		return $placement;
	}//end placement()

	public function testIdenticalPlacementsAreUnchanged(): void {
		$plan = $this->pairing->pair(
			installed: [self::placement(type: 'clock', x: 1)],
			wanted: [self::placement(type: 'clock', x: 1)]
		);

		$this->assertCount(1, $plan['unchanged']);
		$this->assertSame([], $plan['changed']);
		$this->assertSame([], $plan['added']);
		$this->assertSame([], $plan['removed']);
	}//end testIdenticalPlacementsAreUnchanged()

	public function testContentKeyOrderDoesNotMakeAChange(): void {
		$plan = $this->pairing->pair(
			installed: [self::placement(type: 'text', content: ['a' => 1, 'b' => 2])],
			wanted: [self::placement(type: 'text', content: ['b' => 2, 'a' => 1])]
		);

		$this->assertCount(1, $plan['unchanged']);
		$this->assertSame([], $plan['changed']);
	}//end testContentKeyOrderDoesNotMakeAChange()

	public function testSameTypeAndTitleWithMovedPositionIsChanged(): void {
		$old = self::placement(type: 'text', x: 0, title: 'Welkom');
		$new = self::placement(type: 'text', x: 4, title: 'Welkom');
		$plan = $this->pairing->pair(installed: [$old], wanted: [$new]);

		$this->assertSame([], $plan['unchanged']);
		$this->assertCount(1, $plan['changed']);
		$this->assertSame($old, $plan['changed'][0]['installed']);
		$this->assertSame($new, $plan['changed'][0]['wanted']);
	}//end testSameTypeAndTitleWithMovedPositionIsChanged()

	public function testLoneWidgetOfAKindPairsByTypeWhenTitleDiffers(): void {
		$old = self::placement(type: 'clock', title: 'Old');
		$new = self::placement(type: 'clock', title: 'New');
		$plan = $this->pairing->pair(installed: [$old], wanted: [$new]);

		$this->assertCount(1, $plan['changed']);
		$this->assertSame([], $plan['added']);
		$this->assertSame([], $plan['removed']);
	}//end testLoneWidgetOfAKindPairsByTypeWhenTitleDiffers()

	public function testAmbiguousTypeIsNotPairedByType(): void {
		$plan = $this->pairing->pair(
			installed: [self::placement(type: 'clock', title: 'A'), self::placement(type: 'clock', title: 'B')],
			wanted: [self::placement(type: 'clock', title: 'C')]
		);

		$this->assertSame([], $plan['changed']);
		$this->assertCount(1, $plan['added']);
		$this->assertCount(2, $plan['removed']);
	}//end testAmbiguousTypeIsNotPairedByType()

	public function testNewAndMissingWidgetsAreAddedAndRemoved(): void {
		$plan = $this->pairing->pair(
			installed: [self::placement(type: 'weather')],
			wanted: [self::placement(type: 'news')]
		);

		$this->assertSame(['news'], array_map(static fn (WidgetPlacement $p): string => $p->getWidgetId(), $plan['added']));
		$this->assertSame(['weather'], array_map(static fn (WidgetPlacement $p): string => $p->getWidgetId(), $plan['removed']));
	}//end testNewAndMissingWidgetsAreAddedAndRemoved()

	public function testDescribeNamesTheFieldGroupsThatChanged(): void {
		$plan = $this->pairing->pair(
			installed: [self::placement(type: 'text', x: 0, title: 'Welkom')],
			wanted: [self::placement(type: 'text', x: 4, title: 'Welkom')]
		);

		$described = $this->pairing->describe(plan: $plan);

		$this->assertSame([['widget' => 'Welkom (text)', 'fields' => ['position']]], $described['changed']);
		$this->assertSame(0, $described['unchanged']);
	}//end testDescribeNamesTheFieldGroupsThatChanged()

	public function testApplyUpdatesInsertsDeletesAndCommits(): void {
		$old = self::placement(type: 'text', x: 0, title: 'Welkom');
		$new = self::placement(type: 'text', x: 4, title: 'Welkom');
		$gone = self::placement(type: 'weather');
		$fresh = self::placement(type: 'news');
		$template = new Dashboard();

		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('commit');
		$this->db->expects($this->never())->method('rollBack');
		$this->placements->expects($this->once())->method('update')->with($old);
		$this->placements->expects($this->once())->method('insert')->with($fresh);
		$this->placements->expects($this->once())->method('delete')->with($gone);
		$this->dashboards->expects($this->once())->method('update')->with($template);

		$this->pairing->apply(
			template: $template,
			plan: ['unchanged' => [], 'changed' => [['installed' => $old, 'wanted' => $new]], 'added' => [$fresh], 'removed' => [$gone]]
		);

		$this->assertSame(4, $old->getGridX());
		$this->assertNotNull($old->getUpdatedAt());
		$this->assertNotNull($template->getUpdatedAt());
	}//end testApplyUpdatesInsertsDeletesAndCommits()

	public function testApplyRollsBackAndNamesTheFailure(): void {
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->never())->method('commit');
		$this->db->expects($this->once())->method('rollBack');
		$this->placements->method('insert')->willThrowException(new RuntimeException('disk full'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Template not updated: disk full');

		$this->pairing->apply(
			template: new Dashboard(),
			plan: ['unchanged' => [], 'changed' => [], 'added' => [self::placement(type: 'news')], 'removed' => []]
		);
	}//end testApplyRollsBackAndNamesTheFailure()
}//end class

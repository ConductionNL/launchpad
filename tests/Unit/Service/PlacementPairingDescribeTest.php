<?php

/**
 * PlacementPairing describe test
 *
 * Pins how an update plan names its widgets: the custom title, else the
 * content title, with the widget type; the bare type without a title.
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

use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\PlacementPairing;
use OCA\LaunchPad\Service\ShippedTemplateStores;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Service\PlacementPairing::class)]
#[UsesClass(\OCA\LaunchPad\Service\ShippedTemplateStores::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[UsesClass(\OCA\LaunchPad\Db\ContainerChildKeys::class)]
class PlacementPairingDescribeTest extends TestCase {

	private static function placement(string $type, ?string $customTitle = null, array $content = []): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setWidgetId($type);
		$placement->setCustomTitle($customTitle);
		$placement->setContentArray(content: $content);

		return $placement;
	}//end placement()

	public function testWidgetsAreNamedByTitleThenType(): void {
		$pairing = new PlacementPairing(
			stores: new ShippedTemplateStores(
				dashboardMapper: $this->createMock(originalClassName: DashboardMapper::class),
				placementMapper: $this->createMock(originalClassName: WidgetPlacementMapper::class),
				db: $this->createMock(originalClassName: IDBConnection::class),
				appConfig: $this->createMock(originalClassName: IAppConfig::class)
			)
		);

		$described = $pairing->describe(plan: [
			'added' => [
				self::placement(type: 'object-list', customTitle: 'Mijn zaken', content: ['title' => 'ignored']),
				self::placement(type: 'text', content: ['title' => 'Welkom']),
			],
			'removed' => [self::placement(type: 'weather')],
			'changed' => [],
			'unchanged' => [self::placement(type: 'clock'), self::placement(type: 'clock')],
		]);

		$this->assertSame(
			expected: ['added' => ['Mijn zaken (object-list)', 'Welkom (text)'], 'removed' => ['weather'], 'changed' => [], 'unchanged' => 2],
			actual: $described
		);
	}//end testWidgetsAreNamedByTitleThenType()
}//end class

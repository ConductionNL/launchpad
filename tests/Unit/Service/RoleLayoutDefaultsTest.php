<?php

/**
 * RoleLayoutDefaults tests
 *
 * Pins the layout default writer and the group lookup of the seeder: the
 * required keys, the name rule, the delete, and which group's defaults apply.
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
use OCA\LaunchPad\Db\RoleLayoutDefault;
use OCA\LaunchPad\Db\RoleLayoutDefaultMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\AdminSettingsService;
use OCA\LaunchPad\Service\RoleLayoutDefaults;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class RoleLayoutDefaultsTest extends TestCase {
	/**
	 * Default mapper.
	 *
	 * @var RoleLayoutDefaultMapper
	 */
	private RoleLayoutDefaultMapper&MockObject $mapper;

	/**
	 * Admin settings.
	 *
	 * @var AdminSettingsService
	 */
	private AdminSettingsService&MockObject $settings;

	protected function setUp(): void {
		$this->mapper = $this->createMock(RoleLayoutDefaultMapper::class);
		$this->settings = $this->createMock(AdminSettingsService::class);
	}

	private function defaults(array $groups): RoleLayoutDefaults {
		return new RoleLayoutDefaults(
			defaultMapper: $this->mapper,
			placementMapper: $this->createMock(WidgetPlacementMapper::class),
			adminSettings: $this->settings,
			groupIds: static fn (string $userId): array => $groups,
		);
	}

	public function testSaveRefusesAPayloadWithoutAGroupOrWidget(): void {
		$this->expectException(InvalidArgumentException::class);

		$this->defaults(groups: [])->save(data: ['groupId' => 'staff']);
	}

	public function testSaveRefusesANewRowWithoutAName(): void {
		$this->mapper->method('findByGroupAndWidget')->willThrowException(new DoesNotExistException(''));
		$this->mapper->expects($this->never())->method('insert');
		$this->expectException(InvalidArgumentException::class);

		$this->defaults(groups: [])->save(data: ['groupId' => 'staff', 'widgetId' => 'news']);
	}

	public function testDeleteFindsTheRowThenDeletesIt(): void {
		$row = new RoleLayoutDefault();
		$this->mapper->expects($this->once())->method('find')->with(id: 3)->willReturn($row);
		$this->mapper->expects($this->once())->method('delete')->with(entity: $row);

		$this->defaults(groups: [])->delete(id: 3);
	}

	public function testAUserWithoutGroupsHasNoDefaults(): void {
		$this->settings->expects($this->never())->method('getGroupOrder');

		$this->assertFalse($this->defaults(groups: [])->hasDefaultsFor(userId: 'ghost'));
	}

	public function testTheFirstGroupInOrderThatHasDefaultsWins(): void {
		$this->settings->method('getGroupOrder')->willReturn(['admins', 'staff', 'all']);
		$this->mapper->method('findByGroupId')->willReturnMap([
			['staff', [new RoleLayoutDefault()]],
			['all', [new RoleLayoutDefault()]],
		]);

		$this->assertTrue($this->defaults(groups: ['staff', 'all'])->hasDefaultsFor(userId: 'alice'));
	}

	public function testAGroupOutsideTheOrderSeedsNothing(): void {
		$this->settings->method('getGroupOrder')->willReturn(['admins']);
		$this->mapper->expects($this->never())->method('findByGroupId');

		$this->assertFalse($this->defaults(groups: ['staff'])->hasDefaultsFor(userId: 'alice'));
	}
}

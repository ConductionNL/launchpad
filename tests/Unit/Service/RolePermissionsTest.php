<?php

/**
 * RolePermissions tests
 *
 * Pins what the permission writer owns outside the upsert: the delete, the
 * `default` row fallback and the widgets no role hides.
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
use OCA\LaunchPad\Db\RoleFeaturePermission;
use OCA\LaunchPad\Db\RoleFeaturePermissionMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Service\RolePermissions;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class RolePermissionsTest extends TestCase {
	/**
	 * Mapper.
	 *
	 * @var RoleFeaturePermissionMapper
	 */
	private RoleFeaturePermissionMapper&MockObject $mapper;

	/**
	 * Subject.
	 *
	 * @var RolePermissions
	 */
	private RolePermissions $permissions;

	protected function setUp(): void {
		$this->mapper = $this->createMock(RoleFeaturePermissionMapper::class);
		$this->permissions = new RolePermissions(permissionMapper: $this->mapper);
	}

	public function testWithExemptWidgetsAppendsTheWidgetsNoRoleHides(): void {
		$result = $this->permissions->withExemptWidgets(allowed: ['news']);

		$this->assertSame(expected: ['news', ...WidgetPlacement::ROLE_EXEMPT_WIDGET_IDS], actual: $result);
	}

	public function testFallbackIsNullWithoutADefaultRow(): void {
		$this->mapper->method('findByGroupId')->willThrowException(new DoesNotExistException(''));

		$this->assertNull($this->permissions->fallbackAllowedWidgets());
	}

	public function testFallbackIsTheSortedAllowListMinusTheDeniedWidgets(): void {
		$row = new RoleFeaturePermission();
		$row->setAllowedWidgets(json_encode(['zeta', 'alpha', 'news']));
		$row->setDeniedWidgets(json_encode(['news']));
		$this->mapper->expects($this->once())
			->method('findByGroupId')
			->with(groupId: RoleFeaturePermission::GROUP_DEFAULT)
			->willReturn($row);

		$this->assertSame(expected: ['alpha', 'zeta'], actual: $this->permissions->fallbackAllowedWidgets());
	}

	public function testDeleteFindsTheRowThenDeletesIt(): void {
		$row = new RoleFeaturePermission();
		$this->mapper->expects($this->once())->method('find')->with(id: 7)->willReturn($row);
		$this->mapper->expects($this->once())->method('delete')->with(entity: $row);

		$this->permissions->delete(id: 7);
	}

	public function testSaveRefusesAPayloadWithoutAGroup(): void {
		$this->expectException(InvalidArgumentException::class);

		$this->permissions->save(data: ['name' => 'Staff']);
	}
}

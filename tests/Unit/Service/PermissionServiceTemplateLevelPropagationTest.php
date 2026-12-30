<?php

/**
 * PermissionServiceTemplateLevelPropagationTest
 *
 * A user copy of an admin template resolves its permission level from the
 * source template at runtime, so a level change on the template reaches the
 * copies that already exist; a deleted template falls back to the copy's own
 * level.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/admin-templates/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\AdminSettingMapper;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\DashboardShareService;
use OCA\LaunchPad\Service\PermissionService;
use OCA\LaunchPad\Service\RoleService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;

/**
 * The permission level of a copy follows its source template.
 */
class PermissionServiceTemplateLevelPropagationTest extends TestCase {

	/**
	 * A service whose dashboard mapper answers $find for the template lookup.
	 *
	 * @param callable $find The answer for DashboardMapper::find().
	 *
	 * @return PermissionService The service.
	 */
	private function serviceWith(callable $find): PermissionService {
		$dashboards = $this->createMock(DashboardMapper::class);
		$dashboards->method('find')->willReturnCallback($find);

		return new PermissionService(
			dashboardMapper: $dashboards,
			placementMapper: $this->createMock(WidgetPlacementMapper::class),
			settingMapper: $this->createMock(AdminSettingMapper::class),
			shareService: $this->createMock(DashboardShareService::class),
			groupManager: $this->createMock(IGroupManager::class),
			adminTemplateService: $this->createMock(AdminTemplateService::class),
			roleService: $this->createMock(RoleService::class),
		);
	}//end serviceWith()

	/**
	 * A user copy of template 1 that carries its own level.
	 *
	 * @param string $ownLevel The copy's own permission level.
	 *
	 * @return Dashboard The copy.
	 */
	private function copyWith(string $ownLevel): Dashboard {
		$copy = new Dashboard();
		$copy->setType(Dashboard::TYPE_USER);
		$copy->setBasedOnTemplate(1);
		$copy->setPermissionLevel($ownLevel);
		return $copy;
	}//end copyWith()

	/**
	 * Template 1 with a permission level.
	 *
	 * @param string $level The template's permission level.
	 *
	 * @return Dashboard The template.
	 */
	private function templateWith(string $level): Dashboard {
		$template = new Dashboard();
		$template->setType(Dashboard::TYPE_ADMIN_TEMPLATE);
		$template->setPermissionLevel($level);
		return $template;
	}//end templateWith()

	/**
	 * Changing the template's level changes what an existing copy resolves to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-templates/spec.md
	 */
	public function testAnExistingCopyInheritsTheTemplatesNewLevel(): void {
		$copy = $this->copyWith(ownLevel: Dashboard::PERMISSION_ADD_ONLY);

		$before = $this->serviceWith(find: fn (): Dashboard => $this->templateWith(level: Dashboard::PERMISSION_ADD_ONLY));
		$this->assertSame(expected: Dashboard::PERMISSION_ADD_ONLY, actual: $before->getEffectivePermissionLevel(dashboard: $copy));

		$after = $this->serviceWith(find: fn (): Dashboard => $this->templateWith(level: Dashboard::PERMISSION_FULL));
		$this->assertSame(expected: Dashboard::PERMISSION_FULL, actual: $after->getEffectivePermissionLevel(dashboard: $copy));
	}//end testAnExistingCopyInheritsTheTemplatesNewLevel()

	/**
	 * The template's level wins over the copy's own level.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-templates/spec.md
	 */
	public function testTheTemplatesLevelWinsOverTheCopysOwn(): void {
		$copy = $this->copyWith(ownLevel: Dashboard::PERMISSION_FULL);
		$service = $this->serviceWith(find: fn (): Dashboard => $this->templateWith(level: Dashboard::PERMISSION_VIEW_ONLY));

		$this->assertSame(expected: Dashboard::PERMISSION_VIEW_ONLY, actual: $service->getEffectivePermissionLevel(dashboard: $copy));
	}//end testTheTemplatesLevelWinsOverTheCopysOwn()

	/**
	 * A deleted template leaves the copy on its own level.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-templates/spec.md
	 */
	public function testADeletedTemplateFallsBackToTheCopysOwnLevel(): void {
		$copy = $this->copyWith(ownLevel: Dashboard::PERMISSION_FULL);
		$service = $this->serviceWith(find: function (): never {
			throw new DoesNotExistException('gone');
		});

		$this->assertSame(expected: Dashboard::PERMISSION_FULL, actual: $service->getEffectivePermissionLevel(dashboard: $copy));
	}//end testADeletedTemplateFallsBackToTheCopysOwnLevel()
}//end class

<?php

/**
 * AdminTemplateDefaultAndDeleteTest
 *
 * Proves the Then clauses of the admin-templates scenarios for deleting a
 * template (REQ-TMPL-004) and for keeping at most one default template
 * (REQ-TMPL-008).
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
 * @spec openspec/specs/admin-templates/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Event\DashboardDeletedEvent;
use OCA\LaunchPad\Service\AdminSettingsService;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\AdminTemplateStores;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IGroupManager;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Delete and default-template scenarios for AdminTemplateService.
 */
#[CoversClass(\OCA\LaunchPad\Service\AdminTemplateService::class)]
#[UsesClass(\OCA\LaunchPad\Service\AdminTemplateStores::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Event\DashboardDeletedEvent::class)]
class AdminTemplateDefaultAndDeleteTest extends TestCase {
	/** @var DashboardMapper&MockObject */
	private $dashboardMapper;

	/** @var WidgetPlacementMapper&MockObject */
	private $placementMapper;

	/** @var IEventDispatcher&MockObject */
	private $dispatcher;

	/**
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->dashboardMapper = $this->createMock(DashboardMapper::class);
		$this->placementMapper = $this->createMock(WidgetPlacementMapper::class);
		$this->dispatcher      = $this->createMock(IEventDispatcher::class);
	}//end setUp()

	/**
	 * Build the service, with or without an event dispatcher.
	 *
	 * @param bool $withDispatcher Whether the dispatcher is wired.
	 *
	 * @return AdminTemplateService
	 */
	private function buildService(bool $withDispatcher=true): AdminTemplateService {
		return new AdminTemplateService(
			stores: new AdminTemplateStores(
				dashboardMapper: $this->dashboardMapper,
				placementMapper: $this->placementMapper,
				eventDispatcher: ($withDispatcher === true) ? $this->dispatcher : null
			),
			settingsService: $this->createMock(AdminSettingsService::class),
			groupManager: $this->createMock(IGroupManager::class),
			userManager: $this->createMock(IUserManager::class)
		);
	}//end buildService()

	/**
	 * Build an admin template row.
	 *
	 * @param int $isDefault Whether it is the default template.
	 *
	 * @return Dashboard
	 */
	private function makeTemplate(int $isDefault=0): Dashboard {
		$template = new Dashboard();
		$template->setId(1);
		$template->setUuid('tmpl-uuid-1');
		$template->setName('Company Dashboard');
		$template->setType(Dashboard::TYPE_ADMIN_TEMPLATE);
		$template->setIsDefault($isDefault);
		$template->setGridColumns(12);
		$template->setPermissionLevel(Dashboard::PERMISSION_ADD_ONLY);
		return $template;
	}//end makeTemplate()

	/**
	 * Scenario: Delete a template with no user copies.
	 *
	 * @return void
	 */
	public function testDeleteRemovesPlacementsThenTemplateAndAnnouncesIt(): void {
		$template = $this->makeTemplate();
		$this->dashboardMapper->method('find')->with(1)->willReturn($template);

		$order = [];
		$this->placementMapper->expects($this->once())->method('deleteByDashboardId')
			->with(1)
			->willReturnCallback(function () use (&$order): int {
				$order[] = 'placements';
				return 0;
			});
		$this->dashboardMapper->expects($this->once())->method('delete')
			->with($template)
			->willReturnCallback(function () use (&$order, $template): Dashboard {
				$order[] = 'template';
				return $template;
			});

		$events = [];
		$this->dispatcher->method('dispatchTyped')
			->willReturnCallback(function (object $event) use (&$events): void {
				$events[] = $event;
			});

		$this->buildService()->deleteTemplate(id: 1);

		$this->assertSame(['placements', 'template'], $order);
		$this->assertCount(1, $events);
		$this->assertInstanceOf(DashboardDeletedEvent::class, $events[0]);
		$this->assertSame('tmpl-uuid-1', $events[0]->getDashboardUuid());
	}//end testDeleteRemovesPlacementsThenTemplateAndAnnouncesIt()

	/**
	 * Scenario: Delete the default template (no template is the default afterwards).
	 *
	 * @return void
	 */
	public function testDeletingTheDefaultTemplateIsAllowedWithoutPromotingAnother(): void {
		$template = $this->makeTemplate(isDefault: 1);
		$this->dashboardMapper->method('find')->with(1)->willReturn($template);
		$this->dashboardMapper->expects($this->once())->method('delete')->with($template);
		$this->dashboardMapper->expects($this->never())->method('update');
		$this->dashboardMapper->expects($this->never())->method('clearDefaultTemplates');

		$this->buildService(withDispatcher: false)->deleteTemplate(id: 1);
	}//end testDeletingTheDefaultTemplateIsAllowedWithoutPromotingAnother()

	/**
	 * Scenario: Set a template as default when another is already default.
	 *
	 * @return void
	 */
	public function testNewDefaultClearsTheOldOneBeforeItIsStored(): void {
		$order = [];
		$this->dashboardMapper->expects($this->once())->method('clearDefaultTemplates')
			->willReturnCallback(function () use (&$order): void {
				$order[] = 'clear';
			});
		$this->dashboardMapper->expects($this->once())->method('insert')
			->willReturnCallback(function (Dashboard $entity) use (&$order): Dashboard {
				$order[] = 'insert:'.$entity->getIsDefault();
				$entity->setId(2);
				return $entity;
			});

		$created = $this->buildService()->createTemplate(name: 'New Dashboard', settings: ['isDefault' => true]);

		$this->assertSame(['clear', 'insert:1'], $order);
		$this->assertSame(1, $created->getIsDefault());
	}//end testNewDefaultClearsTheOldOneBeforeItIsStored()

	/**
	 * Scenario: a template created without the default flag leaves other defaults alone.
	 *
	 * @return void
	 */
	public function testNonDefaultTemplateDoesNotTouchExistingDefault(): void {
		$this->dashboardMapper->expects($this->never())->method('clearDefaultTemplates');
		$this->dashboardMapper->method('insert')->willReturnArgument(0);

		$created = $this->buildService()->createTemplate(name: 'Plain');

		$this->assertSame(0, $created->getIsDefault());
	}//end testNonDefaultTemplateDoesNotTouchExistingDefault()

	/**
	 * Scenario: Set a template as default by update.
	 *
	 * @return void
	 */
	public function testUpdateToDefaultClearsOtherDefaultsFirst(): void {
		$template = $this->makeTemplate();
		$this->dashboardMapper->method('find')->with(1)->willReturn($template);
		$this->dashboardMapper->expects($this->once())->method('clearDefaultTemplates');
		$this->dashboardMapper->method('update')->willReturnArgument(0);

		$updated = $this->buildService()->updateTemplate(id: 1, data: ['isDefault' => true]);

		$this->assertSame(1, $updated->getIsDefault());
	}//end testUpdateToDefaultClearsOtherDefaultsFirst()

	/**
	 * Scenario: Remove default status from the only default template.
	 *
	 * @return void
	 */
	public function testUpdateToNotDefaultLeavesNoDefault(): void {
		$template = $this->makeTemplate(isDefault: 1);
		$this->dashboardMapper->method('find')->with(1)->willReturn($template);
		$this->dashboardMapper->expects($this->never())->method('clearDefaultTemplates');
		$this->dashboardMapper->method('update')->willReturnArgument(0);

		$updated = $this->buildService()->updateTemplate(id: 1, data: ['isDefault' => false]);

		$this->assertSame(0, $updated->getIsDefault());
	}//end testUpdateToNotDefaultLeavesNoDefault()
}//end class

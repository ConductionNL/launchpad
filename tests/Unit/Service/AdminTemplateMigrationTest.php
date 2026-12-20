<?php

/**
 * Unit tests for AdminTemplateMigration (REQ-TMPL-024).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\AdminTemplateMigration;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * A live admin template becomes a normal group-shared dashboard.
 *
 * @covers \OCA\LaunchPad\Service\AdminTemplateMigration
 * @uses   \OCA\LaunchPad\Db\Dashboard
 * @uses   \OCA\LaunchPad\Service\UuidV4
 *
 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/specs/admin-templates/spec.md#requirement-req-tmpl-024-live-admin-templates-migrate-to-normal-shared-dashboards
 */
class AdminTemplateMigrationTest extends TestCase {

	/**
	 * The dashboard mapper.
	 *
	 * @var DashboardMapper&MockObject
	 */
	private DashboardMapper $dashboards;

	/**
	 * The placement mapper.
	 *
	 * @var WidgetPlacementMapper&MockObject
	 */
	private WidgetPlacementMapper $placements;

	/**
	 * Rows inserted, in order.
	 *
	 * @var Dashboard[]
	 */
	private array $inserted = [];

	/**
	 * Calls made to set a group default: [groupId, uuid].
	 *
	 * @var list<array{0: string, 1: string}>
	 */
	private array $defaults = [];

	/**
	 * Calls made to clear group defaults: [groupId, exceptUuid].
	 *
	 * @var list<array{0: string, 1: ?string}>
	 */
	private array $cleared = [];

	/**
	 * Wire the mappers.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->dashboards = $this->createMock(DashboardMapper::class);
		$this->placements = $this->createMock(WidgetPlacementMapper::class);
		$this->dashboards->method('insert')->willReturnCallback(function (Dashboard $d): Dashboard {
			$d->setId(100 + count($this->inserted));
			$this->inserted[] = $d;
			return $d;
		});
		$this->dashboards->method('update')->willReturnArgument(0);
		$this->dashboards->method('setGroupDefaultUuid')->willReturnCallback(function (string $groupId, string $uuid): int {
			$this->defaults[] = [$groupId, $uuid];
			return 1;
		});
		$this->dashboards->method('clearGroupDefaults')->willReturnCallback(function (string $groupId, ?string $exceptUuid=null): int {
			$this->cleared[] = [$groupId, $exceptUuid];
			return 0;
		});
	}//end setUp()

	/**
	 * An admin template row.
	 *
	 * @param int        $id        The id.
	 * @param array|null $groups    The target groups.
	 * @param bool       $isDefault Whether it is the default.
	 *
	 * @return Dashboard
	 */
	private function template(int $id, ?array $groups, bool $isDefault): Dashboard {
		$t = new Dashboard();
		$t->setId($id);
		$t->setUuid('uuid-'.$id);
		$t->setName('Template '.$id);
		$t->setSlug('template-'.$id);
		$t->setType(Dashboard::TYPE_ADMIN_TEMPLATE);
		$t->setPermissionLevel(Dashboard::PERMISSION_VIEW_ONLY);
		$t->setIsDefault($isDefault === true ? 1 : 0);
		if ($groups !== null) {
			$t->setTargetGroupsArray($groups);
		}

		return $t;
	}//end template()

	/**
	 * The migration under test with these admin templates.
	 *
	 * @param Dashboard[] $templates The admin templates.
	 *
	 * @return AdminTemplateMigration
	 */
	private function migration(array $templates): AdminTemplateMigration {
		$this->dashboards->method('findAdminTemplates')->willReturn($templates);
		return new AdminTemplateMigration(dashboards: $this->dashboards, placements: $this->placements);
	}//end migration()

	/**
	 * A targeted template becomes the group dashboard of each of its groups.
	 *
	 * @return void
	 */
	public function testTargetedTemplateBecomesGroupDashboardOfEachGroup(): void {
		$template = $this->template(id: 7, groups: ['sales', 'support'], isDefault: false);
		$this->placements->expects($this->once())->method('cloneToDashboard')
			->with(sourceDashboardId: 7, targetDashboardId: 100);

		$report = $this->migration(templates: [$template])->run();

		$this->assertSame('group', $report[0]['action']);
		$this->assertSame(['sales', 'support'], $report[0]['groups']);
		$this->assertSame(Dashboard::TYPE_GROUP_SHARED, $template->getType());
		$this->assertSame('sales', $template->getGroupId());
		$this->assertSame('uuid-7', $template->getUuid());
		$this->assertNull($template->getTargetGroups());
		$this->assertCount(1, $this->inserted);
		$copy = $this->inserted[0];
		$this->assertSame(Dashboard::TYPE_GROUP_SHARED, $copy->getType());
		$this->assertSame('support', $copy->getGroupId());
		$this->assertSame('Template 7', $copy->getName());
		$this->assertSame(Dashboard::PERMISSION_VIEW_ONLY, $copy->getPermissionLevel());
		$this->assertSame('template-7-support', $copy->getSlug());
		$this->assertNotSame('uuid-7', $copy->getUuid());
		$this->assertSame(0, $copy->getIsDefault());
		$this->assertSame(['sales', 'support'], $report[0]['defaultFor']);
		$this->assertSame([['support', $copy->getUuid()], ['sales', 'uuid-7']], $this->defaults);
	}//end testTargetedTemplateBecomesGroupDashboardOfEachGroup()

	/**
	 * A targeted template becomes the only default of its group, whatever
	 * its own default flag said: it was what the members were shown.
	 *
	 * @return void
	 */
	public function testTargetedTemplateBecomesTheGroupDefault(): void {
		$template = $this->template(id: 3, groups: ['conduction-medewerkers'], isDefault: false);

		$this->migration(templates: [$template])->run();

		$this->assertSame([['conduction-medewerkers', 'uuid-3']], $this->cleared);
		$this->assertSame([['conduction-medewerkers', 'uuid-3']], $this->defaults);
		$this->assertSame([], $this->inserted);
	}//end testTargetedTemplateBecomesTheGroupDefault()

	/**
	 * When two templates target one group the oldest keeps the default.
	 *
	 * @return void
	 */
	public function testTheOldestTemplateOfAGroupKeepsTheDefault(): void {
		$newer = $this->template(id: 9, groups: ['staff'], isDefault: false);
		$older = $this->template(id: 2, groups: ['staff', 'sales'], isDefault: false);

		$report = $this->migration(templates: [$newer, $older])->dryRun();

		$this->assertSame('uuid-2', $report[0]['uuid']);
		$this->assertSame(['staff', 'sales'], $report[0]['defaultFor']);
		$this->assertSame(['staff'], $report[1]['groups']);
		$this->assertSame([], $report[1]['defaultFor']);
	}//end testTheOldestTemplateOfAGroupKeepsTheDefault()

	/**
	 * An untargeted default template becomes the organisation default.
	 *
	 * @return void
	 */
	public function testUntargetedDefaultBecomesOrganisationDefault(): void {
		$template = $this->template(id: 4, groups: [Dashboard::DEFAULT_GROUP_ID], isDefault: true);

		$report = $this->migration(templates: [$template])->run();

		$this->assertSame('organisation', $report[0]['action']);
		$this->assertSame(Dashboard::TYPE_GROUP_SHARED, $template->getType());
		$this->assertSame(Dashboard::DEFAULT_GROUP_ID, $template->getGroupId());
		$this->assertSame([[Dashboard::DEFAULT_GROUP_ID, 'uuid-4']], $this->defaults);
	}//end testUntargetedDefaultBecomesOrganisationDefault()

	/**
	 * An untargeted non-default template stays a gallery template.
	 *
	 * @return void
	 */
	public function testUntargetedNonDefaultStaysGalleryTemplate(): void {
		$template = $this->template(id: 5, groups: null, isDefault: false);
		$this->dashboards->expects($this->never())->method('update');

		$report = $this->migration(templates: [$template])->run();

		$this->assertSame('gallery', $report[0]['action']);
		$this->assertSame(Dashboard::TYPE_ADMIN_TEMPLATE, $template->getType());
	}//end testUntargetedNonDefaultStaysGalleryTemplate()

	/**
	 * A dry run reports the plan and writes nothing.
	 *
	 * @return void
	 */
	public function testDryRunWritesNothing(): void {
		$template = $this->template(id: 6, groups: ['a', 'b'], isDefault: true);
		$this->dashboards->expects($this->never())->method('update');
		$this->placements->expects($this->never())->method('cloneToDashboard');

		$report = $this->migration(templates: [$template])->dryRun();

		$this->assertSame(['a', 'b'], $report[0]['groups']);
		$this->assertSame(['a', 'b'], $report[0]['defaultFor']);
		$this->assertSame(Dashboard::TYPE_ADMIN_TEMPLATE, $template->getType());
		$this->assertSame([], $this->inserted);
		$this->assertSame([], $this->defaults);
	}//end testDryRunWritesNothing()

	/**
	 * With no admin templates left there is nothing to do.
	 *
	 * @return void
	 */
	public function testSecondRunFindsNothing(): void {
		$this->assertSame([], $this->migration(templates: [])->run());
	}//end testSecondRunFindsNothing()
}//end class

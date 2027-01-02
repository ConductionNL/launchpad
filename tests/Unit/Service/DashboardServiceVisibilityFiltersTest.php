<?php

/**
 * DashboardServiceVisibilityFiltersTest
 *
 * Unit coverage for DashboardService::passesVisibilityFilters(), the
 * one-dashboard form of the filters getVisibleToUser() applies.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2027 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\AdminSettingMapper;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\DashboardBuilders;
use OCA\LaunchPad\Service\DashboardFactory;
use OCA\LaunchPad\Service\DashboardLimits;
use OCA\LaunchPad\Service\DashboardOutlets;
use OCA\LaunchPad\Service\DashboardPlatform;
use OCA\LaunchPad\Service\DashboardResolver;
use OCA\LaunchPad\Service\DashboardService;
use OCA\LaunchPad\Service\DashboardStores;
use OCA\LaunchPad\Service\DashboardStructure;
use OCA\LaunchPad\Service\DashboardTreeService;
use OCA\LaunchPad\Service\FooterService;
use OCA\LaunchPad\Service\PersonalLayerService;
use OCA\LaunchPad\Service\PortalUserPolicy;
use OCA\LaunchPad\Service\TemplateService;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for {@see DashboardService::passesVisibilityFilters()}.
 */
class DashboardServiceVisibilityFiltersTest extends TestCase {
	private DashboardService $service;

	protected function setUp(): void {
		$groupManager = $this->createStub(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturnCallback(static fn (string $userId): bool => $userId === 'admin');

		$portalUsers = $this->createStub(PortalUserPolicy::class);
		$portalUsers->method('isPortalOnly')->willReturnCallback(static fn (string $userId): bool => $userId === 'portal');

		$this->service = new DashboardService(
			stores: new DashboardStores(
				dashboardMapper: $this->createStub(DashboardMapper::class),
				placementMapper: $this->createStub(WidgetPlacementMapper::class),
				settingMapper: $this->createStub(AdminSettingMapper::class)
			),
			builders: new DashboardBuilders(
				templateService: $this->createStub(TemplateService::class),
				dashboardFactory: new DashboardFactory(),
				dashResolver: $this->createStub(DashboardResolver::class),
				adminTemplateService: $this->createStub(AdminTemplateService::class)
			),
			structure: new DashboardStructure(
				treeService: $this->createStub(DashboardTreeService::class),
				personalLayers: $this->createStub(PersonalLayerService::class),
				footerService: $this->createStub(FooterService::class)
			),
			platform: new DashboardPlatform(
				groupManager: $groupManager,
				db: $this->createStub(IDBConnection::class),
				config: $this->createStub(IConfig::class),
				l10nFactory: $this->createStub(IFactory::class)
			),
			outlets: new DashboardOutlets(logger: $this->createStub(LoggerInterface::class)),
			limits: new DashboardLimits(portalUsers: $portalUsers)
		);
	}//end setUp()

	/**
	 * A dashboard owned by alice in the given publication state.
	 *
	 * @param string $status The publication status.
	 *
	 * @return Dashboard The dashboard.
	 */
	private function dashboard(string $status): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setUuid('0b5c1f8e-2a4d-4c6e-9f10-1234567890ab');
		$dashboard->setUserId('alice');
		$dashboard->setPublicationStatus($status);

		return $dashboard;
	}//end dashboard()

	/**
	 * A portal-only user sees no dashboard, not even a published one.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
	 */
	public function testAPortalOnlyUserSeesNoDashboard(): void {
		$this->assertFalse($this->service->passesVisibilityFilters(dashboard: $this->dashboard(status: Dashboard::STATUS_PUBLISHED), userId: 'portal'));
	}//end testAPortalOnlyUserSeesNoDashboard()

	/**
	 * A draft is hidden from someone who neither owns it nor administers.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
	 */
	public function testADraftIsHiddenFromANonOwner(): void {
		$this->assertFalse($this->service->passesVisibilityFilters(dashboard: $this->dashboard(status: Dashboard::STATUS_DRAFT), userId: 'bob'));
	}//end testADraftIsHiddenFromANonOwner()

	/**
	 * The owner sees their own draft.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
	 */
	public function testTheOwnerSeesTheirDraft(): void {
		$this->assertTrue($this->service->passesVisibilityFilters(dashboard: $this->dashboard(status: Dashboard::STATUS_DRAFT), userId: 'alice'));
	}//end testTheOwnerSeesTheirDraft()

	/**
	 * An administrator sees someone else's draft.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
	 */
	public function testAnAdminSeesADraft(): void {
		$this->assertTrue($this->service->passesVisibilityFilters(dashboard: $this->dashboard(status: Dashboard::STATUS_DRAFT), userId: 'admin'));
	}//end testAnAdminSeesADraft()

	/**
	 * A published dashboard passes for anyone who is not portal-only.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
	 */
	public function testAPublishedDashboardPasses(): void {
		$this->assertTrue($this->service->passesVisibilityFilters(dashboard: $this->dashboard(status: Dashboard::STATUS_PUBLISHED), userId: 'bob'));
	}//end testAPublishedDashboardPasses()
}//end class

<?php

/**
 * PageDashboardsTest
 *
 * The sharing policy and footer state the main page hands the workspace:
 * the permissive defaults without a policy or footer resolver, and the
 * resolvers' answers when they are wired.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\PageDashboards;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Service\DashboardService;
use OCA\LaunchPad\Service\PageFooter;
use OCA\LaunchPad\Service\SharingLimits;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Controller\PageDashboards::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
class PageDashboardsTest extends TestCase {

	/**
	 * Without a sharing policy the tab offers everything.
	 *
	 * @return void
	 */
	public function testWithoutAPolicyEverythingIsOffered(): void {
		$page = new PageDashboards(dashboardService: $this->createMock(DashboardService::class));

		$this->assertSame(
			expected: ['mayShare' => true, 'publicLinksAllowed' => true, 'screenLinksAllowed' => true],
			actual: $page->sharingPolicy(userId: 'alice')
		);
	}//end testWithoutAPolicyEverythingIsOffered()

	/**
	 * With a policy each flag is the policy's answer (REQ-SHARE-015, REQ-KIOSK-007).
	 *
	 * @return void
	 */
	public function testThePolicyAnswersEachFlag(): void {
		$sharing = $this->createMock(SharingLimits::class);
		$sharing->expects($this->once())->method('mayShare')->with('alice')->willReturn(false);
		$sharing->method('publicLinksAllowed')->willReturn(true);
		$sharing->method('screenLinksAllowed')->willReturn(false);
		$page = new PageDashboards(dashboardService: $this->createMock(DashboardService::class), sharing: $sharing);

		$this->assertSame(
			expected: ['mayShare' => false, 'publicLinksAllowed' => true, 'screenLinksAllowed' => false],
			actual: $page->sharingPolicy(userId: 'alice')
		);
	}//end testThePolicyAnswersEachFlag()

	/**
	 * Without a footer resolver no footer renders and the locale is English.
	 *
	 * @return void
	 */
	public function testWithoutAFooterResolverNoFooterRenders(): void {
		$page = new PageDashboards(dashboardService: $this->createMock(DashboardService::class));

		$this->assertSame(
			expected: ['footer' => null, 'viewerLocale' => 'en'],
			actual: $page->footerState(dashboard: new Dashboard(), userId: 'alice')
		);
	}//end testWithoutAFooterResolverNoFooterRenders()

	/**
	 * The footer is the resolver's for the dashboard, in the viewer's language (REQ-FTR-004, REQ-FTR-007).
	 *
	 * @return void
	 */
	public function testTheFooterIsTheResolversForTheDashboard(): void {
		$dashboard = new Dashboard();
		$footer    = $this->createMock(PageFooter::class);
		$footer->expects($this->once())->method('footerFor')->with($dashboard)->willReturn(['mode' => 'custom', 'html' => '<p>x</p>']);
		$footer->expects($this->once())->method('viewerLocale')->with('alice')->willReturn('nl');
		$page = new PageDashboards(dashboardService: $this->createMock(DashboardService::class), footer: $footer);

		$this->assertSame(
			expected: ['footer' => ['mode' => 'custom', 'html' => '<p>x</p>'], 'viewerLocale' => 'nl'],
			actual: $page->footerState(dashboard: $dashboard, userId: 'alice')
		);
	}//end testTheFooterIsTheResolversForTheDashboard()
}//end class

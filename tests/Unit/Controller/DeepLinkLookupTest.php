<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Tests\Unit\Controller;

use OCA\LaunchPad\Controller\DeepLinkLookup;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Service\DashboardService;
use OCA\LaunchPad\Service\DashboardTreeService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A deep link finds its dashboard, and a failure degrades to nothing found.
 *
 * @spec openspec/changes/deep-link-address-in-first-load/tasks.md#task-1
 */
final class DeepLinkLookupTest extends TestCase {

	private DashboardService&MockObject $dashboards;

	private DashboardTreeService&MockObject $tree;

	private LoggerInterface&MockObject $logger;

	private DeepLinkLookup $lookup;

	protected function setUp(): void {
		$this->dashboards = $this->createMock(DashboardService::class);
		$this->tree = $this->createMock(DashboardTreeService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->lookup = new DeepLinkLookup($this->dashboards, $this->tree, $this->logger);
	}//end setUp()

	/**
	 * A dashboard with the given id and uuid.
	 *
	 * @param int    $id   The id.
	 * @param string $uuid The uuid.
	 *
	 * @return Dashboard The dashboard.
	 */
	private function dashboard(int $id, string $uuid): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setId($id);
		$dashboard->setUuid($uuid);
		return $dashboard;
	}//end dashboard()

	/**
	 * A slug-chain that the tree resolves opens that dashboard for the user.
	 *
	 * @return void
	 */
	public function testSlugChainOpensTheDashboardTheTreeResolves(): void {
		$entry = ['dashboard' => $this->dashboard(7, 'uuid-7'), 'source' => Dashboard::SOURCE_USER];
		$this->tree->method('resolvePath')->with('ops/team')->willReturn($this->dashboard(7, 'uuid-7'));
		$this->dashboards->expects($this->once())->method('getDashboardForUser')
			->with(7, 'alice')->willReturn($entry);

		$this->assertSame($entry, $this->lookup->dashboardAt('alice', 'ops/team'));
	}//end testSlugChainOpensTheDashboardTheTreeResolves()

	/**
	 * A path nobody resolves gives null and no dashboard lookup.
	 *
	 * @return void
	 */
	public function testUnknownPathGivesNullAndIsLogged(): void {
		$this->tree->method('resolvePath')->willReturn(null);
		$this->dashboards->expects($this->never())->method('getDashboardForUser');
		$this->logger->expects($this->once())->method('info');

		$this->assertNull($this->lookup->dashboardAt('alice', 'nowhere'));
	}//end testUnknownPathGivesNullAndIsLogged()

	/**
	 * A throwing resolver is logged as a warning and gives null.
	 *
	 * @return void
	 */
	public function testResolverFailureIsLoggedAndGivesNull(): void {
		$this->tree->method('resolvePath')->willThrowException(new RuntimeException('boom'));
		$this->logger->expects($this->once())->method('warning');

		$this->assertNull($this->lookup->dashboardAt('alice', '../x'));
	}//end testResolverFailureIsLoggedAndGivesNull()

	/**
	 * The path of a dashboard is the tree's slug-chain for its uuid.
	 *
	 * @return void
	 */
	public function testPathIsTheTreesSlugChainForTheUuid(): void {
		$this->tree->method('computePath')->with('uuid-5')->willReturn('ops/team');

		$this->assertSame('ops/team', $this->lookup->pathOf($this->dashboard(5, 'uuid-5')));
	}//end testPathIsTheTreesSlugChainForTheUuid()

	/**
	 * A failing path computation is logged and gives an empty path.
	 *
	 * @return void
	 */
	public function testPathFailureIsLoggedAndGivesAnEmptyPath(): void {
		$this->tree->method('computePath')->willThrowException(new RuntimeException('boom'));
		$this->logger->expects($this->once())->method('warning');

		$this->assertSame('', $this->lookup->pathOf($this->dashboard(5, 'uuid-5')));
	}//end testPathFailureIsLoggedAndGivesAnEmptyPath()
}//end class

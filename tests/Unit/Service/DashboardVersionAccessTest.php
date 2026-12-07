<?php

/**
 * DashboardVersionAccessTest
 *
 * Who may open the versions of a dashboard (publication-is-a-version
 * REQ-VERSUI-001, REQ-VERSUI-006): the owner, an administrator and a
 * person who may change the dashboard; a plain reader is refused.
 *
 * @category Tests
 * @package  OCA\LaunchPad\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Tests\Unit\Service;

use Exception;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardVersion;
use OCA\LaunchPad\Db\DashboardVersionMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\DashboardVersionService;
use OCA\LaunchPad\Service\PermissionService;
use OCA\LaunchPad\Service\VersionStates;
use OCA\LaunchPad\Service\VersionStores;
use OCA\LaunchPad\Service\Versions\SnapshotChangeDescriber;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\ICacheFactory;
use OCP\IGroupManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The versions guard per caller.
 */
class DashboardVersionAccessTest extends TestCase {

	/**
	 * Version mapper mock.
	 *
	 * @var DashboardVersionMapper&MockObject
	 */
	private $versionMapper;

	/**
	 * Permission service mock.
	 *
	 * @var PermissionService&MockObject
	 */
	private $permissions;

	/**
	 * Service under test.
	 *
	 * @var DashboardVersionService
	 */
	private DashboardVersionService $service;

	/**
	 * Build the service with a permission service; nobody is an administrator.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->versionMapper = $this->createMock(DashboardVersionMapper::class);
		$this->permissions   = $this->createMock(PermissionService::class);
		$groupManager        = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn(false);

		$this->service = new DashboardVersionService(
			stores: new VersionStores(
				versionMapper: $this->versionMapper,
				dashboardMapper: $this->createMock(DashboardMapper::class),
				placementMapper: $this->createMock(WidgetPlacementMapper::class)
			),
			groupManager: $groupManager,
			cacheFactory: $this->createMock(ICacheFactory::class),
			logger: $this->createMock(LoggerInterface::class),
			changeDescriber: new SnapshotChangeDescriber(),
			states: new VersionStates(),
			permissions: $this->permissions
		);
	}//end setUp()

	/**
	 * A dashboard Alice owns.
	 *
	 * @return Dashboard
	 */
	private function dashboard(): Dashboard {
		$dashboard = new Dashboard();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setId(7);
		$dashboard->setUuid('d-uuid-7');
		$dashboard->setUserId('alice');
		$dashboard->setName('Intranet');
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		return $dashboard;
	}//end dashboard()

	/**
	 * A person who may change the dashboard opens a version.
	 *
	 * @return void
	 */
	public function testEditorMayViewAVersion(): void {
		$this->permissions->method('canEditDashboard')->with('bob', 7)->willReturn(true);
		$version = new DashboardVersion();
		$this->versionMapper->expects($this->once())
			->method('findByDashboardAndVersion')
			->with('d-uuid-7', 12)
			->willReturn($version);

		$this->assertSame($version, $this->service->fetchSnapshot(dashboard: $this->dashboard(), versionNumber: 12, requestingUser: 'bob'));
	}//end testEditorMayViewAVersion()

	/**
	 * A plain reader is refused before any version is read.
	 *
	 * @return void
	 */
	public function testPlainReaderMayNotViewAVersion(): void {
		$this->permissions->method('canEditDashboard')->with('jan', 7)->willReturn(false);
		$this->versionMapper->expects($this->never())->method('findByDashboardAndVersion');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage(DashboardVersionService::ERR_FORBIDDEN_NOT_OWNER_OR_ADMIN);

		$this->service->fetchSnapshot(dashboard: $this->dashboard(), versionNumber: 12, requestingUser: 'jan');
	}//end testPlainReaderMayNotViewAVersion()

	/**
	 * A plain reader gets no version list either.
	 *
	 * @return void
	 */
	public function testPlainReaderMayNotListVersions(): void {
		$this->permissions->method('canEditDashboard')->willReturn(false);
		$this->versionMapper->expects($this->never())->method('findLatestByDashboard');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage(DashboardVersionService::ERR_FORBIDDEN_NOT_OWNER_OR_ADMIN);

		$this->service->listVersions(dashboard: $this->dashboard(), requestingUser: 'jan');
	}//end testPlainReaderMayNotListVersions()

	/**
	 * A pruned number is not found for whoever may view versions.
	 *
	 * @return void
	 */
	public function testPrunedNumberIsNotFound(): void {
		$this->versionMapper->method('findByDashboardAndVersion')
			->willThrowException(new DoesNotExistException('Version not found'));

		$this->expectException(DoesNotExistException::class);

		$this->service->fetchSnapshot(dashboard: $this->dashboard(), versionNumber: 3, requestingUser: 'alice');
	}//end testPrunedNumberIsNotFound()
}//end class

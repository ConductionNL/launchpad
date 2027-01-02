<?php

/**
 * Tests for the icons and widget uploads of an imported archive.
 *
 * @category Test
 * @package  OCA\LaunchPad\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard-export-import/spec.md#requirement-req-exim-007-asset-import-and-collision-handling
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\DashboardAssetImport;
use OCA\LaunchPad\Service\ImageMimeValidator;
use OCA\LaunchPad\Service\ImportService;
use OCA\LaunchPad\Service\ImportedDashboardWriter;
use OCA\LaunchPad\Service\ResourceService;
use OCA\LaunchPad\Service\SvgSanitiser;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Files\IAppData;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ZipArchive;

/**
 * An imported dashboard's icon is restored to storage under a fresh name and the dashboard points at it.
 */
final class ImportServiceAssetsTest extends TestCase {

	/**
	 * A 1x1 transparent PNG.
	 *
	 * @var string
	 */
	private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

	/**
	 * Names written to the resources folder, in order.
	 *
	 * @var list<string>
	 */
	private array $written = [];

	/**
	 * Dashboards handed to the mapper, in order.
	 *
	 * @var list<Dashboard>
	 */
	private array $inserted = [];

	/**
	 * Archives to remove.
	 *
	 * @var list<string>
	 */
	private array $files = [];

	/**
	 * The service under test.
	 *
	 * @var ImportService
	 */
	private ImportService $service;

	/**
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$file   = $this->createMock(type: ISimpleFile::class);
		$folder = $this->createMock(type: ISimpleFolder::class);
		$folder->method('newFile')->willReturnCallback(
			function (string $name) use ($file): ISimpleFile {
				$this->written[] = $name;
				return $file;
			}
		);
		$appData = $this->createMock(type: IAppData::class);
		$appData->method('getFolder')->willReturn($folder);

		$dashboards = $this->createMock(type: DashboardMapper::class);
		$dashboards->method('findByUuid')->willThrowException(exception: new DoesNotExistException(msg: 'no'));
		$dashboards->method('insert')->willReturnCallback(
			function (Dashboard $entity): Dashboard {
				$this->inserted[] = $entity;
				return $entity;
			}
		);

		$resources     = new ResourceService(
			appData: $appData,
			mimeValidator: new ImageMimeValidator(),
			svgSanitiser: new SvgSanitiser()
		);
		$this->service = new ImportService(dashboardMapper: $dashboards, writer: new ImportedDashboardWriter(dashboardMapper: $dashboards, placementMapper: $this->createMock(type: WidgetPlacementMapper::class), db: $this->createMock(type: IDBConnection::class), logger: new NullLogger()), assets: new DashboardAssetImport(resources: $resources, logger: new NullLogger()));
	}//end setUp()

	/**
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->files as $file) {
			@unlink(filename: $file);
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * The icon file is written to storage and the dashboard's icon names the stored copy.
	 *
	 * @return void
	 */
	public function testTheIconIsRestoredAndTheDashboardPointsAtIt(): void {
		$result = $this->service->import(zipPath: $this->archive(), preserveUuids: false, currentUserId: 'admin');

		$this->assertSame(expected: 1, actual: $result['importedDashboardCount']);
		$this->assertCount(expectedCount: 1, haystack: $this->written);
		$this->assertSame(
			expected: '/apps/launchpad/resource/' . $this->written[0],
			actual: $this->inserted[0]->getIcon()
		);
	}//end testTheIconIsRestoredAndTheDashboardPointsAtIt()

	/**
	 * Importing the same archive twice writes two files under different names, so nothing is overwritten.
	 *
	 * @return void
	 */
	public function testASecondImportNeverOverwritesTheFirstFile(): void {
		$archive = $this->archive();
		$this->service->import(zipPath: $archive, preserveUuids: false, currentUserId: 'admin');
		$this->service->import(zipPath: $archive, preserveUuids: false, currentUserId: 'admin');

		$this->assertCount(expectedCount: 2, haystack: $this->written);
		$this->assertNotSame(expected: $this->written[0], actual: $this->written[1]);
		$this->assertNotSame(expected: $this->inserted[0]->getIcon(), actual: $this->inserted[1]->getIcon());
	}//end testASecondImportNeverOverwritesTheFirstFile()

	/**
	 * A dashboard whose icon the archive does not carry is still imported, with its icon as it was.
	 *
	 * @return void
	 */
	public function testAMissingIconDoesNotBlockTheImport(): void {
		$result = $this->service->import(
			zipPath: $this->archive(withIcon: false),
			preserveUuids: false,
			currentUserId: 'admin'
		);

		$this->assertSame(expected: 1, actual: $result['importedDashboardCount']);
		$this->assertSame(expected: [], actual: $result['errors']);
		$this->assertSame(expected: 'assets/icons/logo.png', actual: $this->inserted[0]->getIcon());
	}//end testAMissingIconDoesNotBlockTheImport()

	/**
	 * An archive with one dashboard whose icon is `assets/icons/logo.png`.
	 *
	 * @param bool $withIcon Whether the archive carries the icon file.
	 *
	 * @return string The path.
	 */
	private function archive(bool $withIcon=true): string {
		$path = (string)tempnam(directory: sys_get_temp_dir(), prefix: 'launchpad-import-assets-');
		$this->files[] = $path;
		$zip = new ZipArchive();
		$zip->open(filename: $path, flags: ZipArchive::OVERWRITE);
		$zip->addFromString(name: 'manifest.json', content: (string)json_encode(value: ['schemaVersion' => 1, 'scope' => 'site']));
		$dashboard = ['uuid' => 'd1', 'name' => 'One', 'icon' => 'assets/icons/logo.png', 'widgets' => []];
		$zip->addFromString(name: 'dashboards/d1.json', content: (string)json_encode(value: $dashboard));
		$zip->addEmptyDir(dirname: 'assets/icons/');
		if ($withIcon === true) {
			$zip->addFromString(name: 'assets/icons/logo.png', content: (string)base64_decode(string: self::PNG));
		}

		$zip->close();

		return $path;
	}//end archive()
}//end class

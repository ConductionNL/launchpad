<?php

/**
 * Round trip of a dashboard's icon through export and import.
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
use OCA\LaunchPad\Kernel\Contracts\ResourceServeServiceInterface;
use OCA\LaunchPad\Service\DashboardAssetExport;
use OCA\LaunchPad\Service\DashboardAssetImport;
use OCA\LaunchPad\Service\ExportService;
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
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ZipArchive;

/**
 * A dashboard exported on one instance and imported on another keeps its icon.
 */
final class DashboardAssetRoundTripTest extends TestCase {

	/**
	 * A 1x1 transparent PNG.
	 *
	 * @var string
	 */
	private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

	/**
	 * Files the target instance wrote, name to bytes.
	 *
	 * @var array<string,string>
	 */
	private array $written = [];

	/**
	 * The icon is bundled under assets/icons/, then restored under a fresh name the imported dashboard points at.
	 *
	 * @return void
	 */
	public function testTheIconSurvivesExportAndImport(): void {
		$bytes   = (string)base64_decode(string: self::PNG);
		$archive = $this->exportFromSource(bytes: $bytes);

		$zip = new ZipArchive();
		$zip->open(filename: $archive, flags: ZipArchive::RDONLY);
		$this->assertSame(expected: $bytes, actual: $zip->getFromName(name: 'assets/icons/resource_src.png'));
		$exported = json_decode(json: (string)$zip->getFromName(name: 'dashboards/d1.json'), associative: true);
		$this->assertSame(expected: 'assets/icons/resource_src.png', actual: $exported['icon']);
		$zip->close();

		$imported = $this->importIntoTarget(archive: $archive);
		@unlink(filename: $archive);

		$this->assertCount(expectedCount: 1, haystack: $this->written);
		$name = (string)array_key_first(array: $this->written);
		$this->assertSame(expected: $bytes, actual: $this->written[$name]);
		$this->assertSame(expected: '/apps/launchpad/resource/' . $name, actual: $imported->getIcon());
		$this->assertSame(expected: 'One', actual: $imported->getName());
	}//end testTheIconSurvivesExportAndImport()

	/**
	 * Export dashboard d1, whose icon is the stored resource `resource_src.png`.
	 *
	 * @param string $bytes The icon's bytes on the source instance.
	 *
	 * @return string The archive path.
	 */
	private function exportFromSource(string $bytes): string {
		$dashboard = new Dashboard();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setId(5);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setUuid('d1');
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setName('One');
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setUserId('alice');
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setType(Dashboard::TYPE_USER);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setIcon('/apps/launchpad/resource/resource_src.png');

		$dashboards = $this->createMock(type: DashboardMapper::class);
		$dashboards->method('findByUuid')->willReturn($dashboard);
		$placements = $this->createMock(type: WidgetPlacementMapper::class);
		$placements->method('findByDashboardId')->willReturn([]);

		$file = $this->createMock(type: ISimpleFile::class);
		$file->method('getContent')->willReturn($bytes);
		$resources = $this->createMock(type: ResourceServeServiceInterface::class);
		$resources->method('findFile')->willReturnMap([['resource_src.png', $file]]);

		$export   = new ExportService(
			dashboardMapper: $dashboards,
			placementMapper: $placements,
			groupManager: $this->createMock(type: IGroupManager::class),
			logger: new NullLogger(),
			assets: new DashboardAssetExport(resources: $resources),
		);
		$response = $export->exportDashboard(dashboardUuid: 'd1', currentUserId: 'admin');
		$property = (new \ReflectionObject(object: $response))->getProperty(name: 'filePath');

		return (string)$property->getValue(object: $response);
	}//end exportFromSource()

	/**
	 * Import an archive into an instance with an empty resources folder.
	 *
	 * @param string $archive The archive path.
	 *
	 * @return Dashboard The dashboard the import inserted.
	 */
	private function importIntoTarget(string $archive): Dashboard {
		$stored = $this->createMock(type: ISimpleFile::class);
		$folder = $this->createMock(type: ISimpleFolder::class);
		$folder->method('newFile')->willReturnCallback(
			function (string $name, string $content) use ($stored): ISimpleFile {
				$this->written[$name] = $content;
				return $stored;
			}
		);
		$appData = $this->createMock(type: IAppData::class);
		$appData->method('getFolder')->willReturn($folder);

		$inserted   = [];
		$dashboards = $this->createMock(type: DashboardMapper::class);
		$dashboards->method('findByUuid')->willThrowException(exception: new DoesNotExistException(msg: 'no'));
		$dashboards->method('insert')->willReturnCallback(
			static function (Dashboard $entity) use (&$inserted): Dashboard {
				$inserted[] = $entity;
				return $entity;
			}
		);

		$resources = new ResourceService(appData: $appData, mimeValidator: new ImageMimeValidator(), svgSanitiser: new SvgSanitiser());
		$import    = new ImportService(dashboardMapper: $dashboards, writer: new ImportedDashboardWriter(dashboardMapper: $dashboards, placementMapper: $this->createMock(type: WidgetPlacementMapper::class), db: $this->createMock(type: IDBConnection::class), logger: new NullLogger()), assets: new DashboardAssetImport(resources: $resources, logger: new NullLogger()));
		$result    = $import->import(zipPath: $archive, preserveUuids: false, currentUserId: 'admin');
		$this->assertSame(expected: 1, actual: $result['importedDashboardCount']);

		return $inserted[0];
	}//end importIntoTarget()
}//end class

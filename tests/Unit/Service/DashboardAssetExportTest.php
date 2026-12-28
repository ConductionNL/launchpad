<?php

/**
 * Tests for bundling a dashboard's resources into the export archive.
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
 * @spec openspec/specs/dashboard-export-import/spec.md#requirement-req-exim-001-zip-format-definition
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Kernel\Contracts\ResourceServeServiceInterface;
use OCA\LaunchPad\Service\DashboardAssetExport;
use OCP\Files\SimpleFS\ISimpleFile;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * Referenced resources land under assets/ and the payload names their archive paths.
 */
final class DashboardAssetExportTest extends TestCase {

	/**
	 * The archive file.
	 *
	 * @var string
	 */
	private string $path = '';

	/**
	 * @return void
	 */
	protected function tearDown(): void {
		@unlink(filename: $this->path);
		parent::tearDown();
	}//end tearDown()

	/**
	 * The icon goes to assets/icons/, a widget image to assets/widgets/<uuid>/, and other values are left alone.
	 *
	 * @return void
	 */
	public function testBundlesTheIconAndWidgetFiles(): void {
		$zip     = $this->open();
		$payload = [
			'icon' => '/apps/launchpad/resource/icon.png',
			'name' => 'Sales',
			'widgets' => [['config' => ['image' => '/apps/launchpad/resource/chart.svg', 'url' => 'https://example.org/x.png']]],
		];

		$result = $this->exporter(files: ['icon.png' => 'I', 'chart.svg' => 'C'])
			->bundle(zip: $zip, payload: $payload, dashboardUuid: 'd1');
		$zip->close();

		$this->assertSame(expected: 'assets/icons/icon.png', actual: $result['icon']);
		$this->assertSame(expected: 'assets/widgets/d1/chart.svg', actual: $result['widgets'][0]['config']['image']);
		$this->assertSame(expected: 'https://example.org/x.png', actual: $result['widgets'][0]['config']['url']);
		$this->assertSame(expected: 'Sales', actual: $result['name']);

		$zip->open(filename: $this->path, flags: ZipArchive::RDONLY);
		$this->assertSame(expected: 'I', actual: $zip->getFromName(name: 'assets/icons/icon.png'));
		$this->assertSame(expected: 'C', actual: $zip->getFromName(name: 'assets/widgets/d1/chart.svg'));
		$zip->close();
	}//end testBundlesTheIconAndWidgetFiles()

	/**
	 * A reference whose file is gone, or whose name tries to leave the folder, stays as it was.
	 *
	 * @return void
	 */
	public function testLeavesUnresolvableReferencesAlone(): void {
		$zip     = $this->open();
		$payload = ['icon' => '/apps/launchpad/resource/gone.png', 'other' => '/apps/launchpad/resource/../secret'];

		$result = $this->exporter(files: [])->bundle(zip: $zip, payload: $payload, dashboardUuid: 'd1');

		$this->assertSame(expected: $payload, actual: $result);
		$this->assertSame(expected: 0, actual: $zip->numFiles);
		$zip->close();
	}//end testLeavesUnresolvableReferencesAlone()

	/**
	 * An exporter over an in-memory resources folder.
	 *
	 * @param array<string,string> $files File name to bytes.
	 *
	 * @return DashboardAssetExport The exporter.
	 */
	private function exporter(array $files): DashboardAssetExport {
		$resources = $this->createMock(type: ResourceServeServiceInterface::class);
		$resources->method('findFile')->willReturnCallback(
			function (string $filename) use ($files): ?ISimpleFile {
				if (isset($files[$filename]) === false) {
					return null;
				}

				$file = $this->createMock(type: ISimpleFile::class);
				$file->method('getContent')->willReturn($files[$filename]);
				return $file;
			}
		);

		return new DashboardAssetExport(resources: $resources);
	}//end exporter()

	/**
	 * A fresh archive open for writing.
	 *
	 * @return ZipArchive The archive.
	 */
	private function open(): ZipArchive {
		$this->path = (string)tempnam(directory: sys_get_temp_dir(), prefix: 'lp-asset-export-');
		$zip        = new ZipArchive();
		$zip->open(filename: $this->path, flags: ZipArchive::OVERWRITE);

		return $zip;
	}//end open()
}//end class

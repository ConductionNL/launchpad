<?php

/**
 * Tests for restoring an archive's icons and widget uploads.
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

use OCA\LaunchPad\Exception\InvalidImageFormatException;
use OCA\LaunchPad\Service\DashboardAssetImport;
use OCA\LaunchPad\Service\ResourceService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ZipArchive;

/**
 * Assets are stored under fresh names and the dashboard references follow them.
 */
final class DashboardAssetImportTest extends TestCase {

	/**
	 * The resource store.
	 *
	 * @var ResourceService&MockObject
	 */
	private $resources;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private $logger;

	/**
	 * Archives to remove.
	 *
	 * @var list<string>
	 */
	private array $files = [];

	/**
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->resources = $this->createMock(type: ResourceService::class);
		$this->logger = $this->createMock(type: LoggerInterface::class);
	}//end setUp()

	/**
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->files as $file) {
			@unlink($file);
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * Icons and widget uploads are stored, directories are not, and each URL is keyed by its archive path.
	 *
	 * @return void
	 */
	public function testStoresEveryAssetFileUnderItsArchivePath(): void {
		$zip = $this->archive(entries: [
			'assets/icons/logo.png' => 'png-bytes',
			'assets/widgets/abc/chart.svg' => '<svg/>',
			'dashboards/abc.json' => '{}',
		]);
		$calls = [];
		$this->resources->method('uploadRaw')->willReturnCallback(
			static function (string $bytes, string $declaredType) use (&$calls): array {
				$calls[] = [$bytes, $declaredType];
				$name = 'resource_' . count($calls) . '.' . $declaredType;
				return ['url' => '/apps/launchpad/resource/' . $name, 'name' => $name, 'size' => strlen($bytes)];
			}
		);

		$stored = (new DashboardAssetImport(resources: $this->resources, logger: $this->logger))->store(zip: $zip);

		self::assertSame(expected: [['png-bytes', 'png'], ['<svg/>', 'svg']], actual: $calls);
		self::assertSame(
			expected: [
				'assets/icons/logo.png' => '/apps/launchpad/resource/resource_1.png',
				'assets/widgets/abc/chart.svg' => '/apps/launchpad/resource/resource_2.svg',
			],
			actual: $stored
		);
	}//end testStoresEveryAssetFileUnderItsArchivePath()

	/**
	 * A file the resource store refuses is left out with a warning, and the others still go through.
	 *
	 * @return void
	 */
	public function testRefusedFileIsSkippedWithAWarning(): void {
		$zip = $this->archive(entries: [
			'assets/widgets/abc/data.csv' => 'a,b',
			'assets/icons/logo.png' => 'png-bytes',
		]);
		$this->resources->method('uploadRaw')->willReturnCallback(
			static function (string $bytes, string $declaredType): array {
				if ($declaredType === 'csv') {
					throw new InvalidImageFormatException();
				}

				return ['url' => '/apps/launchpad/resource/r.png', 'name' => 'r.png', 'size' => 9];
			}
		);
		$this->logger->expects(self::once())->method('warning')
			->with(self::stringContains(string: 'assets/widgets/abc/data.csv'));

		$stored = (new DashboardAssetImport(resources: $this->resources, logger: $this->logger))->store(zip: $zip);

		self::assertSame(expected: ['assets/icons/logo.png' => '/apps/launchpad/resource/r.png'], actual: $stored);
	}//end testRefusedFileIsSkippedWithAWarning()

	/**
	 * References anywhere in the payload, nested widget config included, point at the stored copies.
	 *
	 * @return void
	 */
	public function testRewritePointsReferencesAtTheStoredCopies(): void {
		$payload = [
			'icon' => 'assets/icons/logo.png',
			'name' => 'Sales',
			'widgets' => [['config' => ['image' => 'assets/widgets/abc/chart.svg', 'title' => 'Chart']]],
		];
		$stored = [
			'assets/icons/logo.png' => '/apps/launchpad/resource/r1.png',
			'assets/widgets/abc/chart.svg' => '/apps/launchpad/resource/r2.svg',
		];

		$result = (new DashboardAssetImport(resources: $this->resources, logger: $this->logger))
			->rewrite(payload: $payload, stored: $stored);

		self::assertSame(expected: '/apps/launchpad/resource/r1.png', actual: $result['icon']);
		self::assertSame(expected: '/apps/launchpad/resource/r2.svg', actual: $result['widgets'][0]['config']['image']);
		self::assertSame(expected: 'Sales', actual: $result['name']);
		self::assertSame(expected: 'Chart', actual: $result['widgets'][0]['config']['title']);
	}//end testRewritePointsReferencesAtTheStoredCopies()

	/**
	 * A reference to an asset the archive lacks stays as it is and logs the spec's warning.
	 *
	 * @return void
	 */
	public function testMissingAssetKeepsItsPathAndWarns(): void {
		$this->logger->expects(self::once())->method('warning')
			->with('Asset not found in ZIP: assets/icons/missing-icon.png');

		$result = (new DashboardAssetImport(resources: $this->resources, logger: $this->logger))
			->rewrite(payload: ['icon' => 'assets/icons/missing-icon.png'], stored: []);

		self::assertSame(expected: 'assets/icons/missing-icon.png', actual: $result['icon']);
	}//end testMissingAssetKeepsItsPathAndWarns()

	/**
	 * Build an open archive from name => contents pairs.
	 *
	 * @param array<string,string> $entries The archive entries.
	 *
	 * @return ZipArchive The archive, open for reading.
	 */
	private function archive(array $entries): ZipArchive {
		$path = tempnam(sys_get_temp_dir(), 'lp-assets-');
		$this->files[] = $path;
		$zip = new ZipArchive();
		$zip->open($path, ZipArchive::OVERWRITE);
		$zip->addEmptyDir('assets/icons/');
		foreach ($entries as $name => $contents) {
			$zip->addFromString($name, $contents);
		}

		$zip->close();
		$zip->open($path, ZipArchive::RDONLY);

		return $zip;
	}//end archive()
}//end class

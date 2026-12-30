<?php

/**
 * Unit tests for the import manifest validator.
 *
 * @category Test
 * @package  Unit\Service
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Service\ExportService;
use OCA\LaunchPad\Service\ImportManifestValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ZipArchive;

#[CoversClass(ImportManifestValidator::class)]
#[UsesClass(ExportService::class)]
class ImportManifestValidatorTest extends TestCase {

	/** @var array<int, string> */
	private array $files = [];

	protected function tearDown(): void {
		foreach ($this->files as $file) {
			if (is_file($file) === true) {
				unlink($file);
			}
		}

		parent::tearDown();
	}

	/**
	 * An open archive holding the given manifest text, or no manifest when null.
	 *
	 * @param string|null $manifest The manifest.json content.
	 *
	 * @return ZipArchive The archive.
	 */
	private function archive(?string $manifest): ZipArchive {
		$path = tempnam(sys_get_temp_dir(), 'lpm');
		$this->files[] = $path;
		$zip = new ZipArchive();
		$zip->open($path, ZipArchive::OVERWRITE);
		$zip->addFromString('other.txt', 'x');
		if ($manifest !== null) {
			$zip->addFromString('manifest.json', $manifest);
		}

		$zip->close();
		$zip->open($path);

		return $zip;
	}

	public function testAValidManifestIsReturnedDecoded(): void {
		$json = json_encode(['schemaVersion' => ExportService::SCHEMA_VERSION, 'scope' => 'all']);

		$decoded = (new ImportManifestValidator())->validate(zip: $this->archive(manifest: $json));

		$this->assertSame('all', $decoded['scope']);
	}

	public function testAMissingManifestIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('manifest.json not found in archive');

		(new ImportManifestValidator())->validate(zip: $this->archive(manifest: null));
	}

	public function testManifestThatIsNotJsonIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('manifest.json is not valid JSON');

		(new ImportManifestValidator())->validate(zip: $this->archive(manifest: 'nope'));
	}

	public function testEveryMissingFieldIsNamed(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Manifest missing required field(s): schemaVersion, scope');

		(new ImportManifestValidator())->validate(zip: $this->archive(manifest: '{}'));
	}

	public function testANewerVersionGetsUpgradeAdvice(): void {
		$newer = ExportService::SCHEMA_VERSION + 1;
		$json = json_encode(['schemaVersion' => $newer, 'scope' => 'all']);

		try {
			(new ImportManifestValidator())->validate(zip: $this->archive(manifest: $json));
			$this->fail('A newer schema version must be refused.');
		} catch (InvalidArgumentException $e) {
			$this->assertStringContainsString('Upgrade Launchpad to import archives of version ' . $newer, $e->getMessage());
		}
	}

	public function testAnOlderVersionGetsNoUpgradeAdvice(): void {
		$json = json_encode(['schemaVersion' => 0, 'scope' => 'all']);

		try {
			(new ImportManifestValidator())->validate(zip: $this->archive(manifest: $json));
			$this->fail('An older schema version must be refused.');
		} catch (InvalidArgumentException $e) {
			$this->assertStringContainsString('Unsupported manifest schema version: 0.', $e->getMessage());
			$this->assertStringNotContainsString('Upgrade', $e->getMessage());
		}
	}
}

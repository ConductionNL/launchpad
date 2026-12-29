<?php

/**
 * ShowcaseArchive unit tests (showcase dashboards shipped as ZIP files).
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Tests\Unit\Service;

use OCA\LaunchPad\Service\ShowcaseArchive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use ZipArchive;

/**
 * Reading the manifest and the dashboard payload out of a showcase ZIP.
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 */
#[CoversClass(ShowcaseArchive::class)]
class ShowcaseArchiveTest extends TestCase {

	/**
	 * The ZIP files made by a test, removed afterwards.
	 *
	 * @var list<string>
	 */
	private array $files = [];

	protected function tearDown(): void {
		foreach ($this->files as $file) {
			if (is_file($file) === true) {
				unlink($file);
			}
		}
	}

	/**
	 * A ZIP holding the given entries.
	 *
	 * @param array<string, string> $entries The entry names and their contents.
	 *
	 * @return string The path.
	 */
	private function zip(array $entries): string {
		$path = tempnam(sys_get_temp_dir(), 'showcase');
		$this->files[] = $path;
		$zip = new ZipArchive();
		$zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
		foreach ($entries as $name => $content) {
			$zip->addFromString($name, $content);
		}
		$zip->close();

		return $path;
	}

	public function testTheManifestIsTheDecodedManifestJson(): void {
		$archive = new ShowcaseArchive($this->createMock(LoggerInterface::class));

		$this->assertSame(
			['name' => 'Demo'],
			$archive->manifest(zipPath: $this->zip(['manifest.json' => '{"name":"Demo"}']))
		);
	}

	public function testAMissingOrUnreadableManifestIsNull(): void {
		$archive = new ShowcaseArchive($this->createMock(LoggerInterface::class));

		$this->assertNull($archive->manifest(zipPath: $this->zip(['other.txt' => 'x'])));
		$this->assertNull($archive->manifest(zipPath: $this->zip(['manifest.json' => 'not json'])));
		$this->assertNull($archive->manifest(zipPath: $this->zip(['manifest.json' => '"text"'])));
	}

	public function testAFileThatIsNoZipIsLoggedAndGivesNoManifest(): void {
		$path = tempnam(sys_get_temp_dir(), 'showcase');
		$this->files[] = $path;
		file_put_contents($path, 'plain text');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('Showcase ZIP could not be opened', ['path' => $path]);

		$this->assertNull((new ShowcaseArchive($logger))->manifest(zipPath: $path));
	}

	public function testTheDashboardPayloadIsTheFirstDecodableJsonEntryUnderDashboards(): void {
		$archive = new ShowcaseArchive($this->createMock(LoggerInterface::class));
		$path    = $this->zip(
			[
				'manifest.json'        => '{"name":"Demo"}',
				'dashboards/notes.txt' => 'skipped, not json by name',
				'dashboards/bad.json'  => 'not json',
				'dashboards/one.json'  => '{"name":"First good"}',
				'dashboards/two.json'  => '{"name":"Second good"}',
			]
		);

		$this->assertSame(['name' => 'First good'], $archive->dashboardPayload(zipPath: $path));
	}

	public function testAnArchiveWithoutADashboardEntryIsRefused(): void {
		$archive = new ShowcaseArchive($this->createMock(LoggerInterface::class));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Showcase archive contained no dashboard JSON entry.');

		$archive->dashboardPayload(zipPath: $this->zip(['manifest.json' => '{}', 'dashboards/bad.json' => '7']));
	}

	public function testAnArchiveThatCannotBeOpenedIsRefusedNamingThePath(): void {
		$archive = new ShowcaseArchive($this->createMock(LoggerInterface::class));
		$missing = sys_get_temp_dir() . '/no-such-showcase.zip';

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Could not open showcase archive: ' . $missing);

		$archive->dashboardPayload(zipPath: $missing);
	}
}

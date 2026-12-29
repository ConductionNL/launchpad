<?php

/**
 * ShowcaseArchive test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\ShowcaseArchive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use ZipArchive;

/**
 * A showcase archive is read for its manifest and its first dashboard; one
 * that cannot be read says so instead of guessing.
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 */
#[CoversClass(ShowcaseArchive::class)]
class ShowcaseArchiveTest extends TestCase {

	/**
	 * The directory the fixture archives are written to.
	 *
	 * @var string
	 */
	private string $dir;

	/**
	 * Make a fresh directory for the fixture archives.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->dir = sys_get_temp_dir() . '/showcase-archive-' . bin2hex(random_bytes(6));
		mkdir($this->dir);
	}//end setUp()

	/**
	 * Remove the fixture archives.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ((array)glob($this->dir . '/*') as $file) {
			unlink((string)$file);
		}

		rmdir($this->dir);
	}//end tearDown()

	/**
	 * Write an archive holding the given entries.
	 *
	 * @param array<string, string> $entries File name => content.
	 *
	 * @return string The archive's path.
	 */
	private function archive(array $entries): string {
		$path = $this->dir . '/showcase.zip';
		$zip  = new ZipArchive();
		$zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
		foreach ($entries as $name => $content) {
			$zip->addFromString($name, $content);
		}

		$zip->close();

		return $path;
	}//end archive()

	/**
	 * The manifest comes back decoded.
	 *
	 * @return void
	 */
	public function testManifestIsDecoded(): void {
		$path = $this->archive(['manifest.json' => '{"showcaseName":"Demo"}']);

		$out = (new ShowcaseArchive(logger: $this->createStub(LoggerInterface::class)))->manifest(zipPath: $path);

		self::assertSame(['showcaseName' => 'Demo'], $out);
	}//end testManifestIsDecoded()

	/**
	 * A missing manifest or one that is not a JSON object reads as no manifest.
	 *
	 * @return void
	 */
	public function testManifestIsNullWhenMissingOrBroken(): void {
		$archive = new ShowcaseArchive(logger: $this->createStub(LoggerInterface::class));

		self::assertNull($archive->manifest(zipPath: $this->archive(['other.json' => '{}'])));
		self::assertNull($archive->manifest(zipPath: $this->archive(['manifest.json' => 'not json'])));
	}//end testManifestIsNullWhenMissingOrBroken()

	/**
	 * An archive that cannot be opened is logged with its path and reads as no manifest.
	 *
	 * @return void
	 */
	public function testManifestOfAnUnopenableArchiveIsLogged(): void {
		$missing = $this->dir . '/missing.zip';
		$logger  = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with('Showcase ZIP could not be opened', ['path' => $missing]);

		self::assertNull((new ShowcaseArchive(logger: $logger))->manifest(zipPath: $missing));
	}//end testManifestOfAnUnopenableArchiveIsLogged()

	/**
	 * The first readable dashboard entry is the payload; other entries and broken ones are skipped.
	 *
	 * @return void
	 */
	public function testDashboardPayloadIsTheFirstReadableDashboard(): void {
		$path = $this->archive(
			[
				'manifest.json'          => '{"a":1}',
				'dashboards/readme.txt'  => 'not a dashboard',
				'dashboards/broken.json' => 'not json',
				'dashboards/main.json'   => '{"name":"Main","widgets":[]}',
				'dashboards/second.json' => '{"name":"Second"}',
			]
		);

		$out = (new ShowcaseArchive(logger: $this->createStub(LoggerInterface::class)))->dashboardPayload(zipPath: $path);

		self::assertSame(['name' => 'Main', 'widgets' => []], $out);
	}//end testDashboardPayloadIsTheFirstReadableDashboard()

	/**
	 * An archive with no dashboard JSON is refused with a reason.
	 *
	 * @return void
	 */
	public function testDashboardPayloadWithoutADashboardIsRefused(): void {
		$path = $this->archive(['manifest.json' => '{}']);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Showcase archive contained no dashboard JSON entry.');

		(new ShowcaseArchive(logger: $this->createStub(LoggerInterface::class)))->dashboardPayload(zipPath: $path);
	}//end testDashboardPayloadWithoutADashboardIsRefused()

	/**
	 * An archive that cannot be opened is refused with its path.
	 *
	 * @return void
	 */
	public function testDashboardPayloadOfAnUnopenableArchiveIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Could not open showcase archive: ' . $this->dir . '/missing.zip');

		(new ShowcaseArchive(logger: $this->createStub(LoggerInterface::class)))->dashboardPayload(zipPath: $this->dir . '/missing.zip');
	}//end testDashboardPayloadOfAnUnopenableArchiveIsRefused()
}//end class

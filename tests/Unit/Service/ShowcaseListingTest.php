<?php

/**
 * ShowcaseListingTest
 *
 * @category  Test
 * @package   Unit\Service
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

namespace Unit\Service;

use OCA\LaunchPad\Service\ShowcaseListing;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * The listing of a demo showcase: sample showcases first, the texts of the
 * manifest in the reader's language, and the counts read out of its zip.
 *
 * @spec openspec/specs/dashboards/spec.md
 */
#[CoversClass(ShowcaseListing::class)]
class ShowcaseListingTest extends TestCase {

	/**
	 * Temporary zip files made by a test.
	 *
	 * @var string[]
	 */
	private array $files = [];

	/**
	 * Remove the zip files.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->files as $file) {
			@unlink($file);
		}
	}//end tearDown()

	/**
	 * The sample showcases come first in sample order, then the rest as bundled.
	 *
	 * @return void
	 */
	public function testSamplesComeFirst(): void {
		$order = (new ShowcaseListing())->order(bundled: ['a', 'b', 'c', 'd'], samples: ['c', 'a', 'x']);

		$this->assertSame(expected: ['c', 'a', 'b', 'd'], actual: $order);
	}//end testSamplesComeFirst()

	/**
	 * Without a language or translation the manifest's own texts show, with the
	 * fallback name when the manifest has none.
	 *
	 * @return void
	 */
	public function testTextsFallBackToTheManifestAndTheName(): void {
		$listing = new ShowcaseListing();

		$this->assertSame(
			expected: ['name' => 'Our demo', 'description' => 'About it'],
			actual: $listing->texts(manifest: ['showcaseName' => 'Our demo', 'showcaseDescription' => 'About it'], fallbackName: 'demo')
		);
		$this->assertSame(
			expected: ['name' => 'demo', 'description' => ''],
			actual: $listing->texts(manifest: [], fallbackName: 'demo', language: 'nl')
		);
	}//end testTextsFallBackToTheManifestAndTheName()

	/**
	 * A translation for the exact language wins, then one for its base language.
	 *
	 * @return void
	 */
	public function testATranslationOfTheLanguageOrItsBaseWins(): void {
		$manifest = [
			'showcaseName'         => 'Demo',
			'showcaseDescription'  => 'About',
			'showcaseTranslations' => [
				'nl'    => ['name' => 'Voorbeeld', 'description' => 'Over'],
				'pt_BR' => ['name' => 'Exemplo'],
			],
		];
		$listing  = new ShowcaseListing();

		$this->assertSame(
			expected: ['name' => 'Voorbeeld', 'description' => 'Over'],
			actual: $listing->texts(manifest: $manifest, fallbackName: 'x', language: 'nl-NL')
		);
		$this->assertSame(
			expected: ['name' => 'Exemplo', 'description' => 'About'],
			actual: $listing->texts(manifest: $manifest, fallbackName: 'x', language: 'pt_BR')
		);
		$this->assertSame(
			expected: ['name' => 'Demo', 'description' => 'About'],
			actual: $listing->texts(manifest: $manifest, fallbackName: 'x', language: 'de')
		);
	}//end testATranslationOfTheLanguageOrItsBaseWins()

	/**
	 * An empty or non-text translated value keeps the manifest's text.
	 *
	 * @return void
	 */
	public function testAnEmptyTranslatedValueKeepsTheManifestText(): void {
		$manifest = [
			'showcaseName'         => 'Demo',
			'showcaseDescription'  => 'About',
			'showcaseTranslations' => ['nl' => ['name' => '', 'description' => 5]],
		];

		$this->assertSame(
			expected: ['name' => 'Demo', 'description' => 'About'],
			actual: (new ShowcaseListing())->texts(manifest: $manifest, fallbackName: 'x', language: 'nl')
		);
	}//end testAnEmptyTranslatedValueKeepsTheManifestText()

	/**
	 * The counts are the dashboards under dashboards/ and their widgets.
	 *
	 * @return void
	 */
	public function testCountsDashboardsAndWidgets(): void {
		$path = $this->zip(
			entries: [
				'manifest.json'           => '{"showcaseName":"x"}',
				'dashboards/one.json'     => '{"widgets":[{"a":1},{"a":2},{"a":3}]}',
				'dashboards/two.json'     => '{"widgets":[{"a":1}]}',
				'dashboards/three.json'   => '{"widgets":"not a list"}',
				'dashboards/broken.json'  => 'not json',
				'dashboards/notes.txt'    => '{"widgets":[1,2,3,4]}',
				'other/dashboards/x.json' => '{"widgets":[1]}',
			]
		);

		$this->assertSame(
			expected: ['dashboardCount' => 3, 'widgetCount' => 4],
			actual: (new ShowcaseListing())->counts(zipPath: $path)
		);
	}//end testCountsDashboardsAndWidgets()

	/**
	 * A zip that cannot be opened counts nothing.
	 *
	 * @return void
	 */
	public function testAnUnreadableZipCountsNothing(): void {
		$this->assertSame(
			expected: ['dashboardCount' => 0, 'widgetCount' => 0],
			actual: (new ShowcaseListing())->counts(zipPath: '/nonexistent/showcase.zip')
		);
	}//end testAnUnreadableZipCountsNothing()

	/**
	 * Make a zip with the given entries.
	 *
	 * @param array<string, string> $entries File name to contents.
	 *
	 * @return string The zip's path.
	 */
	private function zip(array $entries): string {
		$path = tempnam(directory: sys_get_temp_dir(), prefix: 'showcase');
		$this->files[] = $path;
		$zip = new ZipArchive();
		$zip->open(filename: $path, flags: ZipArchive::OVERWRITE);
		foreach ($entries as $name => $contents) {
			$zip->addFromString(name: $name, content: $contents);
		}

		$zip->close();
		return $path;
	}//end zip()
}//end class

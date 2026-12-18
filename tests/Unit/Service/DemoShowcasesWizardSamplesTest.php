<?php

/**
 * The showcase list carries what the setup wizard's sample cards need: the
 * counts read from the archive, the wizard-sample flag with the samples
 * first, and the texts in the reader's language.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-29-wizard-sample-cards/specs/demo-data-showcases/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Tests\Unit\Service;

use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\DemoShowcasesService;
use OCA\LaunchPad\Service\ShowcasePlatform;
use OCA\LaunchPad\Service\ShowcaseStores;
use OCA\LaunchPad\Service\ShowcaseListing;
use OCP\Dashboard\IManager;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IURLGenerator;
use OCP\Lock\ILockingProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ZipArchive;

/**
 * REQ-DEMO-002 counts and flag, REQ-DEMO-012 samples.
 */
class DemoShowcasesWizardSamplesTest extends TestCase {

	/**
	 * The temporary directory the fixture archives are written to.
	 *
	 * @var string
	 */
	private string $fixtureDir;

	/**
	 * A fresh fixture directory per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->fixtureDir = sys_get_temp_dir() . '/launchpad-wizard-samples-' . uniqid();
		mkdir(directory: $this->fixtureDir, permissions: 0o755, recursive: true);
	}

	/**
	 * Remove the fixture directory and its archives.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ((array)glob(pattern: $this->fixtureDir . '/*/*.zip') as $file) {
			unlink(filename: (string)$file);
		}

		foreach ((array)glob(pattern: $this->fixtureDir . '/*') as $dir) {
			rmdir(directory: (string)$dir);
		}

		rmdir(directory: $this->fixtureDir);
		parent::tearDown();
	}

	/**
	 * A service over the fixture directory.
	 *
	 * @return DemoShowcasesService The service
	 */
	private function service(): DemoShowcasesService {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');
		$urls = $this->createMock(originalClassName: IURLGenerator::class);
		$urls->method('imagePath')->willReturn('/img.png');

		$service = new DemoShowcasesService(
			stores: new ShowcaseStores(
				dashboardMapper: $this->createMock(originalClassName: DashboardMapper::class),
				placementMapper: $this->createMock(originalClassName: WidgetPlacementMapper::class),
				db: $this->createMock(originalClassName: IDBConnection::class),
				lockingProvider: $this->createMock(originalClassName: ILockingProvider::class)
			),
			platform: new ShowcasePlatform(
				appConfig: $appConfig,
				dashboardManager: $this->createMock(originalClassName: IManager::class),
				urlGenerator: $urls
			),
			logger: new NullLogger()
		);
		$service->setDataDirForTesting(path: $this->fixtureDir);
		return $service;
	}

	/**
	 * Write a fixture archive with the given dashboards (widget counts).
	 *
	 * @param string               $showcaseId The showcase id.
	 * @param array<int, int>      $widgetCounts One entry per dashboard: its widget count.
	 * @param array<string, mixed> $manifest   Extra manifest keys.
	 *
	 * @return void
	 */
	private function writeArchive(string $showcaseId, array $widgetCounts, array $manifest = []): void {
		mkdir(directory: $this->fixtureDir . '/' . $showcaseId, permissions: 0o755, recursive: true);
		$zip = new ZipArchive();
		$zip->open(
			filename: $this->fixtureDir . '/' . $showcaseId . '/' . $showcaseId . '.zip',
			flags: ZipArchive::CREATE | ZipArchive::OVERWRITE
		);
		$zip->addFromString(
			name: 'manifest.json',
			content: (string)json_encode(value: $manifest + ['schemaVersion' => 1, 'showcaseName' => $showcaseId])
		);
		foreach ($widgetCounts as $i => $count) {
			$widgets = array_fill(start_index: 0, count: $count, value: ['widgetId' => 'text']);
			$zip->addFromString(
				name: 'dashboards/d' . $i . '.json',
				content: (string)json_encode(value: ['uuid' => 'd' . $i, 'widgets' => $widgets])
			);
		}

		$zip->addFromString(name: 'metadata-fields.json', content: '[]');
		$zip->close();
	}

	/**
	 * The counts come from the archive: 2 dashboards with 7 and 5 widgets.
	 *
	 * @return void
	 */
	public function testTheCountsComeFromTheArchive(): void {
		$this->writeArchive(showcaseId: 'de-bron', widgetCounts: [7, 5], manifest: ['dashboardCount' => 99]);

		$row = $this->service()->describeShowcase(showcaseId: 'de-bron');

		$this->assertSame(expected: 2, actual: $row['dashboardCount']);
		$this->assertSame(expected: 12, actual: $row['widgetCount']);
	}

	/**
	 * A dashboard entry without a widget list counts as a dashboard with
	 * no widgets.
	 *
	 * @return void
	 */
	public function testADashboardWithoutWidgetsCountsZero(): void {
		$this->writeArchive(showcaseId: 'de-bron', widgetCounts: [0]);

		$row = $this->service()->describeShowcase(showcaseId: 'de-bron');

		$this->assertSame(expected: 1, actual: $row['dashboardCount']);
		$this->assertSame(expected: 0, actual: $row['widgetCount']);
	}

	/**
	 * The three wizard samples come first, flagged; the rest are not.
	 *
	 * @return void
	 */
	public function testTheWizardSamplesComeFirstAndFlagged(): void {
		foreach (['de-bron', 'zuiddrecht-management', 'zuiddrecht-kcc', 'zuiddrecht-intranet', 'case-handler'] as $id) {
			$this->writeArchive(showcaseId: $id, widgetCounts: [1]);
		}

		$rows = $this->service()->getAvailableShowcases();
		$ids = array_column(array: $rows, column_key: 'id');
		$flags = array_column(array: $rows, column_key: 'wizardSample', index_key: 'id');

		$this->assertSame(
			expected: ['zuiddrecht-intranet', 'zuiddrecht-kcc', 'zuiddrecht-management'],
			actual: array_slice(array: $ids, offset: 0, length: 3)
		);
		$this->assertTrue(condition: $flags['zuiddrecht-kcc']);
		$this->assertFalse(condition: $flags['de-bron']);
		$this->assertFalse(condition: $flags['case-handler']);
	}

	/**
	 * The listing order holds every bundled id exactly once, samples first.
	 *
	 * @return void
	 */
	public function testTheListOrderKeepsEveryBundledId(): void {
		$order = (new ShowcaseListing())->order(
			bundled: DemoShowcasesService::BUNDLED_IDS,
			samples: DemoShowcasesService::WIZARD_SAMPLE_IDS
		);

		$this->assertSame(expected: DemoShowcasesService::WIZARD_SAMPLE_IDS, actual: array_slice(array: $order, offset: 0, length: 3));
		$sorted = $order;
		sort(array: $sorted);
		$bundled = DemoShowcasesService::BUNDLED_IDS;
		sort(array: $bundled);
		$this->assertSame(expected: $bundled, actual: $sorted);
	}

	/**
	 * A sample that is not bundled is not listed.
	 *
	 * @return void
	 */
	public function testAnUnbundledSampleIsNotListed(): void {
		$this->assertSame(
			expected: ['b', 'a', 'c'],
			actual: (new ShowcaseListing())->order(bundled: ['a', 'b', 'c'], samples: ['x', 'b'])
		);
	}

	/**
	 * The name and description follow the reader's language, falling back
	 * to the base language and then the manifest's own texts.
	 *
	 * @return void
	 */
	public function testTheTextsFollowTheReadersLanguage(): void {
		$manifest = [
			'showcaseName' => 'Klantcontact',
			'showcaseDescription' => 'Nederlands',
			'showcaseTranslations' => ['en' => ['name' => 'Customer contact', 'description' => 'English']],
		];

		$this->assertSame(
			expected: ['name' => 'Customer contact', 'description' => 'English'],
			actual: (new ShowcaseListing())->texts(manifest: $manifest, fallbackName: 'x', language: 'en_GB')
		);
		$this->assertSame(
			expected: ['name' => 'Klantcontact', 'description' => 'Nederlands'],
			actual: (new ShowcaseListing())->texts(manifest: $manifest, fallbackName: 'x', language: 'nl')
		);
		$this->assertSame(
			expected: ['name' => 'Klantcontact', 'description' => 'Nederlands'],
			actual: (new ShowcaseListing())->texts(manifest: $manifest, fallbackName: 'x')
		);
		$this->assertSame(
			expected: ['name' => 'x', 'description' => ''],
			actual: (new ShowcaseListing())->texts(manifest: [], fallbackName: 'x', language: 'en')
		);
	}

	/**
	 * An unreadable archive counts nothing.
	 *
	 * @return void
	 */
	public function testAnUnreadableArchiveCountsZero(): void {
		$this->assertSame(
			expected: ['dashboardCount' => 0, 'widgetCount' => 0],
			actual: (new ShowcaseListing())->counts(zipPath: $this->fixtureDir . '/missing.zip')
		);
	}

	/**
	 * A dashboard entry that is not a JSON object is not counted, and one
	 * whose widgets are not a list counts as a dashboard without widgets.
	 *
	 * @return void
	 */
	public function testMalformedDashboardEntriesCountSafely(): void {
		mkdir(directory: $this->fixtureDir . '/odd');
		$path = $this->fixtureDir . '/odd/odd.zip';
		$zip  = new ZipArchive();
		$zip->open(filename: $path, flags: ZipArchive::CREATE);
		$zip->addFromString(name: 'dashboards/broken.json', content: 'not json');
		$zip->addFromString(name: 'dashboards/flat.json', content: '{"widgets":"none"}');
		$zip->addFromString(name: 'dashboards/full.json', content: '{"widgets":[{},{}]}');
		$zip->close();

		$this->assertSame(
			expected: ['dashboardCount' => 2, 'widgetCount' => 2],
			actual: (new ShowcaseListing())->counts(zipPath: $path)
		);
	}

	/**
	 * The listing uses the reader's language it is given.
	 *
	 * @return void
	 */
	public function testTheListingIsInTheReadersLanguage(): void {
		$this->writeArchive(
			showcaseId: 'zuiddrecht-kcc',
			widgetCounts: [1],
			manifest: ['showcaseTranslations' => ['en' => ['name' => 'KCC', 'description' => 'The queue']]]
		);

		$row = $this->service()->describeShowcase(showcaseId: 'zuiddrecht-kcc', language: 'en');

		$this->assertSame(expected: 'KCC', actual: $row['name']);
		$this->assertSame(expected: 'The queue', actual: $row['description']);
	}

	/**
	 * The shipped KCC sample has its texts in en and nl and the queue, the
	 * waiting time and the knowledge base links the card describes.
	 *
	 * @return void
	 */
	public function testTheShippedKccSample(): void {
		$path = dirname(path: __DIR__, levels: 3) . '/data/demo-showcases/zuiddrecht-kcc/zuiddrecht-kcc.zip';
		$zip = new ZipArchive();
		$this->assertTrue(condition: $zip->open(filename: $path) === true);
		$manifest = json_decode(json: (string)$zip->getFromName(name: 'manifest.json'), associative: true);
		$widgets = [];
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$name = (string)$zip->getNameIndex(index: $i);
			if (str_starts_with(haystack: $name, needle: 'dashboards/') === true) {
				$payload = json_decode(json: (string)$zip->getFromIndex(index: $i), associative: true);
				$widgets = array_merge($widgets, $payload['widgets']);
			}
		}

		$zip->close();

		foreach (['en', 'nl'] as $lang) {
			$this->assertNotEmpty(actual: $manifest['showcaseTranslations'][$lang]['name'] ?? '');
			$this->assertNotEmpty(actual: $manifest['showcaseTranslations'][$lang]['description'] ?? '');
		}

		$urls = array_map(
			callback: static fn (array $w): string => (string)($w['content']['url'] ?? ''),
			array: array_filter(array: $widgets, callback: static fn (array $w): bool => $w['widgetId'] === 'livetile')
		);
		$this->assertContains(needle: 'https://kcc-api.zuiddrecht.nl/wachtrij', haystack: $urls);
		$this->assertContains(needle: 'https://kcc-api.zuiddrecht.nl/wachttijd', haystack: $urls);
		$this->assertContains(needle: 'links', haystack: array_column(array: $widgets, column_key: 'widgetId'));
	}
}

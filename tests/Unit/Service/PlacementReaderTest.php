<?php

/**
 * PlacementReaderTest
 *
 * REQ-PUB-003: a reader gets the published version's widgets and look, an
 * editor the working copy, and a reader of a dashboard with nothing
 * published gets nothing.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-readers-always-get-the-published-version-req-pub-003
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardVersion;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\DashboardPublicationService;
use OCA\LaunchPad\Service\DashboardVersionService;
use OCA\LaunchPad\Service\PlacementReader;
use OCA\LaunchPad\Service\VersionStores;
use OCP\ICacheFactory;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Editor, reader, nothing published, and a dashboard published before versions.
 */
class PlacementReaderTest extends TestCase {

	/**
	 * The working copy: version 15's layout, without Verjaardagen.
	 *
	 * @return list<WidgetPlacement>
	 */
	private static function workingCopy(): array {
		$news = new WidgetPlacement();
		$news->setId(11);
		$news->setWidgetId('news');
		return [$news];
	}//end workingCopy()

	/**
	 * The reader over a published version 14 that still has Verjaardagen, or none.
	 *
	 * @param bool        $published Whether version 14 is published.
	 * @param string|null $snapshot  Version 14's snapshot JSON instead of the default.
	 *
	 * @return PlacementReader
	 */
	private function reader(bool $published, ?string $snapshot=null): PlacementReader {
		$placements = $this->createMock(originalClassName: WidgetPlacementMapper::class);
		$placements->method('findByDashboardId')->willReturn(self::workingCopy());

		$version = new DashboardVersion();
		$version->setId(14);
		$version->setSnapshotJson(json_encode([
			'dashboard'  => ['name' => 'Intranet (published)', 'gridColumns' => 8, 'userId' => 'femke'],
			'placements' => [
				['id' => 11, 'widgetId' => 'news', 'gridX' => 0, 'content' => ['title' => 'Nieuws']],
				['id' => 12, 'widgetId' => 'birthdays', 'gridX' => 6],
				'not a widget',
				['id' => 13],
			],
			'translations' => [
				['language' => 'en', 'name' => 'Intranet', 'isPrimary' => false],
				['language' => 'nl', 'name' => 'Intranet (gepubliceerd)', 'isPrimary' => true],
			],
		]));
		if ($snapshot !== null) {
			$version->setSnapshotJson($snapshot);
		}

		$publication = $this->createMock(originalClassName: DashboardPublicationService::class);
		$publication->method('materialise')->willReturn(false);
		$publication->method('publishedVersion')->willReturn($published === true ? $version : null);

		$versioning = new DashboardVersionService(
			stores: $this->createMock(originalClassName: VersionStores::class),
			groupManager: $this->createMock(originalClassName: IGroupManager::class),
			cacheFactory: $this->createMock(originalClassName: ICacheFactory::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		return new PlacementReader(placements: $placements, publication: $publication, versioning: $versioning);
	}//end reader()

	/**
	 * A dashboard with a draft after its published version.
	 *
	 * @return Dashboard
	 */
	private static function dashboard(): Dashboard {
		$d = new Dashboard();
		$d->setId(7);
		$d->setUuid('intranet');
		$d->setPublishedVersionId(14);
		return $d;
	}//end dashboard()

	/**
	 * The colleague keeps the published layout, with the snapshot's ids; the editor gets the draft.
	 *
	 * @return void
	 */
	public function testAReaderGetsThePublishedVersion(): void {
		$reader = $this->reader(published: true);

		$widgets = $reader->forViewer(dashboard: self::dashboard(), mayChange: false);
		$this->assertSame(expected: ['news', 'birthdays'], actual: array_map(static fn ($w) => $w->getWidgetId(), $widgets));
		$this->assertSame(expected: [11, 12], actual: array_map(static fn ($w) => $w->getId(), $widgets));
		$this->assertSame(expected: 7, actual: $widgets[1]->getDashboardId());
		$this->assertSame(expected: ['title' => 'Nieuws'], actual: $widgets[0]->getContentArray());
		$this->assertSame(
			expected: ['name' => 'Intranet (published)', 'gridColumns' => 8],
			actual: $reader->dashboardFieldsForViewer(dashboard: self::dashboard(), mayChange: false)
		);
	}//end testAReaderGetsThePublishedVersion()

	/**
	 * An editor gets the working copy and no published fields.
	 *
	 * @return void
	 */
	public function testAnEditorGetsTheWorkingCopy(): void {
		$reader = $this->reader(published: true);
		$widgets = $reader->forViewer(dashboard: self::dashboard(), mayChange: true);
		$this->assertSame(expected: ['news'], actual: array_map(static fn ($w) => $w->getWidgetId(), $widgets));
		$this->assertSame(expected: [], actual: $reader->dashboardFieldsForViewer(dashboard: self::dashboard(), mayChange: true));
	}//end testAnEditorGetsTheWorkingCopy()

	/**
	 * Nothing published: a reader gets nothing; a dashboard published before versions keeps its working copy.
	 *
	 * @return void
	 */
	public function testNothingPublishedNothingToSee(): void {
		$reader = $this->reader(published: false);
		$draft  = self::dashboard();
		$draft->setPublishedVersionId(null);
		$draft->setPublicationStatus(Dashboard::STATUS_DRAFT);
		$this->assertSame(expected: [], actual: $reader->forViewer(dashboard: $draft, mayChange: false));
		$this->assertSame(expected: [], actual: $reader->dashboardFieldsForViewer(dashboard: $draft, mayChange: false));

		$seeded = self::dashboard();
		$seeded->setPublishedVersionId(null);
		$seeded->setPublicationStatus(Dashboard::STATUS_PUBLISHED);
		$this->assertCount(expectedCount: 1, haystack: $reader->forViewer(dashboard: $seeded, mayChange: false));
	}//end testNothingPublishedNothingToSee()
	/**
	 * A reader gets the published version's languages, the primary first; an editor none.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-readers-always-get-the-published-version-req-pub-003
	 */
	public function testAReaderGetsThePublishedLanguages(): void {
		$reader = $this->reader(published: true);

		$this->assertSame(
			expected: ['primary' => 'nl', 'available' => ['nl', 'en']],
			actual: $reader->languagesForViewer(dashboard: self::dashboard(), mayChange: false)
		);
		$this->assertNull(actual: $reader->languagesForViewer(dashboard: self::dashboard(), mayChange: true));
		$this->assertNull(actual: $this->reader(published: false)->languagesForViewer(dashboard: self::dashboard(), mayChange: false));
	}//end testAReaderGetsThePublishedLanguages()

	/**
	 * A template copy takes the published version, or the working copy of a template never tied to a version.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-readers-always-get-the-published-version-req-pub-003
	 */
	public function testATemplateCopyTakesThePublishedVersion(): void {
		$published = $this->reader(published: true)->forTemplateCopy(template: self::dashboard());
		$this->assertSame(expected: ['news', 'birthdays'], actual: array_map(static fn ($w) => $w->getWidgetId(), $published));

		$unpublished = $this->reader(published: false)->forTemplateCopy(template: self::dashboard());
		$this->assertSame(expected: ['news'], actual: array_map(static fn ($w) => $w->getWidgetId(), $unpublished));
	}//end testATemplateCopyTakesThePublishedVersion()
	/**
	 * Without a marked primary the first language is the primary; empty and
	 * repeated codes are skipped; variants naming no language give none.
	 *
	 * @return void
	 */
	public function testLanguagesWithoutAMarkedPrimary(): void {
		$snapshot = (string)json_encode([
			'translations' => [
				['language' => ''],
				['language' => 'DE'],
				['language' => 'fr', 'isPrimary' => false],
				['language' => 'de', 'isPrimary' => true],
			],
		]);
		$this->assertSame(
			expected: ['primary' => 'de', 'available' => ['de', 'fr']],
			actual: $this->reader(published: true, snapshot: $snapshot)->languagesForViewer(dashboard: self::dashboard(), mayChange: false)
		);

		$nameless = (string)json_encode(['translations' => [['name' => 'x'], ['language' => '']]]);
		$this->assertNull(actual: $this->reader(published: true, snapshot: $nameless)->languagesForViewer(dashboard: self::dashboard(), mayChange: false));
	}//end testLanguagesWithoutAMarkedPrimary()

	/**
	 * A snapshot that is not JSON reads as nothing published: no languages,
	 * and a template copy takes the working copy.
	 *
	 * @return void
	 */
	public function testAnUnreadableSnapshotIsNothingPublished(): void {
		$reader = $this->reader(published: true, snapshot: '{broken');

		$this->assertNull(actual: $reader->languagesForViewer(dashboard: self::dashboard(), mayChange: false));
		$this->assertSame(expected: ['news'], actual: array_map(static fn ($w) => $w->getWidgetId(), $reader->forTemplateCopy(template: self::dashboard())));
	}//end testAnUnreadableSnapshotIsNothingPublished()
}//end class

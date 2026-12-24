<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use DateTime;
use DateTimeZone;
use OCA\LaunchPad\Db\Announcement;
use OCA\LaunchPad\Db\AnnouncementMapper;
use OCA\LaunchPad\Service\CatalogueService;
use OCA\LaunchPad\Service\DemoSeedContent;
use OCA\LaunchPad\Service\DemoSeedLanguages;
use OCA\LaunchPad\Support\AnnouncementCategoryTexts;
use OCA\LaunchPad\Support\AnnouncementTexts;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Seeded announcements get the end time the announcement form requires (REQ-ANN-001),
 * so a manager can open and save one without choosing a "Show until" first.
 *
 *
 * @spec openspec/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
 */
#[CoversClass(\OCA\LaunchPad\Service\DemoSeedContent::class)]
#[UsesClass(\OCA\LaunchPad\Db\Announcement::class)]
#[UsesClass(\OCA\LaunchPad\Service\DemoSeedLanguages::class)]
#[UsesClass(\OCA\LaunchPad\Support\AnnouncementCategoryTexts::class)]
#[UsesClass(\OCA\LaunchPad\Support\AnnouncementTexts::class)]
#[UsesClass(\OCA\LaunchPad\Support\WidgetTexts::class)]
class DemoSeedAnnouncementEndTest extends TestCase {

	/**
	 * Seed the given entries into an empty mapper and return what was inserted.
	 *
	 * @param list<array<string, mixed>> $entries   The seed announcements.
	 * @param DemoSeedLanguages|null     $languages The languages of the run, null for the entries as written.
	 * @param array<string, string>      $display   The strings of the language single texts are written in.
	 *
	 * @return list<Announcement>
	 */
	private function seed(array $entries, ?DemoSeedLanguages $languages=null, array $display=[]): array {
		$inserted = [];
		$mapper   = $this->createMock(originalClassName: AnnouncementMapper::class);
		$mapper->method('findByUuid')->willThrowException(exception: new DoesNotExistException(msg: 'none'));
		$mapper->method('insert')->willReturnCallback(
			callback: static function (Announcement $announcement) use (&$inserted): Announcement {
				$inserted[] = $announcement;
				return $announcement;
			}
		);
		$content = new DemoSeedContent(
			catalogue: $this->createMock(originalClassName: CatalogueService::class),
			announcements: $mapper,
			appConfig: $this->createMock(originalClassName: IAppConfig::class),
		);
		$content->seedAnnouncements(entries: $entries, languages: $languages, display: $display);

		return $inserted;
	}//end seed()

	/**
	 * Without `showForDays` the end time is SHOW_FOR_DAYS days ahead; with it, that many days.
	 *
	 * @return void
	 */
	public function testEverySeededAnnouncementHasAnEndTime(): void {
		$inserted = $this->seed(
			entries: [
				['uuid' => '00000000-0000-4000-8000-000000000001', 'kind' => 'news', 'title' => 'A', 'body' => 'a', 'publishedDaysAgo' => 3],
				['uuid' => '00000000-0000-4000-8000-000000000002', 'kind' => 'notice', 'title' => 'B', 'body' => 'b', 'showForDays' => 7],
			]
		);

		self::assertCount(expectedCount: 2, haystack: $inserted);
		$days = static fn (Announcement $a): int => (int)round(num: ($a->getExpiresAt()->getTimestamp() - (new DateTime())->getTimestamp()) / 86400);
		self::assertSame(expected: DemoSeedContent::SHOW_FOR_DAYS, actual: $days($inserted[0]));
		self::assertSame(expected: 7, actual: $days($inserted[1]));
		foreach ($inserted as $announcement) {
			self::assertGreaterThan(expected: $announcement->getPublishAt(), actual: $announcement->getExpiresAt());
		}
	}//end testEverySeededAnnouncementHasAnEndTime()

	/**
	 * `publishedAtTime` sets the wall time of a past day in `timezone`; today keeps now; a bad time is ignored.
	 *
	 * @return void
	 */
	public function testAPastDayTakesItsPublishedTime(): void {
		$inserted = $this->seed(
			entries: [
				['uuid' => '00000000-0000-4000-8000-000000000003', 'kind' => 'news', 'title' => 'C', 'body' => 'c', 'publishedDaysAgo' => 1, 'publishedAtTime' => '17:20', 'timezone' => 'Europe/Amsterdam'],
				['uuid' => '00000000-0000-4000-8000-000000000004', 'kind' => 'news', 'title' => 'D', 'body' => 'd', 'publishedAtTime' => '23:59'],
				['uuid' => '00000000-0000-4000-8000-000000000005', 'kind' => 'news', 'title' => 'E', 'body' => 'e', 'publishedDaysAgo' => 2, 'publishedAtTime' => '25:00'],
			]
		);

		$zone      = new DateTimeZone(timezone: 'Europe/Amsterdam');
		$yesterday = (new DateTime(datetime: 'yesterday 17:20', timezone: $zone))->getTimestamp();
		self::assertSame(expected: $yesterday, actual: $inserted[0]->getPublishAt()->getTimestamp());
		self::assertLessThanOrEqual(expected: 5, actual: abs(num: (new DateTime())->getTimestamp() - $inserted[1]->getPublishAt()->getTimestamp()));
		$twoDays = (new DateTime())->modify(modifier: '-2 days')->getTimestamp();
		self::assertLessThanOrEqual(expected: 5, actual: abs(num: $twoDays - $inserted[2]->getPublishAt()->getTimestamp()));
	}//end testAPastDayTakesItsPublishedTime()

	/**
	 * A seed loaded in every language writes the category, a single text, in the display language, as the chip on
	 * board LpToday reads "Aankondiging" for a Dutch first user; a category the strings do not name stays.
	 *
	 * @return void
	 */
	public function testTheCategoryTakesTheDisplayLanguage(): void {
		$inserted = $this->seed(
			entries: [
				['uuid' => '00000000-0000-4000-8000-000000000006', 'kind' => 'news', 'title' => 'F', 'body' => 'f', 'category' => 'Announcement'],
				['uuid' => '00000000-0000-4000-8000-000000000007', 'kind' => 'news', 'title' => 'G', 'body' => 'g', 'category' => 'zuiddrecht.nl'],
			],
			languages: new DemoSeedLanguages(source: 'en', translations: ['nl' => ['Announcement' => 'Aankondiging']]),
			display: ['Announcement' => 'Aankondiging']
		);

		self::assertSame(expected: 'Aankondiging', actual: $inserted[0]->getCategory());
		self::assertSame(expected: 'zuiddrecht.nl', actual: $inserted[1]->getCategory());
	}//end testTheCategoryTakesTheDisplayLanguage()

	/**
	 * A seed loaded in every language writes the category's names beside the column, so an English reader of a
	 * Dutch seed reads "Trade register" (REQ-ATL-007); a category no translation names gets no names.
	 *
	 * @return void
	 */
	public function testTheCategoryGetsItsNamesPerLanguage(): void {
		$inserted = $this->seed(
			entries: [
				['uuid' => '00000000-0000-4000-8000-000000000009', 'kind' => 'news', 'title' => 'I', 'body' => 'i', 'category' => 'Handelsregister'],
				['uuid' => '00000000-0000-4000-8000-000000000010', 'kind' => 'news', 'title' => 'J', 'body' => 'j', 'category' => 'IT'],
			],
			languages: new DemoSeedLanguages(source: 'nl', translations: ['en' => ['Handelsregister' => 'Trade register']])
		);

		self::assertSame(expected: 'Handelsregister', actual: $inserted[0]->getCategory());
		self::assertSame(expected: 'Trade register', actual: AnnouncementCategoryTexts::categoryLabel(announcement: $inserted[0], language: 'en'));
		self::assertSame(expected: 'Handelsregister', actual: AnnouncementCategoryTexts::categoryLabel(announcement: $inserted[0], language: 'nl'));
		self::assertSame(expected: 'IT', actual: AnnouncementCategoryTexts::categoryLabel(announcement: $inserted[1], language: 'en'));
		self::assertNull(actual: $inserted[1]->getTextTranslations());

		// The shipped kvk-boards seed carries that category and its English name.
		$seed    = json_decode(json: (string)file_get_contents(__DIR__ . '/../../../data/demo-seed/kvk-boards.json'), associative: true);
		$english = json_decode(json: (string)file_get_contents(__DIR__ . '/../../../data/demo-seed/kvk-boards.en.json'), associative: true);
		self::assertContains(needle: 'Handelsregister', haystack: array_column(array: $seed['announcements'] ?? [], column_key: 'category'));
		self::assertSame(expected: 'Trade register', actual: $english['strings']['Handelsregister'] ?? null);
	}//end testTheCategoryGetsItsNamesPerLanguage()

	/**
	 * An unknown `timezone` reads the time in the server's own zone.
	 *
	 * @return void
	 */
	public function testAnUnknownZoneFallsBackToTheServers(): void {
		$inserted = $this->seed(
			entries: [
				['uuid' => '00000000-0000-4000-8000-000000000008', 'kind' => 'news', 'title' => 'H', 'body' => 'h', 'publishedDaysAgo' => 1, 'publishedAtTime' => '08:15', 'timezone' => 'Mars/Olympus'],
			]
		);

		$server = new DateTimeZone(timezone: date_default_timezone_get());
		self::assertSame(expected: (new DateTime(datetime: 'yesterday 08:15', timezone: $server))->getTimestamp(), actual: $inserted[0]->getPublishAt()->getTimestamp());
	}//end testAnUnknownZoneFallsBackToTheServers()

	/**
	 * Without a URL generator an image is under the app's default web path.
	 *
	 * @return void
	 */
	public function testImagePathWithoutAGenerator(): void {
		$content = new DemoSeedContent(
			catalogue: $this->createMock(originalClassName: CatalogueService::class),
			announcements: $this->createMock(originalClassName: AnnouncementMapper::class),
			appConfig: $this->createMock(originalClassName: IAppConfig::class),
		);

		self::assertSame(expected: '/apps/launchpad/img/logo.svg', actual: $content->imagePath(file: 'logo.svg'));
	}//end testImagePathWithoutAGenerator()

	/**
	 * With a URL generator an image is the instance's own path for it.
	 *
	 * @return void
	 */
	public function testImagePathThroughTheGenerator(): void {
		$urls = $this->createMock(originalClassName: \OCP\IURLGenerator::class);
		$urls->expects($this->once())->method('imagePath')->with('launchpad', 'logo.svg')->willReturn('/custom_apps/launchpad/img/logo.svg');
		$content = new DemoSeedContent(
			catalogue: $this->createMock(originalClassName: CatalogueService::class),
			announcements: $this->createMock(originalClassName: AnnouncementMapper::class),
			appConfig: $this->createMock(originalClassName: IAppConfig::class),
			urlGenerator: $urls,
		);

		self::assertSame(expected: '/custom_apps/launchpad/img/logo.svg', actual: $content->imagePath(file: 'logo.svg'));
	}//end testImagePathThroughTheGenerator()

	/**
	 * A stored value that is not a JSON list is replaced by the seed's hosts, each once.
	 *
	 * @return void
	 */
	public function testMergeAppConfigOverACorruptValue(): void {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturn('not json');
		$config->expects($this->once())->method('setValueString')->with('launchpad', 'allowed_hosts', '["a.example","b.example"]');
		$content = new DemoSeedContent(
			catalogue: $this->createMock(originalClassName: CatalogueService::class),
			announcements: $this->createMock(originalClassName: AnnouncementMapper::class),
			appConfig: $config,
		);

		$content->mergeAppConfig(values: ['allowed_hosts' => ['a.example', 'b.example', 'a.example']]);
	}//end testMergeAppConfigOverACorruptValue()
}//end class

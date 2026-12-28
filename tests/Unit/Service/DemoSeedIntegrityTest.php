<?php

/**
 * DemoSeedIntegrityTest
 *
 * Every shipped demo seed is consistent on its own and next to the others:
 * its ids and UUIDs are unique and fixed, every user, group and tile it
 * refers to exists in it, and no two seeds claim the same row.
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
 * @spec openspec/specs/demo-data-showcases/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\DashboardHierarchies;
use OCA\LaunchPad\Service\DemoSeedLanguages;
use OCA\LaunchPad\Service\DemoSeedFolder;
use OCA\LaunchPad\Service\DemoSeedAccounts;
use OCA\LaunchPad\Service\DemoSeedService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Checks the shipped seed files against each other and against themselves.
 */
class DemoSeedIntegrityTest extends TestCase {
	/**
	 * A UUID as the dashboard and announcement tables store it.
	 *
	 * @var string
	 */
	private const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

	/**
	 * A seed by id.
	 *
	 * @param string $seedId The seed id.
	 *
	 * @return array<string, mixed>
	 */
	private static function seed(string $seedId): array {
		$path = __DIR__ . '/../../../data/demo-seed/' . $seedId . '.json';
		return json_decode(json: (string)file_get_contents($path), associative: true, flags: JSON_THROW_ON_ERROR);
	}//end seed()

	/**
	 * Every shipped seed id.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function seedIds(): array {
		$ids = [];
		foreach (DemoSeedFolder::seedIds() as $seedId) {
			$ids[$seedId] = [$seedId];
		}

		return $ids;
	}//end seedIds()

	/**
	 * The ids of one kind of row in a seed: groups, users, dashboard UUIDs or announcement UUIDs.
	 *
	 * @param array<string, mixed> $seed The seed.
	 * @param string               $kind `groups`, `users`, `dashboards` or `announcements`.
	 *
	 * @return array<int, string>
	 */
	private static function idsOf(array $seed, string $kind): array {
		$column = 'id';
		if ($kind === 'dashboards' || $kind === 'announcements') {
			$column = 'uuid';
		}

		return array_map(callback: 'strval', array: array_column(array: $seed[$kind] ?? [], column_key: $column));
	}//end idsOf()

	/**
	 * The seed file names itself and every id and UUID in it is unique.
	 *
	 * @param string $seedId The seed id.
	 *
	 * @return void
	 */
	#[DataProvider('seedIds')]
	public function testIdsAndUuidsAreUnique(string $seedId): void {
		$seed = self::seed(seedId: $seedId);
		$this->assertSame(expected: $seedId, actual: $seed['seedId']);

		foreach (['groups', 'users', 'dashboards', 'announcements'] as $kind) {
			$ids = self::idsOf(seed: $seed, kind: $kind);
			if ($kind !== 'announcements' || array_key_exists(key: 'announcements', array: $seed) === true) {
				$this->assertNotSame(expected: [], actual: $ids, message: $kind);
			}
			$this->assertSame(expected: array_values(array_unique($ids)), actual: $ids, message: $kind);
		}

		$keys = array_column(array: $seed['dashboards'], column_key: 'key');
		$this->assertSame(expected: array_values(array_unique($keys)), actual: $keys);
		foreach ([...self::idsOf(seed: $seed, kind: 'dashboards'), ...self::idsOf(seed: $seed, kind: 'announcements')] as $uuid) {
			$this->assertMatchesRegularExpression(pattern: self::UUID_PATTERN, string: $uuid);
		}
	}//end testIdsAndUuidsAreUnique()

	/**
	 * Every user, group, tile and dashboard a seed refers to is one of its own.
	 *
	 * @param string $seedId The seed id.
	 *
	 * @return void
	 */
	#[DataProvider('seedIds')]
	public function testEveryReferenceResolvesInsideTheSeed(string $seedId): void {
		$seed   = self::seed(seedId: $seedId);
		$users  = self::idsOf(seed: $seed, kind: 'users');
		$groups = self::idsOf(seed: $seed, kind: 'groups');

		foreach ($seed['users'] as $user) {
			foreach ($user['groups'] as $group) {
				$this->assertContains(needle: $group, haystack: [...$groups, 'admin'], message: $user['id']);
			}
		}

		foreach ($seed['dashboards'] as $dashboard) {
			if ($dashboard['type'] === 'group_shared') {
				$this->assertContains(needle: $dashboard['group'], haystack: $groups, message: $dashboard['key']);
			} else {
				$this->assertContains(needle: $dashboard['owner'], haystack: $users, message: $dashboard['key']);
			}

			foreach ($dashboard['defaultFor'] ?? [] as $userId) {
				$this->assertContains(needle: $userId, haystack: $users, message: $dashboard['key']);
			}

			foreach ($dashboard['shares'] ?? [] as $share) {
				$audience = $users;
				if ($share['type'] === 'group') {
					$audience = $groups;
				}

				$this->assertContains(needle: $share['with'], haystack: $audience, message: $dashboard['key']);
			}

			foreach ($dashboard['widgets'] as $widget) {
				if (isset($widget['tile']) === true) {
					$this->assertArrayHasKey(key: $widget['tile'], array: $seed['tiles'], message: $dashboard['key']);
				}
			}
		}

		foreach ($seed['announcements'] ?? [] as $announcement) {
			$this->assertContains(needle: $announcement['author'], haystack: $users, message: $announcement['uuid']);
			foreach ($announcement['targetGroups'] as $group) {
				$this->assertContains(needle: $group, haystack: $groups, message: $announcement['uuid']);
			}
		}

		if (isset($seed['files']) === true) {
			$this->assertContains(needle: $seed['files']['owner'], haystack: $users);
			$this->assertContains(needle: $seed['files']['shareWithGroup'], haystack: $groups);
		}

		foreach ($seed['adminSettings']['announcement_editor_groups'] ?? [] as $group) {
			$this->assertContains(needle: $group, haystack: $groups);
		}

		foreach ((array) ($seed['delegations']['announcements'] ?? []) as $group) {
			$this->assertContains(needle: $group, haystack: $groups);
		}

		foreach (array_keys($seed['startDates']['offsets'] ?? []) as $userId) {
			$this->assertContains(needle: $userId, haystack: $users);
		}

		$uuids = self::idsOf(seed: $seed, kind: 'dashboards');
		foreach ($seed['publishing']['kioskPlaylists'] ?? [] as $playlist) {
			foreach ($playlist['entries'] as $entry) {
				$this->assertContains(needle: $entry['dashboardUuid'], haystack: $uuids);
			}
		}
	}//end testEveryReferenceResolvesInsideTheSeed()

	/**
	 * A seed has one first-run user, in no group and with no dashboard of its own.
	 *
	 * @param string $seedId The seed id.
	 *
	 * @return void
	 */
	#[DataProvider('seedIds')]
	public function testTheFirstRunUserHasNoDashboard(string $seedId): void {
		$seed     = self::seed(seedId: $seedId);
		$firstRun = array_values(array: array_filter(array: $seed['users'], callback: static fn (array $u): bool => ($u['firstRun'] ?? false) === true));
		if (($seed['accounts'] ?? '') === DemoSeedAccounts::ACCOUNTS_EXISTING) {
			// A seed on someone else's accounts never resets one to its first visit.
			$this->assertSame(expected: [], actual: $firstRun);
			return;
		}

		$this->assertCount(expectedCount: 1, haystack: $firstRun);
		$this->assertSame(expected: [], actual: $firstRun[0]['groups']);

		foreach ($seed['dashboards'] as $dashboard) {
			$this->assertNotSame(expected: $firstRun[0]['id'], actual: $dashboard['owner'] ?? null, message: $dashboard['key']);
			$this->assertNotContains(needle: $firstRun[0]['id'], haystack: $dashboard['defaultFor'] ?? [], message: $dashboard['key']);
		}
	}//end testTheFirstRunUserHasNoDashboard()

	/**
	 * No two seeds share a user, group, dashboard or announcement, so loading
	 * one seed never rewrites a row of another.
	 *
	 * @return void
	 */
	public function testSeedsDoNotShareRows(): void {
		foreach (['groups', 'users', 'dashboards', 'announcements'] as $kind) {
			$owner = [];
			foreach (DemoSeedFolder::seedIds() as $seedId) {
				foreach (self::idsOf(seed: self::seed(seedId: $seedId), kind: $kind) as $id) {
					$this->assertArrayNotHasKey(key: $id, array: $owner, message: $kind . ' ' . $id . ' is in ' . ($owner[$id] ?? '') . ' and ' . $seedId);
					$owner[$id] = $seedId;
				}
			}
		}
	}//end testSeedsDoNotShareRows()

	/**
	 * The Frankendesk seed keeps its UUIDs, so a re-run on a running demo
	 * updates its dashboards and announcements in place.
	 *
	 * @return void
	 */
	public function testFrankendeskUuidsAreFixed(): void {
		$seed = self::seed(seedId: 'frankendesk-boards');
		$this->assertSame(
			expected: [
				'today'               => 'f7a4d2e0-5c1b-4e8a-b3d6-000000000001',
				'team-lead'           => 'f7a4d2e0-5c1b-4e8a-b3d6-000000000006',
				'workplace'           => 'f7a4d2e0-5c1b-4e8a-b3d6-000000000002',
				'intranet'            => 'f7a4d2e0-5c1b-4e8a-b3d6-000000000003',
				'team-digital-policy' => 'f7a4d2e0-5c1b-4e8a-b3d6-000000000004',
				'management'          => 'f7a4d2e0-5c1b-4e8a-b3d6-000000000005',
			],
			actual: array_column(array: $seed['dashboards'], column_key: 'uuid', index_key: 'key')
		);
		$this->assertSame(
			expected: [
				// 100000000002 was the wiki maintenance notice: the Today board draws no banner.
				'f7a4d2e0-5c1b-4e8a-b3d6-100000000001', 'f7a4d2e0-5c1b-4e8a-b3d6-100000000003',
				'f7a4d2e0-5c1b-4e8a-b3d6-100000000004', 'f7a4d2e0-5c1b-4e8a-b3d6-100000000005',
			],
			actual: self::idsOf(seed: $seed, kind: 'announcements')
		);
	}//end testFrankendeskUuidsAreFixed()

	/**
	 * The Frankendesk seed is fictitious and host-neutral: every address is
	 * on an `.example` domain, every tile links to a path on the demo host,
	 * and it brings its own demo password.
	 *
	 * @return void
	 */
	public function testFrankendeskIsFictitiousAndHostNeutral(): void {
		$seed = self::seed(seedId: 'frankendesk-boards');
		foreach ($seed['users'] as $user) {
			$this->assertSame(expected: $user['id'] . '@joint-office.example', actual: $user['email']);
		}

		foreach ($seed['tiles'] as $key => $tile) {
			$this->assertStringStartsWith(prefix: '/', string: $tile['url'], message: $key);
		}

		$this->assertSame(expected: 'Frankendesk-demo-2026!', actual: $seed['defaultPassword']);
		$raw = (string)file_get_contents(__DIR__ . '/../../../data/demo-seed/frankendesk-boards.json');
		$this->assertStringNotContainsString(needle: '—', haystack: $raw);
	}//end testFrankendeskIsFictitiousAndHostNeutral()

	/**
	 * Inês's Today page opens on board LpToday's band: the figure tiles under the sentence at the board's width,
	 * no More button, the text at the board's left edge and height (compdiff frankendesk-LpToday titleX 112,
	 * titleY 124.8 vs 124).
	 *
	 * @spec openspec/changes/archive/2026-12-04-frankendesk-today-band/specs/demo-data-showcases/spec.md
	 *
	 * @return void
	 */
	public function testFrankendeskTodayBandFollowsTheBoard(): void {
		$seed  = self::seed(seedId: 'frankendesk-boards');
		$today = array_values(array: array_filter(array: $seed['dashboards'], callback: static fn (array $d): bool => ($d['key'] ?? '') === 'today'))[0];
		$title = array_values(array: array_filter(array: $today['widgets'], callback: static fn (array $w): bool => ($w['widgetId'] ?? '') === 'title'))[0];

		$this->assertSame(expected: 48, actual: $title['gridWidth']);
		$this->assertTrue(condition: $title['content']['figuresBelow']);
		$this->assertTrue(condition: $title['content']['figuresWrap']);
		$this->assertFalse(condition: $title['content']['showControls']);
		$this->assertSame(expected: 16, actual: $title['content']['inlineInset']);
		$this->assertSame(expected: -12, actual: $title['content']['blockOffset']);
		$this->assertSame(expected: '158px', actual: $title['styleConfig']['cssVars']['--cn-header-figure-min-width']);
	}//end testFrankendeskTodayBandFollowsTheBoard()

	/**
	 * The zuiddrecht maintenance notice reaches the communications team
	 * only: board LpIntranet1440 draws it, the Today, start, department and
	 * management boards do not.
	 *
	 * @spec openspec/changes/archive/2026-12-05-demo-seed-notice-on-intranet/specs/demo-data-showcases/spec.md
	 *
	 * @return void
	 */
	public function testZuiddrechtMaintenanceNoticeIsForTheIntranetReaders(): void {
		$seed    = self::seed(seedId: 'zuiddrecht-boards');
		$notices = array_values(array: array_filter(array: $seed['announcements'], callback: static fn (array $a): bool => ($a['kind'] ?? '') === 'notice'));

		$this->assertCount(expectedCount: 1, haystack: $notices);
		$this->assertSame(expected: ['communicatie'], actual: $notices[0]['targetGroups']);
	}//end testZuiddrechtMaintenanceNoticeIsForTheIntranetReaders()

	/**
	 * LpManagement's Filter card is reachable: the case-type chart publishes
	 * caseType and the dashboard names that level, in valid descriptors.
	 *
	 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/specs/cross-widget-filter/spec.md#requirement-req-cwf-011-a-dashboard-stores-its-hierarchies
	 *
	 * @return void
	 */
	public function testZuiddrechtManagementCaseTypeChartFiltersTheDashboard(): void {
		$seed       = self::seed(seedId: 'zuiddrecht-boards');
		$isManagement = static fn (array $d): bool => $d['key'] === 'management';
		$management   = array_values(array: array_filter(array: $seed['dashboards'], callback: $isManagement))[0];

		$hierarchies = (new DashboardHierarchies())->validated(value: $management['hierarchies']);
		$this->assertSame(expected: 'caseType', actual: $hierarchies[0]['levels'][0]['dimension']);
		$this->assertSame(expected: 'Case type', actual: $hierarchies[0]['levels'][0]['label']);

		$isCaseTypeChart = static fn (array $w): bool => ($w['customTitle'] ?? '') === 'Open cases per case type';
		$charts          = array_values(array: array_filter(array: $management['widgets'], callback: $isCaseTypeChart));
		$this->assertCount(expectedCount: 1, haystack: $charts);
		$this->assertSame(expected: [['dimension' => 'caseType']], actual: $charts[0]['content']['publishes']);
	}//end testZuiddrechtManagementCaseTypeChartFiltersTheDashboard()

	/**
	 * Today's welcome banner wears the plain look (board LpToday).
	 *
	 * @spec openspec/specs/default-widget-bundle/spec.md
	 *
	 * @return void
	 */
	public function testZuiddrechtTodaysWelcomeBannerIsPlain(): void {
		$today   = self::seed(seedId: 'zuiddrecht-boards')['dashboards'][0];
		$banners = array_values(array: array_filter(array: $today['widgets'], callback: static fn (array $w): bool => ($w['widgetId'] ?? '') === 'header' && ($w['content']['banner'] ?? false) === true));
		$this->assertCount(expectedCount: 1, haystack: $banners);
		// Board LpToday draws the welcome as one deep brand colour, no skyline.
		$this->assertSame(expected: 'plain', actual: $banners[0]['content']['bannerLook']);
	}//end testZuiddrechtTodaysWelcomeBannerIsPlain()

	/**
	 * Today's top right is the Woo announcement as an announcement card (board
	 * LpToday): an announcements placement on its own category without filter,
	 * no blocking acknowledgement on Today, and News does not repeat it.
	 *
	 * @spec openspec/changes/archive/2026-12-05-demo-seed-today-announcement-card/specs/announcements/spec.md
	 *
	 * @return void
	 */
	public function testZuiddrechtTodayShowsTheAnnouncementCard(): void {
		$seed  = self::seed(seedId: 'zuiddrecht-boards');
		$today = $seed['dashboards'][0];
		$this->assertSame(expected: 'Today', actual: $today['name']);

		$cards = array_values(array: array_filter(array: $today['widgets'], callback: static fn (array $w): bool => ($w['widgetId'] ?? '') === 'announcements' && ($w['content']['category'] ?? '') === 'Announcement'));
		$this->assertCount(expectedCount: 1, haystack: $cards);
		$this->assertFalse(condition: $cards[0]['content']['showFilter']);
		$this->assertSame(expected: 1, actual: $cards[0]['content']['limit']);
		// REQ-ACK-012: the placement is the card itself, in the announcement frame.
		$this->assertSame(expected: 'announcement', actual: $cards[0]['content']['frame']);
		// REQ-ANN-016: LpToday's small single card, so its read row fits the three-row card.
		$this->assertSame(expected: 'single', actual: $cards[0]['content']['display']);
		$this->assertSame(expected: 'small', actual: $cards[0]['content']['cardSize']);

		$acks = array_filter(array: $today['widgets'], callback: static fn (array $w): bool => (int)($w['requiresAcknowledgement'] ?? 0) === 1);
		$this->assertSame(expected: [], actual: $acks);

		$news = array_values(array: array_filter(array: $today['widgets'], callback: static fn (array $w): bool => ($w['customTitle'] ?? '') === 'News'));
		$this->assertSame(expected: ['Announcement'], actual: $news[0]['content']['excludeCategories']);

		$woo = array_values(array: array_filter(array: $seed['announcements'], callback: static fn (array $a): bool => ($a['category'] ?? '') === 'Announcement'));
		$this->assertCount(expectedCount: 1, haystack: $woo);
		$this->assertSame(expected: 1, actual: $woo[0]['requiresConfirmation']);
		$this->assertSame(expected: 4, actual: $woo[0]['confirmBeforeDays']);
	}//end testZuiddrechtTodayShowsTheAnnouncementCard()

	/**
	 * Every translation of a seed by language: `<seed>.<lang>.json`'s strings.
	 *
	 * @param string $seedId The seed id.
	 *
	 * @return array<string, array<string, string>>
	 */
	private static function translationsOf(string $seedId): array {
		$out = [];
		foreach ((array)glob(__DIR__ . '/../../../data/demo-seed/' . $seedId . '.*.json') as $file) {
			$out[basename((string)$file)] = json_decode(json: (string)file_get_contents((string)$file), associative: true, flags: JSON_THROW_ON_ERROR)['strings'];
		}

		return $out;
	}//end translationsOf()

	/**
	 * Every key a translation maps is a text of the seed, so a stale key
	 * shows when the seed changes.
	 *
	 * @param string $seedId The seed id.
	 *
	 * @return void
	 */
	#[DataProvider('seedIds')]
	public function testTranslationsMapOnlyTextsOfTheSeed(string $seedId): void {
		$raw   = (string)file_get_contents(__DIR__ . '/../../../data/demo-seed/' . $seedId . '.json');
		$files = self::translationsOf(seedId: $seedId);
		$this->assertNotSame(expected: [], actual: $files);
		foreach ($files as $file => $strings) {
			foreach (array_keys($strings) as $original) {
				$encoded = json_encode(value: (string)$original, flags: JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
				$this->assertStringContainsString(needle: (string)$encoded, haystack: $raw, message: $file . ' maps a stale text');
			}
		}
	}//end testTranslationsMapOnlyTextsOfTheSeed()

	/**
	 * Every text the loader writes per language (dashboard names and
	 * descriptions, tile names, announcement titles and texts, the column
	 * texts and the declared content paths of each widget) has an entry in every translation; a text that
	 * stays the same maps to itself (REQ-DEMO-013).
	 *
	 * @param string $seedId The seed id.
	 *
	 * @return void
	 */
	#[DataProvider('seedIds')]
	public function testTranslationsCoverEveryTranslatableText(string $seedId): void {
		$seed  = self::seed(seedId: $seedId);
		$texts = self::translatableTexts(seed: $seed);
		$this->assertNotSame(expected: [], actual: $texts);
		foreach (self::translationsOf(seedId: $seedId) as $file => $strings) {
			$missing = array_values(array_filter($texts, static fn (string $text): bool => isset($strings[$text]) === false));
			$this->assertSame(expected: [], actual: $missing, message: $file . ' misses texts of the seed');
		}
	}//end testTranslationsCoverEveryTranslatableText()

	/**
	 * The texts of a seed the loader writes as a language map, found by
	 * letting DemoSeedLanguages translate every string of the seed.
	 *
	 * @param array<string, mixed> $seed The seed.
	 *
	 * @return list<string>
	 */
	private static function translatableTexts(array $seed): array {
		$all = [];
		array_walk_recursive($seed, static function (mixed $value) use (&$all): void {
			if (is_string($value) === true && $value !== '') {
				$all[$value] = $value;
			}
		});
		$languages = new DemoSeedLanguages(source: 'xa', translations: ['xb' => $all]);

		$texts = [];
		foreach ((array)($seed['tiles'] ?? []) as $tile) {
			$texts[] = (string)($tile['name'] ?? '');
		}

		// Announcement titles and texts are written per language too (REQ-ATL-005).
		foreach ((array)($seed['announcements'] ?? []) as $announcement) {
			$texts[] = (string)($announcement['title'] ?? '');
			$texts[] = (string)($announcement['body'] ?? '');
		}

		foreach ((array)($seed['dashboards'] ?? []) as $dashboard) {
			$texts[] = (string)($dashboard['name'] ?? '');
			$texts[] = (string)($dashboard['description'] ?? '');
			foreach ((array)($dashboard['widgets'] ?? []) as $entry) {
				$placements = [$languages->placement(payload: (array)$entry, display: [])];
				if (is_array($entry['fallback'] ?? null) === true) {
					$placements[] = $languages->placement(payload: $entry['fallback'], display: []);
				}

				array_push($texts, ...self::mapSources(node: $placements));
			}
		}

		return array_values(array_unique(array_filter($texts, static fn (string $text): bool => $text !== '')));
	}//end translatableTexts()

	/**
	 * The source value of every `{xa, xb}` language map under a node.
	 *
	 * @param mixed $node The node.
	 *
	 * @return list<string>
	 */
	private static function mapSources(mixed $node): array {
		if (is_array($node) === false) {
			return [];
		}

		if (array_keys($node) === ['xa', 'xb']) {
			return [(string)$node['xa']];
		}

		$out = [];
		foreach ($node as $child) {
			array_push($out, ...self::mapSources(node: $child));
		}

		return $out;
	}//end mapSources()

	/**
	 * Every example file a seed names is a document it ships that an editor
	 * opens: an Office Open XML package with its main part, or a PDF.
	 *
	 * @param string $seedId The seed id.
	 *
	 * @return void
	 */
	#[DataProvider('seedIds')]
	public function testExampleFilesAreValidDocuments(string $seedId): void {
		$seed = self::seed(seedId: $seedId);
		if (isset($seed['files']) === false) {
			$this->assertSame(expected: DemoSeedAccounts::ACCOUNTS_EXISTING, actual: $seed['accounts'] ?? '', message: 'Only a seed on existing accounts ships without files');
			return;
		}

		$files = (array)$seed['files'];
		$names = (array)($files['names'] ?? []);
		$this->assertNotSame(expected: [], actual: $names);
		foreach ($names as $name) {
			$path = __DIR__ . '/../../../data/demo-seed/' . (string)($files['directory'] ?? '') . '/' . $name;
			$this->assertFileExists($path);
			$extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
			if ($extension === 'pdf') {
				$raw = (string)file_get_contents($path);
				$this->assertStringStartsWith(prefix: '%PDF-', string: $raw, message: $name);
				$this->assertStringContainsString(needle: '%%EOF', haystack: substr($raw, -16), message: $name);
				continue;
			}

			$main = ['docx' => 'word/document.xml', 'xlsx' => 'xl/workbook.xml'][$extension] ?? null;
			$this->assertNotNull(actual: $main, message: $name . ' has no known document type');
			$zip = new \ZipArchive();
			$this->assertTrue(condition: $zip->open($path) === true, message: $name);
			foreach (['[Content_Types].xml', '_rels/.rels', $main] as $part) {
				$xml = $zip->getFromName($part);
				$this->assertIsString(actual: $xml, message: $name . ' misses ' . $part);
				$this->assertNotFalse(condition: simplexml_load_string($xml), message: $name . ' ' . $part . ' is not well-formed');
			}

			$zip->close();
		}
	}//end testExampleFilesAreValidDocuments()

	/**
	 * No two placements of a dashboard share a grid cell, and none runs past
	 * the dashboard's columns.
	 *
	 * @param string $seedId The seed id.
	 *
	 * @return void
	 */
	#[DataProvider('seedIds')]
	public function testPlacementsFitTheGridWithoutOverlap(string $seedId): void {
		foreach (self::seed(seedId: $seedId)['dashboards'] as $dashboard) {
			$cells = [];
			foreach ($dashboard['widgets'] as $index => $widget) {
				$width  = ($widget['gridWidth'] ?? 2);
				$height = ($widget['gridHeight'] ?? 2);
				$this->assertLessThanOrEqual(maximum: $dashboard['gridColumns'], actual: $widget['gridX'] + $width, message: $dashboard['key'] . ' ' . $index);
				for ($x = $widget['gridX']; $x < $widget['gridX'] + $width; $x++) {
					for ($y = $widget['gridY']; $y < $widget['gridY'] + $height; $y++) {
						$this->assertArrayNotHasKey(key: $x . ':' . $y, array: $cells, message: $dashboard['key'] . ' placement ' . $index);
						$cells[$x . ':' . $y] = $index;
					}
				}
			}
		}
	}//end testPlacementsFitTheGridWithoutOverlap()
}//end class

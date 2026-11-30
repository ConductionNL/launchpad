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
		foreach (DemoSeedService::SEED_IDS as $seedId) {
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
			$this->assertNotSame(expected: [], actual: $ids, message: $kind);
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

		foreach ($seed['announcements'] as $announcement) {
			$this->assertContains(needle: $announcement['author'], haystack: $users, message: $announcement['uuid']);
			foreach ($announcement['targetGroups'] as $group) {
				$this->assertContains(needle: $group, haystack: $groups, message: $announcement['uuid']);
			}
		}

		$this->assertContains(needle: $seed['files']['owner'], haystack: $users);
		$this->assertContains(needle: $seed['files']['shareWithGroup'], haystack: $groups);
		foreach ($seed['adminSettings']['announcement_editor_groups'] ?? [] as $group) {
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
			foreach (DemoSeedService::SEED_IDS as $seedId) {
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
				'workplace'           => 'f7a4d2e0-5c1b-4e8a-b3d6-000000000002',
				'intranet'            => 'f7a4d2e0-5c1b-4e8a-b3d6-000000000003',
				'team-digital-policy' => 'f7a4d2e0-5c1b-4e8a-b3d6-000000000004',
				'management'          => 'f7a4d2e0-5c1b-4e8a-b3d6-000000000005',
			],
			actual: array_column(array: $seed['dashboards'], column_key: 'uuid', index_key: 'key')
		);
		$this->assertSame(
			expected: [
				'f7a4d2e0-5c1b-4e8a-b3d6-100000000001', 'f7a4d2e0-5c1b-4e8a-b3d6-100000000002', 'f7a4d2e0-5c1b-4e8a-b3d6-100000000003',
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
	 * Every text the Frankendesk translation maps is a text of the seed, so
	 * no translation is silently lost when the seed changes.
	 *
	 * @return void
	 */
	public function testFrankendeskTranslationsMapTextsOfTheSeed(): void {
		$seedId = 'frankendesk-boards';
		$raw   = (string)file_get_contents(__DIR__ . '/../../../data/demo-seed/' . $seedId . '.json');
		$files = glob(__DIR__ . '/../../../data/demo-seed/' . $seedId . '.*.json');
		$this->assertNotSame(expected: [], actual: $files);
		foreach ($files as $file) {
			$strings = json_decode(json: (string)file_get_contents($file), associative: true, flags: JSON_THROW_ON_ERROR)['strings'];
			foreach (array_keys($strings) as $original) {
				$encoded = json_encode(value: (string)$original, flags: JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
				$this->assertStringContainsString(needle: (string)$encoded, haystack: $raw, message: basename($file));
			}
		}
	}//end testFrankendeskTranslationsMapTextsOfTheSeed()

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
				$this->assertLessThanOrEqual(expected: $dashboard['gridColumns'], actual: $widget['gridX'] + $width, message: $dashboard['key'] . ' ' . $index);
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

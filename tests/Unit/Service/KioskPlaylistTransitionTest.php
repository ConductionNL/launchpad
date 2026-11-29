<?php

/**
 * KioskPlaylistTransitionTest
 *
 * A playlist's transition and the titles of its entries (REQ-KIOSK-002):
 * no transition fades, a chosen one is stored, an unknown one is refused
 * before anything is written, an update keeps or replaces it and stores the
 * new order, and the API payload names each entry's dashboard.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\KioskPlaylist;
use OCA\LaunchPad\Db\KioskPlaylistMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\KioskPlaylistDraft;
use OCA\LaunchPad\Service\KioskService;
use OCA\LaunchPad\Service\KioskStores;
use OCA\LaunchPad\Service\PublicShareService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IGroupManager;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for the playlist transition and the entries' titles.
 *
 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-1
 */
class KioskPlaylistTransitionTest extends TestCase {

	/**
	 * The playlists mapper.
	 *
	 * @var KioskPlaylistMapper&MockObject
	 */
	private $playlistMapper;

	/**
	 * The dashboards mapper.
	 *
	 * @var DashboardMapper&MockObject
	 */
	private $dashMapper;

	/**
	 * The service under test.
	 *
	 * @var KioskService
	 */
	private KioskService $service;

	/**
	 * Dashboard names by uuid; a uuid not listed was deleted.
	 *
	 * @var array<string, string>
	 */
	private array $names = ['uuid-A' => 'Vandaag', 'uuid-B' => 'Kantine'];

	/**
	 * The service over mappers that know two dashboards.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->playlistMapper = $this->createMock(originalClassName: KioskPlaylistMapper::class);
		$this->dashMapper     = $this->createMock(originalClassName: DashboardMapper::class);
		$this->dashMapper->method('findByUuid')->willReturnCallback(
			function (string $uuid): Dashboard {
				if (isset($this->names[$uuid]) === false) {
					throw new DoesNotExistException('gone');
				}

				$dashboard = new Dashboard();
				$dashboard->setUserId('alice');
				$dashboard->setName($this->names[$uuid]);
				return $dashboard;
			}
		);
		$this->playlistMapper->method('insert')->willReturnArgument(0);

		$random = $this->createMock(originalClassName: ISecureRandom::class);
		$random->method('generate')->willReturn(str_repeat('a', 64));

		$this->service = new KioskService(
			stores: new KioskStores(
				playlistMapper: $this->playlistMapper,
				dashMapper: $this->dashMapper,
				shareService: $this->createMock(originalClassName: PublicShareService::class),
				placementMapper: $this->createMock(originalClassName: WidgetPlacementMapper::class)
			),
			groupManager: $this->createMock(originalClassName: IGroupManager::class),
			secureRandom: $random,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}

	/**
	 * A draft over A then B with the given transition.
	 *
	 * @param string|null $transition The requested transition.
	 * @param list<string> $order      The entries' uuids.
	 *
	 * @return KioskPlaylistDraft
	 */
	private function draft(?string $transition, array $order = ['uuid-A', 'uuid-B']): KioskPlaylistDraft {
		return new KioskPlaylistDraft(
			name: 'Reception screens',
			entries: array_map(static fn (string $uuid) => ['dashboardUuid' => $uuid, 'dwellSeconds' => 45], $order),
			refresh: 300,
			transition: $transition
		);
	}

	/**
	 * A stored playlist of alice over A then B, fading or as given.
	 *
	 * @param string|null $transition The stored transition.
	 *
	 * @return KioskPlaylist
	 */
	private function stored(?string $transition = 'scroll'): KioskPlaylist {
		$playlist = new KioskPlaylist();
		$playlist->setId(4);
		$playlist->setCreatedBy('alice');
		$playlist->setEntries(
			(string)json_encode(
				[
					['dashboardUuid' => 'uuid-A', 'dwellSeconds' => 45],
					['dashboardUuid' => 'uuid-B', 'dwellSeconds' => 90],
				]
			)
		);
		$playlist->setTransition($transition);
		return $playlist;
	}

	/**
	 * A playlist without a transition fades.
	 *
	 * @return void
	 */
	public function testAPlaylistWithoutATransitionFades(): void {
		$created = $this->service->createPlaylist(draft: $this->draft(transition: null), callerId: 'alice');

		$this->assertSame(expected: 'fade', actual: $created->getTransition());
		$this->assertSame(expected: 'fade', actual: $created->jsonSerialize()['transition']);
	}

	/**
	 * Every transition can be chosen.
	 *
	 * @return void
	 */
	public function testEveryTransitionCanBeChosen(): void {
		foreach (KioskService::TRANSITIONS as $transition) {
			$created = $this->service->createPlaylist(draft: $this->draft(transition: $transition), callerId: 'alice');
			$this->assertSame(expected: $transition, actual: $created->jsonSerialize()['transition']);
		}

		$this->assertSame(expected: ['instant', 'fade', 'scroll', 'build'], actual: KioskService::TRANSITIONS);
	}

	/**
	 * An unknown transition is refused and nothing is created.
	 *
	 * @return void
	 */
	public function testAnUnknownTransitionIsRefusedAndNothingIsCreated(): void {
		$this->playlistMapper->expects($this->never())->method('insert');

		try {
			$this->service->createPlaylist(draft: $this->draft(transition: 'wipe'), callerId: 'alice');
			$this->fail(message: 'an unknown transition must be refused');
		} catch (InvalidArgumentException $e) {
			$this->assertStringContainsString(needle: 'transition', haystack: $e->getMessage());
		}
	}

	/**
	 * An update without a transition keeps the stored one and stores the new order.
	 *
	 * @return void
	 */
	public function testAnUpdateWithoutATransitionKeepsTheStoredOneAndStoresTheNewOrder(): void {
		$saved = null;
		$this->playlistMapper->method('findById')->willReturnCallback(
			function () use (&$saved) {
				return ($saved ?? $this->stored());
			}
		);
		$this->playlistMapper->method('update')->willReturnCallback(
			function (KioskPlaylist $entity) use (&$saved) {
				$saved = $entity;
				return $entity;
			}
		);

		$updated = $this->service->updatePlaylist(id: 4, draft: $this->draft(transition: null, order: ['uuid-B', 'uuid-A']), callerId: 'alice');

		$this->assertSame(expected: 'scroll', actual: $updated->getTransition());
		$this->assertSame(expected: ['uuid-B', 'uuid-A'], actual: array_column($updated->getEntriesArray(), 'dashboardUuid'));
	}

	/**
	 * An update with a transition replaces it.
	 *
	 * @return void
	 */
	public function testAnUpdateWithATransitionReplacesIt(): void {
		$this->playlistMapper->method('findById')->willReturn($this->stored());
		$this->playlistMapper->method('update')->willReturnArgument(0);

		$updated = $this->service->updatePlaylist(id: 4, draft: $this->draft(transition: 'build'), callerId: 'alice');

		$this->assertSame(expected: 'build', actual: $updated->getTransition());
	}

	/**
	 * An update with an unknown transition leaves the playlist unchanged.
	 *
	 * @return void
	 */
	public function testAnUpdateWithAnUnknownTransitionLeavesThePlaylistUnchanged(): void {
		$stored = $this->stored();
		$this->playlistMapper->method('findById')->willReturn($stored);
		$this->playlistMapper->expects($this->never())->method('update');

		$this->expectException(exception: InvalidArgumentException::class);
		try {
			$this->service->updatePlaylist(id: 4, draft: $this->draft(transition: 'wipe', order: ['uuid-B']), callerId: 'alice');
		} finally {
			$this->assertSame(expected: 'scroll', actual: $stored->getTransition());
			$this->assertCount(expectedCount: 2, haystack: $stored->getEntriesArray());
		}
	}

	/**
	 * The payload names each entrys dashboard and a gone one has no title.
	 *
	 * @return void
	 */
	public function testThePayloadNamesEachEntrysDashboardAndAGoneOneHasNoTitle(): void {
		$playlist = $this->stored(transition: null);
		$playlist->setEntries((string)json_encode([
			['dashboardUuid' => 'uuid-B', 'dwellSeconds' => 20],
			['dashboardUuid' => 'uuid-gone', 'dwellSeconds' => 20],
			['dashboardUuid' => 'uuid-A', 'dwellSeconds' => 30],
			['dashboardUuid' => 'uuid-B', 'dwellSeconds' => 40],
		]));

		$payload = $this->service->playlistPayload(playlist: $playlist);

		$this->assertSame(
			expected: [
				['dashboardUuid' => 'uuid-B', 'dwellSeconds' => 20, 'title' => 'Kantine'],
				['dashboardUuid' => 'uuid-gone', 'dwellSeconds' => 20, 'title' => null],
				['dashboardUuid' => 'uuid-A', 'dwellSeconds' => 30, 'title' => 'Vandaag'],
				['dashboardUuid' => 'uuid-B', 'dwellSeconds' => 40, 'title' => 'Kantine'],
			],
			actual: $payload['entries']
		);
		$this->assertSame(expected: 'fade', actual: $payload['transition']);
	}
}//end class

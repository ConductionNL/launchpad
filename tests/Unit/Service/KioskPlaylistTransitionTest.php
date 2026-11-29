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

	/** @var KioskPlaylistMapper&MockObject */
	private $playlistMapper;

	/** @var DashboardMapper&MockObject */
	private $dashMapper;

	private KioskService $service;

	/** @var array<string, string> Dashboard names by uuid; a uuid not listed was deleted. */
	private array $names = ['uuid-A' => 'Vandaag', 'uuid-B' => 'Kantine'];

	protected function setUp(): void {
		$this->playlistMapper = $this->createMock(KioskPlaylistMapper::class);
		$this->dashMapper     = $this->createMock(DashboardMapper::class);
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

		$random = $this->createMock(ISecureRandom::class);
		$random->method('generate')->willReturn(str_repeat('a', 64));

		$this->service = new KioskService(
			stores: new KioskStores(
				playlistMapper: $this->playlistMapper,
				dashMapper: $this->dashMapper,
				shareService: $this->createMock(PublicShareService::class),
				placementMapper: $this->createMock(WidgetPlacementMapper::class)
			),
			groupManager: $this->createMock(IGroupManager::class),
			secureRandom: $random,
			logger: $this->createMock(LoggerInterface::class)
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
		$playlist->setEntries((string)json_encode([['dashboardUuid' => 'uuid-A', 'dwellSeconds' => 45], ['dashboardUuid' => 'uuid-B', 'dwellSeconds' => 90]]));
		$playlist->setTransition($transition);
		return $playlist;
	}

	public function testAPlaylistWithoutATransitionFades(): void {
		$created = $this->service->createPlaylist(draft: $this->draft(transition: null), callerId: 'alice');

		$this->assertSame('fade', $created->getTransition());
		$this->assertSame('fade', $created->jsonSerialize()['transition']);
	}

	public function testEveryTransitionCanBeChosen(): void {
		foreach (KioskService::TRANSITIONS as $transition) {
			$created = $this->service->createPlaylist(draft: $this->draft(transition: $transition), callerId: 'alice');
			$this->assertSame($transition, $created->jsonSerialize()['transition']);
		}

		$this->assertSame(['instant', 'fade', 'scroll', 'build'], KioskService::TRANSITIONS);
	}

	public function testAnUnknownTransitionIsRefusedAndNothingIsCreated(): void {
		$this->playlistMapper->expects($this->never())->method('insert');

		try {
			$this->service->createPlaylist(draft: $this->draft(transition: 'wipe'), callerId: 'alice');
			$this->fail('an unknown transition must be refused');
		} catch (InvalidArgumentException $e) {
			$this->assertStringContainsString('transition', $e->getMessage());
		}
	}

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

		$this->assertSame('scroll', $updated->getTransition());
		$this->assertSame(['uuid-B', 'uuid-A'], array_column($updated->getEntriesArray(), 'dashboardUuid'));
	}

	public function testAnUpdateWithATransitionReplacesIt(): void {
		$this->playlistMapper->method('findById')->willReturn($this->stored());
		$this->playlistMapper->method('update')->willReturnArgument(0);

		$updated = $this->service->updatePlaylist(id: 4, draft: $this->draft(transition: 'build'), callerId: 'alice');

		$this->assertSame('build', $updated->getTransition());
	}

	public function testAnUpdateWithAnUnknownTransitionLeavesThePlaylistUnchanged(): void {
		$stored = $this->stored();
		$this->playlistMapper->method('findById')->willReturn($stored);
		$this->playlistMapper->expects($this->never())->method('update');

		$this->expectException(InvalidArgumentException::class);
		try {
			$this->service->updatePlaylist(id: 4, draft: $this->draft(transition: 'wipe', order: ['uuid-B']), callerId: 'alice');
		} finally {
			$this->assertSame('scroll', $stored->getTransition());
			$this->assertCount(2, $stored->getEntriesArray());
		}
	}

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
			[
				['dashboardUuid' => 'uuid-B', 'dwellSeconds' => 20, 'title' => 'Kantine'],
				['dashboardUuid' => 'uuid-gone', 'dwellSeconds' => 20, 'title' => null],
				['dashboardUuid' => 'uuid-A', 'dwellSeconds' => 30, 'title' => 'Vandaag'],
				['dashboardUuid' => 'uuid-B', 'dwellSeconds' => 40, 'title' => 'Kantine'],
			],
			$payload['entries']
		);
		$this->assertSame('fade', $payload['transition']);
	}
}//end class

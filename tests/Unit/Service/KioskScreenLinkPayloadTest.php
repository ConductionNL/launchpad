<?php

/**
 * KioskScreenLinkPayloadTest
 *
 * The Kiosk tab names the maker of a screen link (REQ-KIOSK-008): a screen
 * link's payload carries `createdByName`, the user id when no name can be
 * read, and a playlist made on the Kiosk tab carries none.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\KioskPlaylist;
use OCA\LaunchPad\Db\KioskPlaylistMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\KioskService;
use OCA\LaunchPad\Service\KioskStores;
use OCA\LaunchPad\Service\PublicShareService;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for the maker's name on a screen link's payload.
 *
 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
 */
class KioskScreenLinkPayloadTest extends TestCase {

	/**
	 * The service over a user manager that knows Pieter only.
	 *
	 * @return KioskService
	 */
	private function service(): KioskService {
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('getDisplayName')->willReturnMap([['pieter', 'Pieter Jansen'], ['gone', null]]);

		return new KioskService(
			stores: new KioskStores(
				playlistMapper: $this->createMock(originalClassName: KioskPlaylistMapper::class),
				dashMapper: $this->createMock(originalClassName: DashboardMapper::class),
				placementMapper: $this->createMock(originalClassName: WidgetPlacementMapper::class),
				shareService: $this->createMock(originalClassName: PublicShareService::class)
			),
			groupManager: $this->createMock(originalClassName: IGroupManager::class),
			secureRandom: $this->createMock(originalClassName: ISecureRandom::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			userManager: $users
		);
	}

	/**
	 * A playlist made by the given user, a screen link when a dashboard is named.
	 *
	 * @param string      $createdBy     The maker's user id.
	 * @param string|null $dashboardUuid The screen link's dashboard, or null.
	 *
	 * @return KioskPlaylist
	 */
	private function playlist(string $createdBy, ?string $dashboardUuid): KioskPlaylist {
		$playlist = new KioskPlaylist();
		$playlist->setName('Kantine');
		$playlist->setEntries('[]');
		$playlist->setCreatedBy($createdBy);
		$playlist->setScreenDashboardUuid($dashboardUuid);
		return $playlist;
	}

	/**
	 * A screen link names its maker by display name.
	 *
	 * @return void
	 */
	public function testAScreenLinkNamesItsMaker(): void {
		$payload = $this->service()->playlistPayload(playlist: $this->playlist(createdBy: 'pieter', dashboardUuid: 'dash-1'));

		$this->assertSame(expected: 'Pieter Jansen', actual: $payload['createdByName']);
	}

	/**
	 * A maker without a readable name is shown by user id.
	 *
	 * @return void
	 */
	public function testAMakerWithoutANameIsShownByUserId(): void {
		$payload = $this->service()->playlistPayload(playlist: $this->playlist(createdBy: 'gone', dashboardUuid: 'dash-1'));

		$this->assertSame(expected: 'gone', actual: $payload['createdByName']);
	}

	/**
	 * A playlist made on the Kiosk tab carries no maker name.
	 *
	 * @return void
	 */
	public function testAPlaylistCarriesNoMakerName(): void {
		$payload = $this->service()->playlistPayload(playlist: $this->playlist(createdBy: 'pieter', dashboardUuid: null));

		$this->assertArrayNotHasKey(key: 'createdByName', array: $payload);
	}
}//end class

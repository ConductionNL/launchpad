<?php

/**
 * McpExternalToolsTest
 *
 * @category  Test
 * @package   Unit\Mcp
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

namespace Unit\Mcp;

use InvalidArgumentException;
use OCA\LaunchPad\Db\KioskPlaylist;
use OCA\LaunchPad\Db\PublicShare;
use OCA\LaunchPad\Mcp\McpArgumentValidator;
use OCA\LaunchPad\Mcp\McpDashboardGate;
use OCA\LaunchPad\Mcp\McpExternalSources;
use OCA\LaunchPad\Mcp\McpExternalTools;
use OCA\LaunchPad\Service\KioskPlaylistDraft;
use OCA\LaunchPad\Service\KioskService;
use OCA\LaunchPad\Service\PublicShareService;
use OCA\LaunchPad\Service\SharingLimits;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The kiosk playlist and public share link tools check their arguments, then the
 * signed-in user, then call the service as the caller and turn a failure into a refusal.
 */
#[CoversClass(McpExternalTools::class)]
#[UsesClass(McpArgumentValidator::class)]
#[UsesClass(McpExternalSources::class)]
#[UsesClass(KioskPlaylistDraft::class)]
class McpExternalToolsTest extends TestCase {

	private const UUID = '0b1e8a52-6c1f-4c3a-9d55-1a2b3c4d5e6f';

	/**
	 * @var McpDashboardGate&MockObject
	 */
	private McpDashboardGate $gate;

	/**
	 * @var KioskService&MockObject
	 */
	private KioskService $kiosk;

	/**
	 * @var PublicShareService&MockObject
	 */
	private PublicShareService $links;

	/**
	 * @var SharingLimits&MockObject
	 */
	private SharingLimits $limits;

	/**
	 * Build the doubles; the caller is signed in as alice.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->gate = $this->createMock(type: McpDashboardGate::class);
		$this->gate->method('currentUserId')->willReturn('alice');
		$this->gate->method('requireUser')->willReturn(null);
		$this->kiosk  = $this->createMock(type: KioskService::class);
		$this->links  = $this->createMock(type: PublicShareService::class);
		$this->limits = $this->createMock(type: SharingLimits::class);
	}//end setUp()

	/**
	 * The tools over the doubles and the real argument validator.
	 *
	 * @return McpExternalTools
	 */
	private function tools(): McpExternalTools {
		return new McpExternalTools(
			gate: $this->gate,
			validator: new McpArgumentValidator(),
			external: new McpExternalSources(kiosk: $this->kiosk, links: $this->links, limits: $this->limits)
		);
	}//end tools()

	/**
	 * A playlist double that serialises to this array.
	 *
	 * @param array<string, mixed> $data What it serialises to.
	 *
	 * @return KioskPlaylist
	 */
	private function playlist(array $data): KioskPlaylist {
		$playlist = $this->createStub(type: KioskPlaylist::class);
		$playlist->method('jsonSerialize')->willReturn($data);

		return $playlist;
	}//end playlist()

	/**
	 * A signed-out caller is refused before the playlists are listed.
	 *
	 * @return void
	 */
	public function testListRefusesASignedOutCaller(): void {
		$gate = $this->createMock(type: McpDashboardGate::class);
		$gate->method('requireUser')->willReturn(McpArgumentValidator::error(code: 'unauthenticated', message: 'no'));
		$this->kiosk->expects($this->never())->method('listPlaylists');
		$tools = new McpExternalTools(
			gate: $gate,
			validator: new McpArgumentValidator(),
			external: new McpExternalSources(kiosk: $this->kiosk, links: $this->links)
		);

		$this->assertSame(expected: 'unauthenticated', actual: $tools->listKioskPlaylists(args: [])['error']);
	}//end testListRefusesASignedOutCaller()

	/**
	 * The caller's playlists come back as serialised items.
	 *
	 * @return void
	 */
	public function testListReturnsTheCallersPlaylists(): void {
		$this->kiosk->expects($this->once())->method('listPlaylists')->with('alice')
			->willReturn([$this->playlist(data: ['id' => 1]), $this->playlist(data: ['id' => 2])]);

		$result = $this->tools()->listKioskPlaylists(args: []);

		$this->assertSame(expected: ['items' => [['id' => 1], ['id' => 2]]], actual: $result);
	}//end testListReturnsTheCallersPlaylists()

	/**
	 * Playlist arguments that are wrong are refused before the user check or the service.
	 *
	 * @return void
	 */
	public function testCreateRefusesBadPlaylistArguments(): void {
		$this->kiosk->expects($this->never())->method('createPlaylist');

		$noName    = $this->tools()->createKioskPlaylist(args: ['name' => '', 'entries' => []]);
		$noEntries = $this->tools()->createKioskPlaylist(args: ['name' => 'Lobby', 'entries' => 'all']);
		$badRefresh = $this->tools()->createKioskPlaylist(args: ['name' => 'Lobby', 'entries' => [], 'refreshSeconds' => '30']);

		$this->assertSame(expected: 'invalid_arguments', actual: $noName['error']);
		$this->assertSame(expected: 'Argument entries must be a list of playlist entries.', actual: $noEntries['message']);
		$this->assertSame(expected: 'Argument refreshSeconds must be an integer.', actual: $badRefresh['message']);
	}//end testCreateRefusesBadPlaylistArguments()

	/**
	 * A valid playlist is created for the caller with the default refresh when none is given.
	 *
	 * @return void
	 */
	public function testCreateBuildsTheDraftAndCallsTheService(): void {
		$entries = [['dashboardUuid' => self::UUID, 'dwellSeconds' => 20]];
		$this->kiosk->expects($this->once())->method('createPlaylist')->with(
			$this->callback(callback: 
				static fn (KioskPlaylistDraft $draft): bool => $draft->name === 'Lobby'
					&& $draft->entries === [['dashboardUuid' => self::UUID, 'dwellSeconds' => 20]]
					&& $draft->refresh === KioskService::REFRESH_DEFAULT
			),
			'alice'
		)->willReturn($this->playlist(data: ['id' => 7]));

		$result = $this->tools()->createKioskPlaylist(args: ['name' => 'Lobby', 'entries' => $entries]);

		$this->assertSame(expected: ['id' => 7], actual: $result);
	}//end testCreateBuildsTheDraftAndCallsTheService()

	/**
	 * A service failure while creating comes back as a refusal, not an exception.
	 *
	 * @return void
	 */
	public function testCreateTurnsAServiceFailureIntoARefusal(): void {
		$this->kiosk->method('createPlaylist')->willThrowException(new InvalidArgumentException('Too many entries.'));

		$result = $this->tools()->createKioskPlaylist(args: ['name' => 'Lobby', 'entries' => []]);

		$this->assertSame(expected: ['isError' => true, 'error' => 'invalid_arguments', 'message' => 'Too many entries.'], actual: $result);
	}//end testCreateTurnsAServiceFailureIntoARefusal()

	/**
	 * An update needs a positive playlist id, and passes the id and the requested refresh on.
	 *
	 * @return void
	 */
	public function testUpdateChecksTheIdAndPassesTheRefresh(): void {
		$refused = $this->tools()->updateKioskPlaylist(args: ['playlistId' => 0, 'name' => 'Lobby', 'entries' => []]);
		$this->assertSame(expected: 'Argument playlistId must be a positive integer.', actual: $refused['message']);

		$this->kiosk->expects($this->once())->method('updatePlaylist')->with(
			4,
			$this->callback(callback: static fn (KioskPlaylistDraft $draft): bool => $draft->refresh === 45),
			'alice'
		)->willReturn($this->playlist(data: ['id' => 4]));

		$result = $this->tools()->updateKioskPlaylist(args: ['playlistId' => 4, 'name' => 'Lobby', 'entries' => [], 'refreshSeconds' => 45]);

		$this->assertSame(expected: ['id' => 4], actual: $result);
	}//end testUpdateChecksTheIdAndPassesTheRefresh()

	/**
	 * Deleting a playlist revokes it for the caller; an unknown playlist answers not_found.
	 *
	 * @return void
	 */
	public function testDeleteRevokesThePlaylist(): void {
		$this->kiosk->expects($this->exactly(count: 2))->method('revokePlaylist')->willReturnCallback(
			callback: static function (int $id, string $callerId): void {
				if ($id === 99) {
					throw new DoesNotExistException('none');
				}
			}
		);

		$this->assertSame(expected: ['revoked' => true], actual: $this->tools()->deleteKioskPlaylist(args: ['playlistId' => 3]));
		$this->assertSame(expected: 'not_found', actual: $this->tools()->deleteKioskPlaylist(args: ['playlistId' => 99])['error']);
		$this->assertSame(expected: 'invalid_arguments', actual: $this->tools()->deleteKioskPlaylist(args: ['playlistId' => 'x'])['error']);
	}//end testDeleteRevokesThePlaylist()

	/**
	 * A public link is refused for a bad uuid, a blank password or an expiry that is too short.
	 *
	 * @return void
	 */
	public function testCreateShareLinkChecksItsArguments(): void {
		$this->links->expects($this->never())->method('createPublicShare');

		$badUuid = $this->tools()->createPublicShareLink(args: ['dashboardUuid' => 'nope']);
		$badPassword = $this->tools()->createPublicShareLink(args: ['dashboardUuid' => self::UUID, 'password' => '']);
		$badExpiry = $this->tools()->createPublicShareLink(args: ['dashboardUuid' => self::UUID, 'expiresAt' => '2027']);

		$this->assertSame(expected: 'Argument dashboardUuid must be a UUID.', actual: $badUuid['message']);
		$this->assertSame(expected: 'invalid_arguments', actual: $badPassword['error']);
		$this->assertStringContainsString(needle: 'expiresAt', haystack: $badExpiry['message']);
	}//end testCreateShareLinkChecksItsArguments()

	/**
	 * A permitted public link is checked against the sharing limits, then created for the caller.
	 *
	 * @return void
	 */
	public function testCreateShareLinkChecksTheLimitsThenCreatesTheLink(): void {
		$this->limits->expects($this->once())->method('assertMayCreatePublicLink')->with('alice', '2027-01-31T00:00:00Z');
		$share = $this->createStub(type: PublicShare::class);
		$share->method('jsonSerialize')->willReturn(['token' => 'abc']);
		$this->links->expects($this->once())->method('createPublicShare')
			->with(self::UUID, 'alice', 'pw', '2027-01-31T00:00:00Z')->willReturn($share);

		$result = $this->tools()->createPublicShareLink(
			args: ['dashboardUuid' => self::UUID, 'password' => 'pw', 'expiresAt' => '2027-01-31T00:00:00Z']
		);

		$this->assertSame(expected: ['token' => 'abc'], actual: $result);
	}//end testCreateShareLinkChecksTheLimitsThenCreatesTheLink()

	/**
	 * A limit that refuses the link stops it before it is created, as a refusal.
	 *
	 * @return void
	 */
	public function testCreateShareLinkStopsWhenTheLimitsRefuse(): void {
		$this->limits->method('assertMayCreatePublicLink')->willThrowException(
			new InvalidArgumentException('A public link needs an expiry date (expiresAt).')
		);
		$this->links->expects($this->never())->method('createPublicShare');

		$result = $this->tools()->createPublicShareLink(args: ['dashboardUuid' => self::UUID]);

		$this->assertSame(expected: 'invalid_arguments', actual: $result['error']);
		$this->assertSame(expected: 'A public link needs an expiry date (expiresAt).', actual: $result['message']);
	}//end testCreateShareLinkStopsWhenTheLimitsRefuse()

	/**
	 * Revoking a link needs a uuid and a positive share id, and revokes it as the caller.
	 *
	 * @return void
	 */
	public function testRevokeShareLinkRevokesAsTheCaller(): void {
		$this->assertSame(
			expected: 'Argument shareId must be a positive integer.',
			actual: $this->tools()->revokePublicShareLink(args: ['dashboardUuid' => self::UUID, 'shareId' => -1])['message']
		);

		$this->links->expects($this->once())->method('revokeShare')->with(self::UUID, 12, 'alice');

		$this->assertSame(
			expected: ['revoked' => true],
			actual: $this->tools()->revokePublicShareLink(args: ['dashboardUuid' => self::UUID, 'shareId' => 12])
		);
	}//end testRevokeShareLinkRevokesAsTheCaller()

	/**
	 * A failure while revoking is reported as a refusal and not as a revocation.
	 *
	 * @return void
	 */
	public function testRevokeShareLinkReportsAFailure(): void {
		$this->links->method('revokeShare')->willThrowException(new DoesNotExistException('none'));

		$result = $this->tools()->revokePublicShareLink(args: ['dashboardUuid' => self::UUID, 'shareId' => 12]);

		$this->assertSame(expected: 'not_found', actual: $result['error']);
		$this->assertArrayNotHasKey(key: 'revoked', array: $result);
	}//end testRevokeShareLinkReportsAFailure()
}//end class

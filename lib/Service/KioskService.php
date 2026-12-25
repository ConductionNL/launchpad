<?php

/**
 * KioskService
 *
 * Business logic for kiosk playlists — named, ordered lists of dashboards
 * rendered chrome-less on wall displays and addressed by a single token URL.
 *
 * A playlist token is an anonymous read grant over every referenced
 * dashboard, so creation and update validate owner-or-admin permission per
 * entry (reusing the dashboard-public-share authorization rule). The public
 * render path re-checks dashboard existence and SKIPS (does not error) any
 * entry whose dashboard has since been deleted.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/dashboard-kiosk-mode/tasks.md#task-3
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use DateTime;
use InvalidArgumentException;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\KioskPlaylist;
use OCA\LaunchPad\Exception\PlaylistNotFoundException;
use OCA\LaunchPad\Kernel\Contracts\ConditionalServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\Security\ISecureRandom;
use Psr\Log\LoggerInterface;

/**
 * Service for kiosk-playlist lifecycle management and public render.
 *
 * @spec openspec/changes/dashboard-kiosk-mode/tasks.md#task-3
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A playlist entry carries its
 *                                                  dashboard's widget
 *                                                  placements, as the public
 *                                                  share render does.
 */
class KioskService {

	/**
	 * Minimum dwell time per entry, in seconds.
	 *
	 * @var integer
	 */
	public const DWELL_MIN = 10;

	/**
	 * Maximum dwell time per entry, in seconds (24 hours).
	 *
	 * @var integer
	 */
	public const DWELL_MAX = 86400;

	/**
	 * Minimum in-place refresh interval, in seconds.
	 *
	 * @var integer
	 */
	public const REFRESH_MIN = 30;

	/**
	 * Maximum in-place refresh interval, in seconds (24 hours).
	 *
	 * @var integer
	 */
	public const REFRESH_MAX = 86400;

	/**
	 * Default in-place refresh interval, in seconds.
	 *
	 * @var integer
	 */
	public const REFRESH_DEFAULT = 300;

	/**
	 * The transitions a playlist can pass between dashboards with (REQ-KIOSK-010).
	 *
	 * @var list<string>
	 */
	public const TRANSITIONS = ['instant', 'fade', 'scroll', 'build'];

	/**
	 * The transition of a playlist that names none (REQ-KIOSK-002).
	 *
	 * @var string
	 */
	public const TRANSITION_DEFAULT = 'fade';

	/**
	 * Constructor.
	 *
	 * @param KioskStores     $stores The playlist, dashboard and placement mappers and the share service.
	 * @param IGroupManager   $groupManager NC group manager for admin scoping.
	 * @param ISecureRandom   $secureRandom CSPRNG for token generation.
	 * @param LoggerInterface $logger PSR-3 logger.
	 * @param ConditionalServiceInterface|null $visibility Applies the widget visibility rules.
	 * @param IUserManager|null $userManager Display name of a screen link's maker.
	 * @param PlacementReader|null $reader The published version (publication-is-a-version REQ-PUB-003).
	 * @param InstanceNcWidgets|null $ncWidgets Leaves out a Nextcloud widget the instance does not have (REQ-WDG-074).
	 */
	public function __construct(
		private readonly KioskStores $stores,
		private readonly IGroupManager $groupManager,
		private readonly ISecureRandom $secureRandom,
		private readonly LoggerInterface $logger,
		private readonly ?ConditionalServiceInterface $visibility = null,
		private readonly ?IUserManager $userManager = null,
		private readonly ?PlacementReader $reader = null,
		private readonly ?InstanceNcWidgets $ncWidgets = null,
	) {
	}//end __construct()

	/**
	 * Create a new kiosk playlist.
	 *
	 * Validates owner-or-admin permission for every referenced dashboard
	 * (REQ-KIOSK-002): a single unauthorized dashboard rejects the whole
	 * request. Dwell and refresh values are clamped before storage; the
	 * transition defaults to fade and an unknown one is refused.
	 *
	 * @param KioskPlaylistDraft $draft    Name, raw entries, refresh interval and transition.
	 * @param string             $callerId User ID of the creating user.
	 *
	 * @return KioskPlaylist The new playlist with URL populated.
	 *
	 * @throws OCSForbiddenException When the caller may not share a referenced dashboard.
	 * @throws InvalidArgumentException When the transition is not one of TRANSITIONS (HTTP 400).
	 *
	 * @spec openspec/changes/dashboard-kiosk-mode/tasks.md#task-3
	 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-1
	 */
	public function createPlaylist(KioskPlaylistDraft $draft, string $callerId): KioskPlaylist {
		$transition = $this->checkTransition(transition: ($draft->transition ?? self::TRANSITION_DEFAULT));

		$normalised = $this->validateAndNormaliseEntries(
			entries: $draft->entries,
			callerId: $callerId
		);

		$playlist = $this->newPlaylist(
			name: $draft->name,
			entries: $normalised,
			refresh: $this->clampRefresh(refresh: $draft->refresh),
			callerId: $callerId
		);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- Entity setters resolve via __call.
		$playlist->setTransition($transition);

		$saved = $this->stores->playlistMapper->insert(entity: $playlist);

		$this->logger->debug(
			message: sprintf('launchpad: kiosk playlist created by %s', $callerId),
			context: ['app' => 'launchpad']
		);

		return $saved;
	}//end createPlaylist()

	/**
	 * A new, unsaved playlist with a fresh 64-character token, its creator
	 * and its creation time; the entries are stored as given.
	 *
	 * @param string                                                    $name     The playlist name.
	 * @param array<int, array{dashboardUuid: string, dwellSeconds: int}> $entries  Validated entries.
	 * @param int                                                       $refresh  Refresh interval in seconds.
	 * @param string                                                    $callerId The creator.
	 *
	 * @return KioskPlaylist The unsaved playlist.
	 *
	 * @spec openspec/changes/archive/2026-11-27-dashboard-show-on-a-screen/tasks.md#task-3
	 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-1
	 */
	public function newPlaylist(string $name, array $entries, int $refresh, string $callerId): KioskPlaylist {
		$playlist = new KioskPlaylist();
		// phpcs:disable CustomSn.Functions.NamedParameters -- Entity magic __call breaks with named args.
		$playlist->setName($name);
		$playlist->setToken(
			$this->secureRandom->generate(
				length: 64,
				characters: ISecureRandom::CHAR_UPPER . ISecureRandom::CHAR_LOWER . ISecureRandom::CHAR_DIGITS
			)
		);
		$playlist->setEntries((string)json_encode($entries));
		$playlist->setRefreshSeconds($refresh);
		$playlist->setTransition(self::TRANSITION_DEFAULT);
		$playlist->setCreatedBy($callerId);
		$playlist->setCreatedAt((new DateTime())->format('Y-m-d H:i:s'));
		// phpcs:enable CustomSn.Functions.NamedParameters

		return $playlist;
	}//end newPlaylist()

	/**
	 * Update an existing kiosk playlist.
	 *
	 * Re-validates owner-or-admin permission for every referenced dashboard
	 * (REQ-KIOSK-002). On any unauthorized entry the playlist is left
	 * unchanged and OCSForbiddenException is thrown.
	 *
	 * @param int $id Playlist primary key.
	 * @param KioskPlaylistDraft $draft    New name, raw entries and refresh interval.
	 * @param string             $callerId Caller user ID.
	 *
	 * @return KioskPlaylist The updated playlist with URL populated.
	 *
	 * @throws PlaylistNotFoundException When the playlist does not exist or is revoked.
	 * @throws OCSForbiddenException When the caller may not edit it or share a dashboard.
	 * @throws InvalidArgumentException When the playlist is a screen link, or the transition is unknown (HTTP 400).
	 *
	 * @spec openspec/changes/dashboard-kiosk-mode/tasks.md#task-3
	 * @spec openspec/changes/archive/2026-11-27-dashboard-show-on-a-screen/tasks.md#task-3
	 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-1
	 */
	public function updatePlaylist(int $id, KioskPlaylistDraft $draft, string $callerId): KioskPlaylist {
		$playlist = $this->resolveOwnedPlaylist(id: $id, callerId: $callerId);

		// REQ-KIOSK-006: a screen link shows its one dashboard; it does not grow into a rotation.
		if ($playlist->getScreenDashboardUuid() !== null) {
			throw new InvalidArgumentException(message: 'A screen link cannot be edited.');
		}

		// No transition in the request keeps the stored one.
		$transition = null;
		if ($draft->transition !== null) {
			$transition = $this->checkTransition(transition: $draft->transition);
		}

		$normalised = $this->validateAndNormaliseEntries(
			entries: $draft->entries,
			callerId: $callerId
		);

		// phpcs:disable CustomSn.Functions.NamedParameters
		$playlist->setName($draft->name);
		$playlist->setEntries((string)json_encode($normalised));
		$playlist->setRefreshSeconds($this->clampRefresh(refresh: $draft->refresh));
		if ($transition !== null) {
			$playlist->setTransition($transition);
		}

		// phpcs:enable CustomSn.Functions.NamedParameters

		$saved = $this->stores->playlistMapper->update(entity: $playlist);
		return $this->stores->playlistMapper->findById(id: (int)$saved->getId());
	}//end updatePlaylist()

	/**
	 * List playlists visible to the caller.
	 *
	 * Regular users see their own active playlists; admins see all active
	 * playlists (REQ-KIOSK-002).
	 *
	 * @param string $callerId Caller user ID.
	 *
	 * @return KioskPlaylist[]
	 *
	 * @spec openspec/changes/dashboard-kiosk-mode/tasks.md#task-3
	 */
	public function listPlaylists(string $callerId): array {
		if ($this->groupManager->isAdmin(userId: $callerId) === true) {
			return $this->stores->playlistMapper->findAllActive();
		}

		return $this->stores->playlistMapper->findByCreator(createdBy: $callerId);
	}//end listPlaylists()

	/**
	 * A playlist as the API returns it: its JSON shape with each entry's
	 * dashboard title next to its uuid, so no client has to show a uuid
	 * (REQ-KIOSK-002). A deleted dashboard's entry has a null title. A
	 * screen link also carries `createdByName` for the Kiosk tab (REQ-KIOSK-008).
	 *
	 * @param KioskPlaylist $playlist The playlist.
	 *
	 * @return array The playlist payload.
	 *
	 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-1
	 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
	 */
	public function playlistPayload(KioskPlaylist $playlist): array {
		$payload = $playlist->jsonSerialize();
		$titles  = [];
		foreach ($payload['entries'] as $index => $entry) {
			$uuid = $entry['dashboardUuid'];
			if (array_key_exists($uuid, $titles) === false) {
				$titles[$uuid] = $this->dashboardTitle(uuid: $uuid);
			}

			$payload['entries'][$index]['title'] = $titles[$uuid];
		}

		if ($playlist->getScreenDashboardUuid() !== null) {
			$payload['createdByName'] = $this->displayName(userId: (string)$playlist->getCreatedBy());
		}

		return $payload;
	}//end playlistPayload()

	/**
	 * The display name of a user, or the user id when it cannot be read.
	 *
	 * @param string $userId The user id.
	 *
	 * @return string The name to show.
	 *
	 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
	 */
	private function displayName(string $userId): string {
		$name = $this->userManager?->getDisplayName(uid: $userId);
		if ($name === null || $name === '') {
			return $userId;
		}

		return $name;
	}//end displayName()

	/**
	 * Soft-revoke a playlist.
	 *
	 * Owner-or-admin only. Idempotent — revoking an already-revoked playlist
	 * is a no-op once the caller is authorized.
	 *
	 * @param int $id Playlist primary key.
	 * @param string $callerId Caller user ID.
	 *
	 * @return void
	 *
	 * @throws PlaylistNotFoundException When the playlist does not exist or is revoked.
	 * @throws OCSForbiddenException When the caller is neither owner nor admin.
	 *
	 * @spec openspec/changes/dashboard-kiosk-mode/tasks.md#task-3
	 */
	public function revokePlaylist(int $id, string $callerId): void {
		$playlist = $this->resolveOwnedPlaylist(id: $id, callerId: $callerId);
		$this->stores->playlistMapper->softRevoke(id: (int)$playlist->getId());
	}//end revokePlaylist()

	/**
	 * Render a playlist for anonymous wall-display access.
	 *
	 * Returns the playlist descriptor plus the read-only render payload for
	 * each entry whose dashboard still exists. Entries referencing a deleted
	 * dashboard are omitted (no error, no placeholder slot) per
	 * REQ-KIOSK-003. Unknown or revoked tokens throw PlaylistNotFoundException
	 * (HTTP 404) with no existence leak.
	 *
	 * @param string $token The playlist token.
	 *
	 * @return array{playlist: array, entries: array<int, array>}
	 *
	 * @throws PlaylistNotFoundException When the token is unknown or revoked.
	 *
	 * @spec openspec/changes/dashboard-kiosk-mode/tasks.md#task-3
	 */
	public function renderPlaylist(string $token): array {
		try {
			$playlist = $this->stores->playlistMapper->findByToken(token: $token);
		} catch (DoesNotExistException) {
			throw new PlaylistNotFoundException();
		}

		$rendered = [];
		foreach ($playlist->getEntriesArray() as $entry) {
			$payload = $this->entryPayload(entry: $entry);
			if ($payload !== null) {
				$rendered[] = $payload;
			}
		}

		$descriptor = $playlist->jsonSerialize();
		// The token IS the public credential already in the URL; the
		// createdBy attribution is not needed by an anonymous renderer.
		unset($descriptor['createdBy']);

		return [
			'playlist' => $descriptor,
			'entries' => $rendered,
		];
	}//end renderPlaylist()

	/**
	 * Render one entry of a playlist, for the player to fetch just before it
	 * shows that entry (REQ-KIOSK-004). The dashboard must be an entry of
	 * the playlist the token names.
	 *
	 * @param string $token         The playlist token.
	 * @param string $dashboardUuid The entry's dashboard UUID.
	 *
	 * @return array{dwellSeconds: int, dashboard: array, placements: array} The entry payload.
	 *
	 * @throws PlaylistNotFoundException When the token is unknown or revoked.
	 * @throws DoesNotExistException When the dashboard is not an entry, or was deleted.
	 *
	 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
	 */
	public function renderEntry(string $token, string $dashboardUuid): array {
		try {
			$playlist = $this->stores->playlistMapper->findByToken(token: $token);
		} catch (DoesNotExistException) {
			throw new PlaylistNotFoundException();
		}

		foreach ($playlist->getEntriesArray() as $entry) {
			if (($entry['dashboardUuid'] ?? null) !== $dashboardUuid) {
				continue;
			}

			$payload = $this->entryPayload(entry: $entry);
			if ($payload !== null) {
				return $payload;
			}
		}

		throw new DoesNotExistException(msg: 'Not an entry of this playlist');
	}//end renderEntry()

	/**
	 * The ids of the dashboards a playlist shows, leaving out deleted ones:
	 * a widget on the screen reads its data through the playlist's token
	 * (REQ-PSHR-011).
	 *
	 * @param string $token The playlist token.
	 *
	 * @return list<int> The entries' dashboard ids.
	 *
	 * @throws PlaylistNotFoundException When the token is unknown or revoked.
	 *
	 * @spec openspec/changes/archive/2026-11-24-public-live-widgets/specs/dashboard-public-share/spec.md#requirement-live-widgets-on-a-public-link-and-a-kiosk-screen-req-pshr-011
	 */
	public function playlistDashboardIds(string $token): array {
		try {
			$playlist = $this->stores->playlistMapper->findByToken(token: $token);
		} catch (DoesNotExistException) {
			throw new PlaylistNotFoundException();
		}

		$ids = [];
		foreach ($playlist->getEntriesArray() as $entry) {
			try {
				$ids[] = (int)$this->stores->dashMapper->findByUuid(uuid: (string)($entry['dashboardUuid'] ?? ''))->getId();
			} catch (DoesNotExistException) {
				continue;
			}
		}

		return array_values(array_unique($ids));
	}//end playlistDashboardIds()

	/**
	 * The read-only render payload of one playlist entry, or null when its
	 * dashboard was deleted since the playlist was made (REQ-KIOSK-003).
	 *
	 * @param array{dashboardUuid: string, dwellSeconds: int} $entry The stored entry.
	 *
	 * @return array{dwellSeconds: int, dashboard: array, placements: array}|null The payload.
	 */
	private function entryPayload(array $entry): ?array {
		try {
			$dashboard = $this->stores->dashMapper->findByUuid(uuid: $entry['dashboardUuid']);
		} catch (DoesNotExistException) {
			return null;
		}

		// The screen shows the widgets, so each entry carries the
		// dashboard's placements, as the public share render does.
		// REQ-PUB-003: a screen shows the published version.
		$placements = array_map(
			callback: static fn ($placement) => $placement->jsonSerialize(),
			array: $this->reader?->forViewer(dashboard: $dashboard, mayChange: false)
				?? $this->stores->placementMapper->findByDashboardId(dashboardId: (int)$dashboard->getId())
		);
		// A Nextcloud widget the instance does not have is left out, as on the page (REQ-WDG-074, REQ-KIOSK-001).
		$placements = ($this->ncWidgets?->without(placements: $placements) ?? $placements);

		return [
			'dwellSeconds' => $entry['dwellSeconds'],
			'dashboard' => ($this->reader?->dashboardFieldsForViewer(dashboard: $dashboard, mayChange: false) ?? [])
				+ $this->publicDashboardPayload(dashboard: $dashboard),
			// A screen has no viewer who can edit, so a widget the rules hide is left out (REQ-VIS-013).
			'placements' => ($this->visibility?->visiblePlacements(placements: $placements, userId: '', canEdit: false) ?? $placements),
		];
	}//end entryPayload()

	/**
	 * Validate and normalise raw playlist entries.
	 *
	 * Each entry MUST reference an existing dashboard the caller may share
	 * (owner-or-admin); a single failure rejects the whole request. Dwell
	 * times are clamped to [DWELL_MIN, DWELL_MAX].
	 *
	 * @param array $entries Raw entries.
	 * @param string $callerId Caller user ID.
	 *
	 * @return array<int, array{dashboardUuid: string, dwellSeconds: int}>
	 *
	 * @throws OCSForbiddenException When a referenced dashboard is missing or unauthorized.
	 */
	private function validateAndNormaliseEntries(array $entries, string $callerId): array {
		$normalised = [];

		foreach ($entries as $entry) {
			$uuid = self::entryUuid(entry: $entry);
			if ($uuid === '') {
				throw new OCSForbiddenException('Invalid playlist entry');
			}

			$this->authoriseEntry(uuid: $uuid, callerId: $callerId);

			$dwell = self::DWELL_MIN;
			if (is_array($entry) === true && isset($entry['dwellSeconds']) === true) {
				$dwell = $this->clampDwell(dwell: (int)$entry['dwellSeconds']);
			}

			$normalised[] = [
				'dashboardUuid' => $uuid,
				'dwellSeconds' => $dwell,
			];
		}//end foreach

		return $normalised;
	}//end validateAndNormaliseEntries()

	/**
	 * The dashboard UUID of one raw playlist entry, empty when it has none.
	 *
	 * @param mixed $entry The raw entry.
	 *
	 * @return string
	 */
	private static function entryUuid(mixed $entry): string {
		if (is_array($entry) === true && isset($entry['dashboardUuid']) === true) {
			return (string)$entry['dashboardUuid'];
		}

		return '';
	}//end entryUuid()

	/**
	 * Require that the caller may share the dashboard of a playlist entry.
	 *
	 * A missing dashboard is a permission failure, so which UUIDs exist does
	 * not leak (matches the public-share 404/403 model). The playlist token
	 * grants anonymous read, so the owner-or-admin rule of the
	 * dashboard-public-share applies to each dashboard (REQ-PSHR-001).
	 *
	 * @param string $uuid     The dashboard UUID.
	 * @param string $callerId Caller user ID.
	 *
	 * @return void
	 *
	 * @throws OCSForbiddenException When the dashboard is missing or the caller may not share it.
	 */
	private function authoriseEntry(string $uuid, string $callerId): void {
		try {
			$dashboard = $this->stores->dashMapper->findByUuid(uuid: $uuid);
		} catch (DoesNotExistException) {
			throw new OCSForbiddenException('Not authorized');
		}

		$this->stores->shareService->authorizeShareMutation(
			dashboard: $dashboard,
			userId: $callerId
		);
	}//end authoriseEntry()

	/**
	 * Resolve a playlist the caller owns (or is admin of).
	 *
	 * @param int $id Playlist primary key.
	 * @param string $callerId Caller user ID.
	 *
	 * @return KioskPlaylist
	 *
	 * @throws PlaylistNotFoundException When the playlist does not exist or is revoked.
	 * @throws OCSForbiddenException When the caller is neither owner nor admin.
	 */
	private function resolveOwnedPlaylist(int $id, string $callerId): KioskPlaylist {
		try {
			$playlist = $this->stores->playlistMapper->findById(id: $id);
		} catch (DoesNotExistException) {
			throw new PlaylistNotFoundException();
		}

		$isOwner = ($playlist->getCreatedBy() === $callerId);
		$isAdmin = $this->groupManager->isAdmin(userId: $callerId);
		if ($isOwner === false && $isAdmin === false) {
			throw new OCSForbiddenException('Not authorized');
		}

		return $playlist;
	}//end resolveOwnedPlaylist()

	/**
	 * Build the read-only public dashboard payload for an anonymous renderer.
	 *
	 * Mirrors the public-share render shape: identity and presentation
	 * metadata only, no owner attribution.
	 *
	 * @param Dashboard $dashboard The dashboard to expose.
	 *
	 * @return array
	 */
	private function publicDashboardPayload(Dashboard $dashboard): array {
		$payload = $dashboard->jsonSerialize();
		unset($payload['userId'], $payload['user_id']);
		return $payload;
	}//end publicDashboardPayload()

	/**
	 * The name of a dashboard, or null when it was deleted.
	 *
	 * @param string $uuid The dashboard's uuid.
	 *
	 * @return string|null The dashboard's name.
	 */
	private function dashboardTitle(string $uuid): ?string {
		try {
			return $this->stores->dashMapper->findByUuid(uuid: $uuid)->getName();
		} catch (DoesNotExistException) {
			return null;
		}
	}//end dashboardTitle()

	/**
	 * Check a requested transition against TRANSITIONS (REQ-KIOSK-002).
	 *
	 * @param string $transition The requested transition.
	 *
	 * @return string The transition.
	 *
	 * @throws InvalidArgumentException When it is not one of TRANSITIONS (HTTP 400, naming `transition`).
	 */
	private function checkTransition(string $transition): string {
		if (in_array(needle: $transition, haystack: self::TRANSITIONS, strict: true) === false) {
			throw new InvalidArgumentException(
				message: 'transition must be one of: '.implode(separator: ', ', array: self::TRANSITIONS)
			);
		}

		return $transition;
	}//end checkTransition()

	/**
	 * Clamp a dwell value to [DWELL_MIN, DWELL_MAX].
	 *
	 * @param int $dwell Requested dwell seconds.
	 *
	 * @return int Clamped dwell seconds.
	 */
	private function clampDwell(int $dwell): int {
		return max(self::DWELL_MIN, min(self::DWELL_MAX, $dwell));
	}//end clampDwell()

	/**
	 * Clamp a refresh value to [REFRESH_MIN, REFRESH_MAX].
	 *
	 * @param int $refresh Requested refresh seconds.
	 *
	 * @return int Clamped refresh seconds.
	 */
	private function clampRefresh(int $refresh): int {
		if ($refresh <= 0) {
			return self::REFRESH_DEFAULT;
		}

		return max(self::REFRESH_MIN, min(self::REFRESH_MAX, $refresh));
	}//end clampRefresh()
}//end class

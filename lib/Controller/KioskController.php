<?php

/**
 * KioskController
 *
 * Controller for the 5 kiosk endpoints: 4 owner-or-admin playlist CRUD
 * endpoints and 1 public chrome-less render endpoint. The public render
 * route shares the `launchpad_share_access` brute-force bucket with
 * dashboard-public-share renders (design D3) so token scanning costs the
 * attacker the same budget across both surfaces.
 *
 * @category  Controller
 * @package   OCA\LaunchPad\Controller
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/dashboard-kiosk-mode/tasks.md#task-4
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use Exception;
use InvalidArgumentException;
use Throwable;
use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Exception\PlaylistNotFoundException;
use OCA\LaunchPad\Service\ImageHostService;
use OCA\LaunchPad\Service\KioskPlaylistDraft;
use OCA\LaunchPad\Service\KioskService;
use OCA\LaunchPad\Service\PublicShareContext;
use OCA\LaunchPad\Service\PublicShareService;
use OCA\LaunchPad\Service\ReaderTexts;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Controller for kiosk-playlist CRUD and anonymous render endpoints.
 *
 * @spec openspec/changes/dashboard-kiosk-mode/tasks.md#task-4
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) One controller serves the
 *                                                  playlist API and the
 *                                                  player page, so it needs
 *                                                  both JSON and template
 *                                                  responses.
 */
class KioskController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The incoming request.
	 * @param KioskService $kioskService The kiosk-playlist service.
	 * @param PublicShareContext $shareContext Request-scoped read-only bearer marker.
	 * @param LoggerInterface $logger PSR-3 logger.
	 * @param string|null $userId Authenticated user ID (null on public route).
	 * @param ReaderTexts|null $readerTexts Resolves the widget texts to the screen's `?lang=`, else the primary (REQ-WTL-003).
	 * @param ImageHostService|null $imageHosts What image widgets may load from (REQ-ASET-023).
	 */
	public function __construct(
		IRequest $request,
		private readonly KioskService $kioskService,
		private readonly PublicShareContext $shareContext,
		private readonly LoggerInterface $logger,
		private readonly ?string $userId,
		private readonly ?ReaderTexts $readerTexts = null,
		private readonly ?ImageHostService $imageHosts = null,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Create a kiosk playlist.
	 *
	 * Owner-or-admin per referenced dashboard (REQ-KIOSK-002).
	 *
	 * @param string|null $name Playlist name.
	 * @param array|null $entries Entries [{dashboardUuid, dwellSeconds}, ...].
	 * @param int|null $refreshSeconds Requested refresh interval.
	 * @param string|null $transition Requested transition; none fades.
	 *
	 * @return DataResponse HTTP 201 with playlist payload, 400 for an unknown transition, 403, or 401.
	 *
	 * @spec openspec/changes/dashboard-kiosk-mode/tasks.md#task-4
	 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-1
	 */
	#[NoAdminRequired]
	public function create(
		?string $name = null,
		?array $entries = null,
		?int $refreshSeconds = null,
		?string $transition = null,
	): DataResponse {
		if ($this->userId === null) {
			return $this->notLoggedIn();
		}

		return $this->respond(
			operation: fn (): DataResponse => new DataResponse(
				data: $this->kioskService->playlistPayload(
					playlist: $this->kioskService->createPlaylist(
						draft: new KioskPlaylistDraft(
							name: (string)($name ?? ''),
							entries: ($entries ?? []),
							refresh: (int)($refreshSeconds ?? KioskService::REFRESH_DEFAULT),
							transition: $transition
						),
						callerId: $this->userId
					)
				),
				statusCode: Http::STATUS_CREATED
			)
		);
	}//end create()

	/**
	 * List playlists visible to the caller.
	 *
	 * Own playlists for users, all playlists for admins (REQ-KIOSK-002).
	 *
	 * @return DataResponse HTTP 200 array of playlists or 401.
	 *
	 * @spec openspec/changes/dashboard-kiosk-mode/tasks.md#task-4
	 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-1
	 */
	#[NoAdminRequired]
	public function index(): DataResponse {
		if ($this->userId === null) {
			return $this->notLoggedIn();
		}

		$playlists = $this->kioskService->listPlaylists(callerId: $this->userId);
		return new DataResponse(
			data: array_map(
				callback: fn ($playlist) => $this->kioskService->playlistPayload(playlist: $playlist),
				array: $playlists
			)
		);
	}//end index()

	/**
	 * Update a kiosk playlist.
	 *
	 * Owner-or-admin, re-validates every referenced dashboard (REQ-KIOSK-002).
	 * The body's `transition` (instant, fade, scroll or build) is read from
	 * the request; none keeps the stored one.
	 *
	 * @param int $id Playlist primary key.
	 * @param string|null $name Playlist name.
	 * @param array|null $entries Entries [{dashboardUuid, dwellSeconds}, ...].
	 * @param int|null $refreshSeconds Requested refresh interval.
	 *
	 * @return DataResponse HTTP 200 with playlist payload, 400 for an unknown transition, 403, 404, or 401.
	 *
	 * @spec openspec/changes/dashboard-kiosk-mode/tasks.md#task-4
	 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-1
	 */
	#[NoAdminRequired]
	public function update(
		int $id,
		?string $name = null,
		?array $entries = null,
		?int $refreshSeconds = null,
	): DataResponse {
		if ($this->userId === null) {
			return $this->notLoggedIn();
		}

		$transition = $this->request->getParam(key: 'transition');
		if ($transition !== null) {
			$transition = (string)$transition;
		}

		return $this->respond(
			operation: fn (): DataResponse => new DataResponse(
				data: $this->kioskService->playlistPayload(
					playlist: $this->kioskService->updatePlaylist(
						id: $id,
						callerId: $this->userId,
						draft: new KioskPlaylistDraft(
							name: (string)($name ?? ''),
							entries: ($entries ?? []),
							refresh: (int)($refreshSeconds ?? KioskService::REFRESH_DEFAULT),
							transition: $transition
						)
					)
				)
			)
		);
	}//end update()

	/**
	 * Soft-revoke a kiosk playlist.
	 *
	 * Owner-or-admin only, idempotent (REQ-KIOSK-002).
	 *
	 * @param int $id Playlist primary key.
	 *
	 * @return DataResponse HTTP 204, 403, 404, or 401.
	 *
	 * @spec openspec/changes/dashboard-kiosk-mode/tasks.md#task-4
	 */
	#[NoAdminRequired]
	public function destroy(int $id): DataResponse {
		if ($this->userId === null) {
			return $this->notLoggedIn();
		}

		return $this->respond(
			operation: function () use ($id): DataResponse {
				$this->kioskService->revokePlaylist(id: $id, callerId: $this->userId);
				return new DataResponse(data: [], statusCode: Http::STATUS_NO_CONTENT);
			}
		);
	}//end destroy()

	/**
	 * Anonymously render a kiosk playlist via its token.
	 *
	 * Returns the playlist descriptor and the read-only render payload for
	 * every entry whose dashboard still exists. Unknown or revoked tokens
	 * return HTTP 404 with an identical shape (no existence leak). Shares the
	 * `launchpad_share_access` brute-force bucket with public-share renders.
	 *
	 * A browser (an Accept header asking for HTML and not for JSON) gets
	 * the player page instead, which then fetches this same URL as JSON.
	 *
	 * @param string $token The playlist token from the URL.
	 *
	 * @return Response HTTP 200 render payload or player page, 404 if invalid, 429 when throttled.
	 *
	 * @spec openspec/changes/dashboard-kiosk-mode/tasks.md#task-4
	 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	#[BruteForceProtection(action: PublicShareService::ACTION_SHARE_ACCESS)]
	public function render(string $token): Response {
		if ($this->wantsHtml() === true) {
			return $this->renderPlayer(token: $token);
		}

		try {
			$result = $this->kioskService->renderPlaylist(token: $token);
			$result['entries'] = array_map(
				fn (array $entry): array => $this->inScreenLanguage(entry: $entry),
				$result['entries']
			);

			// Mark the request as a read-only bearer so any mutation service
			// touched during render-payload hydration trips
			// ShareReadOnlyException, mirroring public-share REQ-PSHR-006.
			$this->shareContext->markBearer(token: $token);

			return new DataResponse(data: $result);
		} catch (PlaylistNotFoundException) {
			$response = new DataResponse(
				data: ['error' => 'Not found'],
				statusCode: Http::STATUS_NOT_FOUND
			);
			// Register a brute-force attempt on the shared bucket so token
			// scanning the kiosk route counts toward the same throttle.
			$response->throttle(['action' => PublicShareService::ACTION_SHARE_ACCESS]);
			return $response;
		} catch (Exception $e) {
			$this->logError(message: $e->getMessage());
			return new DataResponse(
				data: ['error' => 'Internal error'],
				statusCode: Http::STATUS_INTERNAL_SERVER_ERROR
			);
		}//end try
	}//end render()

	/**
	 * Anonymously render one entry of a kiosk playlist: the player fetches
	 * the next entry just before it shows it (REQ-KIOSK-004) and skips one
	 * that fails (REQ-KIOSK-005). An unknown or revoked token answers 404
	 * and counts against the shared throttle bucket; a dashboard that is not
	 * an entry, or was deleted, answers 404 without a throttle attempt.
	 *
	 * @param string $token The playlist token from the URL.
	 * @param string $uuid  The entry's dashboard UUID.
	 *
	 * @return DataResponse HTTP 200 entry payload, 404 if invalid, 429 when throttled.
	 *
	 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 120, period: 60)]
	#[BruteForceProtection(action: PublicShareService::ACTION_SHARE_ACCESS)]
	public function renderEntry(string $token, string $uuid): DataResponse {
		try {
			$entry = $this->inScreenLanguage(entry: $this->kioskService->renderEntry(token: $token, dashboardUuid: $uuid));
			$this->shareContext->markBearer(token: $token);

			return new DataResponse(data: $entry);
		} catch (PlaylistNotFoundException) {
			$response = new DataResponse(data: ['error' => 'Not found'], statusCode: Http::STATUS_NOT_FOUND);
			$response->throttle(['action' => PublicShareService::ACTION_SHARE_ACCESS]);
			return $response;
		} catch (DoesNotExistException) {
			return new DataResponse(data: ['error' => 'Not found'], statusCode: Http::STATUS_NOT_FOUND);
		} catch (Exception $e) {
			$this->logError(message: $e->getMessage());
			return new DataResponse(data: ['error' => 'Internal error'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}//end try
	}//end renderEntry()

	/**
	 * Whether the caller is a browser asking for the page rather than the
	 * player asking for data.
	 *
	 * @return bool True when the Accept header prefers HTML over JSON.
	 *
	 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
	 */
	private function wantsHtml(): bool {
		$accept = strtolower($this->request->getHeader('Accept'));
		return str_contains($accept, 'text/html') === true
			&& str_contains($accept, 'application/json') === false;
	}//end wantsHtml()

	/**
	 * The full-screen kiosk player page. It carries no playlist data: the
	 * page reads the token from its own URL and fetches the JSON. An
	 * unknown or revoked token still gets the page (it shows the message)
	 * but with status 404 and a brute-force attempt, as the JSON does.
	 *
	 * @param string $token The playlist token from the URL.
	 *
	 * @return TemplateResponse The player page.
	 *
	 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
	 */
	private function renderPlayer(string $token): TemplateResponse {
		$response = new TemplateResponse(
			appName: Application::APP_ID,
			templateName: 'kiosk',
			params: [],
			renderAs: TemplateResponse::RENDER_AS_BASE
		);

		$csp = new ContentSecurityPolicy();
		$csp->addAllowedImageDomain(domain: 'data:');
		$csp->addAllowedImageDomain(domain: 'https://*.tile.openstreetmap.org');
		$response->setContentSecurityPolicy(csp: $csp);

		// A refused external image says why on the screen too (REQ-ASET-023).
		$this->imageHosts?->provideImageSites();

		try {
			$this->kioskService->renderPlaylist(token: $token);
		} catch (PlaylistNotFoundException) {
			$response->setStatus(Http::STATUS_NOT_FOUND);
			$response->throttle(['action' => PublicShareService::ACTION_SHARE_ACCESS]);
		} catch (Throwable $e) {
			$this->logError(message: $e->getMessage());
		}

		return $response;
	}//end renderPlayer()

	/**
	 * Log a non-sensitive error message.
	 *
	 * @param string $message The error message.
	 *
	 * @return void
	 */
	private function logError(string $message): void {
		$this->logger->warning(
			message: 'KioskController error: ' . $message,
			context: ['app' => Application::APP_ID]
		);
	}//end logError()

	/**
	 * The 401 answer for a caller without a session.
	 *
	 * @return DataResponse
	 */
	private function notLoggedIn(): DataResponse {
		return new DataResponse(
			data: ['error' => 'Not logged in'],
			statusCode: Http::STATUS_UNAUTHORIZED
		);
	}//end notLoggedIn()

	/**
	 * Run a playlist change: unknown playlist → 404, not authorized → 403,
	 * a screen link edited as a playlist → 400, anything else logged → 500.
	 *
	 * @param \Closure $operation Runs the change and builds the success response.
	 *
	 * @return DataResponse
	 */
	private function respond(\Closure $operation): DataResponse {
		try {
			return $operation();
		} catch (PlaylistNotFoundException) {
			return new DataResponse(
				data: ['error' => 'Not found'],
				statusCode: Http::STATUS_NOT_FOUND
			);
		} catch (OCSForbiddenException) {
			return new DataResponse(
				data: ['error' => 'Not authorized'],
				statusCode: Http::STATUS_FORBIDDEN
			);
		} catch (InvalidArgumentException $e) {
			// REQ-KIOSK-006: a screen link cannot be edited into a rotation;
			// REQ-KIOSK-002: an unknown transition is refused, naming it.
			return new DataResponse(
				data: ['error' => $e->getMessage()],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		} catch (Exception $e) {
			$this->logError(message: $e->getMessage());
			return new DataResponse(
				data: ['error' => 'Internal error'],
				statusCode: Http::STATUS_INTERNAL_SERVER_ERROR
			);
		}//end try
	}//end respond()

	/**
	 * One playlist entry in the screen's language: `?lang=` on the kiosk
	 * link, else the dashboard's primary language (REQ-WTL-003).
	 *
	 * @param array<string, mixed> $entry The entry payload.
	 *
	 * @return array<string, mixed> The entry.
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-every-render-path-shows-the-readers-language-with-the-primary-as-fallback-req-wtl-003
	 */
	private function inScreenLanguage(array $entry): array {
		$dashboardId = (int)($entry['dashboard']['id'] ?? 0);
		if ($this->readerTexts === null || $dashboardId === 0) {
			return $entry;
		}

		return $this->readerTexts->resolvePayload(
			payload: $entry,
			dashboardId: $dashboardId,
			requested: (string)$this->request->getParam(key: 'lang', default: '')
		);
	}//end inScreenLanguage()
}//end class

<?php

/**
 * KioskControllerTest
 *
 * Unit tests for KioskController covering the 5 endpoints: create
 * (201/401/403), index (200), update (404/403), destroy (204/404), and the
 * public render endpoint (200 with bearer-marking, 404 with throttle).
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/dashboard-kiosk-mode/tasks.md#task-8
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\KioskController;
use OCA\LaunchPad\Service\ImageHostService;
use OCA\LaunchPad\Db\KioskPlaylist;
use OCA\LaunchPad\Exception\PlaylistNotFoundException;
use OCA\LaunchPad\Service\KioskPlaylistDraft;
use OCA\LaunchPad\Service\KioskService;
use OCA\LaunchPad\Service\PublicShareContext;
use OCA\LaunchPad\Service\ReaderTexts;
use InvalidArgumentException;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class KioskControllerTest extends TestCase {

	/** @var IRequest&MockObject */
	private $request;

	/** @var KioskService&MockObject */
	private $kioskService;

	/** @var PublicShareContext&MockObject */
	private $shareContext;

	/** @var LoggerInterface&MockObject */
	private $logger;

	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->kioskService = $this->createMock(KioskService::class);
		$this->shareContext = $this->createMock(PublicShareContext::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	private function makeController(?string $userId = 'alice'): KioskController {
		return new KioskController(
			request: $this->request,
			kioskService: $this->kioskService,
			shareContext: $this->shareContext,
			logger: $this->logger,
			userId: $userId,
		);
	}

	private function playlist(): KioskPlaylist {
		$playlist = new KioskPlaylist();
		$playlist->setName('Wall');
		$playlist->setToken(str_repeat('a', 64));
		return $playlist;
	}

	// -------------------------------------------------------------------------
	// create
	// -------------------------------------------------------------------------

	public function testCreateReturns201OnSuccess(): void {
		$this->kioskService->method('createPlaylist')->willReturn($this->playlist());

		$response = $this->makeController()->create(
			name: 'Wall',
			entries: [['dashboardUuid' => 'uuid-1', 'dwellSeconds' => 20]],
			refreshSeconds: 60
		);

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
	}

	public function testCreateReturns401WhenNotLoggedIn(): void {
		$controller = $this->makeController(userId: null);

		$response = $controller->create(name: 'Wall', entries: [], refreshSeconds: 60);

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}

	public function testCreateReturns403WhenForbidden(): void {
		$this->kioskService
			->method('createPlaylist')
			->willThrowException(new OCSForbiddenException('Not authorized'));

		$response = $this->makeController()->create(
			name: 'Wall',
			entries: [['dashboardUuid' => 'uuid-1']],
			refreshSeconds: 60
		);

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}

	// -------------------------------------------------------------------------
	// index
	// -------------------------------------------------------------------------

	public function testIndexReturns200WithPlaylists(): void {
		$this->kioskService
			->method('listPlaylists')
			->willReturn([$this->playlist()]);

		$response = $this->makeController()->index();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertCount(1, $response->getData());
	}

	// -------------------------------------------------------------------------
	// update
	// -------------------------------------------------------------------------

	public function testUpdateReturns404WhenPlaylistMissing(): void {
		$this->kioskService
			->method('updatePlaylist')
			->willThrowException(new PlaylistNotFoundException());

		$response = $this->makeController()->update(
			id: 99,
			name: 'Wall',
			entries: [],
			refreshSeconds: 60
		);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}

	public function testUpdateReturns403WhenForbidden(): void {
		$this->kioskService
			->method('updatePlaylist')
			->willThrowException(new OCSForbiddenException('Not authorized'));

		$response = $this->makeController()->update(
			id: 5,
			name: 'Wall',
			entries: [],
			refreshSeconds: 60
		);

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}

	// -------------------------------------------------------------------------
	// transition and titles (kiosk-playlist-transitions task 1)
	// -------------------------------------------------------------------------

	/**
	 * Create and update hand the transition to the service.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-1
	 */
	public function testCreateAndUpdateHandTheTransitionToTheService(): void {
		$drafts = [];
		$this->kioskService->method('createPlaylist')->willReturnCallback(
			function (KioskPlaylistDraft $draft) use (&$drafts) {
				$drafts[] = $draft->transition;
				return $this->playlist();
			}
		);
		$this->kioskService->method('updatePlaylist')->willReturnCallback(
			function (int $id, KioskPlaylistDraft $draft) use (&$drafts) {
				$drafts[] = $draft->transition;
				return $this->playlist();
			}
		);
		$this->kioskService->method('playlistPayload')->willReturn(['transition' => 'build']);

		$this->request->method('getParam')->willReturnMap([['transition', null, 'instant']]);

		$created = $this->makeController()->create(name: 'Wall', entries: [], refreshSeconds: 300, transition: 'build');
		$this->makeController()->create(name: 'Wall', entries: [], refreshSeconds: 300);
		$this->makeController()->update(id: 5, name: 'Wall', entries: [], refreshSeconds: 300);

		$this->assertSame(expected: ['build', null, 'instant'], actual: $drafts);
		$this->assertSame(expected: ['transition' => 'build'], actual: $created->getData());
	}

	/**
	 * An unknown transition is a 400 naming it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-1
	 */
	public function testAnUnknownTransitionIsA400NamingIt(): void {
		$refusal = new InvalidArgumentException('transition must be one of: instant, fade, scroll, build');
		$this->kioskService->method('createPlaylist')->willThrowException($refusal);
		$this->kioskService->method('updatePlaylist')->willThrowException($refusal);

		$created = $this->makeController()->create(name: 'Wall', entries: [], refreshSeconds: 300, transition: 'wipe');
		$this->request->method('getParam')->willReturn('wipe');
		$updated = $this->makeController()->update(id: 5, name: 'Wall', entries: [], refreshSeconds: 300);

		foreach ([$created, $updated] as $response) {
			$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
			$this->assertStringContainsString(needle: 'transition', haystack: $response->getData()['error']);
		}
	}

	/**
	 * The list answers each playlist with its titles.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-1
	 */
	public function testTheListAnswersEachPlaylistWithItsTitles(): void {
		$this->kioskService->method('listPlaylists')->willReturn([$this->playlist(), $this->playlist()]);
		$this->kioskService->method('playlistPayload')->willReturn(
			['entries' => [['dashboardUuid' => 'uuid-A', 'dwellSeconds' => 45, 'title' => 'Vandaag']]]
		);

		$data = $this->makeController()->index()->getData();

		$this->assertCount(expectedCount: 2, haystack: $data);
		$this->assertSame(expected: 'Vandaag', actual: $data[1]['entries'][0]['title']);
	}

	// -------------------------------------------------------------------------
	// destroy (revoke)
	// -------------------------------------------------------------------------

	public function testDestroyReturns204OnSuccess(): void {
		$this->kioskService->method('revokePlaylist');

		$response = $this->makeController()->destroy(id: 7);

		$this->assertSame(Http::STATUS_NO_CONTENT, $response->getStatus());
	}

	public function testDestroyReturns404WhenPlaylistMissing(): void {
		$this->kioskService
			->method('revokePlaylist')
			->willThrowException(new PlaylistNotFoundException());

		$response = $this->makeController()->destroy(id: 99);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}

	// -------------------------------------------------------------------------
	// render (public)
	// -------------------------------------------------------------------------

	public function testRenderReturns200AndMarksBearer(): void {
		$controller = $this->makeController(userId: null);

		$payload = [
			'playlist' => ['name' => 'Wall'],
			'entries' => [],
		];
		$this->kioskService->method('renderPlaylist')->willReturn($payload);

		// The render path marks the request as a read-only bearer.
		$this->shareContext
			->expects($this->once())
			->method('markBearer')
			->with(token: 'tok');

		$response = $controller->render(token: 'tok');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertArrayHasKey('playlist', $response->getData());
		$this->assertArrayHasKey('entries', $response->getData());
	}

	public function testRenderReturns404WithThrottleOnUnknownToken(): void {
		$controller = $this->makeController(userId: null);

		$this->kioskService
			->method('renderPlaylist')
			->willThrowException(new PlaylistNotFoundException());

		// No bearer is marked when the token is unknown.
		$this->shareContext->expects($this->never())->method('markBearer');

		$response = $controller->render(token: 'bogus');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}

	/**
	 * A browser opening the kiosk link gets the player page, not JSON
	 * (sharing-kiosk-screens REQ-KIOSKUI-002).
	 */
	public function testRenderServesThePlayerPageToABrowser(): void {
		$controller = $this->makeController(userId: null);
		$this->request->method('getHeader')->willReturnMap([
			['Accept', 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8'],
		]);
		$this->kioskService->method('renderPlaylist')->willReturn(['playlist' => ['name' => 'Lobby'], 'entries' => []]);

		$response = $controller->render(token: 'tok');

		$this->assertInstanceOf(TemplateResponse::class, $response);
		$this->assertSame('kiosk', $response->getTemplateName());
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	/**
	 * The player page carries what image widgets may load from, so a blocked
	 * image says why on the screen (REQ-IMG-006).
	 */
	public function testThePlayerPageCarriesTheImageSites(): void {
		$imageHosts = $this->createMock(ImageHostService::class);
		$imageHosts->expects($this->once())->method('provideImageSites');
		$controller = new KioskController(
			request: $this->request,
			kioskService: $this->kioskService,
			shareContext: $this->shareContext,
			logger: $this->logger,
			userId: null,
			imageHosts: $imageHosts,
		);
		$this->request->method('getHeader')->willReturnMap([['Accept', 'text/html']]);
		$this->kioskService->method('renderPlaylist')->willReturn(['playlist' => ['name' => 'Lobby'], 'entries' => []]);

		$this->assertInstanceOf(TemplateResponse::class, $controller->render(token: 'tok'));
	}

	/**
	 * A revoked or unknown link answers 404 to the browser too, and counts
	 * toward the brute-force bucket.
	 */
	public function testRenderServesA404PlayerPageForARevokedToken(): void {
		$controller = $this->makeController(userId: null);
		$this->request->method('getHeader')->willReturnMap([
			['Accept', 'text/html,*/*;q=0.8'],
		]);
		$this->kioskService->method('renderPlaylist')->willThrowException(new PlaylistNotFoundException());

		$response = $controller->render(token: 'gone');

		$this->assertInstanceOf(TemplateResponse::class, $response);
		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertNotEmpty($response->getThrottleMetadata());
	}

	/**
	 * The player itself asks for JSON and keeps getting the data.
	 */
	public function testRenderKeepsJsonForTheJsonAccept(): void {
		$controller = $this->makeController(userId: null);
		$this->request->method('getHeader')->willReturnMap([
			['Accept', 'application/json, text/plain, */*'],
		]);
		$this->kioskService->method('renderPlaylist')->willReturn(['playlist' => ['name' => 'Lobby'], 'entries' => []]);

		$response = $controller->render(token: 'tok');

		$this->assertInstanceOf(DataResponse::class, $response);
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	/**
	 * A render that fails for any other reason answers a generic 500, logs the
	 * cause, marks no bearer and does not count toward the brute-force bucket.
	 */
	public function testRenderFailureIsA500WithoutThrottle(): void {
		$controller = $this->makeController(userId: null);
		$this->kioskService->method('renderPlaylist')->willThrowException(new \RuntimeException('database gone'));
		$this->shareContext->expects($this->never())->method('markBearer');
		$this->logger->expects($this->once())->method('warning')
			->with('KioskController error: database gone', ['app' => 'launchpad']);

		$response = $controller->render(token: 'tok');

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['error' => 'Internal error'], $response->getData());
		$this->assertSame([], $response->getThrottleMetadata());
	}

	/**
	 * A browser whose playlist cannot be loaded still gets the player page
	 * with 200, the cause is logged, and nothing is throttled.
	 */
	public function testRenderPlayerFailureIsLoggedAndStillServesThePage(): void {
		$controller = $this->makeController(userId: null);
		$this->request->method('getHeader')->willReturnMap([
			['Accept', 'text/html,*/*;q=0.8'],
		]);
		$this->kioskService->method('renderPlaylist')->willThrowException(new \RuntimeException('database gone'));
		$this->logger->expects($this->once())->method('warning')
			->with('KioskController error: database gone', ['app' => 'launchpad']);

		$response = $controller->render(token: 'tok');

		$this->assertInstanceOf(TemplateResponse::class, $response);
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame([], $response->getThrottleMetadata());
	}

	/**
	 * One entry renders for the player and marks the request as a bearer
	 * (REQ-KIOSK-004).
	 *
	 * @return void
	 */
	public function testRenderEntryReturns200AndMarksBearer(): void {
		$entry = ['dwellSeconds' => 30, 'dashboard' => ['uuid' => 'd-1'], 'placements' => []];
		$this->kioskService->expects($this->once())
			->method('renderEntry')
			->with('tok', 'd-1')
			->willReturn($entry);
		$this->shareContext->expects($this->once())->method('markBearer')->with('tok');

		$response = $this->makeController(userId: null)->renderEntry(token: 'tok', uuid: 'd-1');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: $entry, actual: $response->getData());
	}

	/**
	 * An unknown token is 404 and counts against the throttle; a dashboard
	 * that is no entry is 404 without a throttle attempt.
	 *
	 * @return void
	 */
	public function testRenderEntry404sThrottleOnlyForAnUnknownToken(): void {
		$this->kioskService->method('renderEntry')->willReturnCallback(
			static function (string $token): array {
				if ($token === 'bogus') {
					throw new PlaylistNotFoundException();
				}
				throw new DoesNotExistException('not an entry');
			}
		);
		$this->shareContext->expects($this->never())->method('markBearer');
		$controller = $this->makeController(userId: null);

		$unknown = $controller->renderEntry(token: 'bogus', uuid: 'd-1');
		$notEntry = $controller->renderEntry(token: 'tok', uuid: 'other');

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $unknown->getStatus());
		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $notEntry->getStatus());
		$this->assertTrue(condition: $unknown->isThrottled());
		$this->assertFalse(condition: $notEntry->isThrottled());
		$this->assertSame(expected: $unknown->getData(), actual: $notEntry->getData());
	}

	/**
	 * Any other failure is a neutral 500.
	 *
	 * @return void
	 */
	public function testRenderEntryAnswersANeutral500(): void {
		$this->kioskService->method('renderEntry')->willThrowException(new \RuntimeException('db down'));

		$response = $this->makeController(userId: null)->renderEntry(token: 'tok', uuid: 'd-1');

		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Internal error'], actual: $response->getData());
	}

	/**
	 * An entry is rendered in the screen's `?lang=`; one without a dashboard
	 * id is passed through untouched (REQ-WTL-003).
	 *
	 * @return void
	 */
	public function testRenderEntryResolvesTheScreensLanguage(): void {
		$entry      = ['dwellSeconds' => 30, 'dashboard' => ['id' => 8, 'uuid' => 'd-1', 'name' => ['nl' => 'Welkom', 'en' => 'Welcome']]];
		$translated = ['dwellSeconds' => 30, 'dashboard' => ['id' => 8, 'uuid' => 'd-1', 'name' => 'Welcome']];
		$bare       = ['dwellSeconds' => 30, 'dashboard' => ['uuid' => 'd-2']];
		$this->kioskService->method('renderEntry')->willReturnCallback(
			static fn (string $token, string $dashboardUuid): array => $dashboardUuid === 'd-1' ? $entry : $bare
		);
		$this->request->method('getParam')->with('lang', '')->willReturn('en');
		$readerTexts = $this->createMock(ReaderTexts::class);
		$readerTexts->expects($this->once())->method('resolvePayload')->with($entry, 8, 'en')->willReturn($translated);
		$controller = new KioskController(
			request: $this->request,
			kioskService: $this->kioskService,
			shareContext: $this->shareContext,
			logger: $this->logger,
			userId: null,
			readerTexts: $readerTexts,
		);

		$this->assertSame(expected: $translated, actual: $controller->renderEntry(token: 'tok', uuid: 'd-1')->getData());
		$this->assertSame(expected: $bare, actual: $controller->renderEntry(token: 'tok', uuid: 'd-2')->getData());
	}
}

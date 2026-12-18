<?php

/**
 * CspListenerTest
 *
 * Covers REQ-IFRAME-003: allow-listed hosts are added to the app's
 * `frame-src` CSP directive, non-allow-listed hosts (and wildcards) are
 * never added, an empty allow-list contributes nothing, and foreign event
 * types / a service failure are both handled without throwing.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Listener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Listener;

use OCA\LaunchPad\Listener\CspListener;
use OCA\LaunchPad\Service\AllowedSitesService;
use OCA\LaunchPad\Service\IframeService;
use OCA\LaunchPad\Service\ImageHostService;
use OCP\AppFramework\Http\EmptyContentSecurityPolicy;
use OCP\EventDispatcher\Event;
use OCP\IRequest;
use OCP\Security\CSP\AddContentSecurityPolicyEvent;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[Small]
class CspListenerTest extends TestCase {

	private IframeService $iframeService;

	private ImageHostService $imageHosts;

	private LoggerInterface $logger;

	private CspListener $listener;

	protected function setUp(): void {
		$this->iframeService = $this->createMock(originalClassName: IframeService::class);
		$this->imageHosts = $this->createMock(originalClassName: ImageHostService::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$this->listener = $this->listenerFor(path: '/apps/launchpad/');
	}//end setUp()

	/**
	 * A listener handling a request for the given path.
	 *
	 * @param string $path The request's path info.
	 *
	 * @return CspListener
	 */
	private function listenerFor(string $path): CspListener {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getPathInfo')->willReturn($path);

		return new CspListener(
			iframeService: $this->iframeService,
			imageHosts: $this->imageHosts,
			logger: $this->logger,
			request: $request,
		);
	}//end listenerFor()

	/**
	 * REQ-IFRAME-003 / REQ-IMG-006 modified: Allow all adds the scheme source
	 * https: to frame-src and img-src, never `*` or `http:`.
	 *
	 * @spec openspec/changes/archive/2026-11-29-allowed-websites-mode/specs/iframe-embed-widget/spec.md#requirement-req-iframe-003-contribute-allow-listed-hosts-to-the-frame-src-csp
	 *
	 * @return void
	 */
	public function testAllowAllAddsHttpsSchemeOnly(): void {
		$this->iframeService->method('getAllowedHosts')->willReturn(value: []);
		$this->iframeService->method('sitesMode')->willReturn(value: 'all');
		$captured = [];
		$this->listenerFor(path: '/apps/launchpad/')->handle(event: $this->makeEvent(captured: $captured));

		$this->assertCount(expectedCount: 1, haystack: $captured);
		$policy = $captured[0]->buildPolicy();
		$this->assertMatchesRegularExpression(pattern: '~frame-src[^;]* https:(;| )~', string: $policy);
		$this->assertMatchesRegularExpression(pattern: '~img-src[^;]* https:(;| )~', string: $policy);
		$this->assertStringNotContainsString(needle: 'http:', haystack: $policy);
		$this->assertDoesNotMatchRegularExpression(pattern: '~(frame|img)-src[^;]* \*~', string: $policy);
	}//end testAllowAllAddsHttpsSchemeOnly()

	/**
	 * Allow none adds no host (both lists read empty under it), and Allow all
	 * stays scoped to LaunchPad pages.
	 *
	 * @return void
	 */
	public function testAllowNoneAddsNothingAndAllowAllStaysScoped(): void {
		$this->iframeService->method('getAllowedHosts')->willReturn(value: []);
		$this->imageHosts->method('getPermittedHosts')->willReturn(value: []);
		$mode = 'none';
		$this->iframeService->method('sitesMode')->willReturnCallback(callback: static function () use (&$mode): string {
			return $mode;
		});

		$captured = [];
		$this->listenerFor(path: '/apps/launchpad/')->handle(event: $this->makeEvent(captured: $captured));
		$this->assertSame(expected: [], actual: $captured);

		$mode = 'all';
		$this->listenerFor(path: '/apps/files/')->handle(event: $this->makeEvent(captured: $captured));
		$this->assertSame(expected: [], actual: $captured);
	}//end testAllowNoneAddsNothingAndAllowAllStaysScoped()

	/**
	 * REQ-IFRAME-003: the hosts go into frame-src on LaunchPad pages only;
	 * every other app keeps the instance policy.
	 *
	 * @return void
	 */
	public function testOtherAppsPagesGetNoPolicy(): void {
		$this->iframeService->method('getAllowedHosts')->willReturn(['status.example.com']);

		foreach (['/settings/user', '/apps/files/', '/apps/launchpadx/'] as $path) {
			$captured = [];
			$this->listenerFor(path: $path)->handle(event: $this->makeEvent(captured: $captured));
			$this->assertSame([], $captured, $path);
		}

		$captured = [];
		$this->listenerFor(path: '/apps/launchpad')->handle(event: $this->makeEvent(captured: $captured));
		$this->assertCount(1, $captured);
	}//end testOtherAppsPagesGetNoPolicy()

	/**
	 * A request whose path cannot be read is not a LaunchPad request: no
	 * policy is added and the allow-lists are never read.
	 *
	 * @return void
	 */
	public function testUnreadableRequestPathGetsNoPolicy(): void {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getPathInfo')->willThrowException(new RuntimeException('no path'));
		$this->iframeService->expects($this->never())->method('getAllowedHosts');
		$listener = new CspListener(
			iframeService: $this->iframeService,
			imageHosts: $this->imageHosts,
			logger: $this->logger,
			request: $request,
		);

		$captured = [];
		$listener->handle(event: $this->makeEvent(captured: $captured));

		$this->assertSame(expected: [], actual: $captured);
	}//end testUnreadableRequestPathGetsNoPolicy()

	/**
	 * Builds a mock `AddContentSecurityPolicyEvent` (constructor disabled —
	 * PHPUnit mocks for a concrete class extend it, so the
	 * `instanceof AddContentSecurityPolicyEvent` guard in
	 * {@see CspListener::handle()} still passes) whose `addPolicy()` calls
	 * are captured (by reference, into the caller-owned `$captured`
	 * array) instead of routed through the real (internal, non-OCP)
	 * `ContentSecurityPolicyManager`.
	 *
	 * @param array<int,EmptyContentSecurityPolicy> $captured Caller-owned capture sink, passed by reference.
	 *
	 * @return AddContentSecurityPolicyEvent
	 */
	private function makeEvent(array &$captured): AddContentSecurityPolicyEvent {
		$event = $this->getMockBuilder(AddContentSecurityPolicyEvent::class)
			->disableOriginalConstructor()
			->onlyMethods(['addPolicy'])
			->getMock();

		$event->method('addPolicy')->willReturnCallback(
			static function (EmptyContentSecurityPolicy $csp) use (&$captured): void {
				$captured[] = $csp;
			}
		);

		return $event;
	}//end makeEvent()

	public function testAllowListedHostIsAddedToFrameSrc(): void {
		$this->iframeService->method('getAllowedHosts')->willReturn(['status.example.com']);
		$captured = [];
		$event = $this->makeEvent(captured: $captured);

		$this->listener->handle(event: $event);

		$this->assertCount(1, $captured);
		$this->assertStringContainsString('frame-src https://status.example.com', $captured[0]->buildPolicy());
	}//end testAllowListedHostIsAddedToFrameSrc()

	public function testNonAllowListedHostsAreNeverAdded(): void {
		$this->iframeService->method('getAllowedHosts')->willReturn(['status.example.com']);
		$captured = [];
		$event = $this->makeEvent(captured: $captured);

		$this->listener->handle(event: $event);

		$policy = $captured[0]->buildPolicy();
		$this->assertStringNotContainsString('evil.example.net', $policy);
	}//end testNonAllowListedHostsAreNeverAdded()

	public function testNeverAddsAWildcardToFrameSrc(): void {
		$this->iframeService->method('getAllowedHosts')->willReturn(['status.example.com', 'intranet.example.nl']);
		$captured = [];
		$event = $this->makeEvent(captured: $captured);

		$this->listener->handle(event: $event);

		$frameSrcSegment = $this->extractFrameSrc(policy: $captured[0]->buildPolicy());
		$this->assertStringNotContainsString('*', $frameSrcSegment);
	}//end testNeverAddsAWildcardToFrameSrc()

	public function testEmptyAllowListContributesNoPolicy(): void {
		$this->iframeService->method('getAllowedHosts')->willReturn([]);
		$captured = [];
		$event = $this->makeEvent(captured: $captured);

		$this->listener->handle(event: $event);

		$this->assertCount(0, $captured);
	}//end testEmptyAllowListContributesNoPolicy()

	public function testMultipleAllowListedHostsAreAllAdded(): void {
		$this->iframeService->method('getAllowedHosts')->willReturn(['status.example.com', 'intranet.example.nl']);
		$captured = [];
		$event = $this->makeEvent(captured: $captured);

		$this->listener->handle(event: $event);

		$policy = $captured[0]->buildPolicy();
		$this->assertStringContainsString('https://status.example.com', $policy);
		$this->assertStringContainsString('https://intranet.example.nl', $policy);
	}//end testMultipleAllowListedHostsAreAllAdded()

	public function testForeignEventTypesAreIgnored(): void {
		$this->iframeService->expects($this->never())->method('getAllowedHosts');

		$this->listener->handle(event: $this->createMock(originalClassName: Event::class));

		$this->addToAssertionCount(1);
	}//end testForeignEventTypesAreIgnored()

	public function testServiceFailureIsLoggedAndNeverThrows(): void {
		$this->iframeService->method('getAllowedHosts')->willThrowException(new RuntimeException('boom'));
		$this->logger->expects($this->once())->method('warning');
		$captured = [];
		$event = $this->makeEvent(captured: $captured);

		$this->listener->handle(event: $event);

		$this->addToAssertionCount(1);
	}//end testServiceFailureIsLoggedAndNeverThrows()

	/**
	 * REQ-IMG-006: allow-listed image hosts go into img-src, over HTTPS.
	 *
	 * @return void
	 */
	public function testAllowListedImageHostIsAddedToImgSrc(): void {
		$this->iframeService->method('getAllowedHosts')->willReturn([]);
		$this->imageHosts->method('getPermittedHosts')->willReturn(['example.com', 'cdn.example.org']);
		$captured = [];

		$this->listener->handle(event: $this->makeEvent(captured: $captured));

		$this->assertCount(1, $captured);
		$policy = $captured[0]->buildPolicy();
		$this->assertMatchesRegularExpression('/img-src[^;]*https:\/\/example\.com/', $policy);
		$this->assertMatchesRegularExpression('/img-src[^;]*https:\/\/cdn\.example\.org/', $policy);
		$this->assertDoesNotMatchRegularExpression('/frame-src[^;]*example\.com/', $policy);
	}//end testAllowListedImageHostIsAddedToImgSrc()

	/**
	 * REQ-IMG-006: an iframe host is never admitted as an image host, and
	 * the reverse.
	 *
	 * @return void
	 */
	public function testFrameAndImageListsStaySeparate(): void {
		$this->iframeService->method('getAllowedHosts')->willReturn(['status.example.com']);
		$this->imageHosts->method('getPermittedHosts')->willReturn(['images.example.com']);
		$captured = [];

		$this->listener->handle(event: $this->makeEvent(captured: $captured));

		$policy = $captured[0]->buildPolicy();
		$this->assertStringNotContainsString('images.example.com', $this->extractFrameSrc(policy: $policy));
		$this->assertDoesNotMatchRegularExpression('/img-src[^;]*status\.example\.com/', $policy);
	}//end testFrameAndImageListsStaySeparate()

	private function extractFrameSrc(string $policy): string {
		if (preg_match(pattern: '/frame-src [^;]*/', subject: $policy, matches: $matches) === 1) {
			return $matches[0];
		}

		return '';
	}//end extractFrameSrc()
}//end class

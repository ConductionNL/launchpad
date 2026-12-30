<?php

/**
 * EmbedRequestContext unit tests (REQ-EMB-004, REQ-EMB-008).
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service\Embed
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

namespace OCA\LaunchPad\Tests\Unit\Service\Embed;

use OCA\LaunchPad\Entity\EmbedToken;
use OCA\LaunchPad\Entity\EmbedTokenLimits;
use OCA\LaunchPad\Entity\EmbedTokenStamps;
use OCA\LaunchPad\Service\Embed\EmbedRequestContext;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The validated embed token of a request, how it arrived, its latency and the visit facts.
 *
 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-008--usage-telemetry-without-leaking-pii
 */
#[CoversClass(EmbedRequestContext::class)]
#[UsesClass(\OCA\LaunchPad\Entity\EmbedToken::class)]
#[UsesClass(\OCA\LaunchPad\Entity\EmbedTokenLimits::class)]
#[UsesClass(\OCA\LaunchPad\Entity\EmbedTokenRevocation::class)]
#[UsesClass(\OCA\LaunchPad\Entity\EmbedTokenStamps::class)]
#[UsesClass(\OCA\LaunchPad\Entity\EmbedVisit::class)]
class EmbedRequestContextTest extends TestCase {

	/**
	 * A request answering the three headers and the viewport parameter.
	 *
	 * @param mixed $viewport The viewport parameter the SDK sent.
	 *
	 * @return IRequest
	 */
	private function request(mixed $viewport): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key) => ($key === 'viewport') ? $viewport : null
		);
		$request->method('getHeader')->willReturnCallback(
			static fn (string $name): string => [
				'Origin'     => 'https://host.example',
				'Referer'    => 'https://host.example/page?x=1',
				'User-Agent' => 'TestAgent/1.0',
			][$name] ?? ''
		);

		return $request;
	}

	/**
	 * A token entity (final, so built rather than doubled).
	 *
	 * @return EmbedToken
	 */
	private function token(): EmbedToken {
		return new EmbedToken(
			name: 'Test',
			description: '',
			tokenHash: 'hash',
			subject: [],
			scope: [],
			hostOrigins: ['https://host.example'],
			limits: new EmbedTokenLimits(),
			stamps: new EmbedTokenStamps(id: 't-1', keyId: 'k-1', createdBy: 'admin', createdAt: '2026-12-29T00:00:00Z'),
		);
	}

	public function testARequestWithoutATokenHoldsNoneAndNoForm(): void {
		$context = new EmbedRequestContext();

		$this->assertNull($context->token());
		$this->assertSame('', $context->form());
		$this->assertSame(0, $context->latencyMs(now: 5000.0));
	}

	public function testAdmitKeepsTheTokenTheFormAndTheStartTime(): void {
		$token   = $this->token();
		$context = new EmbedRequestContext();

		$context->admit(token: $token, form: 'bearer', startedAt: 1000.0);

		$this->assertSame($token, $context->token());
		$this->assertSame('bearer', $context->form());
		$this->assertSame(250, $context->latencyMs(now: 1250.0));
	}

	public function testLatencyRoundsToWholeMillisecondsAndNeverGoesNegative(): void {
		$context = new EmbedRequestContext();
		$context->admit(token: $this->token(), form: 'query', startedAt: 1000.0);

		$this->assertSame(13, $context->latencyMs(now: 1012.6));
		$this->assertSame(0, $context->latencyMs(now: 900.0));
	}

	public function testAZeroStartGivesNoLatency(): void {
		$context = new EmbedRequestContext();
		$context->admit(token: $this->token(), form: 'query', startedAt: 0.0);

		$this->assertSame(0, $context->latencyMs(now: 1700000000000.0));
	}

	public function testVisitCarriesTheHeadersAndAStringViewport(): void {
		$visit = (new EmbedRequestContext())->visit(request: $this->request(viewport: '800x600'));

		$this->assertSame('https://host.example', $visit->origin);
		$this->assertSame('https://host.example/page?x=1', $visit->referer);
		$this->assertSame('TestAgent/1.0', $visit->userAgent);
		$this->assertSame('800x600', $visit->viewport);
	}

	public function testAnEmptyOrNonStringViewportIsNone(): void {
		$context = new EmbedRequestContext();

		$this->assertNull($context->visit(request: $this->request(viewport: ''))->viewport);
		$this->assertNull($context->visit(request: $this->request(viewport: 800))->viewport);
		$this->assertNull($context->visit(request: $this->request(viewport: ['w' => 1]))->viewport);
		$this->assertNull($context->visit(request: $this->request(viewport: null))->viewport);
	}
}

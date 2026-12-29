<?php

/**
 * EmbedRequestContextTest
 *
 * @category  Test
 * @package   Unit\Service\Embed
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

namespace Unit\Service\Embed;

use OCA\LaunchPad\Entity\EmbedToken;
use OCA\LaunchPad\Entity\EmbedVisit;
use OCA\LaunchPad\Service\Embed\EmbedRequestContext;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * What an embed request remembers about itself: the token it was admitted
 * with, how it arrived, its latency, and the facts of the visit.
 *
 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-004--read-only-enforcement-at-the-api-tier
 */
#[CoversClass(EmbedRequestContext::class)]
#[UsesClass(EmbedToken::class)]
#[UsesClass(EmbedVisit::class)]
class EmbedRequestContextTest extends TestCase {

	/**
	 * A token as the gate would have validated it.
	 *
	 * @return EmbedToken
	 */
	private function token(): EmbedToken {
		return new EmbedToken(
			id: 't1',
			name: 'Partner site',
			description: '',
			tokenHash: 'hash',
			subject: [],
			scope: [],
			hostOrigins: ['https://partner.example'],
			tenantThemeId: null,
			tokenExpiresAt: null,
			rateLimitPolicy: null,
			keyId: 'k1',
			createdBy: 'ann',
			createdAt: '2026-12-01 10:00:00'
		);
	}//end token()

	/**
	 * A request that was never admitted has no token, no form and no latency.
	 *
	 * @return void
	 */
	public function testARequestThatWasNeverAdmittedIsEmpty(): void {
		$context = new EmbedRequestContext();

		$this->assertNull(actual: $context->token());
		$this->assertSame(expected: '', actual: $context->form());
		$this->assertSame(expected: 0, actual: $context->latencyMs(now: 5000.0));
	}//end testARequestThatWasNeverAdmittedIsEmpty()

	/**
	 * An admitted request keeps its token and how it arrived.
	 *
	 * @return void
	 */
	public function testAnAdmittedRequestKeepsItsTokenAndForm(): void {
		$context = new EmbedRequestContext();
		$token   = $this->token();
		$context->admit(token: $token, form: 'bearer', startedAt: 1000.0);

		$this->assertSame(expected: $token, actual: $context->token());
		$this->assertSame(expected: 'bearer', actual: $context->form());
	}//end testAnAdmittedRequestKeepsItsTokenAndForm()

	/**
	 * Latency is the rounded milliseconds since admission, never negative.
	 *
	 * @return void
	 */
	public function testLatencyIsRoundedAndNeverNegative(): void {
		$context = new EmbedRequestContext();
		$context->admit(token: $this->token(), form: 'query', startedAt: 1000.0);

		$this->assertSame(expected: 250, actual: $context->latencyMs(now: 1250.0));
		$this->assertSame(expected: 13, actual: $context->latencyMs(now: 1012.6));
		$this->assertSame(expected: 0, actual: $context->latencyMs(now: 900.0));
	}//end testLatencyIsRoundedAndNeverNegative()

	/**
	 * A start time of zero means the clock was never read: latency is 0, not the epoch.
	 *
	 * @return void
	 */
	public function testAZeroStartGivesNoLatency(): void {
		$context = new EmbedRequestContext();
		$context->admit(token: $this->token(), form: 'query', startedAt: 0.0);

		$this->assertSame(expected: 0, actual: $context->latencyMs(now: 1700000000000.0));
	}//end testAZeroStartGivesNoLatency()

	/**
	 * The visit carries the three headers and the viewport the SDK reported.
	 *
	 * @return void
	 */
	public function testTheVisitCarriesTheHeadersAndTheViewport(): void {
		$request = $this->createMock(type: IRequest::class);
		$request->method(constraint: 'getParam')->with('viewport')->willReturn(value: '1280x720');
		$request->method(constraint: 'getHeader')->willReturnMap(valueMap: [
			['Origin', 'https://partner.example'],
			['Referer', 'https://partner.example/page'],
			['User-Agent', 'TestAgent/1.0'],
		]);

		$visit = (new EmbedRequestContext())->visit(request: $request);

		$this->assertSame(expected: 'https://partner.example', actual: $visit->origin);
		$this->assertSame(expected: 'https://partner.example/page', actual: $visit->referer);
		$this->assertSame(expected: 'TestAgent/1.0', actual: $visit->userAgent);
		$this->assertSame(expected: '1280x720', actual: $visit->viewport);
	}//end testTheVisitCarriesTheHeadersAndTheViewport()

	/**
	 * An empty or non-string viewport is none.
	 *
	 * @return void
	 */
	public function testAnEmptyOrNonStringViewportIsNone(): void {
		foreach (['', 1280, ['w' => 1], null] as $reported) {
			$request = $this->createMock(type: IRequest::class);
			$request->method(constraint: 'getParam')->willReturn(value: $reported);
			$request->method(constraint: 'getHeader')->willReturn(value: '');

			$this->assertNull(actual: (new EmbedRequestContext())->visit(request: $request)->viewport);
		}
	}//end testAnEmptyOrNonStringViewportIsNone()
}//end class

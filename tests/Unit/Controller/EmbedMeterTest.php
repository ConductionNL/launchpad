<?php

/**
 * EmbedMeter Test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-002--public-render-route-validates-jwt-and-enforces-scope
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\EmbedMeter;
use OCA\LaunchPad\Entity\EmbedAnswer;
use OCA\LaunchPad\Entity\EmbedToken;
use OCA\LaunchPad\Entity\EmbedTokenLimits;
use OCA\LaunchPad\Entity\EmbedTokenRevocation;
use OCA\LaunchPad\Entity\EmbedTokenStamps;
use OCA\LaunchPad\Exception\EmbedRefusalException;
use OCA\LaunchPad\Service\Embed\EmbedRequestContext;
use OCA\LaunchPad\Service\Embed\RateLimitService;
use OCA\LaunchPad\Service\Embed\UsageTelemetryService;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The rate limit and usage events of an embed answer.
 * @uses \OCA\LaunchPad\Entity\EmbedTokenLimits
 * @uses \OCA\LaunchPad\Entity\EmbedTokenRevocation
 * @uses \OCA\LaunchPad\Entity\EmbedTokenStamps
 */
#[CoversClass(EmbedMeter::class)]
#[UsesClass(EmbedTokenLimits::class)]
#[UsesClass(EmbedTokenRevocation::class)]
#[UsesClass(EmbedTokenStamps::class)]
#[UsesClass(EmbedAnswer::class)]
#[UsesClass(EmbedToken::class)]
#[UsesClass(EmbedRefusalException::class)]
#[UsesClass(EmbedRequestContext::class)]
#[UsesClass(\OCA\LaunchPad\Entity\EmbedVisit::class)]
#[UsesClass(\OCA\LaunchPad\Entity\EmbedTokenLimits::class)]
#[UsesClass(\OCA\LaunchPad\Entity\EmbedTokenRevocation::class)]
#[UsesClass(\OCA\LaunchPad\Entity\EmbedTokenStamps::class)]
class EmbedMeterTest extends TestCase {

	/**
	 * The limiter.
	 *
	 * @var RateLimitService&MockObject
	 */
	private RateLimitService&MockObject $limits;

	/**
	 * The usage events.
	 *
	 * @var UsageTelemetryService&MockObject
	 */
	private UsageTelemetryService&MockObject $telemetry;

	/**
	 * Set up the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->limits    = $this->createMock(RateLimitService::class);
		$this->telemetry = $this->createMock(UsageTelemetryService::class);
	}//end setUp()

	/**
	 * The meter under test, with the clock at 1000 seconds.
	 *
	 * @return EmbedMeter
	 */
	private function meter(): EmbedMeter {
		$context = new EmbedRequestContext();
		$context->admit(token: self::token(), form: 'query', startedAt: (microtime(true) * 1000));
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1000);
		return new EmbedMeter(context: $context, limits: $this->limits, telemetry: $this->telemetry, time: $time);
	}//end meter()

	/**
	 * An admitted token.
	 *
	 * @return EmbedToken
	 */
	private static function token(): EmbedToken {
		return EmbedToken::fromObject([
			'id'              => 'token-1',
			'subject'         => ['type' => 'widget', 'id' => '42'],
			'scope'           => ['mode' => 'read'],
			'hostOrigins'     => ['https://www.zeist.nl'],
			'rateLimitPolicy' => ['requestsPerMinute' => 60, 'burstSize' => 10],
		]);
	}//end token()

	/**
	 * A request without headers.
	 *
	 * @return IRequest
	 */
	private function request(): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturn('');
		return $request;
	}//end request()

	/**
	 * A request within the limit returns the verdict and records nothing.
	 *
	 * @return void
	 */
	public function testARequestWithinTheLimitReturnsTheVerdict(): void {
		$verdict = ['allowed' => true, 'limit' => 10, 'remaining' => 9, 'resetAt' => 1030];
		$this->limits->expects($this->once())->method('checkRateLimit')
			->with('token-1', ['requestsPerMinute' => 60, 'burstSize' => 10], 1000.0)
			->willReturn($verdict);
		$this->telemetry->expects($this->never())->method('record');

		$this->assertSame($verdict, $this->meter()->spend(token: self::token(), eventType: 'pageView', request: $this->request()));
	}//end testARequestWithinTheLimitReturnsTheVerdict()

	/**
	 * A spent limit is a recorded 429 with Retry-After.
	 *
	 * @return void
	 */
	public function testASpentLimitIsARecorded429(): void {
		$verdict = ['allowed' => false, 'limit' => 10, 'remaining' => 0, 'retryAfter' => 6];
		$this->limits->method('checkRateLimit')->willReturn($verdict);
		$this->limits->method('refusalBody')->willReturn(['error' => 'rate_limited']);
		$this->telemetry->expects($this->once())->method('record')
			->with('token-1', $this->callback(static fn (EmbedAnswer $a): bool => [$a->eventType, $a->status] === ['widgetRendered', 429]));

		try {
			$this->meter()->spend(token: self::token(), eventType: 'widgetRendered', request: $this->request());
			$this->fail('A spent limit must refuse.');
		} catch (EmbedRefusalException $refusal) {
			$this->assertSame(429, $refusal->status);
			$this->assertSame(['error' => 'rate_limited'], $refusal->body);
			$this->assertSame('6', $refusal->headers['Retry-After']);
			$this->assertSame('0', $refusal->headers['RateLimit-Remaining']);
		}
	}//end testASpentLimitIsARecorded429()

	/**
	 * An admitted answer carries the limit, what remains and the seconds to the reset.
	 *
	 * @return void
	 */
	public function testAnAdmittedAnswerCarriesTheLimitHeaders(): void {
		$headers  = [];
		$response = $this->createMock(Response::class);
		$response->method('addHeader')->willReturnCallback(
			function (string $name, string $value) use (&$headers, $response): Response {
				$headers[$name] = $value;
				return $response;
			}
		);

		$this->meter()->limitHeaders(response: $response, verdict: ['limit' => 10, 'remaining' => 9, 'resetAt' => 1030]);

		$this->assertSame(['RateLimit-Limit' => '10', 'RateLimit-Remaining' => '9', 'RateLimit-Reset' => '30'], $headers);
	}//end testAnAdmittedAnswerCarriesTheLimitHeaders()
}//end class

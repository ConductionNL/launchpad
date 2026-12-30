<?php

/**
 * EmbedController unit tests (REQ-EMB-002/003/007/008, tasks 9, 26, 28).
 *
 * @category  Test
 * @package   Unit\Controller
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

namespace Unit\Controller;

use OCA\LaunchPad\Controller\EmbedController;
use OCA\LaunchPad\Controller\EmbedMeter;
use OCA\LaunchPad\Entity\EmbedAnswer;
use OCA\LaunchPad\Entity\EmbedToken;
use OCA\LaunchPad\Entity\EmbedTokenLimits;
use OCA\LaunchPad\Entity\EmbedTokenRevocation;
use OCA\LaunchPad\Entity\EmbedTokenStamps;
use OCA\LaunchPad\Entity\EmbedVisit;
use OCA\LaunchPad\Exception\EmbedRefusalException;
use OCA\LaunchPad\Service\Embed\EmbedGate;
use OCA\LaunchPad\Service\Embed\EmbedRenderService;
use OCA\LaunchPad\Service\Embed\EmbedRequestContext;
use OCA\LaunchPad\Service\Embed\EmbedTokenService;
use OCA\LaunchPad\Service\Embed\JoseEncoding;
use OCA\LaunchPad\Service\Embed\RateLimitService;
use OCA\LaunchPad\Service\Embed\ScopeEnforcementService;
use OCA\LaunchPad\Service\Embed\UsageTelemetryService;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

#[CoversClass(EmbedController::class)]
#[UsesClass(EmbedTokenLimits::class)]
#[UsesClass(EmbedTokenRevocation::class)]
#[UsesClass(EmbedTokenStamps::class)]
#[UsesClass(EmbedGate::class)]
#[UsesClass(EmbedMeter::class)]
#[UsesClass(EmbedRefusalException::class)]
#[UsesClass(EmbedRequestContext::class)]
#[UsesClass(EmbedToken::class)]
#[UsesClass(RateLimitService::class)]
#[UsesClass(ScopeEnforcementService::class)]
#[UsesClass(\OCA\LaunchPad\Entity\EmbedAnswer::class)]
#[UsesClass(\OCA\LaunchPad\Entity\EmbedVisit::class)]
#[UsesClass(\OCA\LaunchPad\Entity\EmbedTokenLimits::class)]
#[UsesClass(\OCA\LaunchPad\Entity\EmbedTokenRevocation::class)]
#[UsesClass(\OCA\LaunchPad\Entity\EmbedTokenStamps::class)]
class EmbedControllerTest extends TestCase {

	private EmbedRenderService&MockObject $renderer;

	private UsageTelemetryService&MockObject $telemetry;

	private EmbedRequestContext $context;

	/**
	 * @var array<string, mixed>
	 */
	private array $buckets = [];

	private int $now = 1779460200;

	protected function setUp(): void {
		$this->renderer  = $this->createMock(EmbedRenderService::class);
		// The widget texts arrive as the render service resolved them (REQ-WTL-003).
		$this->renderer->method('inReaderLanguage')->willReturnArgument(0);
		$this->telemetry = $this->createMock(UsageTelemetryService::class);
		$this->context   = new EmbedRequestContext();
	}//end setUp()

	public function testTheNamedWidgetRendersWithLimitHeadersAndAPageView(): void {
		$this->admit(token: self::token());
		$page = new TemplateResponse('launchpad', 'embed');
		$this->renderer->expects($this->once())->method('page')->with('widget', '42', $this->context->token())->willReturn($page);
		$this->telemetry->expects($this->once())->method('record')->with(
			'token-1',
			$this->callback(static fn (EmbedAnswer $a): bool => [$a->eventType, $a->status] === ['pageView', 200] && $a->latencyMs >= 0),
			$this->equalTo(new EmbedVisit(origin: '', referer: 'https://www.zeist.nl/woo/', userAgent: 'Mozilla/5.0', viewport: 'small'))
		);

		$response = $this->controller(request: $this->request(
			headers: ['Referer' => 'https://www.zeist.nl/woo/', 'Sec-Fetch-Site' => 'cross-site', 'User-Agent' => 'Mozilla/5.0'],
			params: ['viewport' => 'small']
		))->render(subjectType: 'widget', subjectId: '42');

		$this->assertSame($page, $response);
		$headers = self::headersOf($response);
		$this->assertSame('60', $headers['RateLimit-Limit']);
		$this->assertSame('9', $headers['RateLimit-Remaining']);
		$this->assertSame('1', $headers['RateLimit-Reset']);
	}//end testTheNamedWidgetRendersWithLimitHeadersAndAPageView()

	public function testAnotherSubjectIsRefusedWithoutRenderingAnything(): void {
		$this->admit(token: self::token());
		$this->renderer->expects($this->never())->method('page');
		$this->telemetry->expects($this->never())->method('record');

		$refusal = $this->refusalOf(fn () => $this->controller(request: $this->request())->render(subjectType: 'widget', subjectId: '43'));
		$this->assertSame(403, $refusal->status);
		$this->assertSame('scope_mismatch', $refusal->body['error']);

		$refusal = $this->refusalOf(fn () => $this->controller(request: $this->request())->data(subjectType: 'dashboard', subjectId: '42'));
		$this->assertSame('scope_mismatch', $refusal->body['error']);
	}//end testAnotherSubjectIsRefusedWithoutRenderingAnything()

	public function testWithoutAnAdmittedTokenNothingRenders(): void {
		$refusal = $this->refusalOf(fn () => $this->controller(request: $this->request())->render(subjectType: 'widget', subjectId: '42'));

		$this->assertSame(403, $refusal->status);
	}//end testWithoutAnAdmittedTokenNothingRenders()

	public function testAFramingPageOffTheHostOriginsIsRefused(): void {
		$this->admit(token: self::token());
		$this->renderer->expects($this->never())->method('page');

		$refusal = $this->refusalOf(fn () => $this->controller(request: $this->request(
			headers: ['Referer' => 'https://evil.example.com/phishing', 'Sec-Fetch-Site' => 'cross-site']
		))->render(subjectType: 'widget', subjectId: '42'));

		$this->assertSame('origin_mismatch', $refusal->body['error']);
	}//end testAFramingPageOffTheHostOriginsIsRefused()

	/**
	 * A privacy-preserving browser sends no Referer: a Bearer request the
	 * browser marks same-site renders, and its page view is written with 200.
	 *
	 * @spec openspec/specs/embedded-analytics/spec.md#scenario-37--no-referer-header-privacy-preserving-browser-configuration
	 */
	public function testABearerRequestWithoutAReferrerOnASameSiteRequestRendersAndIsWritten(): void {
		$this->context->admit(token: self::token(), form: 'bearer', startedAt: (microtime(true) * 1000));
		$page = new TemplateResponse('launchpad', 'embed');
		$this->renderer->expects($this->once())->method('page')->with('widget', '42', $this->context->token())->willReturn($page);
		$this->telemetry->expects($this->once())->method('record')->with(
			'token-1',
			$this->callback(static fn (EmbedAnswer $a): bool => [$a->eventType, $a->status] === ['pageView', 200] && $a->latencyMs >= 0),
			$this->equalTo(new EmbedVisit(origin: '', referer: '', userAgent: 'Mozilla/5.0', viewport: null))
		);

		$response = $this->controller(request: $this->request(
			headers: ['Sec-Fetch-Site' => 'same-site', 'User-Agent' => 'Mozilla/5.0']
		))->render(subjectType: 'widget', subjectId: '42');

		$this->assertSame($page, $response);
	}//end testABearerRequestWithoutAReferrerOnASameSiteRequestRendersAndIsWritten()

	/**
	 * The SDK's Bearer header renders the same page as the query token: the
	 * renderer gets the same subject and token (it never sees the form), and
	 * both forms spend from one bucket with the same limit headers.
	 *
	 * @spec openspec/specs/embedded-analytics/spec.md#scenario-27--bearer-header-token-sdk-form-factor
	 */
	public function testABearerTokenRendersAndIsLimitedLikeAQueryToken(): void {
		$token = self::token();
		$this->renderer->expects($this->exactly(2))->method('page')->with('widget', '42', $token)
			->willReturnCallback(static fn (): TemplateResponse => new TemplateResponse('launchpad', 'embed'));
		$statuses = [];
		$this->telemetry->method('record')->willReturnCallback(function (...$args) use (&$statuses): void {
			$statuses[] = $args[1]->status;
		});
		$controller = $this->controller(request: $this->request());

		$this->context->admit(token: $token, form: 'query', startedAt: (microtime(true) * 1000));
		$byQuery = $controller->render(subjectType: 'widget', subjectId: '42');
		$this->context->admit(token: $token, form: 'bearer', startedAt: (microtime(true) * 1000));
		$byBearer = $controller->render(subjectType: 'widget', subjectId: '42');

		$this->assertSame([200, 200], $statuses);
		$query  = self::headersOf($byQuery);
		$bearer = self::headersOf($byBearer);
		$this->assertSame($query['RateLimit-Limit'], $bearer['RateLimit-Limit']);
		$this->assertSame((int)$query['RateLimit-Remaining'] - 1, (int)$bearer['RateLimit-Remaining']);
		$this->assertSame($byQuery->getContentSecurityPolicy()->buildPolicy(), $byBearer->getContentSecurityPolicy()->buildPolicy());
	}//end testABearerTokenRendersAndIsLimitedLikeAQueryToken()

	public function testASpentBucketIsA429WithRetryAfter(): void {
		$this->admit(token: self::token(policy: ['requestsPerMinute' => 60, 'burstSize' => 2]));
		$this->renderer->method('page')->willReturn(new TemplateResponse('launchpad', 'embed'));
		$controller = $this->controller(request: $this->request());
		$controller->render(subjectType: 'widget', subjectId: '42');
		$controller->render(subjectType: 'widget', subjectId: '42');

		$refusal = $this->refusalOf(fn () => $controller->render(subjectType: 'widget', subjectId: '42'));

		$this->assertSame(429, $refusal->status);
		$this->assertSame('rate_limit_exceeded', $refusal->body['error']);
		$this->assertSame(1, $refusal->body['retryAfter']);
		$this->assertSame(
			['Retry-After' => '1', 'RateLimit-Limit' => '60', 'RateLimit-Remaining' => '0', 'RateLimit-Reset' => '1'],
			$refusal->headers
		);
	}//end testASpentBucketIsA429WithRetryAfter()

	/**
	 * A request refused for its spent bucket is still written as a usage
	 * event, with status 429 and the event type the request would have been.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/embedded-analytics/spec.md#scenario-74--rate-limited-request-logged-in-usage-events
	 */
	public function testARateLimitedRequestIsWrittenAsA429Event(): void {
		$this->admit(token: self::token(policy: ['requestsPerMinute' => 60, 'burstSize' => 1]));
		$this->renderer->method('page')->willReturn(new TemplateResponse('launchpad', 'embed'));
		$events = [];
		$this->telemetry->method('record')->willReturnCallback(function (string $tokenId, EmbedAnswer $answer) use (&$events): ?array {
			$events[] = [$tokenId, $answer->eventType, $answer->status];
			return null;
		});
		$controller = $this->controller(request: $this->request());

		$controller->render(subjectType: 'widget', subjectId: '42');
		$page = $this->refusalOf(fn () => $controller->render(subjectType: 'widget', subjectId: '42'));
		$data = $this->refusalOf(fn () => $controller->data(subjectType: 'widget', subjectId: '42'));

		$this->assertSame(429, $page->status);
		$this->assertSame(429, $data->status);
		$this->assertSame(
			[['token-1', 'pageView', 200], ['token-1', 'pageView', 429], ['token-1', 'widgetRendered', 429]],
			$events
		);
	}//end testARateLimitedRequestIsWrittenAsA429Event()

	public function testTheDataOfTheSubjectKeepsOnlyArrayFilters(): void {
		$this->admit(token: self::token());
		$this->renderer->expects($this->exactly(2))->method('render')
			->willReturnCallback(static fn (string $type, string $id, EmbedToken $token, array $filters): array => ['subjectType' => $type, 'filters' => $filters]);
		$this->telemetry->expects($this->exactly(2))->method('record')
			->with(
				'token-1',
				$this->callback(static fn (EmbedAnswer $a): bool => [$a->eventType, $a->status] === ['widgetRendered', 200]),
				$this->callback(static fn (EmbedVisit $v): bool => $v->viewport === null)
			);

		$withFilters = $this->controller(request: $this->request(params: ['filters' => ['status' => 'open']]))->data(subjectType: 'widget', subjectId: '42');
		$withJunk    = $this->controller(request: $this->request(params: ['filters' => 'status=open']))->data(subjectType: 'widget', subjectId: '42');

		$this->assertInstanceOf(JSONResponse::class, $withFilters);
		$this->assertSame(['subjectType' => 'widget', 'filters' => ['status' => 'open']], $withFilters->getData());
		$this->assertSame(['subjectType' => 'widget', 'filters' => []], $withJunk->getData());
	}//end testTheDataOfTheSubjectKeepsOnlyArrayFilters()

	public function testASubjectThatNoLongerExistsIsA404(): void {
		$this->admit(token: self::token());
		$this->renderer->method('render')->willReturn(null);
		$this->telemetry->expects($this->once())->method('record')
			->with(
				'token-1',
				$this->callback(static fn (EmbedAnswer $a): bool => [$a->eventType, $a->status] === ['widgetRendered', 404]),
				$this->callback(static fn (EmbedVisit $v): bool => $v->viewport === null)
			);

		$response = $this->controller(request: $this->request())->data(subjectType: 'widget', subjectId: '42');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'not_found', 'message' => 'The embedded resource no longer exists'], $response->getData());
	}//end testASubjectThatNoLongerExistsIsA404()

	private function admit(EmbedToken $token): void {
		$this->context->admit(token: $token, form: 'query', startedAt: (microtime(true) * 1000));
	}//end admit()

	private function controller(IRequest $request): EmbedController {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(fn (string $key): mixed => $this->buckets[$key] ?? null);
		$cache->method('set')->willReturnCallback(function (string $key, mixed $value): bool {
			$this->buckets[$key] = $value;
			return true;
		});
		$caches = $this->createMock(ICacheFactory::class);
		$caches->method('createDistributed')->willReturn($cache);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturnCallback(fn (): int => $this->now);

		return new EmbedController(
			$request,
			$this->context,
			new EmbedGate($this->createMock(EmbedTokenService::class), new ScopeEnforcementService(), new JoseEncoding()),
			$this->renderer,
			new EmbedMeter(
				context: $this->context,
				limits: new RateLimitService($caches),
				telemetry: $this->telemetry,
				time: $time
			)
		);
	}//end controller()

	/**
	 * @param array<string, string> $headers
	 * @param array<string, mixed>  $params
	 */
	private function request(array $headers=[], array $params=[]): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturnCallback(static fn (string $name): string => $headers[$name] ?? '');
		$request->method('getParam')->willReturnCallback(static fn (string $name, mixed $default=null): mixed => $params[$name] ?? $default);
		return $request;
	}//end request()

	/**
	 * @param array<string, int>|null $policy
	 */
	private static function token(?array $policy=['requestsPerMinute' => 60, 'burstSize' => 10]): EmbedToken {
		return EmbedToken::fromObject([
			'id' => 'token-1',
			'subject' => ['type' => 'widget', 'id' => '42'],
			'scope' => ['mode' => 'read'],
			'hostOrigins' => ['https://www.zeist.nl'],
			'rateLimitPolicy' => $policy,
		]);
	}//end token()

	/**
	 * The two public embed routes carry a per-address volume ceiling (ADR-082).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-002--public-render-route-validates-jwt-and-enforces-scope
	 */
	public function testThePublicRoutesAreRateLimitedPerAddress(): void {
		foreach (['render' => 300, 'data' => 600] as $name => $limit) {
			$attributes = (new ReflectionMethod(EmbedController::class, $name))->getAttributes(AnonRateLimit::class);
			$this->assertCount(1, $attributes, $name);
			$this->assertSame(['limit' => $limit, 'period' => 60], $attributes[0]->getArguments(), $name);
		}
	}//end testThePublicRoutesAreRateLimitedPerAddress()

	/**
	 * @return array<string, string>
	 */
	private static function headersOf(Response $response): array {
		return (new ReflectionProperty(Response::class, 'headers'))->getValue($response);
	}//end headersOf()

	private function refusalOf(callable $call): EmbedRefusalException {
		try {
			$call();
		} catch (EmbedRefusalException $refusal) {
			return $refusal;
		}

		$this->fail('Expected a refusal.');
	}//end refusalOf()
}//end class

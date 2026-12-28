<?php

/**
 * EmbedMeter
 *
 * Meters an embed answer for EmbedController: spends the token's rate limit,
 * writes the RateLimit headers on an admitted answer and records every answer
 * as a usage event. Kept apart so the controller only admits the token and
 * renders.
 *
 * @category  Controller
 * @package   OCA\LaunchPad\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-002--public-render-route-validates-jwt-and-enforces-scope
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use OCA\LaunchPad\Entity\EmbedAnswer;
use OCA\LaunchPad\Entity\EmbedToken;
use OCA\LaunchPad\Exception\EmbedRefusalException;
use OCA\LaunchPad\Service\Embed\EmbedRequestContext;
use OCA\LaunchPad\Service\Embed\RateLimitService;
use OCA\LaunchPad\Service\Embed\UsageTelemetryService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IRequest;

/**
 * Rate limit and usage telemetry of the public embed routes.
 *
 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-002--public-render-route-validates-jwt-and-enforces-scope
 */
class EmbedMeter {
	/**
	 * Constructor.
	 *
	 * @param EmbedRequestContext   $context   The request's token, timing and visit.
	 * @param RateLimitService      $limits    Spends the token's rate limit.
	 * @param UsageTelemetryService $telemetry Records usage events.
	 * @param ITimeFactory          $time      The clock.
	 */
	public function __construct(
		private readonly EmbedRequestContext $context,
		private readonly RateLimitService $limits,
		private readonly UsageTelemetryService $telemetry,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * Spend one request of the token's rate limit.
	 *
	 * @param EmbedToken $token     The admitted token.
	 * @param string     $eventType The usage event a refusal is recorded as.
	 * @param IRequest   $request   The request, for the refusal's usage event.
	 *
	 * @return array<string, mixed> The limiter's verdict, for limitHeaders().
	 *
	 * @throws EmbedRefusalException 429 with Retry-After when the limit is spent.
	 *
	 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-002--public-render-route-validates-jwt-and-enforces-scope
	 */
	public function spend(EmbedToken $token, string $eventType, IRequest $request): array {
		$verdict = $this->limits->checkRateLimit(tokenId: $token->id, policy: $token->rateLimitPolicy, now: (float)$this->time->getTime());
		if ($verdict['allowed'] === true) {
			return $verdict;
		}

		$this->record(token: $token, eventType: $eventType, status: Http::STATUS_TOO_MANY_REQUESTS, request: $request);
		throw new EmbedRefusalException(
			status: Http::STATUS_TOO_MANY_REQUESTS,
			body: $this->limits->refusalBody(verdict: $verdict),
			headers: [
				'Retry-After'         => (string)$verdict['retryAfter'],
				'RateLimit-Limit'     => (string)$verdict['limit'],
				'RateLimit-Remaining' => '0',
				'RateLimit-Reset'     => (string)$verdict['retryAfter'],
			]
		);
	}//end spend()

	/**
	 * Write the RateLimit headers of an admitted answer.
	 *
	 * @param Response             $response The answer.
	 * @param array<string, mixed> $verdict  The limiter's verdict from spend().
	 *
	 * @return void
	 *
	 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-002--public-render-route-validates-jwt-and-enforces-scope
	 */
	public function limitHeaders(Response $response, array $verdict): void {
		$response->addHeader('RateLimit-Limit', (string)$verdict['limit']);
		$response->addHeader('RateLimit-Remaining', (string)$verdict['remaining']);
		$response->addHeader('RateLimit-Reset', (string)max(0, ($verdict['resetAt'] - $this->time->getTime())));
	}//end limitHeaders()

	/**
	 * Record an answer as a usage event.
	 *
	 * @param EmbedToken $token     The token.
	 * @param string     $eventType The usage event type.
	 * @param int        $status    The HTTP status answered.
	 * @param IRequest   $request   The request, for the visit.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-002--public-render-route-validates-jwt-and-enforces-scope
	 */
	public function record(EmbedToken $token, string $eventType, int $status, IRequest $request): void {
		$this->telemetry->record(
			tokenId: $token->id,
			answer: new EmbedAnswer(
				eventType: $eventType,
				status: $status,
				latencyMs: $this->context->latencyMs(now: (microtime(true) * 1000.0))
			),
			visit: $this->context->visit(request: $request)
		);
	}//end record()
}//end class

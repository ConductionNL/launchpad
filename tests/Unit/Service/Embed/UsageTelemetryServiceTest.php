<?php

/**
 * Embed usage telemetry unit tests (REQ-EMB-008).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-008--usage-telemetry-without-leaking-pii
 */

declare(strict_types=1);

namespace Unit\Service\Embed;

use OCA\LaunchPad\Entity\EmbedAnswer;
use OCA\LaunchPad\Entity\EmbedUsageEvent;
use OCA\LaunchPad\Entity\EmbedVisit;
use OCA\LaunchPad\Service\Embed\EmbedObjectStore;
use OCA\LaunchPad\Service\Embed\UsageTelemetryService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Unit\Service\Embed\Support\InMemoryObjectService;

#[CoversClass(UsageTelemetryService::class)]
#[CoversClass(EmbedUsageEvent::class)]
#[CoversClass(EmbedAnswer::class)]
#[CoversClass(EmbedVisit::class)]
#[UsesClass(EmbedObjectStore::class)]
class UsageTelemetryServiceTest extends TestCase {

	private const FIREFOX = 'Mozilla/5.0 (X11; Linux x86_64; rv:125.0) Gecko/20100101 Firefox/125.0';

	private InMemoryObjectService $objects;

	private bool $enabled = true;

	/**
	 * @var list<object>
	 */
	private array $dispatched = [];

	private function service(): UsageTelemetryService {
		$this->objects ??= new InMemoryObjectService();
		$container       = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->objects);

		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueBool')->willReturnCallback(function (string $app, string $key, bool $default): bool {
			$this->assertSame(['launchpad', 'embed_telemetry_enabled', true], [$app, $key, $default]);
			return $this->enabled;
		});
		$config->method('setValueBool')->willReturnCallback(function (string $app, string $key, bool $value): bool {
			$this->enabled = $value;
			return true;
		});

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn((int)strtotime('2026-05-22T14:30:00Z'));

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(function (object $event): void {
			$this->dispatched[] = $event;
		});

		return new UsageTelemetryService(new EmbedObjectStore($container), $config, $time, $dispatcher, $this->createMock(LoggerInterface::class));
	}//end service()

	/**
	 * A recorded event keeps the origin, the browser family and a hash —
	 * never the IP, the full user agent or the host page's path.
	 *
	 * @return void
	 */
	public function testARecordedEventHoldsNoPersonalData(): void {
		$event = $this->service()->record(
			tokenId: 't-1',
			answer: new EmbedAnswer(eventType: 'pageView', status: 200, latencyMs: 87),
			visit: new EmbedVisit(origin: null, referer: 'https://intranet.zeist.nl/afdeling/woo?medewerker=jan', userAgent: self::FIREFOX, viewport: '1024x768')
		);

		$this->assertSame(
			[
				'tokenId'            => 't-1',
				'eventType'          => 'pageView',
				'hostOrigin'         => 'https://intranet.zeist.nl',
				'userAgent'          => 'Firefox 125',
				'userAgentHash'      => hash('sha256', self::FIREFOX),
				'viewportSize'       => 'medium',
				'timestamp'          => '2026-05-22T14:30:00Z',
				'responseStatusCode' => 200,
				'responseLatencyMs'  => 87,
				'correlationId'      => null,
				'id'                 => 'obj-1',
			],
			$event
		);
		$this->assertStringNotContainsString('medewerker', (string)json_encode($this->objects->objects));
		$this->assertStringNotContainsString('Gecko', (string)json_encode($this->objects->objects));
	}//end testARecordedEventHoldsNoPersonalData()

	/**
	 * The page view of the spec: a Chrome 124 visitor on a 1920 by 1080 window of www.zeist.nl is stored as the host
	 * origin, "Chrome 124", the hash of the full user agent and the large bucket.
	 *
	 * @return void
	 */
	public function testAPageViewFromAWideChromeIsStoredWithItsBuckets(): void {
		$chrome = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36';
		$event  = $this->service()->record(
			tokenId: 'token-id',
			answer: new EmbedAnswer(eventType: 'pageView', status: 200, latencyMs: 87),
			visit: new EmbedVisit(origin: 'https://www.zeist.nl', referer: 'https://www.zeist.nl/woo/requests-2026-05/?sort=date&limit=50', userAgent: $chrome, viewport: '1920x1080')
		);

		$this->assertSame('pageView', $event['eventType']);
		$this->assertSame('https://www.zeist.nl', $event['hostOrigin']);
		$this->assertSame('Chrome 124', $event['userAgent']);
		$this->assertSame(hash('sha256', $chrome), $event['userAgentHash']);
		$this->assertSame('large', $event['viewportSize']);
		$this->assertSame(200, $event['responseStatusCode']);
		$this->assertSame(87, $event['responseLatencyMs']);
		$this->assertSame('2026-05-22T14:30:00Z', $event['timestamp']);
		$this->assertStringNotContainsString('requests-2026-05', (string)json_encode($this->objects->objects));
	}//end testAPageViewFromAWideChromeIsStoredWithItsBuckets()

	/**
	 * The interactions of scenario 8.7 (a filter applied, a drill-down, an export) are each written as an event of
	 * their own type, with the host origin and the status the embed answered; an unknown type is a page view.
	 *
	 * @return void
	 */
	public function testEveryInteractionIsWrittenAsAnEventOfItsOwnType(): void {
		$visit = new EmbedVisit(origin: 'https://www.zeist.nl', userAgent: 'Mozilla/5.0 AppleWebKit/537.36 Chrome/124.0 Safari/537.36', viewport: '1920x1080');
		$types = [];
		foreach (['filterApplied', 'drillDown', 'export', 'surprise'] as $type) {
			$event   = $this->service()->record(tokenId: 'token-id', answer: new EmbedAnswer(eventType: $type, status: 200, latencyMs: 12), visit: $visit);
			$types[] = $event['eventType'];
			$this->assertSame('https://www.zeist.nl', $event['hostOrigin']);
			$this->assertSame(200, $event['responseStatusCode']);
		}

		$this->assertSame(['filterApplied', 'drillDown', 'export', 'pageView'], $types);
		$this->assertCount(4, $this->objects->objects['launchpad/embed_usage_event']);
	}//end testEveryInteractionIsWrittenAsAnEventOfItsOwnType()

	/**
	 * Browser families, origins and viewport buckets are read conservatively.
	 *
	 * @return void
	 */
	public function testTheEventFieldsAreBucketed(): void {
		$agents = [
			'Mozilla/5.0 (Windows NT 10.0) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36 Edg/124.0' => 'Edge 124',
			'Mozilla/5.0 (Windows NT 10.0) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.6367.60 Safari/537.36' => 'Chrome 124',
			'Mozilla/5.0 (Macintosh) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Safari/605.1.15' => 'Safari 17',
			'Mozilla/5.0 AppleWebKit/537.36 Chrome/120.0 Safari/537.36 OPR/106.0' => 'Opera 106',
			'curl/8.0' => 'Other',
		];
		foreach ($agents as $agent => $family) {
			$this->assertSame($family, EmbedUsageEvent::browser(userAgent: $agent));
		}

		$this->assertSame('https://portal.example.com:8443', EmbedUsageEvent::hostOrigin(origin: 'HTTPS://Portal.Example.com:8443', referer: null));
		$this->assertNull(EmbedUsageEvent::hostOrigin(origin: 'null', referer: 'file:///etc/passwd'));
		$this->assertSame(['small', 'medium', 'medium', 'large', 'large', 'unknown', 'unknown'], array_map(
			static fn (?string $v): string => EmbedUsageEvent::viewportBucket(viewport: $v),
			['375', '768x1024', '1279', '1280', 'LARGE', 'huge', null]
		));
		$this->assertSame('pageView', EmbedUsageEvent::build('t', new EmbedAnswer('surprise', 200, -3), new EmbedVisit(), 'now')['eventType']);
		$this->assertSame(0, EmbedUsageEvent::build('t', new EmbedAnswer('export', 200, -3), new EmbedVisit(), 'now')['responseLatencyMs']);
	}//end testTheEventFieldsAreBucketed()

	/**
	 * The three agents of scenario 8.4 keep only their family and major
	 * version, including a mobile Safari agent that carries no Version/;
	 * the full agent is kept only as its hash.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/embedded-analytics/spec.md#scenario-84--user-agent-family--major-version-only
	 */
	public function testTheScenarioAgentsKeepFamilyAndMajorOnly(): void {
		$agents = [
			'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/124.0.6367.60' => 'Chrome 124',
			'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4_1 like Mac OS X) Mobile Safari/604.1'       => 'Safari 17',
			'Mozilla/5.0 (X11; Linux x86_64; rv:125.0) Gecko/20100101 Firefox/125.0'            => 'Firefox 125',
			'Mozilla/5.0 (iPad; CPU OS 16_2 like Mac OS X) Mobile Safari/604.1'                  => 'Safari 16',
			'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) CriOS/124.0 Mobile/15E148 Safari/604.1' => 'Chrome 124',
		];
		foreach ($agents as $agent => $family) {
			$this->assertSame($family, EmbedUsageEvent::browser(userAgent: $agent));
		}

		$event = EmbedUsageEvent::build('t', new EmbedAnswer('pageView', 200, 5), new EmbedVisit(userAgent: array_key_first($agents)), 'now');
		$this->assertSame('Chrome 124', $event['userAgent']);
		$this->assertSame(hash('sha256', (string) array_key_first($agents)), $event['userAgentHash']);
	}//end testTheScenarioAgentsKeepFamilyAndMajorOnly()

	/**
	 * With telemetry off nothing is written; turning it off and on is audited
	 * once per change.
	 *
	 * @return void
	 */
	public function testTheKillSwitchStopsWritesAndIsAudited(): void {
		$service = $this->service();
		$service->setEnabled(enabled: false, userId: 'admin');
		$this->assertNull($service->record('t-1', new EmbedAnswer('pageView', 200, 5), new EmbedVisit()));
		$this->assertSame([], $this->objects->objects);

		$service->setEnabled(enabled: false, userId: 'admin');
		$service->setEnabled(enabled: true, userId: 'admin');
		$this->assertCount(2, $this->dispatched);
		$this->assertInstanceOf(CriticalActionPerformedEvent::class, $this->dispatched[0]);
		$this->assertSame(['off', 'admin'], $this->dispatched[0]->getParameters());
		$this->assertSame(['on', 'admin'], $this->dispatched[1]->getParameters());
		$this->assertNotNull($service->record('t-1', new EmbedAnswer('pageView', 200, 5), new EmbedVisit()));
	}//end testTheKillSwitchStopsWritesAndIsAudited()

	/**
	 * A failed write is absorbed: the embed still renders.
	 *
	 * @return void
	 */
	public function testAFailedWriteIsAbsorbed(): void {
		$service = $this->service();
		$this->objects->failSaves = true;
		$this->assertNull($service->record('t-1', new EmbedAnswer('pageView', 200, 5), new EmbedVisit()));
	}//end testAFailedWriteIsAbsorbed()

	/**
	 * The report aggregates the last seven days of one token, and counts use
	 * after revocation; other tokens and older events are left out.
	 *
	 * @return void
	 */
	public function testTheReportAggregatesOnly(): void {
		$this->service();
		$rows = [
			['t-1', 'pageView', 'https://a.nl', 'Firefox 125', 'small', '2026-05-22T09:00:00Z', 200],
			['t-1', 'pageView', 'https://a.nl', 'Firefox 125', 'large', '2026-05-21T09:00:00Z', 200],
			['t-1', 'pageView', 'https://b.nl', 'Chrome 124', 'medium', '2026-05-22T15:00:00Z', 401],
			['t-1', 'drillDown', 'https://a.nl', 'Chrome 124', 'medium', '2026-05-20T09:00:00Z', 200],
			['t-1', 'rateLimited', 'https://a.nl', 'Chrome 124', 'medium', '2026-05-20T09:00:01Z', 429],
			['t-1', 'pageView', 'https://old.nl', 'Chrome 124', 'medium', '2026-05-01T09:00:00Z', 200],
			['t-2', 'pageView', 'https://other.nl', 'Chrome 124', 'medium', '2026-05-22T09:00:00Z', 200],
		];
		foreach ($rows as $i => [$token, $type, $origin, $browser, $viewport, $at, $status]) {
			$this->objects->objects['launchpad/embed_usage_event']['e' . $i] = [
				'tokenId' => $token, 'eventType' => $type, 'hostOrigin' => $origin, 'userAgent' => $browser,
				'viewportSize' => $viewport, 'timestamp' => $at, 'responseStatusCode' => $status,
			];
		}

		$report = $this->service()->report(tokenId: 't-1', revokedAt: '2026-05-22T14:35:00Z');

		$this->assertSame(['pageViews' => 3, 'lastActivity' => '2026-05-22T15:00:00Z', 'usedAfterRevocation' => 1], $report['summary']);
		$this->assertSame([0, 0, 0, 0, 0, 1, 2], array_column($report['byDate'], 'count'));
		$this->assertSame('2026-05-22', $report['byDate'][6]['label']);
		$this->assertSame([['label' => 'https://a.nl', 'count' => 2], ['label' => 'https://b.nl', 'count' => 1]], $report['byHostOrigin']);
		$this->assertSame(['small' => 1, 'medium' => 1, 'large' => 1, 'unknown' => 0], $report['byViewport']);
		$this->assertSame([['label' => 'Firefox 125', 'count' => 2], ['label' => 'Chrome 124', 'count' => 1]], $report['byBrowser']);
		$this->assertSame(['filterApplied' => 0, 'drillDown' => 1, 'export' => 0], $report['interactions']);
		$this->assertSame(1, $report['rateLimited']);
		$this->assertSame(['200' => 3, '401' => 1, '429' => 1], $report['byStatus']);
		$this->assertStringNotContainsString('tokenHash', (string)json_encode($report));
	}//end testTheReportAggregatesOnly()

	/**
	 * A page view with a viewport outside the buckets, or none at all, counts as unknown.
	 *
	 * @return void
	 */
	public function testAnUnbucketedViewportCountsAsUnknown(): void {
		$this->service();
		$this->objects->objects['launchpad/embed_usage_event']['e0'] = [
			'tokenId' => 't-1', 'eventType' => 'pageView', 'hostOrigin' => 'https://a.nl', 'userAgent' => 'Firefox 125',
			'viewportSize' => 'huge', 'timestamp' => '2026-05-22T09:00:00Z', 'responseStatusCode' => 200,
		];
		$this->objects->objects['launchpad/embed_usage_event']['e1'] = [
			'tokenId' => 't-1', 'eventType' => 'pageView', 'hostOrigin' => 'https://a.nl', 'userAgent' => 'Firefox 125',
			'timestamp' => '2026-05-22T10:00:00Z', 'responseStatusCode' => 200,
		];

		$report = $this->service()->report(tokenId: 't-1');

		$this->assertSame(['small' => 0, 'medium' => 0, 'large' => 0, 'unknown' => 2], $report['byViewport']);
		$this->assertArrayNotHasKey('huge', $report['byViewport']);
	}//end testAnUnbucketedViewportCountsAsUnknown()

	/**
	 * Origins and browsers come back by count, statuses by code, and the window edge day is included.
	 *
	 * @return void
	 */
	public function testTheReportSortsItsBreakdowns(): void {
		$this->service();
		$rows = [
			['pageView', 'https://b.nl', 'Chrome 124', '2026-05-22T09:00:00Z', 401],
			['pageView', 'https://a.nl', 'Firefox 125', '2026-05-22T09:01:00Z', 200],
			['pageView', 'https://a.nl', 'Firefox 125', '2026-05-16T00:00:00Z', 200],
			['pageView', 'https://old.nl', 'Safari 17', '2026-05-15T23:59:00Z', 200],
		];
		foreach ($rows as $i => [$type, $origin, $browser, $at, $status]) {
			$this->objects->objects['launchpad/embed_usage_event']['s' . $i] = [
				'tokenId' => 't-9', 'eventType' => $type, 'hostOrigin' => $origin, 'userAgent' => $browser,
				'viewportSize' => 'small', 'timestamp' => $at, 'responseStatusCode' => $status,
			];
		}

		$report = $this->service()->report(tokenId: 't-9');

		$this->assertSame(['https://a.nl', 'https://b.nl'], array_column($report['byHostOrigin'], 'label'));
		$this->assertSame(['Firefox 125', 'Chrome 124'], array_column($report['byBrowser'], 'label'));
		$this->assertSame(['200' => 2, '401' => 1], $report['byStatus']);
		$this->assertSame(3, $report['summary']['pageViews']);
		$this->assertSame(7, $report['days']);
	}//end testTheReportSortsItsBreakdowns()
}//end class

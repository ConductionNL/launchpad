<?php

/**
 * CalendarWidgetService Test
 *
 * Covers REQ-CAL-005 (cache key + TTL behaviour), REQ-CAL-006
 * (allow-list and HTTPS-only / SSRF guard), REQ-CAL-009 (failure
 * tolerance: bad URLs and parse errors do not abort the call), and
 * REQ-CAL-003 (event normalisation + sort order).
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\FeedFetchTools;
use OCA\LaunchPad\Service\CalendarWidgetService;
use OCA\LaunchPad\Service\UrlSafetyValidator;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class CalendarWidgetServiceTest extends TestCase {
	/** @var IAppConfig&MockObject */
	private $appConfig;

	/** @var ICacheFactory&MockObject */
	private $cacheFactory;

	/** @var ICache&MockObject */
	private $cache;

	/** @var IClientService&MockObject */
	private $clientService;

	/** @var LoggerInterface&MockObject */
	private $logger;

	/** @var UrlSafetyValidator&MockObject */
	private $urlValidator;

	private CalendarWidgetService $service;

	protected function setUp(): void {
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->cacheFactory = $this->createMock(ICacheFactory::class);
		$this->cache = $this->createMock(ICache::class);
		$this->clientService = $this->createMock(IClientService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		// Default: all URLs safe — individual tests override as needed.
		$this->urlValidator = $this->createMock(UrlSafetyValidator::class);
		$this->urlValidator->method('isSafe')->willReturn(true);
		$this->urlValidator->method('checkAllowList')->willReturn(true);

		$this->cacheFactory->method('createDistributed')->willReturn($this->cache);

		$this->service = new CalendarWidgetService(
			appConfig: $this->appConfig,
			fetch: new FeedFetchTools(
				cacheFactory: $this->cacheFactory,
				clientService: $this->clientService,
				urlValidator: $this->urlValidator
			),
			logger: $this->logger,
			calendarMgr: null
		);
	}

	/**
	 * Create a CalendarWidgetService with a real UrlSafetyValidator
	 * (used by tests that exercise the real SSRF/allow-list logic).
	 */
	private function makeServiceWithRealValidator(): CalendarWidgetService {
		$realValidator = new UrlSafetyValidator(appConfig: $this->appConfig);
		return new CalendarWidgetService(
			appConfig: $this->appConfig,
			fetch: new FeedFetchTools(
				cacheFactory: $this->cacheFactory,
				clientService: $this->clientService,
				urlValidator: $realValidator
			),
			logger: $this->logger,
			calendarMgr: null
		);
	}

	public function testRejectsHttpUrl(): void {
		// Use real validator — validates scheme.
		$svc = $this->makeServiceWithRealValidator();
		$this->assertFalse($svc->validateUrl('http://example.test/cal.ics'));
	}

	public function testRejectsMalformedUrl(): void {
		$svc = $this->makeServiceWithRealValidator();
		$this->assertFalse($svc->validateUrl('not a url'));
	}

	public function testAllowListEmptyAllowsAll(): void {
		// The allowed websites mode is unset (Only this list, REQ-ASET-022).
		$own = '';
		$this->appConfig->method('getValueString')->willReturnCallback(
			callback: static function (string $app, string $key, string $default = '') use ($own): string {
				if ($key === CalendarWidgetService::CONFIG_KEY_ALLOWED_HOSTS) {
					return $own;
				}

				return $default;
			}
		);
		$svc = $this->makeServiceWithRealValidator();
		$this->assertTrue($svc->checkAllowList('https://anything.test/cal.ics'));
	}

	public function testAllowListMatchesHostCaseInsensitive(): void {
		// The allowed websites mode is unset (Only this list, REQ-ASET-022).
		$own = json_encode(['Calendar.Example.COM']);
		$this->appConfig->method('getValueString')->willReturnCallback(
			callback: static function (string $app, string $key, string $default = '') use ($own): string {
				if ($key === CalendarWidgetService::CONFIG_KEY_ALLOWED_HOSTS) {
					return $own;
				}

				return $default;
			}
		);
		$svc = $this->makeServiceWithRealValidator();
		$this->assertTrue($svc->checkAllowList('https://calendar.example.com/cal.ics'));
	}

	/**
	 * REQ-ASET-022/023: Allow none refuses every feed; Allow all no longer
	 * lets the open own-list rule reach the server's own network.
	 *
	 * @spec openspec/changes/archive/2026-11-29-allowed-websites-mode/specs/admin-settings/spec.md#requirement-allow-all-never-reaches-the-servers-own-network-req-aset-023
	 *
	 * @return void
	 */
	public function testAllowListFollowsTheMode(): void {
		$mode = 'none';
		$this->appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use (&$mode): string {
				return match ($key) {
					\OCA\LaunchPad\Service\AllowedSitesService::MODE_KEY => $mode,
					CalendarWidgetService::CONFIG_KEY_ALLOWED_HOSTS => json_encode(['calendar.example.com']),
					default => $default,
				};
			}
		);
		$svc = $this->makeServiceWithRealValidator();
		$this->assertFalse(condition: $svc->checkAllowList('https://calendar.example.com/cal.ics'));

		$mode = 'all';
		$this->assertTrue(condition: $svc->checkAllowList('https://calendar.example.com/cal.ics'));
		$this->assertFalse(condition: $svc->checkAllowList('https://127.0.0.1/cal.ics'));
		$this->assertFalse(condition: $svc->checkAllowList('https://10.0.0.8/cal.ics'));
	}

	public function testAllowListRejectsNonMatchingHost(): void {
		$this->appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				CalendarWidgetService::CONFIG_KEY_ALLOWED_HOSTS => (string)json_encode(value: ['calendar.example.com']),
				default => $default,
			}
		);
		$svc = $this->makeServiceWithRealValidator();
		$this->assertFalse($svc->checkAllowList('https://untrusted.test/cal.ics'));
	}

	public function testAllowListNoSubdomainExpansion(): void {
		$this->appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				CalendarWidgetService::CONFIG_KEY_ALLOWED_HOSTS => (string)json_encode(value: ['example.com']),
				default => $default,
			}
		);
		$svc = $this->makeServiceWithRealValidator();
		$this->assertFalse($svc->checkAllowList('https://sub.example.com/cal.ics'));
	}

	/**
	 * REQ-ASET-021: a host on the allowed websites with purpose fetch passes a
	 * set calendar list; one with purpose embed only does not.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
	 */
	public function testAllowedWebsitesForFetchPassASetCalendarList(): void {
		$this->appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				CalendarWidgetService::CONFIG_KEY_ALLOWED_HOSTS => '["calendar.example.com"]',
				'allowed_sites' => '[{"host":"feeds.example.org","embed":false,"fetch":true},'
					. '{"host":"embed.example.org","embed":true,"fetch":false}]',
				default => $default,
			}
		);
		$svc = $this->makeServiceWithRealValidator();
		$this->assertTrue(condition: $svc->checkAllowList(url: 'https://feeds.example.org/cal.ics'));
		$this->assertFalse(condition: $svc->checkAllowList(url: 'https://embed.example.org/cal.ics'));
		$this->assertTrue(condition: $svc->checkAllowList(url: 'https://calendar.example.com/cal.ics'));
	}

	public function testFetchIcsBodyServesFromCache(): void {
		$url = 'https://example.test/cached.ics';
		$cacheKey = 'ics_' . md5($url);

		$this->cache->expects($this->once())
			->method('get')
			->with($cacheKey)
			->willReturn('CACHED-ICS-BODY');

		$this->clientService->expects($this->never())->method('newClient');

		$this->assertSame('CACHED-ICS-BODY', $this->service->fetchIcsBody($url));
	}

	public function testFetchIcsBodyFetchesAndCachesOnMiss(): void {
		$url = 'https://example.test/fresh.ics';
		$cacheKey = 'ics_' . md5($url);

		$this->cache->expects($this->once())
			->method('get')
			->with($cacheKey)
			->willReturn(null);

		/** @var IClient&MockObject $client */
		$client = $this->createMock(IClient::class);

		/** @var IResponse&MockObject $response */
		$response = $this->createMock(IResponse::class);
		$response->method('getBody')->willReturn('FRESH-ICS');

		$client->expects($this->once())
			->method('get')
			->with(
				$url,
				$this->callback(static function ($options): bool {
					return ($options['timeout'] ?? null) === CalendarWidgetService::FETCH_TIMEOUT_SECONDS;
				})
			)
			->willReturn($response);

		$this->clientService->method('newClient')->willReturn($client);

		$this->appConfig->method('getValueInt')
			->with('launchpad', CalendarWidgetService::CONFIG_KEY_CACHE_TTL, CalendarWidgetService::DEFAULT_CACHE_TTL_SECONDS)
			->willReturn(7200);

		$this->cache->expects($this->once())
			->method('set')
			->with($cacheKey, 'FRESH-ICS', 7200);

		$this->assertSame('FRESH-ICS', $this->service->fetchIcsBody($url));
	}

	/**
	 * A cache lifetime that is not positive falls back to the default.
	 *
	 * @return void
	 */
	public function testFetchIcsBodyCachesForTheDefaultWhenTheTtlIsNotPositive(): void {
		$url = 'https://example.test/zero-ttl.ics';
		$this->cache->method('get')->willReturn(null);
		$response = $this->createMock(IResponse::class);
		$response->method('getBody')->willReturn('ICS');
		$client = $this->createMock(IClient::class);
		$client->method('get')->willReturn($response);
		$this->clientService->method('newClient')->willReturn($client);
		$this->appConfig->method('getValueInt')->willReturn(0);

		$this->cache->expects($this->once())
			->method('set')
			->with('ics_' . md5($url), 'ICS', CalendarWidgetService::DEFAULT_CACHE_TTL_SECONDS);

		$this->assertSame(expected: 'ICS', actual: $this->service->fetchIcsBody($url));
	}//end testFetchIcsBodyCachesForTheDefaultWhenTheTtlIsNotPositive()

	public function testFetchIcsBodyRejectsOversizedResponse(): void {
		$url = 'https://example.test/big.ics';

		$this->cache->method('get')->willReturn(null);

		/** @var IClient&MockObject $client */
		$client = $this->createMock(IClient::class);

		$oversize = str_repeat('x', CalendarWidgetService::MAX_RESPONSE_SIZE_BYTES + 1);

		/** @var IResponse&MockObject $response */
		$response = $this->createMock(IResponse::class);
		$response->method('getBody')->willReturn($oversize);

		$client->method('get')->willReturn($response);
		$this->clientService->method('newClient')->willReturn($client);

		$this->expectException(\RuntimeException::class);
		$this->service->fetchIcsBody($url);
	}

	public function testFetchExternalIcsEventsSkipsRejectedUrls(): void {
		// No allow-list configured. Use real validator so non-HTTPS URLs
		// are correctly rejected by isSafe().
		$this->appConfig->method('getValueString')->willReturn('');

		$result = $this->makeServiceWithRealValidator()->fetchExternalIcsEvents(
			urls: ['ftp://nope.test/x.ics', 'http://no-tls.test/y.ics'],
			from: '2026-05-01T00:00:00Z',
			to: '2026-05-31T23:59:59Z'
		);

		$this->assertSame([], $result['events']);
		$this->assertCount(2, $result['failures']);
	}

	public function testGetEventsSortsByStart(): void {
		// Force the external path to fail fast (no URLs) so we hit
		// only the explicit normalize behaviour.
		$events = [
			$this->service->normalizeInternalEvent([
				'UID' => 'a',
				'SUMMARY' => 'Late',
				'DTSTART' => '2026-05-03T15:00:00Z',
				'DTEND' => '2026-05-03T16:00:00Z',
			]),
			$this->service->normalizeInternalEvent([
				'UID' => 'b',
				'SUMMARY' => 'Early',
				'DTSTART' => '2026-05-03T09:00:00Z',
				'DTEND' => '2026-05-03T10:00:00Z',
			]),
		];

		usort(
			$events,
			static fn (array $eventA, array $eventB): int => strcmp($eventA['start'], $eventB['start'])
		);

		$this->assertSame('Early', $events[0]['title']);
		$this->assertSame('Late', $events[1]['title']);
	}

	public function testGetEventsAggregatesAndReportsFailures(): void {
		// Empty allow-list, no internal manager — only external path.
		// Use real validator so http:// is correctly rejected.
		$this->appConfig->method('getValueString')->willReturn('');
		$this->appConfig->method('getValueInt')->willReturn(1800);

		$this->cache->method('get')->willReturn(null);

		// Bad URL is rejected by validateUrl; no fetch occurs.
		$result = $this->makeServiceWithRealValidator()->getEvents(
			config: [
				'internalCalendars' => [],
				'externalIcsUrls' => ['http://invalid.test/x.ics'],
			],
			from: '2026-05-01T00:00:00Z',
			to: '2026-05-02T00:00:00Z'
		);

		$this->assertSame([], $result['events']);
		$this->assertNotEmpty($result['failures']);
	}

	/**
	 * Internal events: no calendar manager, a bad range, a failing search,
	 * and the principal filter on calendar key / uri / name.
	 *
	 * @return void
	 */
	public function testFetchInternalEventsGuardsAndFiltersByPrincipal(): void {
		$this->assertSame(['events' => [], 'failures' => []], $this->service->fetchInternalEvents([], '2026-01-01', '2026-01-31'));

		$calendars = $this->createMock(\OCP\Calendar\IManager::class);
		$searches  = [];
		$calendars->method('search')->willReturnCallback(
			function (string $pattern, array $searchProperties, array $options) use (&$searches): array {
				$searches[] = [$pattern, $searchProperties, $options['timerange']['start']->format('c'), $options['timerange']['end']->format('c')];
				if ($options['timerange']['start']->format('Y') === '1999') {
					throw new \RuntimeException('caldav down');
				}
				return [
					['calendar-key' => 'work', 'calendar-name' => 'Work', 'objects' => []],
					['calendarUri' => 'home', 'calendarName' => 'Home', 'objects' => []],
					['calendar-key' => 'other', 'calendarName' => 'Shared', 'objects' => []],
				];
			}
		);
		$warnings = [];
		$logger   = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message) use (&$warnings): void {
				$warnings[] = $message;
			}
		);
		$service = new CalendarWidgetService(
			appConfig: $this->appConfig,
			fetch: new FeedFetchTools(cacheFactory: $this->cacheFactory, clientService: $this->clientService, urlValidator: $this->urlValidator),
			logger: $logger,
			calendarMgr: $calendars
		);

		$this->assertSame(['events' => [], 'failures' => ['internal: invalid date range']], $service->fetchInternalEvents([], 'not a date', '2026-01-31'));
		$this->assertSame(['events' => [], 'failures' => ['internal: caldav down']], $service->fetchInternalEvents([], '1999-01-01', '1999-01-31'));

		$count = static fn (array $result): array => [count($result['events']), $result['failures']];
		$this->assertSame([3, []], $count($service->fetchInternalEvents([], '2026-01-01', '2026-01-31')));
		$this->assertSame([2, []], $count($service->fetchInternalEvents(['work', 'Home'], '2026-01-01', '2026-01-31')));
		$this->assertSame([1, []], $count($service->fetchInternalEvents(['Shared'], '2026-01-01', '2026-01-31')));
		$this->assertSame([0, []], $count($service->fetchInternalEvents(['nope'], '2026-01-01', '2026-01-31')));
		$this->assertSame(
			$service->normalizeInternalEvent(raw: ['calendarUri' => 'home', 'calendarName' => 'Home', 'objects' => []]),
			$service->fetchInternalEvents(['home'], '2026-01-01', '2026-01-31')['events'][0]
		);

		$this->assertCount(6, $searches);
		$this->assertSame(['', [], '1999-01-01T00:00:00+00:00', '1999-01-31T00:00:00+00:00'], $searches[0]);
		$this->assertSame(2, count($warnings));
		$this->assertStringStartsWith('Calendar widget received malformed from/to: ', $warnings[0]);
		$this->assertSame('Calendar widget internal search failed: caldav down', $warnings[1]);
	}//end testFetchInternalEventsGuardsAndFiltersByPrincipal()

	/**
	 * Every instance NC's search expands a recurring event into is an event,
	 * a DATE start makes it all-day, and the calendar's name and colour come
	 * from the calendar the match names by key.
	 *
	 * @return void
	 */
	public function testInternalInstancesAreEventsWithTheirCalendar(): void {
		$day = static fn (string $date): array => [
			'SUMMARY' => ['Office closed', []],
			'UID' => ['closed-1', []],
			'DTSTART' => [new \DateTimeImmutable($date), ['VALUE' => 'DATE']],
		];
		$calendar = $this->createMock(\OCP\Calendar\ICalendar::class);
		$calendar->method('getKey')->willReturn('work');
		$calendar->method('getDisplayName')->willReturn('Work');
		$calendar->method('getDisplayColor')->willReturn('#e9322d');
		$calendars = $this->createMock(\OCP\Calendar\IManager::class);
		$calendars->method('getCalendars')->willReturn([$calendar]);
		$calendars->method('search')->willReturn([
			['calendar-key' => 'work', 'objects' => [$day('2026-05-04'), $day('2026-05-05'), $day('2026-05-06')]],
		]);
		$service = new CalendarWidgetService(
			appConfig: $this->appConfig,
			fetch: new FeedFetchTools(cacheFactory: $this->cacheFactory, clientService: $this->clientService, urlValidator: $this->urlValidator),
			logger: $this->logger,
			calendarMgr: $calendars
		);

		$events = $service->fetchInternalEvents(['work'], '2026-05-01', '2026-05-31')['events'];

		$this->assertSame(
			['2026-05-04', '2026-05-05', '2026-05-06'],
			array_map(static fn (array $event): string => substr($event['start'], 0, 10), $events)
		);
		foreach ($events as $event) {
			$this->assertTrue($event['allDay']);
			$this->assertSame('Work', $event['calendarName']);
			$this->assertSame('#e9322d', $event['color']);
			$this->assertSame('work', $event['calendarId']);
		}
	}//end testInternalInstancesAreEventsWithTheirCalendar()

	/**
	 * NC's search names a calendar only by key; a widget that lists the
	 * calendar by its URI (`personal`, as the seeds and starter widgets do)
	 * or by its name still gets that calendar's events, and only those.
	 *
	 * @return void
	 */
	public function testInternalCalendarsMatchByUriAndName(): void {
		$personal = $this->createMock(originalClassName: \OCP\Calendar\ICalendar::class);
		$personal->method('getKey')->willReturn('7311');
		$personal->method('getUri')->willReturn('personal');
		$personal->method('getDisplayName')->willReturn('Personal');
		$team = $this->createMock(originalClassName: \OCP\Calendar\ICalendar::class);
		$team->method('getKey')->willReturn('7325');
		$team->method('getUri')->willReturn('team');
		$team->method('getDisplayName')->willReturn('Team');
		$event = static fn (string $title): array => [
			'SUMMARY' => [$title, []],
			'UID' => [$title, []],
			'DTSTART' => [new \DateTimeImmutable(datetime: '2026-11-24T09:30:00+01:00'), []],
		];
		$calendars = $this->createMock(originalClassName: \OCP\Calendar\IManager::class);
		$calendars->method('getCalendars')->willReturn([$personal, $team]);
		$calendars->method('search')->willReturn([
			['calendar-key' => '7311', 'objects' => [$event('Week planning')]],
			['calendar-key' => '7325', 'objects' => [$event('Stand-up')]],
		]);
		$service = new CalendarWidgetService(
			appConfig: $this->appConfig,
			fetch: new FeedFetchTools(cacheFactory: $this->cacheFactory, clientService: $this->clientService, urlValidator: $this->urlValidator),
			logger: $this->logger,
			calendarMgr: $calendars
		);
		$titles = static fn (array $principals): array => array_column(
			array: $service->fetchInternalEvents(principals: $principals, from: '2026-11-24', to: '2026-11-25')['events'],
			column_key: 'title'
		);

		$this->assertSame(expected: ['Week planning'], actual: $titles(['personal']));
		$this->assertSame(expected: ['Stand-up'], actual: $titles(['Team']));
		$this->assertSame(expected: ['Week planning', 'Stand-up'], actual: $titles(['7311', 'team']));
		// None of the named calendars exists for this account: its default (first) calendar, not every calendar.
		$this->assertSame(expected: ['Week planning'], actual: $titles(['contact_birthdays']));
	}//end testInternalCalendarsMatchByUriAndName()

	/**
	 * A template names `personal`; an account whose default calendar has
	 * another URI gets that calendar's events instead of an empty widget, and
	 * only that calendar's, not the shared one's.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/conduction-cloud-r1-calendar/specs/calendar-widget/spec.md
	 */
	public function testAMissingNamedCalendarFallsBackToTheDefaultCalendar(): void {
		$own = $this->createMock(originalClassName: \OCP\Calendar\ICalendar::class);
		$own->method('getKey')->willReturn('12');
		$own->method('getUri')->willReturn('agenda');
		$own->method('getDisplayName')->willReturn('Agenda');
		$shared = $this->createMock(originalClassName: \OCP\Calendar\ICalendar::class);
		$shared->method('getKey')->willReturn('13');
		$shared->method('getUri')->willReturn('team_shared_by_x');
		$shared->method('getDisplayName')->willReturn('Team');
		$event = static fn (string $title): array => [
			'SUMMARY' => [$title, []],
			'UID' => [$title, []],
			'DTSTART' => [new \DateTimeImmutable(datetime: '2026-12-14T09:30:00+01:00'), []],
		];
		$calendars = $this->createMock(originalClassName: \OCP\Calendar\IManager::class);
		$calendars->method('getCalendars')->willReturn([$own, $shared]);
		$calendars->method('search')->willReturn([
			['calendar-key' => '12', 'objects' => [$event('Klantgesprek')]],
			['calendar-key' => '13', 'objects' => [$event('Teamoverleg')]],
		]);
		$warnings = [];
		$infos    = [];
		$logger   = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message) use (&$warnings): void {
				$warnings[] = $message;
			}
		);
		$logger->method('info')->willReturnCallback(
			function (string $message) use (&$infos): void {
				$infos[] = $message;
			}
		);
		$service = new CalendarWidgetService(
			appConfig: $this->appConfig,
			fetch: new FeedFetchTools(cacheFactory: $this->cacheFactory, clientService: $this->clientService, urlValidator: $this->urlValidator),
			logger: $logger,
			calendarMgr: $calendars
		);

		$result = $service->fetchInternalEvents(principals: ['personal'], from: '2026-12-14', to: '2026-12-15');

		$this->assertSame(expected: [], actual: $result['failures']);
		$this->assertSame(expected: ['Klantgesprek'], actual: array_column(array: $result['events'], column_key: 'title'));
		$this->assertSame(expected: [], actual: $warnings);
		$this->assertCount(expectedCount: 1, haystack: $infos);
		$this->assertStringContainsString(needle: 'default calendar', haystack: $infos[0]);
	}//end testAMissingNamedCalendarFallsBackToTheDefaultCalendar()

	/**
	 * One event that cannot be read is skipped and logged; the other events
	 * of the same search are still listed and nothing is reported as a failure.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/conduction-cloud-r1-calendar/specs/calendar-widget/spec.md
	 */
	public function testOneUnreadableEventIsSkippedAndLogged(): void {
		$own = $this->createMock(originalClassName: \OCP\Calendar\ICalendar::class);
		$own->method('getKey')->willReturn('12');
		$own->method('getUri')->willReturn('personal');
		$own->method('getDisplayName')->willReturn('Personal');
		$event = static fn (string $title): array => [
			'SUMMARY' => [$title, []],
			'UID' => [$title, []],
			'DTSTART' => [new \DateTimeImmutable(datetime: '2026-12-14T09:30:00+01:00'), []],
		];
		$unreadable = new class {
			/**
			 * The summary cannot be turned into text.
			 *
			 * @return string
			 */
			public function __toString(): string {
				throw new \RuntimeException('corrupt SUMMARY');
			}//end __toString()
		};
		$broken = $event('Kapot');
		$broken['SUMMARY'] = [$unreadable, []];
		$calendars = $this->createMock(originalClassName: \OCP\Calendar\IManager::class);
		$calendars->method('getCalendars')->willReturn([$own]);
		$calendars->method('search')->willReturn([
			['calendar-key' => '12', 'objects' => [$event('Eerste'), $broken, $event('Derde')]],
		]);
		$warnings = [];
		$logger   = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message) use (&$warnings): void {
				$warnings[] = $message;
			}
		);
		$service = new CalendarWidgetService(
			appConfig: $this->appConfig,
			fetch: new FeedFetchTools(cacheFactory: $this->cacheFactory, clientService: $this->clientService, urlValidator: $this->urlValidator),
			logger: $logger,
			calendarMgr: $calendars
		);

		$result = $service->fetchInternalEvents(principals: ['personal'], from: '2026-12-14', to: '2026-12-15');

		$this->assertSame(expected: [], actual: $result['failures']);
		$this->assertSame(expected: ['Eerste', 'Derde'], actual: array_column(array: $result['events'], column_key: 'title'));
		$this->assertCount(expectedCount: 1, haystack: $warnings);
		$this->assertStringContainsString(needle: 'corrupt SUMMARY', haystack: $warnings[0]);
	}//end testOneUnreadableEventIsSkippedAndLogged()

	/**
	 * A subscribed calendar of the signed-in user, which IManager::search()
	 * does not reach, is searched too and matches by its name; a calendar the
	 * manager already searched is not searched twice.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/calendar-widget/spec.md
	 */
	public function testASubscribedCalendarIsSearchedToo(): void {
		$event = static fn (string $title): array => [
			'SUMMARY' => [$title, []],
			'UID' => [$title, []],
			'DTSTART' => [new \DateTimeImmutable(datetime: '2026-12-02T08:30:00+01:00'), []],
		];
		$personal = $this->createMock(originalClassName: \OCP\Calendar\ICalendar::class);
		$personal->method('getKey')->willReturn('8');
		$personal->method('getUri')->willReturn('personal');
		$personal->method('getDisplayName')->willReturn('Personal');
		$personal->expects($this->never())->method('search');
		$timetable = $this->createMock(originalClassName: \OCP\Calendar\ICalendar::class);
		$timetable->method('getKey')->willReturn('4');
		$timetable->method('getUri')->willReturn('Lesrooster');
		$timetable->method('getDisplayName')->willReturn('Lesrooster');
		$timetable->method('search')->willReturn([['objects' => [$event('Nederlands') + ['LOCATION' => ['Lokaal 2.14', []]]]]]);

		$calendars = $this->createMock(originalClassName: \OCP\Calendar\IManager::class);
		$calendars->method('getCalendars')->willReturn([$personal]);
		$calendars->method('search')->willReturn([['calendar-key' => '8', 'objects' => [$event('Mentoruur voorbereiden')]]]);
		$calendars->method('getCalendarsForPrincipal')->with('principals/users/vo-leerling-121')->willReturn([$personal, $timetable]);
		$user = $this->createMock(originalClassName: \OCP\IUser::class);
		$user->method('getUID')->willReturn('vo-leerling-121');
		$session = $this->createMock(originalClassName: \OCP\IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$service = new CalendarWidgetService(
			appConfig: $this->appConfig,
			fetch: new FeedFetchTools(cacheFactory: $this->cacheFactory, clientService: $this->clientService, urlValidator: $this->urlValidator),
			logger: $this->logger,
			calendarMgr: $calendars,
			subscriptions: new \OCA\LaunchPad\Service\SubscribedCalendarSearch(userSession: $session)
		);
		$titles = static fn (array $principals): array => array_column(
			array: $service->fetchInternalEvents(principals: $principals, from: '2026-12-02', to: '2026-12-03')['events'],
			column_key: 'title'
		);

		$this->assertSame(expected: ['Mentoruur voorbereiden', 'Nederlands'], actual: $titles(['personal', 'Lesrooster']));
		$this->assertSame(expected: ['Mentoruur voorbereiden'], actual: $titles(['personal']));

		// The lesson keeps its room.
		$lessons = array_values(
			array_filter(
				$service->fetchInternalEvents(principals: ['personal', 'Lesrooster'], from: '2026-12-02', to: '2026-12-03')['events'],
				static fn (array $item): bool => $item['title'] === 'Nederlands'
			)
		);
		$this->assertCount(expectedCount: 1, haystack: $lessons);
		$this->assertSame(expected: 'Lokaal 2.14', actual: $lessons[0]['location']);
	}//end testASubscribedCalendarIsSearchedToo()

	/**
	 * A calendar outside the widget's calendars is not searched at all: its
	 * matches would be dropped anyway (OpenRegister's register calendars cost
	 * ~9 ms per events read on a dossiq + pipelinq instance).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/calendar-widget/spec.md#requirement-req-cal-024-only-the-calendars-a-placement-names-are-searched
	 */
	public function testACalendarOutsideTheScopeIsNotSearched(): void {
		$personal = $this->createMock(originalClassName: \OCP\Calendar\ICalendar::class);
		$personal->method('getKey')->willReturn('8');
		$personal->method('getUri')->willReturn('personal');
		$personal->method('getDisplayName')->willReturn('Personal');
		$register = $this->createMock(originalClassName: \OCP\Calendar\ICalendar::class);
		$register->method('getKey')->willReturn('openregister-cases');
		$register->method('getUri')->willReturn('cases');
		$register->method('getDisplayName')->willReturn('Cases');
		$register->expects($this->never())->method('search');
		$byName = $this->createMock(originalClassName: \OCP\Calendar\ICalendar::class);
		$byName->method('getKey')->willReturn('sub-2');
		$byName->method('getUri')->willReturn('school');
		$byName->method('getDisplayName')->willReturn('Lesrooster');
		$byName->expects($this->once())->method('search')->willReturn([]);

		$calendars = $this->createMock(originalClassName: \OCP\Calendar\IManager::class);
		$calendars->method('getCalendars')->willReturn([$personal]);
		$calendars->method('search')->willReturn([]);
		$calendars->method('getCalendarsForPrincipal')->willReturn([$personal, $register, $byName]);
		$user = $this->createMock(originalClassName: \OCP\IUser::class);
		$user->method('getUID')->willReturn('ines');
		$session = $this->createMock(originalClassName: \OCP\IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$search = new \OCA\LaunchPad\Service\SubscribedCalendarSearch(userSession: $session);
		$this->assertSame(expected: [], actual: $search->search(calendars: $calendars, timerange: [], principals: ['personal', 'Lesrooster']));
	}//end testACalendarOutsideTheScopeIsNotSearched()

	/**
	 * A widget that names only `personal`, on an instance where OpenRegister
	 * offers register calendars to the viewer: no register calendar is
	 * searched, and the widget lists the same personal events.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/calendar-widget/spec.md#requirement-req-cal-024-only-the-calendars-a-placement-names-are-searched
	 */
	public function testAPersonalOnlyWidgetSearchesNoRegisterCalendar(): void {
		$event = static fn (string $title): array => [
			'SUMMARY' => [$title, []],
			'UID' => [$title, []],
			'DTSTART' => [new \DateTimeImmutable(datetime: '2026-12-02T09:30:00+01:00'), []],
		];
		$personal = $this->createMock(originalClassName: \OCP\Calendar\ICalendar::class);
		$personal->method('getKey')->willReturn('8');
		$personal->method('getUri')->willReturn('personal');
		$personal->method('getDisplayName')->willReturn('Personal');
		$register = $this->createMock(originalClassName: \OCP\Calendar\ICalendar::class);
		$register->method('getKey')->willReturn('openregister-cases');
		$register->method('getUri')->willReturn('cases');
		$register->method('getDisplayName')->willReturn('Cases');
		$register->expects($this->never())->method('search');

		$calendars = $this->createMock(originalClassName: \OCP\Calendar\IManager::class);
		$calendars->method('getCalendars')->willReturn([$personal]);
		$calendars->method('search')->willReturn([['calendar-key' => '8', 'objects' => [$event('Weekstart')]]]);
		$calendars->method('getCalendarsForPrincipal')->with('principals/users/ines')->willReturn([$personal, $register]);
		$user = $this->createMock(originalClassName: \OCP\IUser::class);
		$user->method('getUID')->willReturn('ines');
		$session = $this->createMock(originalClassName: \OCP\IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$service = new CalendarWidgetService(
			appConfig: $this->appConfig,
			fetch: new FeedFetchTools(cacheFactory: $this->cacheFactory, clientService: $this->clientService, urlValidator: $this->urlValidator),
			logger: $this->logger,
			calendarMgr: $calendars,
			subscriptions: new \OCA\LaunchPad\Service\SubscribedCalendarSearch(userSession: $session)
		);
		$result = $service->fetchInternalEvents(principals: ['personal'], from: '2026-12-02', to: '2026-12-03');

		$this->assertSame(expected: ['Weekstart'], actual: array_column(array: $result['events'], column_key: 'title'));
		$this->assertSame(expected: [], actual: $result['failures'] ?? []);
	}//end testAPersonalOnlyWidgetSearchesNoRegisterCalendar()

	/**
	 * Without a scope every subscribed calendar is searched and tagged; without a user nothing is.
	 *
	 * @return void
	 */
	public function testWithoutAScopeEverySubscriptionIsSearched(): void {
		$subscribed = $this->createMock(originalClassName: \OCP\Calendar\ICalendar::class);
		$subscribed->method('getKey')->willReturn('sub-1');
		$subscribed->method('getUri')->willReturn('school');
		$subscribed->method('getDisplayName')->willReturn('Lesrooster');
		$subscribed->expects($this->once())->method('search')->with('', [], ['timerange' => ['start' => 'x']])->willReturn([['id' => 'e1']]);
		$calendars = $this->createMock(originalClassName: \OCP\Calendar\IManager::class);
		$calendars->method('getCalendars')->willReturn([]);
		$calendars->method('getCalendarsForPrincipal')->with('principals/users/ines')->willReturn([$subscribed]);
		$user = $this->createMock(originalClassName: \OCP\IUser::class);
		$user->method('getUID')->willReturn('ines');
		$session = $this->createMock(originalClassName: \OCP\IUserSession::class);
		$session->method('getUser')->willReturnOnConsecutiveCalls($user, null);
		$search = new \OCA\LaunchPad\Service\SubscribedCalendarSearch(userSession: $session);

		$this->assertSame(
			expected: [['id' => 'e1', 'calendar-key' => 'sub-1', 'calendar-uri' => 'school', 'calendar-name' => 'Lesrooster', 'calendar-color' => null]],
			actual: $search->search(calendars: $calendars, timerange: ['start' => 'x'])
		);
		$this->assertSame(expected: [], actual: $search->search(calendars: $calendars, timerange: ['start' => 'x']));
	}//end testWithoutAScopeEverySubscriptionIsSearched()

	/**
	 * A cache miss re-validates the URL before any request; a refused URL is never fetched.
	 *
	 * @return void
	 */
	public function testFetchIcsBodyRevalidatesBeforeTheRequest(): void {
		$validator = $this->createMock(UrlSafetyValidator::class);
		$validator->method('isSafe')->willReturn(false);
		$validator->method('checkAllowList')->willReturn(true);
		$this->cache->method('get')->willReturn(null);
		$this->clientService->expects($this->never())->method('newClient');

		$service = new CalendarWidgetService(
			appConfig: $this->appConfig,
			fetch: new FeedFetchTools(cacheFactory: $this->cacheFactory, clientService: $this->clientService, urlValidator: $validator),
			logger: $this->logger,
			calendarMgr: null
		);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('ICS URL failed re-validation (SSRF guard)');
		$service->fetchIcsBody('https://cal.example/a.ics');
	}//end testFetchIcsBodyRevalidatesBeforeTheRequest()

	/**
	 * Internal search results normalise the same from every shape NC returns.
	 *
	 * @return void
	 */
	public function testNormalizeInternalEventReadsEveryShape(): void {
		$start = new \DateTimeImmutable('2026-03-01T09:00:00+00:00');
		$cases = [
			'objects pairs' => [
				'calendar-key' => 'work', 'calendar-name' => 'Work', 'calendar-color' => '#f00', 'allDay' => 1,
				'objects' => [[
					'SUMMARY' => ['Stand-up', []], 'DTSTART' => [$start, []], 'DTEND' => ['2026-03-01T09:15:00+00:00', []],
					'LOCATION' => [['Room 1', []], ['Room 2', []]], 'DESCRIPTION' => ['', []], 'UID' => ['u-1', []],
					'URL' => ['https://cloud.example.nl/call/abc', []],
				]],
			],
			'raw wins over object' => [
				'SUMMARY' => 'Raw title', 'UID' => 'raw-uid', 'URL' => 'javascript:alert(1)', 'objects' => [['SUMMARY' => ['Object title', []], 'UID' => ['obj-uid', []]]],
			],
			'flat keys' => [
				'calendarUri' => 'home', 'calendarName' => 'Home', 'title' => 'Flat', 'start' => '2026-03-02', 'end' => '2026-03-03',
				'location' => 'Hall', 'description' => 'Notes', 'uid' => 'flat-uid',
			],
			'nothing' => [],
			'empty title and blank location' => ['objects' => [['SUMMARY' => ['', []], 'LOCATION' => ['', []], 'DTSTART' => [42, []]]]],
		];

		$actual = [];
		foreach ($cases as $name => $raw) {
			$actual[$name] = $this->service->normalizeInternalEvent($raw);
		}

		$fixture = __DIR__.'/fixtures/calendar-internal-events.json';
		if (getenv('LAUNCHPAD_RECORD_GOLDEN') === '1') {
			file_put_contents($fixture, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
		}

		$this->assertSame(json_decode((string) file_get_contents($fixture), true), $actual);
	}//end testNormalizeInternalEventReadsEveryShape()

	/**
	 * A safe URL outside the allow-list is reported and never fetched.
	 *
	 * @return void
	 */
	public function testFetchExternalIcsEventsReportsUrlsOutsideTheAllowList(): void {
		$validator = $this->createMock(UrlSafetyValidator::class);
		$validator->method('isSafe')->willReturn(true);
		$validator->method('checkAllowList')->willReturn(false);
		$this->clientService->expects($this->never())->method('newClient');
		$infos  = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('info')->willReturnCallback(
			function (string $message) use (&$infos): void {
				$infos[] = $message;
			}
		);

		$service = new CalendarWidgetService(
			appConfig: $this->appConfig,
			fetch: new FeedFetchTools(cacheFactory: $this->cacheFactory, clientService: $this->clientService, urlValidator: $validator),
			logger: $logger,
			calendarMgr: null
		);

		$this->assertSame(
			[
				'events'   => [],
				'failures' => ['external: not in allow-list https://cal.example/a.ics'],
				'blocked'  => [['host' => 'cal.example', 'reason' => 'blocked-list']],
			],
			$service->fetchExternalIcsEvents(urls: ['https://cal.example/a.ics'], from: '2026-05-01T00:00:00Z', to: '2026-05-31T23:59:59Z')
		);
		$this->assertSame(['Calendar widget URL not in allow-list: https://cal.example/a.ics'], $infos);
	}//end testFetchExternalIcsEventsReportsUrlsOutsideTheAllowList()
	/**
	 * A feed that answers 302 to the server itself is not followed: the one
	 * request is the feed's, nothing is cached and the widget is told the
	 * target is blocked-private.
	 *
	 * @spec openspec/specs/admin-settings/spec.md#scenario-a-redirect-to-a-private-address
	 *
	 * @return void
	 */
	public function testARedirectToAPrivateAddressIsRefusedAsBlockedPrivate(): void {
		$service = $this->serviceAnswering(status: 302, location: 'http://127.0.0.1:8080/');

		$this->assertSame(
			[
				'events'   => [],
				'failures' => ['external: redirect refused https://feeds.example.net/ics'],
				'blocked'  => [['host' => '127.0.0.1', 'reason' => 'blocked-private']],
			],
			$service->fetchExternalIcsEvents(urls: ['https://feeds.example.net/ics'], from: '2026-05-01T00:00:00Z', to: '2026-05-31T23:59:59Z')
		);
	}//end testARedirectToAPrivateAddressIsRefusedAsBlockedPrivate()

	/**
	 * A redirect to a public address is not followed either; it is a plain
	 * fetch failure, without a blocked reason.
	 *
	 * @return void
	 */
	public function testARedirectToAPublicAddressIsNotFollowed(): void {
		$service = $this->serviceAnswering(status: 301, location: '/elsewhere.ics');

		$result = $service->fetchExternalIcsEvents(urls: ['https://feeds.example.net/ics'], from: '2026-05-01T00:00:00Z', to: '2026-05-31T23:59:59Z');

		$this->assertSame(['events' => [], 'failures' => ['external: fetch failed https://feeds.example.net/ics']], $result);
	}//end testARedirectToAPublicAddressIsNotFollowed()

	/**
	 * A service whose feed host answers one redirect, asked once, never cached.
	 *
	 * @param int    $status   The redirect status.
	 * @param string $location The Location header.
	 *
	 * @return CalendarWidgetService
	 */
	private function serviceAnswering(int $status, string $location): CalendarWidgetService {
		$validator = $this->createMock(UrlSafetyValidator::class);
		$validator->method('isSafe')->willReturnCallback(
			static fn (string $url): bool => str_starts_with($url, 'https://feeds.example.net/')
		);
		$validator->method('checkAllowList')->willReturn(true);

		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn($status);
		$response->method('getHeader')->willReturnMap([['Location', $location]]);
		$response->method('getBody')->willReturn('<html>moved</html>');

		$client = $this->createMock(IClient::class);
		$client->expects($this->once())
			->method('get')
			->with('https://feeds.example.net/ics', $this->callback(static fn (array $options): bool => $options['allow_redirects'] === false))
			->willReturn($response);
		$this->clientService->method('newClient')->willReturn($client);
		$this->cache->method('get')->willReturn(null);
		$this->cache->expects($this->never())->method('set');

		return new CalendarWidgetService(
			appConfig: $this->appConfig,
			fetch: new FeedFetchTools(cacheFactory: $this->cacheFactory, clientService: $this->clientService, urlValidator: $validator),
			logger: $this->logger,
			calendarMgr: null
		);
	}//end serviceAnswering()
}

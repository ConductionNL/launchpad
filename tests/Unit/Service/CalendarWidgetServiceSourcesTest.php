<?php

/**
 * Unit tests for CalendarWidgetService's calendar listing, merged event feed and VEVENT normalisation.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\CalendarWidgetService;
use OCA\LaunchPad\Service\FeedFetchTools;
use OCA\LaunchPad\Service\UrlSafetyValidator;
use OCP\Calendar\ICalendar;
use OCP\Calendar\IManager;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Where the calendar widget's events come from, and how an ICS event is shaped.
 */
#[CoversClass(\OCA\LaunchPad\Service\CalendarWidgetService::class)]
#[UsesClass(\OCA\LaunchPad\Service\FeedFetchTools::class)]
#[UsesClass(\OCA\LaunchPad\Service\AllowedSitesService::class)]
#[UsesClass(\OCA\LaunchPad\Service\BlockedSiteReason::class)]
#[UsesClass(\OCA\LaunchPad\Service\SiteRefusal::class)]
#[UsesClass(\OCA\LaunchPad\Service\CalendarScope::class)]
#[UsesClass(\OCA\LaunchPad\Service\ExternalIcsRead::class)]
#[UsesClass(\OCA\LaunchPad\Service\CalendarFetchResult::class)]
#[UsesClass(\OCA\LaunchPad\Service\CalendarEventNormalizer::class)]
class CalendarWidgetServiceSourcesTest extends TestCase {

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The HTTP client service double.
	 *
	 * @var IClientService&MockObject
	 */
	private IClientService $clientService;

	/**
	 * Set up.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->clientService = $this->createMock(IClientService::class);
	}//end setUp()

	/**
	 * The service under test, over the given calendar manager.
	 *
	 * @param IManager|null $calendars The calendar manager.
	 *
	 * @return CalendarWidgetService
	 */
	private function service(?IManager $calendars = null): CalendarWidgetService {
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($this->createMock(ICache::class));
		$validator = $this->createMock(UrlSafetyValidator::class);
		$validator->method('isSafe')->willReturn(true);
		$validator->method('checkAllowList')->willReturn(true);

		return new CalendarWidgetService(
			appConfig: $this->createMock(IAppConfig::class),
			fetch: new FeedFetchTools(clientService: $this->clientService, cacheFactory: $cacheFactory, urlValidator: $validator),
			logger: $this->logger,
			calendarMgr: $calendars,
		);
	}//end service()

	/**
	 * A calendar double.
	 *
	 * @param string      $key   The key.
	 * @param string|null $name  The display name.
	 * @param string|null $color The display colour.
	 *
	 * @return ICalendar
	 */
	private function calendar(string $key, ?string $name, ?string $color): ICalendar {
		$calendar = $this->createMock(ICalendar::class);
		$calendar->method('getKey')->willReturn($key);
		$calendar->method('getDisplayName')->willReturn($name);
		$calendar->method('getDisplayColor')->willReturn($color);

		return $calendar;
	}//end calendar()

	/**
	 * Without a calendar manager there is nothing to list.
	 *
	 * @return void
	 */
	public function testNoCalendarManagerListsNothing(): void {
		self::assertSame([], $this->service()->listCalendars('alice'));
	}//end testNoCalendarManagerListsNothing()

	/**
	 * The user's calendars are listed by key, name and colour, blanks as empty strings.
	 *
	 * @return void
	 */
	public function testTheUsersCalendarsAreListed(): void {
		$manager = $this->createMock(IManager::class);
		$manager->expects(self::once())->method('getCalendarsForPrincipal')->with('principals/users/alice')->willReturn(
			[$this->calendar('personal', 'Personal', '#ff0000'), $this->calendar('team', null, null)]
		);

		self::assertSame(
			[
				['key' => 'personal', 'name' => 'Personal', 'color' => '#ff0000'],
				['key' => 'team', 'name' => '', 'color' => ''],
			],
			$this->service($manager)->listCalendars('alice')
		);
	}//end testTheUsersCalendarsAreListed()

	/**
	 * A failing calendar lookup is logged and lists nothing.
	 *
	 * @return void
	 */
	public function testAFailingCalendarLookupListsNothing(): void {
		$manager = $this->createMock(IManager::class);
		$manager->method('getCalendarsForPrincipal')->willThrowException(new RuntimeException('dav down'));
		$this->logger->expects(self::once())->method('warning')->with('Calendar widget: listing calendars failed: dav down');

		self::assertSame([], $this->service($manager)->listCalendars('alice'));
	}//end testAFailingCalendarLookupListsNothing()

	/**
	 * Internal and external events are merged and sorted by start, with each failure reported.
	 *
	 * @return void
	 */
	public function testInternalAndExternalEventsAreMergedAndSorted(): void {
		$manager = $this->createMock(IManager::class);
		$manager->expects(self::once())->method('search')->willReturn(
			[
				['calendar-key' => 'team', 'SUMMARY' => 'Late', 'DTSTART' => '2026-05-03T15:00:00Z', 'UID' => 'b'],
				['calendar-key' => 'private', 'SUMMARY' => 'Hidden', 'DTSTART' => '2026-05-03T08:00:00Z', 'UID' => 'x'],
				['calendar-key' => 'team', 'SUMMARY' => 'Early', 'DTSTART' => '2026-05-03T09:00:00Z', 'UID' => 'a'],
			]
		);
		$client = $this->createMock(IClient::class);
		$client->method('get')->willThrowException(new RuntimeException('timeout'));
		$this->clientService->method('newClient')->willReturn($client);
		$this->logger->expects(self::once())->method('warning')
			->with('Calendar widget fetch failed for https://ics.example/feed.ics: timeout');

		$result = $this->service($manager)->getEvents(
			['internalCalendars' => ['team'], 'externalIcsUrls' => ['https://ics.example/feed.ics']],
			'2026-05-01T00:00:00Z',
			'2026-05-31T23:59:59Z'
		);

		self::assertSame(['Early', 'Late'], array_column($result['events'], 'title'));
		self::assertSame(['external: fetch failed https://ics.example/feed.ics'], $result['failures']);
	}//end testInternalAndExternalEventsAreMergedAndSorted()

	/**
	 * Results that cannot be read are logged and reported as one failure, never as a broken widget.
	 *
	 * @return void
	 */
	public function testUnreadableInternalResultsAreReportedAsAFailure(): void {
		$manager = $this->createMock(IManager::class);
		$manager->method('search')->willReturn([]);
		$manager->method('getCalendars')->willReturn(['not a calendar']);
		$this->logger->expects(self::once())->method('warning')
			->with(self::stringStartsWith('Calendar widget: reading internal events failed: '), self::arrayHasKey('exception'));

		$result = $this->service($manager)->getEvents(
			['internalCalendars' => ['team']],
			'2026-05-01T00:00:00Z',
			'2026-05-31T23:59:59Z'
		);

		self::assertSame([], $result['events']);
		self::assertCount(1, $result['failures']);
		self::assertStringStartsWith('internal: ', $result['failures'][0]);
	}//end testUnreadableInternalResultsAreReportedAsAFailure()

	/**
	 * A configuration without sources answers no events and no failures.
	 *
	 * @return void
	 */
	public function testNoSourcesAnswerNothing(): void {
		self::assertSame(['events' => [], 'failures' => []], $this->service()->getEvents([], '2026-05-01', '2026-05-02'));
	}//end testNoSourcesAnswerNothing()

	/**
	 * Without sabre/vobject an ICS body cannot be parsed and answers no events.
	 *
	 * @return void
	 */
	public function testWithoutAnIcsParserNothingIsParsed(): void {
		if (class_exists(\Sabre\VObject\Reader::class) === true) {
			self::markTestSkipped('sabre/vobject is installed here.');
		}

		$this->logger->expects(self::once())->method('warning')->with('sabre/vobject is not available; cannot parse ICS');

		self::assertSame([], $this->service()->parseAndExpandIcs("BEGIN:VCALENDAR\nEND:VCALENDAR", '2026-05-01', '2026-05-02'));
	}//end testWithoutAnIcsParserNothingIsParsed()

	/**
	 * A VEVENT with typed dates is shaped as an external event; a start without a time makes it all-day.
	 *
	 * @return void
	 */
	public function testAVeventIsNormalised(): void {
		$vevent = (object) [
			'UID' => 'ev-1',
			'SUMMARY' => 'Raadsvergadering',
			'LOCATION' => 'Stadhuis',
			'DESCRIPTION' => '',
			'DTSTART' => self::dateProperty(new \DateTimeImmutable('2026-05-04T00:00:00+02:00'), true),
			'DTEND' => self::dateProperty(new \DateTimeImmutable('2026-05-05T00:00:00+02:00'), false),
		];

		self::assertSame(
			[
				'uid' => 'ev-1',
				'title' => 'Raadsvergadering',
				'start' => '2026-05-04T00:00:00+02:00',
				'end' => '2026-05-05T00:00:00+02:00',
				'allDay' => true,
				'location' => 'Stadhuis',
				'description' => null,
				'url' => null,
				'calendarId' => '',
				'calendarName' => '',
				'color' => null,
				'source' => 'external',
			],
			$this->service()->normalizeVevent($vevent)
		);
	}//end testAVeventIsNormalised()

	/**
	 * A VEVENT's http(s) URL is the address Join opens; another scheme is dropped (REQ-CAL-021).
	 *
	 * @return void
	 */
	public function testAVeventCarriesItsHttpAddressOnly(): void {
		$urls = [];
		foreach (['https://cloud.example.nl/call/abc', ' http://meet.example.nl/x ', 'javascript:alert(1)', 'ftp://files.example.nl/', ''] as $url) {
			$urls[] = $this->service()->normalizeVevent(vevent: (object) ['URL' => $url])['url'];
		}

		self::assertSame(expected: ['https://cloud.example.nl/call/abc', 'http://meet.example.nl/x', null, null, null], actual: $urls);
	}//end testAVeventCarriesItsHttpAddressOnly()

	/**
	 * A bare VEVENT is untitled with empty dates; a date property that fails is read as text.
	 *
	 * @return void
	 */
	public function testABareOrUnreadableVeventFallsBack(): void {
		$bare = $this->service()->normalizeVevent((object) []);
		self::assertSame(['', 'Untitled', '', '', false, null, null], [$bare['uid'], $bare['title'], $bare['start'], $bare['end'], $bare['allDay'], $bare['location'], $bare['description']]);

		$broken = new class {
			/**
			 * Fail to give a date.
			 *
			 * @return \DateTimeInterface
			 */
			public function getDateTime(): \DateTimeInterface {
				throw new RuntimeException('bad TZID');
			}//end getDateTime()

			/**
			 * Fail to say whether there is a time.
			 *
			 * @return bool
			 */
			public function hasTime(): bool {
				throw new RuntimeException('bad TZID');
			}//end hasTime()

			/**
			 * The raw value.
			 *
			 * @return string
			 */
			public function __toString(): string {
				return '20260504T193000';
			}//end __toString()
		};
		$plain = new class {
			/**
			 * The raw value.
			 *
			 * @return string
			 */
			public function __toString(): string {
				return 'plain';
			}//end __toString()
		};
		$event = $this->service()->normalizeVevent((object) ['DTSTART' => $broken, 'DTEND' => $plain]);

		self::assertSame('20260504T193000', $event['start']);
		self::assertSame('plain', $event['end']);
		self::assertFalse($event['allDay']);
	}//end testABareOrUnreadableVeventFallsBack()

	/**
	 * A service whose ICS fetch and parse are stubbed, so the merge around them is what runs.
	 *
	 * @param \Closure $parse Answers parseAndExpandIcs().
	 *
	 * @return CalendarWidgetService&MockObject
	 */
	private function serviceWithStubbedIcs(\Closure $parse): CalendarWidgetService {
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($this->createMock(ICache::class));
		$validator = $this->createMock(UrlSafetyValidator::class);
		$validator->method('isSafe')->willReturn(true);
		$validator->method('checkAllowList')->willReturn(true);

		$service = $this->getMockBuilder(CalendarWidgetService::class)
			->setConstructorArgs(
				[
					$this->createMock(IAppConfig::class),
					new FeedFetchTools(clientService: $this->clientService, cacheFactory: $cacheFactory, urlValidator: $validator),
					$this->logger,
				]
			)
			->onlyMethods(['fetchIcsBody', 'parseAndExpandIcs'])
			->getMock();
		$service->method('fetchIcsBody')->willReturn('ICS-BODY');
		$service->method('parseAndExpandIcs')->willReturnCallback($parse);

		return $service;
	}//end serviceWithStubbedIcs()

	/**
	 * Every event a fetched ICS body expands into is listed.
	 *
	 * @return void
	 */
	public function testTheEventsOfAFetchedIcsBodyAreListed(): void {
		$seen    = [];
		$service = $this->serviceWithStubbedIcs(
			function (string $body, string $from, string $to) use (&$seen): array {
				$seen[] = [$body, $from, $to];
				return [['uid' => 'a', 'start' => '2026-05-02'], ['uid' => 'b', 'start' => '2026-05-01']];
			}
		);

		$result = $service->fetchExternalIcsEvents(urls: ['https://ics.example/a.ics'], from: '2026-05-01', to: '2026-05-31');

		self::assertSame(expected: [['ICS-BODY', '2026-05-01', '2026-05-31']], actual: $seen);
		self::assertSame(expected: ['a', 'b'], actual: array_column($result['events'], 'uid'));
		self::assertSame(expected: [], actual: $result['failures']);
	}//end testTheEventsOfAFetchedIcsBodyAreListed()

	/**
	 * An ICS body that cannot be parsed is reported and logged, and the next URL still runs.
	 *
	 * @return void
	 */
	public function testAnUnparseableIcsBodyIsReported(): void {
		$service = $this->serviceWithStubbedIcs(
			static function (): array {
				throw new RuntimeException('no VCALENDAR');
			}
		);
		$this->logger->expects(self::exactly(2))->method('warning')->with(
			self::stringStartsWith('Calendar widget parse failed for https://ics.example/')
		);

		$result = $service->fetchExternalIcsEvents(
			urls: ['https://ics.example/a.ics', 'https://ics.example/b.ics'],
			from: '2026-05-01',
			to: '2026-05-31'
		);

		self::assertSame(expected: [], actual: $result['events']);
		self::assertSame(
			expected: ['external: parse failed https://ics.example/a.ics', 'external: parse failed https://ics.example/b.ics'],
			actual: $result['failures']
		);
	}//end testAnUnparseableIcsBodyIsReported()

	/**
	 * A site outside the allow-list is named under `blocked` in the merged feed (REQ-ASET-023).
	 *
	 * @return void
	 */
	public function testABlockedSiteIsNamedInTheMergedFeed(): void {
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($this->createMock(ICache::class));
		$validator = $this->createMock(UrlSafetyValidator::class);
		$validator->method('isSafe')->willReturn(true);
		$validator->method('checkAllowList')->willReturn(false);
		$this->clientService->expects(self::never())->method('newClient');
		$service = new CalendarWidgetService(
			appConfig: $this->createMock(IAppConfig::class),
			fetch: new FeedFetchTools(clientService: $this->clientService, cacheFactory: $cacheFactory, urlValidator: $validator),
			logger: $this->logger,
		);

		$result = $service->getEvents(['externalIcsUrls' => ['https://cal.example/a.ics']], '2026-05-01', '2026-05-31');

		self::assertSame(
			expected: [
				'events'   => [],
				'failures' => ['external: not in allow-list https://cal.example/a.ics'],
				'blocked'  => [['host' => 'cal.example', 'reason' => 'blocked-list']],
			],
			actual: $result
		);
	}//end testABlockedSiteIsNamedInTheMergedFeed()

	/**
	 * When the calendar names cannot be read the matches are still events, without names.
	 *
	 * @return void
	 */
	public function testUnreadableCalendarNamesStillListTheEvents(): void {
		$manager = $this->createMock(IManager::class);
		$manager->method('search')->willReturn([['calendar-key' => 'team', 'SUMMARY' => 'Standup', 'DTSTART' => '2026-05-03T09:00:00Z', 'UID' => 'a']]);
		$manager->method('getCalendars')->willThrowException(new RuntimeException('dav down'));
		$this->logger->expects(self::once())->method('warning')
			->with('Calendar widget: reading calendar names failed: dav down');

		$result = $this->service($manager)->fetchInternalEvents([], '2026-05-01T00:00:00Z', '2026-05-31T23:59:59Z');

		self::assertSame(expected: ['Standup'], actual: array_column($result['events'], 'title'));
		self::assertSame(expected: [], actual: $result['failures']);
	}//end testUnreadableCalendarNamesStillListTheEvents()

	/**
	 * A calendar that breaks while its events are read leaves the widget empty
	 * with the failure named, and the real error goes to the log.
	 *
	 * @return void
	 */
	public function testAFailureReadingTheInternalEventsIsReportedNotThrown(): void {
		$broken = $this->createMock(ICalendar::class);
		$broken->method('getKey')->willReturn('team');
		$broken->method('getUri')->willThrowException(new RuntimeException('bad uri'));
		$manager = $this->createMock(IManager::class);
		$manager->method('search')->willReturn([['calendar-key' => 'team', 'SUMMARY' => 'Standup', 'DTSTART' => '2026-05-03T09:00:00Z', 'UID' => 'a']]);
		$manager->method('getCalendars')->willReturn([$broken]);
		$this->logger->expects(self::once())->method('warning')
			->with('Calendar widget: reading internal events failed: bad uri');

		$result = $this->service($manager)->fetchInternalEvents([], '2026-05-01T00:00:00Z', '2026-05-31T23:59:59Z');

		self::assertSame(expected: ['events' => [], 'failures' => ['internal: bad uri']], actual: $result);
	}//end testAFailureReadingTheInternalEventsIsReportedNotThrown()

	/**
	 * A VEVENT's description is kept when it has one.
	 *
	 * @return void
	 */
	public function testAVeventKeepsItsDescription(): void {
		self::assertSame(
			expected: 'Agenda volgt',
			actual: $this->service()->normalizeVevent(vevent: (object) ['DESCRIPTION' => 'Agenda volgt'])['description']
		);
	}//end testAVeventKeepsItsDescription()

	/**
	 * A date property double.
	 *
	 * @param \DateTimeImmutable $value    The date.
	 * @param bool               $dateOnly Whether the property has no time.
	 *
	 * @return object
	 */
	private static function dateProperty(\DateTimeImmutable $value, bool $dateOnly): object {
		return new class($value, $dateOnly) {
			/**
			 * Constructor.
			 *
			 * @param \DateTimeImmutable $value    The date.
			 * @param bool               $dateOnly Whether the property has no time.
			 */
			public function __construct(private \DateTimeImmutable $value, private bool $dateOnly) {
			}//end __construct()

			/**
			 * The date.
			 *
			 * @return \DateTimeInterface
			 */
			public function getDateTime(): \DateTimeInterface {
				return $this->value;
			}//end getDateTime()

			/**
			 * Whether the property carries a time.
			 *
			 * @return bool
			 */
			public function hasTime(): bool {
				return $this->dateOnly === false;
			}//end hasTime()
		};
	}//end dateProperty()
}//end class

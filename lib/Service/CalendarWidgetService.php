<?php

/**
 * CalendarWidgetService
 *
 * Aggregates events for the LaunchPad calendar widget from internal Nextcloud
 * Calendar sources (via OCP\Calendar\IManager when available) and external
 * ICS feeds. Recurring events are expanded server-side using sabre/vobject's
 * VCalendar::expand() (bundled with Nextcloud — not vendored separately).
 *
 * Calls are scoped to an explicit `from..to` window (capped at one year by
 * the controller) and external ICS responses are cached for 30 minutes via
 * IAppConfig-tunable TTL. SSRF safety on external URLs is enforced through:
 *   1. HTTPS-only URL acceptance.
 *   2. DNS resolution + private/reserved IP rejection.
 *   3. Optional admin allow-list of hostnames (empty = all HTTPS hosts).
 *   4. 1 MB response cap.
 *
 * A failure on any single source is contained: it is logged and that source
 * is dropped from the response, but other sources continue to render.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Kernel\Contracts\CalendarWidgetServiceInterface;
use OCA\LaunchPad\Service\Connection\ConnectionReporter;
use OCP\Calendar\IManager;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Aggregates and normalises calendar events for the LaunchPad calendar widget.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Calendar + HTTP + cache +
 *                                                 config + logging are all
 *                                                 unavoidable here.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Aggregation of multiple
 *                                                   sources + recurring-
 *                                                   event expansion + SSRF
 *                                                   guard naturally pushes
 *                                                   total complexity past
 *                                                   the project default.
 * @SuppressWarnings(PHPMD.TooManyMethods) One small method per calendar source and recurrence step.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) CalendarFetchResult builds its result through named constructors, and Sabre reads an ICS only through the static Reader::read.
 */
class CalendarWidgetService implements CalendarWidgetServiceInterface {
	/**
	 * Default cache TTL for raw ICS bodies (in seconds).
	 *
	 * @var int
	 */
	public const DEFAULT_CACHE_TTL_SECONDS = 1800;

	/**
	 * App-config key for the admin-tunable cache TTL.
	 *
	 * @var string
	 */
	public const CONFIG_KEY_CACHE_TTL = 'calendar_widget_ics_cache_ttl_seconds';

	/**
	 * App-config key for the JSON-encoded allow-list of ICS hostnames.
	 *
	 * @var string
	 */
	public const CONFIG_KEY_ALLOWED_HOSTS = 'calendar_widget_allowed_ics_hosts';

	/**
	 * HTTP timeout for external ICS fetches (seconds).
	 *
	 * @var int
	 */
	public const FETCH_TIMEOUT_SECONDS = 10;

	/**
	 * Maximum response size accepted from an external ICS URL (bytes).
	 *
	 * @var int
	 */
	public const MAX_RESPONSE_SIZE_BYTES = 1048576;

	/**
	 * The flat key that carries each VEVENT property in older search result shapes.
	 *
	 * @var array<string, string>
	 */
	private const FLAT_EVENT_KEYS = [
		'SUMMARY' => 'title',
		'DTSTART' => 'start',
		'DTEND' => 'end',
		'LOCATION' => 'location',
		'DESCRIPTION' => 'description',
		'UID' => 'uid',
		'URL' => 'url',
	];

	/**
	 * Cache namespace used by ICacheFactory::createDistributed().
	 *
	 * @var string
	 */
	private const CACHE_NAMESPACE = 'launchpad-calendar-ics';

	/**
	 * The distributed ICache instance used to cache raw ICS bodies.
	 *
	 * @var ICache
	 */
	private ICache $cache;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig      $appConfig The app config reader.
	 * @param FeedFetchTools  $fetch The HTTP client service, cache factory, URL validator and connection reporter.
	 * @param LoggerInterface $logger Logger.
	 * @param IManager|null   $calendarMgr NC Calendar manager (optional).
	 * @param SubscribedCalendarSearch|null $subscriptions Searches the user's subscribed calendars too (optional).
	 *
	 * @spec openspec/changes/adopt-connection-registry/specs/app-connections/spec.md#requirement-req-lp-conn-003-launchpad-reports-what-its-outbound-calls-met
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly FeedFetchTools $fetch,
		private readonly LoggerInterface $logger,
		private readonly ?IManager $calendarMgr = null,
		private readonly ?SubscribedCalendarSearch $subscriptions = null,
	) {
		$this->cache = $this->fetch->cacheFactory->createDistributed(prefix: self::CACHE_NAMESPACE);
	}//end __construct()

	/**
	 * Aggregate events for a single placement configuration.
	 *
	 * Combines internal NC calendar events and external ICS events.
	 * Failures on individual sources are logged and reported via
	 * the `failures` array but never abort the whole call.
	 *
	 * @param array $config Parsed calendar widget config — keys:
	 *                      internalCalendars: string[],
	 *                      externalIcsUrls: string[].
	 * @param string $from ISO 8601 start (inclusive).
	 * @param string $to ISO 8601 end (inclusive).
	 *
	 * @return array{events: array<int, array<string, mixed>>, failures: array<int, string>, blocked?: array<int, array{host: string, reason: string}>}
	 *
	 * @spec openspec/specs/calendar-widget/spec.md
	 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-a-widget-pointing-at-a-blocked-site-says-why-req-aset-023
	 */
	#[\Override]
	public function getEvents(array $config, string $from, string $to): array {
		$internalCalendars = (array)($config['internalCalendars'] ?? []);
		$externalIcsUrls = (array)($config['externalIcsUrls'] ?? []);

		$result = [
			'events' => [],
			'failures' => [],
		];

		if ($internalCalendars !== []) {
			$result = CalendarFetchResult::merged(
				result: $result,
				source: $this->fetchInternalEvents(principals: $internalCalendars, from: $from, to: $to)
			);
		}

		$blocked = [];
		if ($externalIcsUrls !== []) {
			$external = $this->fetchExternalIcsEvents(urls: $externalIcsUrls, from: $from, to: $to);
			$blocked  = ($external['blocked'] ?? []);
			$result   = CalendarFetchResult::merged(result: $result, source: $external);
		}

		$events = [
			'events' => $this->sortedByStart(events: $result['events']),
			'failures' => $result['failures'],
		];
		if ($blocked !== []) {
			$events['blocked'] = $blocked;
		}

		return $events;
	}//end getEvents()

	/**
	 * Events ordered by their ISO start.
	 *
	 * @param array<int, array<string, mixed>> $events The events.
	 *
	 * @return array<int, array<string, mixed>> The same events, sorted.
	 */
	private function sortedByStart(array $events): array {
		usort(
			array: $events,
			callback: static function (array $eventA, array $eventB): int {
				return strcmp(string1: $eventA['start'] ?? '', string2: $eventB['start'] ?? '');
			}
		);

		return $events;
	}//end sortedByStart()

	/**
	 * List the current user's internal calendars for the config-form picker
	 * (REQ-CAL-002). Each entry's `key` is the identifier
	 * {@see fetchInternalEvents} filters on (the search result's
	 * `calendar-key`). Returns an empty list when the Calendar app is absent.
	 *
	 * @param string $userId The current user id.
	 *
	 * @return array<int, array{key: string, name: string, color: string}>
	 *
	 * @spec openspec/specs/calendar-widget/spec.md
	 */
	#[\Override]
	public function listCalendars(string $userId): array {
		if ($this->calendarMgr === null) {
			return [];
		}

		$out = [];
		try {
			$calendars = $this->calendarMgr->getCalendarsForPrincipal(
				principalUri: 'principals/users/' . $userId
			);
		} catch (Throwable $exception) {
			$this->logger->warning(
				message: 'Calendar widget: listing calendars failed: ' . $exception->getMessage()
			);
			return [];
		}

		foreach ($calendars as $calendar) {
			$color = '';
			if (method_exists(object_or_class: $calendar, method: 'getDisplayColor') === true) {
				$color = (string)($calendar->getDisplayColor() ?? '');
			}

			$out[] = [
				'key' => (string)$calendar->getKey(),
				'name' => (string)$calendar->getDisplayName(),
				'color' => $color,
			];
		}

		return $out;
	}//end listCalendars()

	/**
	 * Fetch events from internal Nextcloud calendars.
	 *
	 * Uses OCP\Calendar\IManager::search() when available so ACL is
	 * delegated to NC's calendar app. If IManager is unavailable
	 * (typical in unit tests or minimal NC installs) returns an empty
	 * result without raising.
	 *
	 * @param array<int, string> $principals Calendar principal/key URIs.
	 * @param string $from ISO start.
	 * @param string $to ISO end.
	 *
	 * @return array{events: array<int, array<string, mixed>>, failures: array<int, string>}
	 *
	 * @spec openspec/specs/calendar-widget/spec.md
	 * @spec openspec/specs/calendar-widget/spec.md#requirement-req-cal-024-only-the-calendars-a-placement-names-are-searched
	 */
	public function fetchInternalEvents(array $principals, string $from, string $to): array {
		if ($this->calendarMgr === null) {
			return CalendarFetchResult::build(events: []);
		}

		$timerange = $this->parseTimerange(from: $from, to: $to);
		if ($timerange === null) {
			return CalendarFetchResult::build(events: [], failure: 'internal: invalid date range');
		}

		try {
			$matches = $this->internalMatches(calendars: $this->calendarMgr, search: ['timerange' => $timerange, 'principals' => $principals]);
		} catch (Throwable $exception) {
			return CalendarFetchResult::internalFailure(
				exception: $exception,
				log: ['logger' => $this->logger, 'message' => 'Calendar widget internal search failed: ']
			);
		}

		return $this->internalEvents(matches: $matches, principals: $principals);
	}//end fetchInternalEvents()

	/**
	 * The search matches of the reader's calendars and their subscriptions in the time range.
	 *
	 * @param IManager             $calendars The calendar manager.
	 * @param array<string, mixed> $search    The search time range (`timerange`) and the calendar principal/key URIs (`principals`).
	 *
	 * @psalm-param array{timerange: array{start: DateTimeImmutable, end: DateTimeImmutable}, principals: array<int, string>} $search
	 *
	 * @return array<int, mixed>
	 *
	 * @throws Throwable When the calendar manager or a subscription search fails.
	 *
	 * @spec openspec/specs/calendar-widget/spec.md#requirement-req-cal-024-only-the-calendars-a-placement-names-are-searched
	 */
	private function internalMatches(IManager $calendars, array $search): array {
		return [
			...$this->searchTimerange(calendars: $calendars, timerange: $search['timerange']),
			...($this->subscriptions?->search(calendars: $calendars, timerange: $search['timerange'], principals: $search['principals']) ?? []),
		];
	}//end internalMatches()

	/**
	 * The events of the matches in the placement's scope; a reading failure is logged and reported, never thrown.
	 *
	 * @param array<int, mixed>  $matches    The search matches.
	 * @param array<int, string> $principals Calendar principal/key URIs.
	 *
	 * @return array{events: array<int, array<string, mixed>>, failures: array<int, string>}
	 *
	 * @spec openspec/specs/calendar-widget/spec.md
	 */
	private function internalEvents(array $matches, array $principals): array {
		try {
			return CalendarFetchResult::build(events: $this->eventsInScope(matches: $matches, principals: $principals));
		} catch (Throwable $exception) {
			// Never fail the widget over reading the results; the real error goes to the log.
			return CalendarFetchResult::internalFailure(
				exception: $exception,
				log: [
					'logger' => $this->logger,
					'message' => 'Calendar widget: reading internal events failed: ',
					'context' => ['exception' => $exception],
				]
			);
		}
	}//end internalEvents()

	/**
	 * The search time range; NULL (logged) when either bound is malformed.
	 *
	 * @param string $from ISO-8601 lower bound.
	 * @param string $to   ISO-8601 upper bound.
	 *
	 * @return array{start: DateTimeImmutable, end: DateTimeImmutable}|null
	 */
	private function parseTimerange(string $from, string $to): array|null {
		try {
			return [
				'start' => new DateTimeImmutable(datetime: $from),
				'end' => new DateTimeImmutable(datetime: $to),
			];
		} catch (Throwable $exception) {
			$this->logger->warning(
				message: 'Calendar widget received malformed from/to: ' . $exception->getMessage()
			);
			return null;
		}
	}//end parseTimerange()

	/**
	 * Every calendar object of the user in the time range.
	 *
	 * @param IManager                                                  $calendars The calendar manager.
	 * @param array{start: DateTimeImmutable, end: DateTimeImmutable} $timerange The time range.
	 *
	 * @return array<int, mixed> The raw search matches.
	 */
	private function searchTimerange(IManager $calendars, array $timerange): array {
		return $calendars->search(
			pattern: '',
			searchProperties: [],
			options: [
				'timerange' => $timerange,
			],
			limit: null,
			offset: null
		);
	}//end searchTimerange()

	/**
	 * The normalised events of the matches whose calendar the caller asked for.
	 *
	 * @param array<int, mixed> $matches    The raw search matches.
	 * @param string[]          $principals Calendar keys or names to keep; empty keeps all.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function eventsInScope(array $matches, array $principals): array {
		$calendars = $this->calendarDisplay();
		$scope     = new CalendarScope();
		$named     = $principals;
		$principals = $scope->namedOrDefault(principals: $principals, calendars: $calendars);
		if ($principals !== $named) {
			$this->logger->info(
				message: 'Calendar widget: none of the named calendars ({names}) exists for this account; showing its default calendar.',
				context: ['names' => implode(separator: ', ', array: $named)]
			);
		}

		$events = [];
		foreach ($matches as $match) {
			$matchArr = (array)$match;
			$matchArr = array_merge(
				($calendars[(string)($matchArr['calendar-key'] ?? '')] ?? []),
				$matchArr
			);
			if ($scope->contains(match: $matchArr, principals: $principals) === false) {
				// Caller restricted to a subset; skip out-of-scope calendars.
				continue;
			}

			foreach ($this->instancesOf(match: $matchArr) as $instance) {
				try {
					$events[] = $this->normalizeInternalEvent(raw: $instance);
				} catch (Throwable $exception) {
					// One unreadable event must not empty the whole widget.
					$this->logger->warning(
						message: 'Calendar widget: skipped an event that could not be read: ' . $exception->getMessage(),
						context: ['exception' => $exception]
					);
				}
			}
		}

		return $events;
	}//end eventsInScope()

	/**
	 * One search match per event instance.
	 *
	 * With a time range, NC's CalDAV search expands a recurring event into
	 * one entry of `objects` per instance in the range; each becomes its own
	 * match so every instance is an event.
	 *
	 * @param array<string, mixed> $match One raw search match.
	 *
	 * @return array<int, array<string, mixed>> The match once per instance.
	 */
	private function instancesOf(array $match): array {
		$objects = ($match['objects'] ?? []);
		if (is_array(value: $objects) === false || count($objects) < 2) {
			return [$match];
		}

		$instances = [];
		foreach ($objects as $object) {
			$instances[] = array_merge($match, ['objects' => [$object]]);
		}

		return $instances;
	}//end instancesOf()

	/**
	 * The URI, display name and colour of the user's calendars, by calendar
	 * key, in the keys a search match carries them under.
	 *
	 * NC's search result names a calendar only by `calendar-key`.
	 *
	 * @return array<string, array{calendar-uri: string, calendar-name: string, calendar-color: string|null}>
	 */
	private function calendarDisplay(): array {
		$display = [];
		try {
			$calendars = ($this->calendarMgr?->getCalendars() ?? []);
		} catch (Throwable $exception) {
			$this->logger->warning(
				message: 'Calendar widget: reading calendar names failed: ' . $exception->getMessage()
			);
			return [];
		}

		foreach ($calendars as $calendar) {
			$color = null;
			if (method_exists(object_or_class: $calendar, method: 'getDisplayColor') === true) {
				$color = $this->filledOrNull(value: $calendar->getDisplayColor());
			}

			$display[(string)$calendar->getKey()] = [
				'calendar-uri' => (string)$calendar->getUri(),
				'calendar-name' => (string)$calendar->getDisplayName(),
				'calendar-color' => $color,
			];
		}

		return $display;
	}//end calendarDisplay()

	/**
	 * Fetch events from a list of external ICS URLs.
	 *
	 * URLs that are non-HTTPS, resolve to private IPs, exceed the size
	 * cap, or are not in the (optional) admin allow-list are silently
	 * skipped with a logged warning. Each successfully fetched body is
	 * cached for the configured TTL and re-parsed on every call.
	 *
	 * @param array<int, string> $urls External ICS URLs.
	 * @param string $from ISO start.
	 * @param string $to ISO end.
	 *
	 * @return array{events: array<int, array<string, mixed>>, failures: array<int, string>, blocked?: array<int, array{host: string, reason: string}>}
	 *
	 * @spec openspec/specs/calendar-widget/spec.md
	 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-a-widget-pointing-at-a-blocked-site-says-why-req-aset-023
	 */
	public function fetchExternalIcsEvents(array $urls, string $from, string $to): array {
		$events = [];
		$failures = [];
		$blocked = [];

		foreach ($urls as $url) {
			$outcome  = $this->externalUrlOutcome(url: (string)$url, from: $from, to: $to);
			$events   = [...$events, ...$outcome['events']];
			$failures = [...$failures, ...$outcome['failures']];
			$blocked  = [...$blocked, ...$outcome['blocked']];
		}

		$result = [
			'events' => $events,
			'failures' => $failures,
		];
		if ($blocked !== []) {
			$result['blocked'] = $blocked;
		}

		return $result;
	}//end fetchExternalIcsEvents()

	/**
	 * Read, parse and expand one external ICS URL.
	 *
	 * @param string $url  External ICS URL.
	 * @param string $from ISO start.
	 * @param string $to   ISO end.
	 *
	 * @return array{events: array<int, array<string, mixed>>, failures: array<int, string>, blocked: array<int, array{host: string, reason: string}>}
	 */
	private function externalUrlOutcome(string $url, string $from, string $to): array {
		$refusal = $this->externalUrlRefusal(url: $url);
		if ($refusal !== null) {
			$entry = (new BlockedSiteReason(appConfig: $this->appConfig))->reasonFor(url: $url, listPasses: $this->checkAllowList(url: $url));
			return ['events' => [], 'failures' => [$refusal], 'blocked' => array_filter([$entry])];
		}

		$read = $this->externalRead()->bodyOrRefusal(url: $url);
		if (isset($read['body']) === false) {
			return ['events' => [], 'failures' => [$read['failure']], 'blocked' => $read['blocked']];
		}

		try {
			$events = array_values($this->parseAndExpandIcs(body: $read['body'], from: $from, to: $to));
		} catch (Throwable $exception) {
			$this->logger->warning(message: 'Calendar widget parse failed for ' . $url . ': ' . $exception->getMessage());
			return ['events' => [], 'failures' => ['external: parse failed ' . $url], 'blocked' => $read['blocked']];
		}

		return ['events' => $events, 'failures' => [], 'blocked' => $read['blocked']];
	}//end externalUrlOutcome()

	/**
	 * The failure entry (logged) for an external URL that is unsafe or not
	 * in the allow-list; NULL when it may be fetched.
	 *
	 * @param string $url The external ICS URL.
	 *
	 * @return string|null
	 */
	private function externalUrlRefusal(string $url): string|null {
		if ($this->validateUrl(url: $url) === false) {
			$this->logger->info(message: 'Calendar widget rejected external URL: ' . $url);
			return 'external: rejected URL ' . $url;
		}

		if ($this->checkAllowList(url: $url) === false) {
			$this->logger->info(message: 'Calendar widget URL not in allow-list: ' . $url);
			return 'external: not in allow-list ' . $url;
		}

		return null;
	}//end externalUrlRefusal()

	/**
	 * Validate an external ICS URL.
	 *
	 * Delegates to {@see UrlSafetyValidator::isSafe()}: accepts only HTTPS
	 * URLs whose hostname resolves exclusively to public IPs.
	 *
	 * @param string $url The URL to validate.
	 *
	 * @return bool True when the URL passes all checks.
	 *
	 * @spec openspec/specs/calendar-widget/spec.md
	 */
	public function validateUrl(string $url): bool {
		return $this->fetch->urlValidator->isSafe(url: $url);
	}//end validateUrl()

	/**
	 * Check whether a URL's host appears in the admin allow-list.
	 *
	 * Delegates to {@see UrlSafetyValidator::checkAllowList()}. Empty /
	 * missing allow-list means all hosts are allowed. Comparison is
	 * case-insensitive and exact (no wildcard subdomain expansion).
	 *
	 * @param string $url The URL to check.
	 *
	 * A host the allowed websites list for fetch (REQ-ASET-021) also passes
	 * when the calendar's own list is set and does not hold it. An empty own
	 * list stays open as before, so no feed that worked stops working.
	 *
	 * @return bool True when the host passes the allow-list.
	 *
	 * @spec openspec/specs/calendar-widget/spec.md
	 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
	 * @spec openspec/changes/archive/2026-11-29-allowed-websites-mode/specs/admin-settings/spec.md#requirement-the-allowed-websites-have-a-mode-req-aset-022
	 */
	public function checkAllowList(string $url): bool {
		$mode = (new AllowedSitesService(appConfig: $this->appConfig))->mode();
		if ($mode === AllowedSitesService::MODE_NONE) {
			return false;
		}

		if ($mode === AllowedSitesService::MODE_ALL) {
			// Listed hosts pass; any other https feed only on a public
			// address, never through the open own-list rule (REQ-ASET-023).
			return (new HostAllowList(
				appConfig: $this->appConfig,
				configKey: self::CONFIG_KEY_ALLOWED_HOSTS,
				purpose: AllowedSitesService::PURPOSE_FETCH
			))->permits(url: $url);
		}

		$ownListPasses = $this->fetch->urlValidator->checkAllowList(
			url: $url,
			appId: Application::APP_ID,
			configKey: self::CONFIG_KEY_ALLOWED_HOSTS
		);

		return $ownListPasses === true
			|| (new AllowedSitesService(appConfig: $this->appConfig))->permits(url: $url, purpose: AllowedSitesService::PURPOSE_FETCH);
	}//end checkAllowList()

	/**
	 * Fetch the raw ICS body for a URL, using ICache when fresh.
	 *
	 * A live fetch (not a cache hit) is reported to integriq's connection
	 * registry, at most once an hour while it stays the same
	 * (adopt-connection-registry). The report never changes the body or the
	 * exception.
	 *
	 * @param string $url The URL to fetch.
	 *
	 * @return string The raw ICS body.
	 *
	 * @throws \RuntimeException When the response is too large or non-2xx.
	 * @throws \OCA\LaunchPad\Exception\BlockedSiteException When it redirects to a refused address.
	 *
	 * @spec openspec/specs/calendar-widget/spec.md
	 * @spec openspec/changes/adopt-connection-registry/specs/app-connections/spec.md#requirement-req-lp-conn-003-launchpad-reports-what-its-outbound-calls-met
	 */
	public function fetchIcsBody(string $url): string {
		$cacheKey = 'ics_' . md5(string: $url);
		$cached = $this->cache->get(key: $cacheKey);
		if (is_string(value: $cached) === true && $cached !== '') {
			return $cached;
		}

		// M2: re-validate immediately before the HTTP request to close the
		// DNS-rebinding TOCTOU window — an attacker who flips the DNS record
		// after the initial validateUrl call is caught here. A full fix would
		// pin the IP via CURLOPT_RESOLVE, but that requires Guzzle internals.
		// Double-checking is a practical mitigation that limits the attack
		// window to the sub-millisecond gap between this check and the
		// actual TCP connect.
		if ($this->validateUrl(url: $url) === false) {
			throw new RuntimeException(
				message: 'ICS URL failed re-validation (SSRF guard)'
			);
		}

		$body = $this->answeredBody(url: $url);

		$this->cache->set(key: $cacheKey, value: $body, ttl: $this->icsCacheTtl());

		return $body;
	}//end fetchIcsBody()

	/**
	 * The body the ICS URL answers: a redirect is refused (REQ-ASET-022) and
	 * a body over the cap is refused, so neither is cached or parsed.
	 *
	 * @param string $url The validated ICS URL.
	 *
	 * @return string The body.
	 *
	 * @throws RuntimeException When it redirects or is too large.
	 *
	 * @spec openspec/specs/admin-settings/spec.md#scenario-a-redirect-to-a-private-address
	 */
	private function answeredBody(string $url): string {
		$response = $this->requestIcs(url: $url);
		(new RedirectAnswer(reasonFor: $this->externalRead()->reasonFor(...)))->refuse(response: $response, url: $url);

		$body = (string)$response->getBody();
		if (strlen(string: $body) > self::MAX_RESPONSE_SIZE_BYTES) {
			throw new RuntimeException(
				message: 'ICS response exceeds 1MB cap'
			);
		}

		return $body;
	}//end answeredBody()

	/**
	 * The reader that turns an external feed's refusal into the widget's report.
	 *
	 * @return ExternalIcsRead
	 */
	private function externalRead(): ExternalIcsRead {
		return new ExternalIcsRead(calendars: $this, appConfig: $this->appConfig, logger: $this->logger);
	}//end externalRead()

	/**
	 * GET the ICS URL without following redirects, reporting the call either way.
	 *
	 * @param string $url The validated ICS URL.
	 *
	 * @return IResponse The response.
	 *
	 * @throws Throwable The client's failure, after it is reported.
	 */
	private function requestIcs(string $url): IResponse {
		try {
			$client = $this->fetch->clientService->newClient();
			$response = $client->get(
				uri: $url,
				options: [
					'timeout' => self::FETCH_TIMEOUT_SECONDS,
					'connect_timeout' => self::FETCH_TIMEOUT_SECONDS,
					// H2: disable redirect-following so an attacker cannot
					// chain a public URL to an internal redirect target.
					'allow_redirects' => false,
				]
			);
		} catch (Throwable $exception) {
			$this->fetch->connectionReporter?->reportCall(
				key: ConnectionReporter::KEY_ICS_CALENDARS,
				url: $url,
				httpStatus: $this->fetch->connectionReporter->httpStatusOf(exception: $exception)
			);
			throw $exception;
		}

		$this->fetch->connectionReporter?->reportCall(
			key: ConnectionReporter::KEY_ICS_CALENDARS,
			url: $url,
			httpStatus: (int)$response->getStatusCode()
		);

		return $response;
	}//end requestIcs()

	/**
	 * The configured ICS cache lifetime, or the default when unset or not positive.
	 *
	 * @return int Seconds.
	 */
	private function icsCacheTtl(): int {
		$ttl = $this->appConfig->getValueInt(
			app: 'launchpad',
			key: self::CONFIG_KEY_CACHE_TTL,
			default: self::DEFAULT_CACHE_TTL_SECONDS
		);
		if ($ttl <= 0) {
			$ttl = self::DEFAULT_CACHE_TTL_SECONDS;
		}

		return $ttl;
	}//end icsCacheTtl()

	/**
	 * Parse a raw ICS body and expand recurring events into instances.
	 *
	 * Uses sabre/vobject's bundled `\Sabre\VObject\Reader::read()` and
	 * `VCalendar::expand()`. Each VEVENT becomes one event object.
	 *
	 * @param string $body The raw ICS body.
	 * @param string $from ISO start (inclusive).
	 * @param string $to ISO end (inclusive).
	 *
	 * @return array<int, array<string, mixed>> Normalised event objects.
	 *
	 * @spec openspec/specs/calendar-widget/spec.md
	 */
	public function parseAndExpandIcs(string $body, string $from, string $to): array {
		if (class_exists(class: \Sabre\VObject\Reader::class) === false) {
			$this->logger->warning(message: 'sabre/vobject is not available; cannot parse ICS');
			return [];
		}

		$startObj = new DateTimeImmutable(datetime: $from);
		$endObj = new DateTimeImmutable(datetime: $to);

		// Returns a sabre VCalendar component which we expand server-side.
		$vcal = \Sabre\VObject\Reader::read(data: $body);

		try {
			$vcal->expand(start: $startObj, end: $endObj);
		} catch (Throwable $exception) {
			$this->logger->info(
				message: 'sabre/vobject expansion failed: ' . $exception->getMessage()
			);
		}

		$events = [];
		if (isset($vcal->VEVENT) === false) {
			return $events;
		}

		foreach ($vcal->VEVENT as $vevent) {
			$events[] = $this->normalizeVevent(vevent: $vevent);
		}

		return $events;
	}//end parseAndExpandIcs()

	/**
	 * Normalise a sabre VEVENT into the canonical event object shape.
	 *
	 * @param object $vevent The sabre VEVENT component.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/calendar-widget/spec.md
	 */
	public function normalizeVevent(object $vevent): array {
		$uid = (string)($vevent->UID ?? '');
		$summary = (string)($vevent->SUMMARY ?? '');
		$loc = (string)($vevent->LOCATION ?? '');
		$desc = (string)($vevent->DESCRIPTION ?? '');
		$url = (string)($vevent->URL ?? '');

		$startIso = $this->veventDateToIso(prop: $vevent->DTSTART ?? null);
		$endIso = $this->veventDateToIso(prop: $vevent->DTEND ?? null);
		$allDay = $this->veventIsAllDay(prop: $vevent->DTSTART ?? null);

		$title = 'Untitled';
		if ($summary !== '') {
			$title = $summary;
		}

		$location = null;
		if ($loc !== '') {
			$location = $loc;
		}

		$description = null;
		if ($desc !== '') {
			$description = $desc;
		}

		return [
			'uid' => $uid,
			'title' => $title,
			'start' => $startIso,
			'end' => $endIso,
			'allDay' => $allDay,
			'location' => $location,
			'description' => $description,
			'url' => $this->httpUrlOrNull(value: $url),
			'calendarId' => '',
			'calendarName' => '',
			'color' => null,
			'source' => 'external',
		];
	}//end normalizeVevent()

	/**
	 * Extract an ISO 8601 string from a sabre VEVENT date property.
	 *
	 * @param object|null $prop The DTSTART/DTEND property (or null).
	 *
	 * @return string ISO 8601 string or empty string.
	 */
	private function veventDateToIso(?object $prop): string {
		if ($prop === null) {
			return '';
		}

		try {
			if (method_exists(object_or_class: $prop, method: 'getDateTime') === true) {
				// The DateTime instance returned implements DateTimeInterface.
				$dateTime = $prop->getDateTime();
				return $dateTime->format(format: \DATE_ATOM);
			}
		} catch (Throwable $exception) {
			// Fall through to string cast on any extraction error.
			unset($exception);
		}

		return (string)$prop;
	}//end veventDateToIso()

	/**
	 * Detect whether a VEVENT DTSTART represents an all-day event.
	 *
	 * @param object|null $prop The DTSTART property.
	 *
	 * @return bool True when VALUE=DATE (no time component).
	 */
	private function veventIsAllDay(?object $prop): bool {
		if ($prop === null) {
			return false;
		}

		try {
			if (method_exists(object_or_class: $prop, method: 'hasTime') === true) {
				return $prop->hasTime() === false;
			}
		} catch (Throwable $exception) {
			unset($exception);
		}

		return false;
	}//end veventIsAllDay()

	/**
	 * Unwrap one property value from an NC CalDAV search result.
	 *
	 * `CalDavBackend::transformSearchProperty()` stores every property as a
	 * `[value, parameters]` pair, and a repeatable property nests one level
	 * deeper (`[[value, parameters], …]`). A naive `(string)` cast of either
	 * shape yields the literal `"Array"` — the bug this unwraps. Plain scalar
	 * inputs (older NC versions / unit-test fixtures) pass straight through.
	 *
	 * @param mixed $prop The raw property as returned by IManager::search().
	 *
	 * @return mixed The first scalar/object value, or null when absent.
	 *
	 * @spec openspec/specs/calendar-widget/spec.md
	 */
	private function extractSearchValue(mixed $prop): mixed {
		if (is_array(value: $prop) === false) {
			return $prop;
		}

		$first = ($prop[0] ?? null);
		// Repeatable property: [[value, parameters], …] → unwrap once more.
		if (is_array(value: $first) === true) {
			return ($first[0] ?? null);
		}

		return $first;
	}//end extractSearchValue()

	/**
	 * Normalise a NC IManager::search() result into the canonical shape.
	 *
	 * @param array<string, mixed> $raw Raw event from IManager.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/calendar-widget/spec.md
	 */
	public function normalizeInternalEvent(array $raw): array {
		// NC Calendar search results vary across versions; the VEVENT
		// properties live under objects[0], each as a [value, parameters]
		// pair (see extractSearchValue). Fall back to flat keys for other
		// shapes (older NC / test fixtures).
		$titleVal = $this->searchProperty(raw: $raw, name: 'SUMMARY');
		$startVal = $this->searchProperty(raw: $raw, name: 'DTSTART');
		$endVal = $this->searchProperty(raw: $raw, name: 'DTEND');
		$locVal = $this->searchProperty(raw: $raw, name: 'LOCATION');
		$descVal = $this->searchProperty(raw: $raw, name: 'DESCRIPTION');
		$uidVal = $this->searchProperty(raw: $raw, name: 'UID');
		$urlVal = $this->searchProperty(raw: $raw, name: 'URL');

		$title = (string)($titleVal ?? '');
		$resolvedTitle = 'Untitled';
		if ($title !== '') {
			$resolvedTitle = $title;
		}

		return [
			'uid' => (string)($uidVal ?? ''),
			'title' => $resolvedTitle,
			'start' => $this->scalarDateToIso(value: $startVal),
			'end' => $this->scalarDateToIso(value: $endVal),
			'allDay' => ((bool)($raw['allDay'] ?? false) || $this->startsOnADate(raw: $raw)),
			'location' => $this->filledOrNull(value: $locVal),
			'description' => $this->filledOrNull(value: $descVal),
			'url' => $this->httpUrlOrNull(value: $urlVal),
			'calendarId' => (string)($raw['calendar-key'] ?? $raw['calendarUri'] ?? ''),
			'calendarName' => (string)($raw['calendar-name'] ?? $raw['calendarName'] ?? ''),
			'color' => $raw['calendar-color'] ?? null,
			'source' => 'internal',
		];
	}//end normalizeInternalEvent()

	/**
	 * One VEVENT property of an internal search result.
	 *
	 * NC Calendar search results vary across versions; the VEVENT
	 * properties live under objects[0], each as a [value, parameters]
	 * pair (see extractSearchValue). The result's own property wins, then
	 * the object's, then the flat key of other shapes (older NC / test
	 * fixtures).
	 *
	 * @param array<string, mixed> $raw  The raw search result.
	 * @param string               $name The VEVENT property name (a key of {@see self::FLAT_EVENT_KEYS}).
	 *
	 * @return mixed The value, or NULL.
	 */
	private function searchProperty(array $raw, string $name): mixed {
		$obj = ($raw['objects'][0] ?? $raw);
		$fromRaw = $this->extractSearchValue(prop: $raw[$name] ?? null);
		$fromObj = $this->extractSearchValue(prop: $obj[$name] ?? null);

		return ($fromRaw ?? $fromObj ?? ($raw[self::FLAT_EVENT_KEYS[$name]] ?? null));
	}//end searchProperty()

	/**
	 * Whether the result's DTSTART is a date without a time (`VALUE=DATE`),
	 * which makes the event all-day.
	 *
	 * @param array<string, mixed> $raw The raw search result.
	 *
	 * @return bool
	 */
	private function startsOnADate(array $raw): bool {
		$start = ($raw['objects'][0]['DTSTART'] ?? null);
		if (is_array(value: $start) === false || is_array(value: ($start[1] ?? null)) === false) {
			return false;
		}

		return strtoupper(string: (string)($start[1]['VALUE'] ?? '')) === 'DATE';
	}//end startsOnADate()

	/**
	 * The value as a string, or NULL when it is NULL or empty.
	 *
	 * @param mixed $value A search property value.
	 *
	 * @return string|null
	 */
	private function filledOrNull(mixed $value): string|null {
		if ($value === null || $value === '') {
			return null;
		}

		return (string)$value;
	}//end filledOrNull()

	/**
	 * The value when it is an http or https address, else NULL: the address
	 * an event's Join button opens (REQ-CAL-021).
	 *
	 * @param mixed $value The event's URL property value.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/calendar-widget/spec.md
	 */
	private function httpUrlOrNull(mixed $value): string|null {
		if (is_scalar(value: $value) === false) {
			return null;
		}

		$url = trim(string: (string)$value);
		if (preg_match(pattern: '#^https?://\S+$#i', subject: $url) !== 1) {
			return null;
		}

		return $url;
	}//end httpUrlOrNull()

	/**
	 * Coerce a search-result date value to an ISO 8601 string.
	 *
	 * Expanded recurrences arrive as `\DateTimeInterface`; raw scalars (test
	 * fixtures, pre-formatted strings) pass through unchanged.
	 *
	 * @param mixed $value The DTSTART/DTEND value.
	 *
	 * @return string The ISO 8601 timestamp, or '' when unset.
	 *
	 * @spec openspec/specs/calendar-widget/spec.md
	 */
	private function scalarDateToIso(mixed $value): string {
		if ($value instanceof \DateTimeInterface) {
			return $value->format(format: 'c');
		}

		if (is_string(value: $value) === true) {
			return $value;
		}

		return '';
	}//end scalarDateToIso()
}//end class

<?php

/**
 * NewsFeedPayloadFetcher
 *
 * Fetches the raw body of one news feed: reads it from the distributed cache
 * when it is there, otherwise gets it over HTTP, keeps it within the size cap,
 * caches it and reports the call to the connection registry. Split out of
 * NewsWidgetService, which keeps parsing, merging and the allow-list.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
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

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Service\Connection\ConnectionReporter;
use OCP\ICache;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Gets one feed's raw body, cached and size-capped.
 *
 * @spec openspec/specs/news-widget/spec.md
 */
class NewsFeedPayloadFetcher {

	/**
	 * Lazily resolved cache backing the per-feed payload cache.
	 *
	 * @var ICache|null
	 */
	private ?ICache $cache = null;

	/**
	 * Constructor.
	 *
	 * @param FeedFetchTools  $fetch The HTTP client service, cache factory and connection reporter.
	 * @param IAppConfig      $appConfig Reads `news_widget_feed_cache_ttl_seconds`.
	 * @param LoggerInterface $logger PSR logger.
	 */
	public function __construct(
		private readonly FeedFetchTools $fetch,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Default per-feed cache TTL in seconds (60 minutes). Overridden at
	 * runtime by the app-config key
	 * `launchpad.news_widget_feed_cache_ttl_seconds`.
	 */
	private const DEFAULT_CACHE_TTL = 3600;

	/**
	 * Maximum accepted feed response size in bytes (1 MB). Rejects
	 * oversized payloads before they reach the XML parser (C1 SSRF
	 * DoS guard — REQ-NEWS-008).
	 */
	private const MAX_RESPONSE_SIZE_BYTES = 1048576;

	/**
	 * Per-feed HTTP fetch timeout in seconds (REQ-NEWS-008).
	 */
	private const FETCH_TIMEOUT_SECONDS = 10;

	/**
	 * HTTP client options of a live feed fetch.
	 *
	 * C1/H3: redirect-following is disabled so an attacker cannot chain a
	 * public URL to an internal redirect target (SSRF via open redirect).
	 *
	 * @var array<string, int|bool>
	 */
	private const FETCH_OPTIONS = [
		'timeout' => self::FETCH_TIMEOUT_SECONDS,
		'connect_timeout' => self::FETCH_TIMEOUT_SECONDS,
		'verify' => true,
		'allow_redirects' => false,
	];

	/**
	 * Cache-first feed fetch. Returns `null` on any failure so the
	 * caller can record the URL as failed without short-circuiting the
	 * other URLs in the batch.
	 *
	 * A live fetch (not a cache hit) is reported to integriq's connection
	 * registry, at most once an hour while it stays the same
	 * (adopt-connection-registry). The report never changes the payload.
	 *
	 * @param string $url Feed URL to fetch.
	 *
	 * @return string|null Raw feed payload, or null on failure.
	 *
	 * @spec openspec/changes/adopt-connection-registry/specs/app-connections/spec.md#requirement-req-lp-conn-003-launchpad-reports-what-its-outbound-calls-met
	 */
	public function fetchFeedPayload(string $url): ?string {
		$cache = $this->getCache();
		$cached = $this->readCachedPayload(cache: $cache, cacheKey: self::feedCacheKey(url: $url));
		if ($cached !== null) {
			return $cached;
		}

		try {
			return $this->fetchAndCachePayload(url: $url, cache: $cache);
		} catch (Throwable $e) {
			$this->reportFetchFailure(url: $url, exception: $e);
			return null;
		}
	}//end fetchFeedPayload()

	/**
	 * Cache key of one feed URL's payload.
	 *
	 * @param string $url Feed URL.
	 *
	 * @return string
	 */
	private static function feedCacheKey(string $url): string {
		return 'feed_' . sha1(string: $url);
	}//end feedCacheKey()

	/**
	 * Fetch a feed live and store an accepted payload in the cache for the
	 * configured TTL.
	 *
	 * @param string $url Feed URL.
	 * @param ICache|null $cache The resolved cache, or null when unavailable.
	 *
	 * @return string|null Raw feed payload, or null when rejected.
	 */
	private function fetchAndCachePayload(string $url, ?ICache $cache): ?string {
		$body = $this->fetchLiveBody(url: $url);
		if ($body !== null && $cache !== null) {
			$ttl = $this->appConfig->getValueInt(
				app: Application::APP_ID,
				key: 'news_widget_feed_cache_ttl_seconds',
				default: self::DEFAULT_CACHE_TTL
			);
			$cache->set(key: self::feedCacheKey(url: $url), value: $body, ttl: $ttl);
		}

		return $body;
	}//end fetchAndCachePayload()

	/**
	 * GET a feed URL without following redirects and report the status to
	 * the connection registry.
	 *
	 * @param string $url Feed URL.
	 *
	 * @return string|null Raw feed payload, or null when the status, an
	 *                     empty body or the size cap rejects it.
	 */
	private function fetchLiveBody(string $url): ?string {
		$client = $this->fetch->clientService->newClient();
		$response = $client->get(uri: $url, options: self::FETCH_OPTIONS);

		$statusCode = $response->getStatusCode();
		if ($statusCode < 200 || $statusCode >= 300) {
			$this->logger->warning(
				message: 'NewsWidget: feed fetch returned HTTP ' . $statusCode . ' for ' . $url
			);
			$this->fetch->connectionReporter?->reportCall(key: ConnectionReporter::KEY_NEWS_FEEDS, url: $url, httpStatus: $statusCode);
			return null;
		}

		$this->fetch->connectionReporter?->reportCall(key: ConnectionReporter::KEY_NEWS_FEEDS, url: $url, httpStatus: $statusCode);

		return $this->acceptBody(url: $url, body: (string)$response->getBody());
	}//end fetchLiveBody()

	/**
	 * The response body, or null when it is empty or over the size cap.
	 *
	 * @param string $url Feed URL (for logging).
	 * @param string $body Response body.
	 *
	 * @return string|null
	 */
	private function acceptBody(string $url, string $body): ?string {
		if ($body === '') {
			return null;
		}

		// C1: body cap — reject oversized payloads before XML parse.
		if (strlen(string: $body) > self::MAX_RESPONSE_SIZE_BYTES) {
			$this->logger->warning(
				message: 'NewsWidget: feed response exceeds 1MB cap, skipping ' . $url
			);
			return null;
		}

		return $body;
	}//end acceptBody()

	/**
	 * Log a failed feed fetch and report it to the connection registry.
	 *
	 * @param string $url Feed URL.
	 * @param Throwable $exception What the fetch threw.
	 *
	 * @return void
	 */
	private function reportFetchFailure(string $url, Throwable $exception): void {
		$this->logger->warning(
			message: 'NewsWidget: feed fetch failed for ' . $url,
			context: ['exception' => $exception]
		);
		$this->fetch->connectionReporter?->reportCall(
			key: ConnectionReporter::KEY_NEWS_FEEDS,
			url: $url,
			httpStatus: $this->fetch->connectionReporter->httpStatusOf(exception: $exception)
		);
	}//end reportFetchFailure()

	/**
	 * Read a previously cached feed payload.
	 *
	 * Treats a missing cache subsystem, a cache miss, a non-string entry
	 * and an empty entry alike: all mean "no usable payload", so the
	 * caller falls through to a live fetch.
	 *
	 * @param ICache|null $cache The resolved cache, or null when the
	 *                           subsystem is unavailable.
	 * @param string $cacheKey Cache key for this feed URL.
	 *
	 * @return string|null Cached payload, or null when there is none.
	 */
	private function readCachedPayload(?ICache $cache, string $cacheKey): ?string {
		if ($cache === null) {
			return null;
		}

		$cached = $cache->get(key: $cacheKey);
		if (is_string(value: $cached) === true && $cached !== '') {
			return $cached;
		}

		return null;
	}//end readCachedPayload()

	/**
	 * Lazily resolve the distributed cache. Returns `null` when the
	 * Nextcloud cache subsystem is unavailable (e.g. unit tests with a
	 * stub factory that returns `null`).
	 *
	 * @return ICache|null
	 */
	private function getCache(): ?ICache {
		if ($this->cache !== null) {
			return $this->cache;
		}

		try {
			$this->cache = $this->fetch->cacheFactory->createDistributed(prefix: 'launchpad_news_');
		} catch (Throwable $e) {
			$this->logger->info(
				message: 'NewsWidget: cache subsystem unavailable, falling back to direct fetch',
				context: ['exception' => $e]
			);
			$this->cache = null;
		}

		return $this->cache;
	}//end getCache()
}//end class

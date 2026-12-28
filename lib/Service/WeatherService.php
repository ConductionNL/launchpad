<?php

/**
 * WeatherService
 *
 * Resolves a `weather` widget placement's reading server-side
 * (REQ-WEATHER-001..003): reuses the Nextcloud `weather_status` app's
 * provider pattern when it is enabled, otherwise fetches from an
 * admin-configured provider URL (with a server-held API key) via
 * `OCP\Http\Client`. Readings are cached in `ICache`, keyed on
 * location+units+language, with a TTL (default 900s). On upstream failure
 * a previously cached reading is returned marked `stale`; with no cache an
 * error shape is returned so the controller can render a clean error
 * response. Units and forecast language are ALWAYS derived from the
 * requesting user's Nextcloud locale unless the placement author overrides
 * units — this guards against the historical Nextcloud weather bug of
 * hardcoded units / English-only strings (REQ-WEATHER-003).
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

use DateTime;
use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Kernel\Contracts\WeatherServiceInterface;
use OCA\LaunchPad\Service\Connection\ConnectionReporter;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use OCP\ICache;
use Throwable;

/**
 * Service for resolving, caching, and normalising weather-widget readings.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Combines provider
 *     resolution (weather_status reuse + fallback provider URL),
 *     locale-derived units/language, caching, and stale-fallback in one
 *     cohesive unit — mirrors NewsWidgetService's shape for the same
 *     class of capability.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Same cause as the complexity
 *     above: provider resolution reaches weather_status, the HTTP client, the
 *     cache, the config and the l10n factory. The collaborators are the feature.
 * @spec                                             openspec/specs/clock-weather-widgets/spec.md
 */
class WeatherService implements WeatherServiceInterface {
	use ReadsJsonCache;
	use ReadsPlacementContent;

	/**
	 * Turns a met.no forecast into a reading.
	 *
	 * @var MetNoReading
	 */
	private readonly MetNoReading $metNo;

	/**
	 * Reads the admin-configured provider URL.
	 *
	 * @var ProviderUrlReading
	 */
	private readonly ProviderUrlReading $provider;

	/**
	 * Default reading cache TTL in seconds (REQ-WEATHER-002). Overridden
	 * at runtime by the app-config key `weather_cache_ttl_seconds`.
	 *
	 * @var integer
	 */
	public const DEFAULT_CACHE_TTL = 900;

	/**
	 * IAppConfig key — cache TTL override, in seconds.
	 *
	 * @var string
	 */
	public const CONFIG_KEY_CACHE_TTL = 'weather_cache_ttl_seconds';

	/**
	 * IAppConfig key — the fallback provider URL template. May contain the
	 * placeholders `{location}`, `{apiKey}`, `{units}`, `{lang}`, which are
	 * substituted (URL-encoded) before the request is made.
	 *
	 * @var string
	 */
	public const CONFIG_KEY_PROVIDER_URL = ProviderUrlReading::CONFIG_KEY_PROVIDER_URL;

	/**
	 * IAppConfig key — the fallback provider's server-held API key. Never
	 * exposed in any response (REQ-WEATHER-001 "key never exposed"); ONLY
	 * substituted into the outbound request URL server-side. MUST be
	 * written with `sensitive: true` by whichever admin-settings surface
	 * sets it.
	 *
	 * @var string
	 */
	public const CONFIG_KEY_PROVIDER_API_KEY = ProviderUrlReading::CONFIG_KEY_PROVIDER_API_KEY;

	/**
	 * Reading sources, as `sourceFor()` picks them: the viewer's
	 * weather_status, the admin's provider URL, met.no for a placement
	 * location, or nothing to ask.
	 */
	private const SOURCE_STATUS = 'status';
	private const SOURCE_PROVIDER = 'provider';
	private const SOURCE_PLACE = 'place';
	private const SOURCE_NONE = 'none';

	/**
	 * FQCN of the `weather_status` app's forecast service, referenced only
	 * as a string so this file never hard-requires the class to exist —
	 * it is only resolved through the container when the app is enabled
	 * (REQ-WEATHER-002 "reuse weather_status when present").
	 *
	 * @var string
	 */
	private const WEATHER_STATUS_SERVICE_CLASS = 'OCA\\WeatherStatus\\Service\\WeatherStatusService';

	/**
	 * ISO 3166-1 alpha-2 country codes that use imperial units. Matched
	 * against the trailing territory of a Nextcloud locale (e.g. `en_US`).
	 * The rest of the world uses metric.
	 *
	 * @var array<int,string>
	 */
	private const IMPERIAL_TERRITORIES = ['US', 'LR', 'MM'];

	/**
	 * Lazily resolved {@see ICache} backing the per-reading cache.
	 *
	 * @var ICache|null
	 */
	private ?ICache $cache = null;

	/**
	 * Constructor.
	 *
	 * @param ReadingSources          $sources The app manager, container, HTTP client service and cache factory.
	 * @param WeatherSettings         $settings The app and system config.
	 * @param WeatherStore            $store The placement mapper and logger.
	 * @param ConnectionReporter|null $connectionReporter Tells integriq what a provider reading met, or
	 *                                                    nothing when absent.
	 * @param MetNoPlaceForecast|null $placeForecast A placement location's forecast without an admin
	 *                                               provider; null keeps such a location unconfigured.
	 *
	 * @spec openspec/changes/adopt-connection-registry/specs/app-connections/spec.md#requirement-req-lp-conn-003-launchpad-reports-what-its-outbound-calls-met
	 */
	public function __construct(
		private readonly ReadingSources $sources,
		private readonly WeatherSettings $settings,
		private readonly WeatherStore $store,
		private readonly ?ConnectionReporter $connectionReporter = null,
		private readonly ?MetNoPlaceForecast $placeForecast = null,
	) {
		$this->metNo    = new MetNoReading();
		$this->provider = new ProviderUrlReading(
			sources: $sources,
			settings: $settings,
			store: $store,
			connectionReporter: $connectionReporter,
			metNo: $this->metNo
		);
	}//end __construct()

	/**
	 * Resolve the weather reading for one placement, on behalf of one
	 * viewing user. Never throws — every failure path returns either a
	 * stale cached reading or the `{error: ...}` shape (REQ-WEATHER-002
	 * "upstream failure degrades gracefully").
	 *
	 * @param integer $placementId The widget placement id.
	 * @param string $userId The viewing user's UID (drives locale-derived units/language).
	 *
	 * @return array<string,mixed> `{location, tempValue, units, condition, conditionText, language, fetchedAt, stale}`,
	 *                              `{configured: false}` or `{error: string}`.
	 *
	 * @spec openspec/specs/clock-weather-widgets/spec.md
	 */
	#[\Override]
	public function resolveForPlacement(int $placementId, string $userId): array {
		try {
			$placement = $this->store->placementMapper->find(id: $placementId);
		} catch (Throwable $exception) {
			return ['error' => 'placement_not_found'];
		}

		$config = $this->readPlacementConfig(placement: $placement);

		return $this->readingFor(query: $this->queryFor(config: $config, userId: $userId));
	}//end resolveForPlacement()

	/**
	 * Which source answers this query: the viewer's own weather_status
	 * location, else the placement location, else none; and the location
	 * the reading is cached under, so viewers never share their own. A
	 * failing weather_status is an upstream failure: the fetch logs it.
	 *
	 * @param WeatherQuery $query The query.
	 *
	 * @return array{0:string,1:string} The source (a SOURCE_* constant) and its cache location.
	 *
	 * @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-weather-002-resolve-provider-fetch-and-cache
	 */
	private function sourceFor(WeatherQuery $query): array {
		$status = $this->viewerStatusLocation();
		if ($status !== null && $status !== '') {
			return [self::SOURCE_STATUS, 'status:' . $status];
		}

		if ($query->location !== '') {
			$source = match (true) {
				$this->provider->providerSetting(key: self::CONFIG_KEY_PROVIDER_URL) !== '' => self::SOURCE_PROVIDER,
				$this->placeForecast !== null => self::SOURCE_PLACE,
				default => self::SOURCE_NONE,
			};
			return [$source, $query->location];
		}

		if ($status === null) {
			return [self::SOURCE_STATUS, ''];
		}

		return [self::SOURCE_NONE, ''];
	}//end sourceFor()

	/**
	 * The viewer's weather_status location as `lat,lon`; `''` when the app
	 * is unusable or the viewer set no location; null when it failed.
	 *
	 * @return string|null The location, `''`, or null.
	 */
	private function viewerStatusLocation(): ?string {
		try {
			$service = $this->weatherStatusService();
			if ($service === null) {
				return '';
			}

			$location = $service->getLocation();
		} catch (Throwable) {
			return null;
		}

		$lat = (string)($location['lat'] ?? '');
		$lon = (string)($location['lon'] ?? '');
		if ($lat === '' || $lon === '') {
			return '';
		}

		return $lat . ',' . $lon;
	}//end viewerStatusLocation()

	/**
	 * Build the query for one placement config and viewer: the trimmed
	 * author location, the units and the forecast language.
	 *
	 * @param array<string,mixed> $config The placement config.
	 * @param string              $userId The viewing user's UID.
	 *
	 * @return WeatherQuery The query.
	 */
	private function queryFor(array $config, string $userId): WeatherQuery {
		$location = trim(string: (string)($config['location'] ?? ''));
		$override = (string)($config['unitsOverride'] ?? '');

		return new WeatherQuery(
			location: $location,
			units: $this->resolveUnits(userId: $userId, override: $override),
			language: $this->resolveLanguage(userId: $userId)
		);
	}//end queryFor()

	/**
	 * Serve the cached reading while it is fresh, otherwise fetch and
	 * cache a fresh one, falling back to the stale reading or the error
	 * shape when the upstream fails. Without a weather source it answers
	 * `{configured: false}` and fetches nothing.
	 *
	 * @param WeatherQuery $query The query.
	 *
	 * @return array<string,mixed> The public reading, `{configured: false}` or `{error: string}`.
	 */
	private function readingFor(WeatherQuery $query): array {
		[$source, $cacheLocation] = $this->sourceFor(query: $query);
		$cacheKey = $this->buildCacheKey(location: $cacheLocation, query: $query);
		$cache = $this->getCache();
		$cached = $this->readCache(cache: $cache, cacheKey: $cacheKey);
		if ($this->isCacheFresh(cached: $cached) === true) {
			return $this->publicShape(reading: $cached, stale: false);
		}

		if ($source === self::SOURCE_NONE) {
			if ($query->location !== '') {
				$this->connectionReporter?->reportWeatherNotConfigured();
			}

			return ['configured' => false];
		}

		$fresh = $this->fetchFresh(query: $query, source: $source);
		if ($fresh === null) {
			return $this->staleOrUnavailable(cached: $cached);
		}

		$fresh['fetchedAtTs'] = time();
		$cache?->set(key: $cacheKey, value: json_encode($fresh), ttl: $this->cacheTtl());

		return $this->publicShape(reading: $fresh, stale: false);
	}//end readingFor()

	/**
	 * Answer when the upstream failed: a previous reading, flagged stale,
	 * degrades gracefully rather than error (REQ-WEATHER-002).
	 *
	 * @param array<string,mixed>|null $cached The cached reading, if any.
	 *
	 * @return array<string,mixed> The stale reading or `{error: 'weather_unavailable'}`.
	 */
	private function staleOrUnavailable(?array $cached): array {
		if ($cached === null) {
			return ['error' => 'weather_unavailable'];
		}

		return $this->publicShape(reading: $cached, stale: true);
	}//end staleOrUnavailable()

	/**
	 * Whether a cached reading exists and is still inside its TTL.
	 *
	 * A negative age (clock skew, or a reading stamped in the future) is
	 * treated as stale so a bad timestamp can never pin a stale reading.
	 *
	 * @param array<string,mixed>|null $cached The cached reading, if any.
	 *
	 * @return bool True when `$cached` may be served as fresh.
	 */
	private function isCacheFresh(?array $cached): bool {
		if ($cached === null) {
			return false;
		}

		$age = (time() - (int)($cached['fetchedAtTs'] ?? 0));

		return $age >= 0 && $age < $this->cacheTtl();
	}//end isCacheFresh()

	/**
	 * Fetch a fresh reading from whichever upstream suits the placement.
	 *
	 * The viewer's own weather_status location, the admin's provider URL,
	 * or met.no for the placement location, as `sourceFor()` decided.
	 *
	 * @param WeatherQuery $query  The location (or `''`), units and language.
	 * @param string       $source A SOURCE_* constant other than SOURCE_NONE.
	 *
	 * @return array<string,mixed>|null The reading, or null when unavailable.
	 */
	private function fetchFresh(WeatherQuery $query, string $source): ?array {
		if ($source === self::SOURCE_STATUS) {
			return $this->fetchFromWeatherStatus(units: $query->units);
		}

		if ($source === self::SOURCE_PLACE) {
			return $this->fetchFromPlace(query: $query);
		}

		return $this->provider->fetch(query: $query);
	}//end fetchFresh()

	/**
	 * A reading for the placement location from met.no, labelled with the
	 * location as the author wrote it.
	 *
	 * @param WeatherQuery $query The query.
	 *
	 * @return array<string,mixed>|null The reading, or null when unavailable.
	 */
	private function fetchFromPlace(WeatherQuery $query): ?array {
		$forecast = $this->placeForecast?->forecastFor(location: $query->location);
		if ($forecast === null) {
			return null;
		}

		return $this->metNo->normalise(forecast: $forecast, context: ['locationInfo' => ['address' => $query->location], 'units' => $query->units]);
	}//end fetchFromPlace()

	/**
	 * Derive the units to use: the author's explicit override when set,
	 * otherwise metric/imperial from the viewing user's Nextcloud locale
	 * (REQ-WEATHER-003).
	 *
	 * @param string $userId The viewing user's UID.
	 * @param string $override `metric`, `imperial`, or `''` (follow locale).
	 *
	 * @return string `metric` or `imperial`.
	 */
	private function resolveUnits(string $userId, string $override): string {
		if ($override === 'metric' || $override === 'imperial') {
			return $override;
		}

		$territory = $this->localeTerritory(userId: $userId);

		if (in_array(needle: $territory, haystack: self::IMPERIAL_TERRITORIES, strict: true) === true) {
			return 'imperial';
		}

		return 'metric';
	}//end resolveUnits()

	/**
	 * The upper-cased territory part of the viewing user's locale (the
	 * system default locale when the user has none), or `''`.
	 *
	 * @param string $userId The viewing user's UID.
	 *
	 * @return string The territory code, e.g. `US`.
	 */
	private function localeTerritory(string $userId): string {
		$locale = (string)$this->settings->config->getUserValue(userId: $userId, appName: 'core', key: 'locale', default: '');
		if ($locale === '') {
			$locale = (string)$this->settings->config->getSystemValue(key: 'default_locale', default: 'en');
		}

		$parts = preg_split(pattern: '/[_-]/', subject: $locale);
		if ($parts === false) {
			$parts = [];
		}

		return strtoupper(string: (string)($parts[1] ?? ''));
	}//end localeTerritory()

	/**
	 * Derive the forecast language from the viewing user's Nextcloud
	 * language preference (REQ-WEATHER-003), falling back to the system
	 * default, then `en`.
	 *
	 * @param string $userId The viewing user's UID.
	 *
	 * @return string A two-letter (or `xx_YY`) language code.
	 */
	private function resolveLanguage(string $userId): string {
		$lang = (string)$this->settings->config->getUserValue(userId: $userId, appName: 'core', key: 'lang', default: '');
		if ($lang === '') {
			$lang = (string)$this->settings->config->getSystemValue(key: 'default_language', default: 'en');
		}

		if ($lang !== '') {
			return $lang;
		}

		return 'en';
	}//end resolveLanguage()

	/**
	 * Attempt to resolve a reading via the `weather_status` app's own
	 * forecast service (REQ-WEATHER-002 "reuse weather_status when
	 * present"). Returns `null` — never throws — when the app is
	 * disabled, its service cannot be resolved, or the forecast call
	 * fails or is empty, so the caller falls through to the provider-URL
	 * path.
	 *
	 * @param string $units `metric` or `imperial` — met.no returns Celsius;
	 *                      converted to Fahrenheit when `imperial`.
	 *
	 * @return array<string,mixed>|null `{location, tempValue, units, condition, conditionText, language}` or `null`.
	 */
	private function fetchFromWeatherStatus(string $units): ?array {
		try {
			$service = $this->weatherStatusService();
			$forecast = $this->usableForecastOf(service: $service);
			if ($service === null || $forecast === null) {
				return null;
			}

			$locationInfo = $service->getLocation();
		} catch (Throwable $exception) {
			$this->logWeatherStatusFailure(exception: $exception);
			return null;
		}

		return $this->metNo->normalise(forecast: $forecast, context: ['locationInfo' => $locationInfo, 'units' => $units]);
	}//end fetchFromWeatherStatus()

	/**
	 * The weather_status forecast service, when the app is enabled, its
	 * service resolves and it offers both `getForecast()` and
	 * `getLocation()`.
	 *
	 * @return object|null The service, or null when it cannot be used.
	 */
	private function weatherStatusService(): ?object {
		if ($this->sources->appManager->isEnabledForUser(appId: 'weather_status') === false) {
			return null;
		}

		if ($this->sources->container->has(id: self::WEATHER_STATUS_SERVICE_CLASS) === false) {
			return null;
		}

		$service = $this->sources->container->get(id: self::WEATHER_STATUS_SERVICE_CLASS);
		if ($this->offersForecast(service: $service) === false) {
			return null;
		}

		return $service;
	}//end weatherStatusService()

	/**
	 * Whether a resolved weather_status service offers both
	 * `getForecast()` and `getLocation()`.
	 *
	 * @param mixed $service The resolved service.
	 *
	 * @return bool True when both methods exist.
	 */
	private function offersForecast(mixed $service): bool {
		return method_exists(object_or_class: $service, method: 'getForecast') === true
			&& method_exists(object_or_class: $service, method: 'getLocation') === true;
	}//end offersForecast()

	/**
	 * The service's forecast when it is a non-empty list without an
	 * `error` key; null when there is no service or the answer is unusable.
	 *
	 * @param object|null $service The weather_status service, if usable.
	 *
	 * @return array<int|string,mixed>|null The forecast, or null.
	 */
	private function usableForecastOf(?object $service): ?array {
		if ($service === null) {
			return null;
		}

		$forecast = $service->getForecast();
		if ($this->isUsableForecast(forecast: $forecast) === false) {
			return null;
		}

		return $forecast;
	}//end usableForecastOf()

	/**
	 * Whether a weather_status forecast answer is a non-empty list without
	 * an `error` key.
	 *
	 * @param mixed $forecast The `getForecast()` answer.
	 *
	 * @return bool True when the forecast can be normalised.
	 */
	private function isUsableForecast(mixed $forecast): bool {
		return is_array(value: $forecast) === true && $forecast !== [] && isset($forecast['error']) === false;
	}//end isUsableForecast()

	/**
	 * Log that weather_status could not be used, so the provider path is
	 * tried next.
	 *
	 * @param Throwable $exception What went wrong.
	 *
	 * @return void
	 */
	private function logWeatherStatusFailure(Throwable $exception): void {
		$this->store->logger->info(
			message: 'WeatherService: weather_status provider unavailable, falling back',
			context: ['app' => Application::APP_ID, 'exception' => $exception->getMessage()]
		);
	}//end logWeatherStatusFailure()

	/**
	 * Build the reading cache key — location + units + language, per
	 * REQ-WEATHER-002 ("cached ... for the same location + units +
	 * language").
	 *
	 * @param string       $location The source's location: the placement location, or the viewer's
	 *                               `status:lat,lon`.
	 * @param WeatherQuery $query    The units and language.
	 *
	 * @return string The cache key.
	 */
	private function buildCacheKey(string $location, WeatherQuery $query): string {
		return 'reading_' . hash(algo: 'sha256', data: strtolower(string: $location) . '|' . $query->units . '|' . $query->language);
	}//end buildCacheKey()

	/**
	 * Shape an internal reading array (which also carries the internal
	 * `fetchedAtTs` unix timestamp) into the public response contract
	 * (REQ-WEATHER-001): `{location, tempValue, units, condition,
	 * conditionText, language, fetchedAt, stale}`. NEVER includes the
	 * provider API key or URL.
	 *
	 * @param array<string,mixed> $reading The internal reading.
	 * @param boolean $stale Whether this is a stale (cache-expired-but-served) reading.
	 *
	 * @return array<string,mixed>
	 */
	private function publicShape(array $reading, bool $stale): array {
		$fetchedAtTs = (int)($reading['fetchedAtTs'] ?? time());

		return [
			'location' => (string)($reading['location'] ?? ''),
			'tempValue' => (float)($reading['tempValue'] ?? 0),
			'units' => (string)($reading['units'] ?? 'metric'),
			'condition' => (string)($reading['condition'] ?? 'unknown'),
			'conditionText' => (string)($reading['conditionText'] ?? ''),
			'language' => (string)($reading['language'] ?? 'en'),
			'fetchedAt' => (new DateTime('@' . $fetchedAtTs))->format(format: DATE_ATOM),
			'stale' => $stale,
		];
	}//end publicShape()

	/**
	 * Lazily resolve the distributed cache. Returns `null` when the cache
	 * subsystem is unavailable (e.g. unit tests with a stub factory).
	 *
	 * @return ICache|null
	 */
	private function getCache(): ?ICache {
		if ($this->cache !== null) {
			return $this->cache;
		}

		try {
			$this->cache = $this->sources->cacheFactory->createDistributed(prefix: 'launchpad_weather_');
		} catch (Throwable $exception) {
			$this->store->logger->info(
				message: 'WeatherService: cache subsystem unavailable, falling back to direct fetch',
				context: ['app' => Application::APP_ID, 'exception' => $exception->getMessage()]
			);
			$this->cache = null;
		}

		return $this->cache;
	}//end getCache()

	/**
	 * Resolve the configured cache TTL in seconds, clamped to a sane
	 * positive minimum.
	 *
	 * @return integer The TTL in seconds.
	 */
	private function cacheTtl(): int {
		$ttl = $this->settings->appConfig->getValueInt(
			app: Application::APP_ID,
			key: self::CONFIG_KEY_CACHE_TTL,
			default: self::DEFAULT_CACHE_TTL
		);

		if ($ttl > 0) {
			return $ttl;
		}

		return self::DEFAULT_CACHE_TTL;
	}//end cacheTtl()
}//end class

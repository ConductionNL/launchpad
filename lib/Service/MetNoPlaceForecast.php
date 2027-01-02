<?php

/**
 * MetNoPlaceForecast
 *
 * The forecast for a place name, from the same free sources Nextcloud's
 * `weather_status` app uses: OpenStreetMap Nominatim turns the name into
 * coordinates and met.no answers the forecast for them. No admin provider
 * URL or API key is needed, so a weather widget with a location works on
 * an instance where nobody set up a provider.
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
 *
 * @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-weather-002-resolve-provider-fetch-and-cache
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\AppInfo\Application;
use OCP\Http\Client\IClientService;
use OCP\ICache;
use OCP\ICacheFactory;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Geocodes a place name and fetches its met.no forecast.
 *
 * @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-weather-002-resolve-provider-fetch-and-cache
 */
class MetNoPlaceForecast {
	/**
	 * Nominatim search, the geocoder weather_status uses.
	 *
	 * @var string
	 */
	public const GEOCODE_URL = 'https://nominatim.openstreetmap.org/search';

	/**
	 * Met.no compact forecast, weather_status's upstream.
	 *
	 * @var string
	 */
	public const FORECAST_URL = 'https://api.met.no/weatherapi/locationforecast/2.0/compact';

	/**
	 * Both services ask clients to identify themselves.
	 *
	 * @var string
	 */
	public const USER_AGENT = 'NextcloudLaunchpad conduction.nl';

	/**
	 * A place's coordinates hardly change: cache them for 30 days.
	 *
	 * @var integer
	 */
	public const GEOCODE_TTL = 2592000;

	/**
	 * A name Nominatim did not find is asked again after a day.
	 *
	 * @var integer
	 */
	public const MISS_TTL = 86400;

	/**
	 * The distributed cache, resolved once.
	 *
	 * @var ICache|null
	 */
	private ?ICache $cache = null;

	/**
	 * Whether the cache was resolved already.
	 *
	 * @var boolean
	 */
	private bool $cacheResolved = false;

	/**
	 * Constructor.
	 *
	 * @param IClientService  $clientService The HTTP client service.
	 * @param ICacheFactory   $cacheFactory  The cache factory.
	 * @param LoggerInterface $logger        The logger.
	 */
	public function __construct(
		private readonly IClientService $clientService,
		private readonly ICacheFactory $cacheFactory,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The met.no timeseries for a place name, or null when the name is not
	 * found or either service fails. Never throws.
	 *
	 * @param string $location The place name, e.g. `Amsterdam`.
	 *
	 * @return array<int|string,mixed>|null The timeseries, newest first, or null.
	 *
	 * @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-weather-002-resolve-provider-fetch-and-cache
	 */
	public function forecastFor(string $location): ?array {
		$coordinates = $this->coordinatesOf(location: $location);
		if ($coordinates === null) {
			return null;
		}

		$answer = $this->getJson(
			url: self::FORECAST_URL . '?' . http_build_query(
				data: [
					'lat' => number_format(num: $coordinates[0], decimals: 2, decimal_separator: '.', thousands_separator: ''),
					'lon' => number_format(num: $coordinates[1], decimals: 2, decimal_separator: '.', thousands_separator: ''),
				]
			)
		);

		$timeseries = ($answer['properties']['timeseries'] ?? null);
		if (is_array(value: $timeseries) === false || $timeseries === []) {
			return null;
		}

		return $timeseries;
	}//end forecastFor()

	/**
	 * The latitude and longitude of a place name, cached; null when
	 * Nominatim has no match or cannot be reached.
	 *
	 * @param string $location The place name.
	 *
	 * @return array{0:float,1:float}|null The coordinates, or null.
	 */
	private function coordinatesOf(string $location): ?array {
		$key = 'geocode_' . hash(algo: 'sha256', data: strtolower(string: trim(string: $location)));
		$cached = $this->cache()?->get(key: $key);
		if (is_string(value: $cached) === true) {
			return $this->parseCoordinates(value: $cached);
		}

		$results = $this->getJson(
			url: self::GEOCODE_URL . '?' . http_build_query(data: ['q' => $location, 'format' => 'json', 'limit' => '1'])
		);
		if ($results === null) {
			// An unreachable geocoder is not a miss: ask again next time.
			return null;
		}

		$first = ($results[0] ?? []);
		$value = '';
		if (is_array(value: $first) === true
			&& is_numeric(value: ($first['lat'] ?? null)) === true
			&& is_numeric(value: ($first['lon'] ?? null)) === true
		) {
			$value = (string) $first['lat'] . ',' . (string) $first['lon'];
		}

		$ttl = self::MISS_TTL;
		if ($value !== '') {
			$ttl = self::GEOCODE_TTL;
		}

		$this->cache()?->set(key: $key, value: $value, ttl: $ttl);

		return $this->parseCoordinates(value: $value);
	}//end coordinatesOf()

	/**
	 * Parse a cached `lat,lon` pair; `''` (a cached miss) is null.
	 *
	 * @param string $value The cached value.
	 *
	 * @return array{0:float,1:float}|null The coordinates, or null.
	 */
	private function parseCoordinates(string $value): ?array {
		$parts = explode(separator: ',', string: $value);
		if (count(value: $parts) !== 2 || is_numeric(value: $parts[0]) === false || is_numeric(value: $parts[1]) === false) {
			return null;
		}

		return [(float)$parts[0], (float)$parts[1]];
	}//end parseCoordinates()

	/**
	 * GET a URL and decode its JSON body; null on a transport failure, a
	 * non-2xx status or a body that is not a JSON object or list.
	 *
	 * @param string $url The URL.
	 *
	 * @return array<int|string,mixed>|null The decoded body, or null.
	 */
	private function getJson(string $url): ?array {
		try {
			$response = $this->clientService->newClient()->get(
				uri: $url,
				options: [
					'headers'         => ['User-Agent' => self::USER_AGENT],
					'connect_timeout' => ProviderUrlReading::CONNECT_TIMEOUT,
					'timeout'         => ProviderUrlReading::REQUEST_TIMEOUT,
					'http_errors'     => false,
					'allow_redirects' => false,
				]
			);
		} catch (Throwable $exception) {
			$this->logger->info(
				message: 'MetNoPlaceForecast: request failed',
				context: ['app' => Application::APP_ID, 'exception' => $exception->getMessage()]
			);
			return null;
		}

		$status = (int)$response->getStatusCode();
		if ($status < 200 || $status >= 300) {
			return null;
		}

		$decoded = json_decode(json: (string)$response->getBody(), associative: true);
		if (is_array(value: $decoded) === false) {
			return null;
		}

		return $decoded;
	}//end getJson()

	/**
	 * The distributed cache, or null when the cache subsystem is unavailable.
	 *
	 * @return ICache|null The cache.
	 */
	private function cache(): ?ICache {
		if ($this->cacheResolved === true) {
			return $this->cache;
		}

		$this->cacheResolved = true;
		try {
			$this->cache = $this->cacheFactory->createDistributed(prefix: 'launchpad_weather_place_');
		} catch (Throwable) {
			$this->cache = null;
		}

		return $this->cache;
	}//end cache()
}//end class

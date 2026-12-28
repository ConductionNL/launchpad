<?php

/**
 * ProviderUrlReading
 *
 * Fetches a weather reading from the admin-configured provider URL, with the
 * server-held API key, and normalises its payload (REQ-WEATHER-001).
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
use OCP\Http\Client\IResponse;
use Throwable;

/**
 * The reading from the admin-configured provider URL.
 *
 * Split out of WeatherService so that class stays within phpmd's method count.
 *
 * @spec openspec/specs/clock-weather-widgets/spec.md
 */
class ProviderUrlReading {

	/**
	 * App config key of the provider URL template.
	 *
	 * @var string
	 */
	public const CONFIG_KEY_PROVIDER_URL = 'weather_provider_url';

	/**
	 * App config key of the provider's server-held API key.
	 *
	 * @var string
	 */
	public const CONFIG_KEY_PROVIDER_API_KEY = 'weather_provider_api_key';

	/**
	 * HTTP connect timeout in seconds for the fallback provider fetch.
	 *
	 * @var integer
	 */
	public const CONNECT_TIMEOUT = 10;

	/**
	 * HTTP total request timeout in seconds for the fallback provider
	 * fetch.
	 *
	 * @var integer
	 */
	public const REQUEST_TIMEOUT = 15;

	/**
	 * OpenWeatherMap-family `weather[0].main` values mapped to our
	 * normalised `condition` codes (the common default shape for the
	 * configurable-provider-URL fallback).
	 *
	 * @var array<string,string>
	 */
	private const OWM_CONDITION_MAP = [
		'clear' => 'clear',
		'clouds' => 'cloudy',
		'mist' => 'fog',
		'fog' => 'fog',
		'haze' => 'fog',
		'drizzle' => 'rain',
		'rain' => 'rain',
		'snow' => 'snow',
		'thunderstorm' => 'thunderstorm',
		'tornado' => 'windy',
		'squall' => 'windy',
	];


	/**
	 * Labels and condition text shared with the met.no path (stateless).
	 *
	 * @var MetNoReading
	 */
	private readonly MetNoReading $metNo;

	/**
	 * Build the provider reading.
	 *
	 * @param ReadingSources          $sources            The HTTP client service among others.
	 * @param WeatherSettings         $settings           The app config.
	 * @param WeatherStore            $store              The logger.
	 * @param ConnectionReporter|null $connectionReporter Tells integriq what a provider reading met, or nothing.
	 */
	public function __construct(
		private readonly ReadingSources $sources,
		private readonly WeatherSettings $settings,
		private readonly WeatherStore $store,
		private readonly ?ConnectionReporter $connectionReporter,
	) {
		$this->metNo = new MetNoReading();
	}//end __construct()

	/**
	 * Fetch from the admin-configured fallback provider URL
	 * (REQ-WEATHER-002 "Fallback to configurable provider URL"). Returns
	 * `null` — never throws — on any failure: no template configured,
	 * invalid scheme, transport error, non-2xx, or unparseable body.
	 *
	 * What the fetch met is reported to integriq's connection registry, at
	 * most once an hour while it stays the same (adopt-connection-registry).
	 * The report never changes the reading.
	 *
	 * @param WeatherQuery $query The author-configured location, units and language.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/changes/adopt-connection-registry/specs/app-connections/spec.md#requirement-req-lp-conn-003-launchpad-reports-what-its-outbound-calls-met
	 */
	public function fetch(WeatherQuery $query): ?array {
		$url = $this->providerUrl(query: $query);
		if ($url === null) {
			return null;
		}

		$response = $this->sendProviderRequest(url: $url);
		if ($response === null) {
			return null;
		}

		return $this->readProviderResponse(response: $response, call: new WeatherProviderCall(url: $url, query: $query));
	}//end fetch()

	/**
	 * The provider URL for a query: the configured template with the
	 * location, API key, units and language filled in. Null, reported,
	 * when no template is configured or the URL is not http(s).
	 *
	 * @param WeatherQuery $query The query.
	 *
	 * @return string|null The URL, or null when there is none to call.
	 */
	private function providerUrl(WeatherQuery $query): ?string {
		$template = $this->providerSetting(key: self::CONFIG_KEY_PROVIDER_URL);
		if ($template === '') {
			$this->connectionReporter?->reportWeatherNotConfigured();
			return null;
		}

		$url = $this->expandProviderTemplate(template: $template, query: $query);
		if ($this->rejectsScheme(url: $url) === true) {
			return null;
		}

		return $url;
	}//end providerUrl()

	/**
	 * Read one provider setting from the app config, `''` when unset.
	 *
	 * @param string $key The config key.
	 *
	 * @return string The value.
	 *
	 * @spec openspec/specs/clock-weather-widgets/spec.md
	 */
	public function providerSetting(string $key): string {
		return $this->settings->appConfig->getValueString(
			app: Application::APP_ID,
			key: $key,
			default: ''
		);
	}//end providerSetting()

	/**
	 * Fill the provider template's `{location}`, `{apiKey}`, `{units}` and
	 * `{lang}` placeholders.
	 *
	 * @param string       $template The configured template.
	 * @param WeatherQuery $query    The query.
	 *
	 * @return string The URL.
	 */
	private function expandProviderTemplate(string $template, WeatherQuery $query): string {
		$apiKey = $this->providerSetting(key: self::CONFIG_KEY_PROVIDER_API_KEY);

		return str_replace(
			search: ['{location}', '{apiKey}', '{units}', '{lang}'],
			replace: [rawurlencode(string: $query->location), rawurlencode(string: $apiKey), $query->units, $query->language],
			subject: $template
		);
	}//end expandProviderTemplate()

	/**
	 * Whether a provider URL is refused for not being http(s); a refusal
	 * is logged and reported.
	 *
	 * @param string $url The expanded provider URL.
	 *
	 * @return bool True when the URL must not be called.
	 */
	private function rejectsScheme(string $url): bool {
		$scheme = strtolower(string: (string)parse_url(url: $url, component: PHP_URL_SCHEME));
		if (in_array(needle: $scheme, haystack: ['http', 'https'], strict: true) === true) {
			return false;
		}

		$this->store->logger->warning(
			message: 'WeatherService: provider URL has an invalid scheme, rejecting',
			context: ['app' => Application::APP_ID]
		);
		$this->connectionReporter?->reportWeatherInvalidUrl();

		return true;
	}//end rejectsScheme()

	/**
	 * Send the provider GET; a transport failure is logged, reported
	 * without a status and answered with null.
	 *
	 * @param string $url The provider URL.
	 *
	 * @return IResponse|null The response, or null when the call failed.
	 */
	private function sendProviderRequest(string $url): ?IResponse {
		try {
			$client = $this->sources->clientService->newClient();
			return (new NoRedirectGet(connectTimeout: self::CONNECT_TIMEOUT, timeout: self::REQUEST_TIMEOUT))
				->send(client: $client, url: $url);
		} catch (Throwable $exception) {
			$this->store->logger->info(
				message: 'WeatherService: provider fetch failed',
				context: ['app' => Application::APP_ID, 'exception' => $exception->getMessage()]
			);
			$this->connectionReporter?->reportCall(key: ConnectionReporter::KEY_WEATHER, url: $url, httpStatus: null);
			return null;
		}
	}//end sendProviderRequest()

	/**
	 * Turn a provider response into a reading, reporting what the call
	 * met: a non-2xx status, an unreadable body, or the successful call.
	 *
	 * @param IResponse           $response The provider response.
	 * @param WeatherProviderCall $call     The URL and query of the call.
	 *
	 * @return array<string,mixed>|null The reading, or null.
	 */
	private function readProviderResponse(IResponse $response, WeatherProviderCall $call): ?array {
		$status = (int)$response->getStatusCode();
		if ($status < 200 || $status >= 300) {
			$this->connectionReporter?->reportCall(key: ConnectionReporter::KEY_WEATHER, url: $call->url, httpStatus: $status);
			return null;
		}

		$reading = $this->readProviderBody(body: (string)$response->getBody(), query: $call->query);
		if ($reading === null) {
			$this->connectionReporter?->reportWeatherUnreadable(url: $call->url);
			return null;
		}

		$this->connectionReporter?->reportCall(key: ConnectionReporter::KEY_WEATHER, url: $call->url, httpStatus: $status);

		return $reading;
	}//end readProviderResponse()

	/**
	 * Decode a provider body and normalise it, null when it is not a JSON
	 * object or carries no usable temperature.
	 *
	 * @param string       $body  The response body.
	 * @param WeatherQuery $query The query.
	 *
	 * @return array<string,mixed>|null The reading, or null.
	 */
	private function readProviderBody(string $body, WeatherQuery $query): ?array {
		$decoded = json_decode(json: $body, associative: true);
		if (is_array(value: $decoded) === false) {
			return null;
		}

		return $this->normaliseProviderPayload(payload: $decoded, query: $query);
	}//end readProviderBody()

	/**
	 * Normalise an OpenWeatherMap-family JSON payload (the common default
	 * shape for the configurable-provider fallback) into our reading
	 * shape. Returns `null` when the payload carries no usable
	 * temperature field.
	 *
	 * @param array<string,mixed> $payload The decoded JSON body.
	 * @param WeatherQuery        $query   The configured location (label fallback), units and language.
	 *
	 * @return array<string,mixed>|null
	 */
	private function normaliseProviderPayload(array $payload, WeatherQuery $query): ?array {
		if (is_numeric(value: $this->providerTemperature(payload: $payload)) === false) {
			return null;
		}

		return $this->providerReading(payload: $payload, query: $query);
	}//end normaliseProviderPayload()

	/**
	 * The temperature field of a provider payload: `main.temp`, else `temp`.
	 *
	 * @param array<string,mixed> $payload The decoded JSON body.
	 *
	 * @return mixed The raw temperature, or null.
	 */
	private function providerTemperature(array $payload): mixed {
		return ($payload['main']['temp'] ?? ($payload['temp'] ?? null));
	}//end providerTemperature()

	/**
	 * Build the reading of a provider payload that carries a temperature.
	 *
	 * @param array<string,mixed> $payload The decoded JSON body.
	 * @param WeatherQuery        $query   The query.
	 *
	 * @return array<string,mixed> The reading.
	 */
	private function providerReading(array $payload, WeatherQuery $query): array {
		$weather0 = $this->firstWeatherEntry(payload: $payload);
		$condition = self::OWM_CONDITION_MAP[strtolower(string: (string)($weather0['main'] ?? ''))] ?? 'unknown';

		return [
			'location' => $this->metNo->labelOr(label: (string)($payload['name'] ?? ''), fallback: $query->location),
			'tempValue' => (float)$this->providerTemperature(payload: $payload),
			'units' => $query->units,
			'condition' => $condition,
			'conditionText' => $this->providerConditionText(description: (string)($weather0['description'] ?? ''), condition: $condition),
			'language' => $query->language,
		];
	}//end providerReading()

	/**
	 * The first `weather` entry of a provider payload, `[]` when it has none.
	 *
	 * @param array<string,mixed> $payload The decoded JSON body.
	 *
	 * @return array<string,mixed> The entry.
	 */
	private function firstWeatherEntry(array $payload): array {
		$weather0 = ($payload['weather'][0] ?? null);
		if (is_array(value: $weather0) === false) {
			return [];
		}

		return $weather0;
	}//end firstWeatherEntry()

	/**
	 * The provider's own description, sentence-cased, or the English
	 * fallback for the condition when it gave none.
	 *
	 * @param string $description The provider description, or `''`.
	 * @param string $condition   The normalised condition code.
	 *
	 * @return string The condition text.
	 */
	private function providerConditionText(string $description, string $condition): string {
		if ($description !== '') {
			return ucfirst(string: $description);
		}

		return $this->metNo->humaniseCondition(code: $condition);
	}//end providerConditionText()
}//end class

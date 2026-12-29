<?php

/**
 * MetNoReading
 *
 * Normalises a met.no compact-format forecast, as Nextcloud's weather_status app
 * returns it, into launchpad's weather reading shape (REQ-WEATHER-001).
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

/**
 * A met.no forecast (weather_status's compact timeseries) as a weather reading.
 *
 * Split out of WeatherService so that class stays within phpmd's method count.
 *
 * @spec openspec/specs/clock-weather-widgets/spec.md
 */
class MetNoReading {

	/**
	 * Met.no `symbol_code` prefixes (weather_status's upstream) mapped to
	 * our normalised `condition` codes. Suffixes like `_day`/`_night`/
	 * `_polartwilight` are stripped before lookup.
	 *
	 * @var array<string,string>
	 */
	private const METNO_CONDITION_MAP = [
		'clearsky' => 'clear',
		'fair' => 'clear',
		'partlycloudy' => 'partly-cloudy',
		'cloudy' => 'cloudy',
		'fog' => 'fog',
		'lightrain' => 'rain',
		'rain' => 'rain',
		'lightrainshowers' => 'rain',
		'rainshowers' => 'rain',
		'heavyrain' => 'heavy-rain',
		'heavyrainshowers' => 'heavy-rain',
		'lightsnow' => 'snow',
		'snow' => 'snow',
		'snowshowers' => 'snow',
		'heavysnow' => 'snow',
		'sleet' => 'snow',
		'thunder' => 'thunderstorm',
		'rainandthunder' => 'thunderstorm',
		'sleetandthunder' => 'thunderstorm',
	];

	/**
	 * Normalise met.no's compact-format timeseries (weather_status's
	 * `getForecast()` return shape) into our reading shape, using the
	 * nearest ("current") timeseries entry.
	 *
	 * @param array<int,mixed> $forecast The timeseries list.
	 * @param array{locationInfo: array<string,mixed>, units: string} $context The `locationInfo` is weather_status's
	 *        `getLocation()` result; `units` is `metric` or `imperial`.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/specs/clock-weather-widgets/spec.md
	 */
	public function normalise(array $forecast, array $context): ?array {
		if ($this->metNoInstantDetails(current: ($forecast[0] ?? null)) === null) {
			return null;
		}

		return $this->readingOf(forecast: $forecast, context: $context);
	}//end normalise()

	/**
	 * The reading of a timeseries whose first entry carries usable details.
	 *
	 * @param array<int,mixed> $forecast The timeseries list.
	 * @param array{locationInfo: array<string,mixed>, units: string} $context The location and the units.
	 *
	 * @return array<string,mixed> The reading.
	 */
	private function readingOf(array $forecast, array $context): array {
		$details   = $this->metNoInstantDetails(current: $forecast[0]);
		$units     = $context['units'];
		$condition = $this->mapMetNoSymbol(symbolCode: $this->metNoSymbolCode(current: $forecast[0]));

		return [
			'location' => $this->labelOr(label: (string)($context['locationInfo']['address'] ?? ''), fallback: 'Current location'),
			'tempValue' => $this->celsiusIn(celsius: (float)$details['air_temperature'], units: $units),
			'units' => $units,
			'condition' => $condition,
			'conditionText' => $this->humaniseCondition(code: $condition),
			// Met.no/weather_status carries no per-language forecast text —
			// the humanised fallback above is always English (REQ-WEATHER-003
			// "English MUST be the fallback when the provider has no
			// localisation"). `language` still reports what was requested so
			// the frontend never re-guesses.
			'language' => 'en',
		];
	}//end readingOf()

	/**
	 * The instant details of a met.no timeseries entry, when the entry is
	 * an array whose details carry an air temperature.
	 *
	 * @param mixed $current The timeseries entry.
	 *
	 * @return array<string,mixed>|null The details, or null when unusable.
	 */
	private function metNoInstantDetails(mixed $current): ?array {
		if (is_array(value: $current) === false) {
			return null;
		}

		$details = ($current['data']['instant']['details'] ?? null);
		if (is_array(value: $details) === false || isset($details['air_temperature']) === false) {
			return null;
		}

		return $details;
	}//end metNoInstantDetails()

	/**
	 * The next-hour symbol code of a met.no timeseries entry, falling back
	 * to the next-six-hours one, then `''`.
	 *
	 * @param array<string,mixed> $current The timeseries entry.
	 *
	 * @return string The raw symbol code.
	 */
	private function metNoSymbolCode(array $current): string {
		return (string)(
			$current['data']['next_1_hours']['summary']['symbol_code'] ?? $current['data']['next_6_hours']['summary']['symbol_code'] ?? ''
		);
	}//end metNoSymbolCode()

	/**
	 * A Celsius temperature in the requested units.
	 *
	 * @param float  $celsius The temperature in Celsius.
	 * @param string $units   `metric` or `imperial`.
	 *
	 * @return float Celsius, or Fahrenheit when `imperial`.
	 */
	private function celsiusIn(float $celsius, string $units): float {
		if ($units === 'imperial') {
			return (($celsius * 9.0 / 5.0) + 32.0);
		}

		return $celsius;
	}//end celsiusIn()

	/**
	 * A location label, or the fallback when it is empty.
	 *
	 * @param string $label    The label the upstream gave.
	 * @param string $fallback The label to use when it gave none.
	 *
	 * @return string The label to show.
	 *
	 * @spec openspec/specs/clock-weather-widgets/spec.md
	 */
	public function labelOr(string $label, string $fallback): string {
		if ($label === '') {
			return $fallback;
		}

		return $label;
	}//end labelOr()

	/**
	 * Map a met.no `symbol_code` (e.g. `partlycloudy_day`) to our
	 * normalised condition code, stripping the day/night/twilight suffix
	 * before lookup.
	 *
	 * @param string $symbolCode The raw symbol code.
	 *
	 * @return string One of `self::METNO_CONDITION_MAP`'s values, or `unknown`.
	 */
	private function mapMetNoSymbol(string $symbolCode): string {
		$prefix = preg_replace(pattern: '/_(day|night|polartwilight)$/', replacement: '', subject: $symbolCode);
		return self::METNO_CONDITION_MAP[$prefix] ?? 'unknown';
	}//end mapMetNoSymbol()

	/**
	 * Title-cased English fallback description for a condition code, used
	 * when a provider carries no localised description string
	 * (REQ-WEATHER-003 "English MUST be the fallback").
	 *
	 * @param string $code One of the normalised condition codes.
	 *
	 * @return string A human-readable English label.
	 *
	 * @spec openspec/specs/clock-weather-widgets/spec.md
	 */
	public function humaniseCondition(string $code): string {
		if ($code === 'unknown' || $code === '') {
			return 'Unknown conditions';
		}

		return ucwords(string: str_replace(search: '-', replace: ' ', subject: $code));
	}//end humaniseCondition()
}//end class

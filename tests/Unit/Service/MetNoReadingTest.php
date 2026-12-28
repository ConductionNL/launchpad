<?php

/**
 * MetNoReading test
 *
 * A met.no compact forecast becomes a weather reading: the first entry's
 * temperature in the asked units, its symbol mapped to a condition, and the
 * location label with its fallback.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\MetNoReading;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\LaunchPad\Service\MetNoReading
 */
class MetNoReadingTest extends TestCase {

	/**
	 * One met.no timeseries entry.
	 *
	 * @param float  $celsius The air temperature.
	 * @param string $symbol  The next hour's symbol code.
	 *
	 * @return array<string, mixed>
	 */
	private function entry(float $celsius, string $symbol): array {
		return ['data' => ['instant' => ['details' => ['air_temperature' => $celsius]], 'next_1_hours' => ['summary' => ['symbol_code' => $symbol]]]];
	}

	public function testTheFirstEntryBecomesAReading(): void {
		$reading = (new MetNoReading())->normalise(forecast: [$this->entry(12.5, 'partlycloudy_day'), $this->entry(3.0, 'fog')], context: ['locationInfo' => ['address' => 'Amsterdam'], 'units' => 'metric']);

		$this->assertSame(
			['location' => 'Amsterdam', 'tempValue' => 12.5, 'units' => 'metric', 'condition' => 'partly-cloudy', 'conditionText' => 'Partly Cloudy', 'language' => 'en'],
			$reading
		);
	}

	public function testImperialConvertsAndAMissingAddressReadsCurrentLocation(): void {
		$reading = (new MetNoReading())->normalise(forecast: [$this->entry(10.0, 'clearsky_night')], context: ['locationInfo' => [], 'units' => 'imperial']);

		$this->assertSame(50.0, $reading['tempValue']);
		$this->assertSame('Current location', $reading['location']);
		$this->assertSame('clear', $reading['condition']);
	}

	public function testTheSixHourSymbolIsUsedWhenTheHourHasNone(): void {
		$entry = ['data' => ['instant' => ['details' => ['air_temperature' => 1.0]], 'next_6_hours' => ['summary' => ['symbol_code' => 'cloudy']]]];

		$this->assertSame('cloudy', (new MetNoReading())->normalise(forecast: [$entry], context: ['locationInfo' => [], 'units' => 'metric'])['condition']);
	}

	public function testAnUnknownSymbolReadsUnknownConditions(): void {
		$reading = (new MetNoReading())->normalise(forecast: [$this->entry(1.0, 'meteorshower')], context: ['locationInfo' => [], 'units' => 'metric']);

		$this->assertSame('unknown', $reading['condition']);
		$this->assertSame('Unknown conditions', $reading['conditionText']);
	}

	public function testAForecastWithoutATemperatureIsNoReading(): void {
		$reading = new MetNoReading();

		$this->assertNull($reading->normalise(forecast: [], context: ['locationInfo' => [], 'units' => 'metric']));
		$this->assertNull($reading->normalise(forecast: [['data' => ['instant' => ['details' => []]]]], context: ['locationInfo' => [], 'units' => 'metric']));
	}

	public function testLabelOrFallsBackOnlyWhenEmpty(): void {
		$reading = new MetNoReading();

		$this->assertSame('Utrecht', $reading->labelOr(label: 'Utrecht', fallback: 'x'));
		$this->assertSame('x', $reading->labelOr(label: '', fallback: 'x'));
	}
}

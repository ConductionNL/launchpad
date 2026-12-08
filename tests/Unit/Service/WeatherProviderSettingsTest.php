<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-weather-002-resolve-provider-fetch-and-cache
 */

declare(strict_types=1);

namespace Unit\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Service\WeatherProviderSettings;
use OCA\LaunchPad\Service\WeatherService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * The weather provider an admin sets on the admin page (#3790).
 */
class WeatherProviderSettingsTest extends TestCase {

	/** @var array<string, array{value: string, sensitive: bool}> */
	private array $stored = [];

	private function settings(): WeatherProviderSettings {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default=''): string => $this->stored[$key]['value'] ?? $default
		);
		$config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value, bool $lazy=false, bool $sensitive=false): bool {
				$this->stored[$key] = ['value' => $value, 'sensitive' => $sensitive];
				return true;
			}
		);
		return new WeatherProviderSettings($config);
	}

	public function testTheKeyIsReportedAsABooleanNeverAsAValue(): void {
		$this->stored[WeatherService::CONFIG_KEY_PROVIDER_URL]     = ['value' => 'https://weather.example/{location}', 'sensitive' => false];
		$this->stored[WeatherService::CONFIG_KEY_PROVIDER_API_KEY] = ['value' => 'secret', 'sensitive' => true];

		$this->assertSame(['providerUrl' => 'https://weather.example/{location}', 'apiKeyConfigured' => true], $this->settings()->get());
	}

	public function testUnsetReadsEmpty(): void {
		$this->assertSame(['providerUrl' => '', 'apiKeyConfigured' => false], $this->settings()->get());
	}

	public function testTheKeyIsStoredAsSensitiveAndTheUrlTrimmed(): void {
		$this->settings()->update(providerUrl: ' https://weather.example/?q={location}&key={apiKey} ', apiKey: ' secret ');

		$this->assertSame('https://weather.example/?q={location}&key={apiKey}', $this->stored[WeatherService::CONFIG_KEY_PROVIDER_URL]['value']);
		$this->assertSame(['value' => 'secret', 'sensitive' => true], $this->stored[WeatherService::CONFIG_KEY_PROVIDER_API_KEY]);
	}

	public function testANullLeavesTheValueAloneAndAnEmptyStringClearsIt(): void {
		$this->stored[WeatherService::CONFIG_KEY_PROVIDER_API_KEY] = ['value' => 'secret', 'sensitive' => true];
		$settings = $this->settings();

		$settings->update(providerUrl: 'https://weather.example/{location}', apiKey: null);
		$this->assertTrue($settings->get()['apiKeyConfigured']);

		$settings->update(providerUrl: null, apiKey: '');
		$this->assertFalse($settings->get()['apiKeyConfigured']);
		$this->assertSame('https://weather.example/{location}', $settings->get()['providerUrl']);

		$settings->update(providerUrl: '', apiKey: null);
		$this->assertSame('', $settings->get()['providerUrl']);
	}

	public function testAUrlThatIsNotHttpIsRefusedAndNothingIsWritten(): void {
		$this->expectException(InvalidArgumentException::class);
		try {
			$this->settings()->update(providerUrl: 'file:///etc/passwd', apiKey: 'secret');
		} finally {
			$this->assertSame([], $this->stored);
		}
	}
}

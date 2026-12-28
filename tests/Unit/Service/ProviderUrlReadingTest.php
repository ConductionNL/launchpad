<?php

/**
 * ProviderUrlReading test
 *
 * The provider-URL path: nothing is fetched without a configured URL or with
 * a scheme other than http(s), and the provider settings are read from the
 * units and language filled in.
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

use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\Connection\ConnectionReporter;
use OCA\LaunchPad\Service\MetNoReading;
use OCA\LaunchPad\Service\ProviderUrlReading;
use OCA\LaunchPad\Service\ReadingSources;
use OCA\LaunchPad\Service\WeatherQuery;
use OCA\LaunchPad\Service\WeatherSettings;
use OCA\LaunchPad\Service\WeatherStore;
use OCP\App\IAppManager;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\LaunchPad\Service\ProviderUrlReading
 * @uses   \OCA\LaunchPad\Service\MetNoReading
 * @uses   \OCA\LaunchPad\Service\ReadingSources
 * @uses   \OCA\LaunchPad\Service\WeatherSettings
 * @uses   \OCA\LaunchPad\Service\WeatherStore
 * @uses   \OCA\LaunchPad\Service\WeatherQuery
 */
class ProviderUrlReadingTest extends TestCase {

	/**
	 * A provider reading over this app config.
	 *
	 * @param array<string, string> $settings  App config by key.
	 * @param IClientService        $clients   The HTTP client service.
	 * @param ConnectionReporter    $reporter  The connection reporter.
	 *
	 * @return ProviderUrlReading
	 */
	private function reading(array $settings, IClientService $clients, ConnectionReporter $reporter): ProviderUrlReading {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => $settings[$key] ?? $default);

		return new ProviderUrlReading(
			sources: new ReadingSources($this->createMock(IAppManager::class), $this->createMock(ContainerInterface::class), $clients, $this->createMock(ICacheFactory::class)),
			settings: new WeatherSettings($appConfig, $this->createMock(IConfig::class)),
			store: new WeatherStore($this->createMock(WidgetPlacementMapper::class), $this->createMock(LoggerInterface::class)),
			connectionReporter: $reporter,
			metNo: new MetNoReading()
		);
	}

	public function testNothingIsFetchedWithoutAProviderUrl(): void {
		$clients = $this->createMock(IClientService::class);
		$clients->expects($this->never())->method('newClient');
		$reporter = $this->createMock(ConnectionReporter::class);
		$reporter->expects($this->once())->method('reportWeatherNotConfigured');

		$this->assertNull($this->reading([], $clients, $reporter)->fetch(new WeatherQuery(location: 'Utrecht', units: 'metric', language: 'nl')));
	}

	public function testAUrlWithAnotherSchemeIsRefused(): void {
		$clients = $this->createMock(IClientService::class);
		$clients->expects($this->never())->method('newClient');
		$reporter = $this->createMock(ConnectionReporter::class);
		$reporter->expects($this->once())->method('reportWeatherInvalidUrl');
		$settings = [ProviderUrlReading::CONFIG_KEY_PROVIDER_URL => 'file:///etc/{location}'];

		$this->assertNull($this->reading($settings, $clients, $reporter)->fetch(new WeatherQuery(location: 'Utrecht', units: 'metric', language: 'nl')));
	}

	public function testProviderSettingReadsTheAppConfig(): void {
		$settings = [ProviderUrlReading::CONFIG_KEY_PROVIDER_API_KEY => 'k-1'];
		$reading  = $this->reading($settings, $this->createMock(IClientService::class), $this->createMock(ConnectionReporter::class));

		$this->assertSame('k-1', $reading->providerSetting(key: ProviderUrlReading::CONFIG_KEY_PROVIDER_API_KEY));
		$this->assertSame('', $reading->providerSetting(key: ProviderUrlReading::CONFIG_KEY_PROVIDER_URL));
	}

	public function testWeatherServiceKeepsItsPublicConfigKeys(): void {
		$this->assertSame('weather_provider_url', \OCA\LaunchPad\Service\WeatherService::CONFIG_KEY_PROVIDER_URL);
		$this->assertSame('weather_provider_api_key', \OCA\LaunchPad\Service\WeatherService::CONFIG_KEY_PROVIDER_API_KEY);
	}
}

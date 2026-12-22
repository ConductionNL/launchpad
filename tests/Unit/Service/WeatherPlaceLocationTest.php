<?php

/**
 * WeatherService place-location test
 *
 * Pins the resolution order Ruben chose on 22 Dec 2026: the viewer's own
 * weather_status location wins, else the placement location (the admin's
 * provider URL when set, otherwise met.no through Nominatim, no provider
 * needed), else not configured. Every upstream call is a double.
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

use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\Connection\ConnectionReporter;
use OCA\LaunchPad\Service\MetNoPlaceForecast;
use OCA\LaunchPad\Service\ReadingSources;
use OCA\LaunchPad\Service\WeatherService;
use OCA\LaunchPad\Service\WeatherSettings;
use OCA\LaunchPad\Service\WeatherStore;
use OCP\App\IAppManager;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

class WeatherPlaceLocationTest extends TestCase {
	private IAppManager $appManager;
	private ContainerInterface $container;
	private IAppConfig $appConfig;
	private WidgetPlacementMapper $placementMapper;
	private ICache $cache;
	private ConnectionReporter $reporter;
	private MetNoPlaceForecast $place;
	private string $providerUrl = '';

	/** @var list<string> */
	private array $cacheKeys = [];

	protected function setUp(): void {
		$this->cacheKeys = [];
		$this->appManager = $this->createMock(originalClassName: IAppManager::class);
		$this->container = $this->createMock(originalClassName: ContainerInterface::class);
		$this->appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$this->placementMapper = $this->createMock(originalClassName: WidgetPlacementMapper::class);
		$this->cache = $this->createMock(originalClassName: ICache::class);
		$this->reporter = $this->createMock(originalClassName: ConnectionReporter::class);
		$this->place = $this->createMock(originalClassName: MetNoPlaceForecast::class);

		$this->appConfig->method('getValueInt')->willReturn(900);
		$this->appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = '') => $key === 'weather_provider_url' ? $this->providerUrl : ''
		);
		$this->cache->method('get')->willReturnCallback(function (string $key) {
			$this->cacheKeys[] = $key;
			return null;
		});
	}//end setUp()

	private function service(?MetNoPlaceForecast $place): WeatherService {
		$cacheFactory = $this->createMock(originalClassName: ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($this->cache);
		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getUserValue')->willReturn('');
		$config->method('getSystemValue')->willReturnCallback(static fn (string $key, $default = '') => $default);

		return new WeatherService(
			new ReadingSources(
				$this->appManager,
				$this->container,
				$this->createMock(originalClassName: IClientService::class),
				$cacheFactory,
			),
			new WeatherSettings($this->appConfig, $config),
			new WeatherStore($this->placementMapper, $this->createMock(originalClassName: LoggerInterface::class)),
			$this->reporter,
			$place,
		);
	}//end service()

	private function placementWith(array $content): void {
		$placement = $this->createMock(originalClassName: WidgetPlacement::class);
		$placement->method('getContentArray')->willReturn($content);
		$this->placementMapper->method('find')->willReturn($placement);
	}//end placementWith()

	private function viewerStatus(string $lat, string $lon, float $temperature): void {
		$service = new class($lat, $lon, $temperature) {
			public function __construct(private string $lat, private string $lon, private float $temperature) {
			}

			public function getForecast(): array {
				return [['data' => ['instant' => ['details' => ['air_temperature' => $this->temperature]]]]];
			}

			public function getLocation(): array {
				return ['lat' => $this->lat, 'lon' => $this->lon, 'address' => 'Viewer town'];
			}
		};
		$this->appManager->method('isEnabledForUser')->willReturn(true);
		$this->container->method('has')->willReturn(true);
		$this->container->method('get')->willReturn($service);
	}//end viewerStatus()

	private function metNo(float $temperature, string $symbol): array {
		return [[
			'data' => [
				'instant' => ['details' => ['air_temperature' => $temperature]],
				'next_1_hours' => ['summary' => ['symbol_code' => $symbol]],
			],
		]];
	}//end metNo()

	public function testPlacementLocationWithoutProviderReadsMetNo(): void {
		$this->placementWith(['location' => 'Amsterdam']);
		$this->place->expects($this->once())->method('forecastFor')->with('Amsterdam')
			->willReturn($this->metNo(6.4, 'rain'));
		$this->reporter->expects($this->never())->method('reportWeatherNotConfigured');

		$result = $this->service($this->place)->resolveForPlacement(placementId: 1, userId: 'alice');

		$this->assertSame('Amsterdam', $result['location']);
		$this->assertSame(6.4, $result['tempValue']);
		$this->assertSame('rain', $result['condition']);
	}

	public function testViewerStatusLocationWinsOverPlacementLocation(): void {
		$this->placementWith(['location' => 'Amsterdam']);
		$this->viewerStatus('52.09', '5.12', 3.0);
		$this->place->expects($this->never())->method('forecastFor');

		$result = $this->service($this->place)->resolveForPlacement(placementId: 1, userId: 'alice');

		$this->assertSame('Viewer town', $result['location']);
		$this->assertSame(3.0, $result['tempValue']);
	}

	public function testViewerWithoutStatusLocationFallsBackToPlacement(): void {
		$this->placementWith(['location' => 'Amsterdam']);
		$this->viewerStatus('', '', 3.0);
		$this->place->method('forecastFor')->willReturn($this->metNo(7.0, 'cloudy'));

		$result = $this->service($this->place)->resolveForPlacement(placementId: 1, userId: 'alice');

		$this->assertSame('Amsterdam', $result['location']);
		$this->assertSame(7.0, $result['tempValue']);
	}

	public function testAdminProviderStaysAnOverrideForThePlacementLocation(): void {
		$this->placementWith(['location' => 'Amsterdam']);
		$this->providerUrl = 'ftp://provider.example/{location}';
		$this->place->expects($this->never())->method('forecastFor');
		$this->reporter->expects($this->once())->method('reportWeatherInvalidUrl');

		$result = $this->service($this->place)->resolveForPlacement(placementId: 1, userId: 'alice');

		$this->assertSame(['error' => 'weather_unavailable'], $result);
	}

	public function testMetNoFailureIsUnavailable(): void {
		$this->placementWith(['location' => 'Nowhere-at-all']);
		$this->place->method('forecastFor')->willReturn(null);

		$result = $this->service($this->place)->resolveForPlacement(placementId: 1, userId: 'alice');

		$this->assertSame(['error' => 'weather_unavailable'], $result);
	}

	public function testNoStatusAndNoLocationIsNotConfiguredWithoutReport(): void {
		$this->placementWith([]);
		$this->place->expects($this->never())->method('forecastFor');
		$this->reporter->expects($this->never())->method('reportWeatherNotConfigured');

		$result = $this->service($this->place)->resolveForPlacement(placementId: 1, userId: 'alice');

		$this->assertSame(['configured' => false], $result);
	}

	public function testViewersWithOwnLocationsNeverShareACachedReading(): void {
		$this->placementWith([]);
		$this->viewerStatus('52.09', '5.12', 3.0);
		$this->service(null)->resolveForPlacement(placementId: 1, userId: 'alice');
		$aliceKeys = $this->cacheKeys;

		$this->setUp();
		$this->placementWith([]);
		$this->viewerStatus('51.92', '4.48', 4.0);
		$this->service(null)->resolveForPlacement(placementId: 1, userId: 'bob');

		$this->assertNotSame($aliceKeys, $this->cacheKeys);
		$this->assertCount(1, $this->cacheKeys);
	}
}//end class

<?php

/**
 * HealthPingService guards test
 *
 * Pins the defensive branches of the health ping: an unreadable placement
 * list and a failing placement during the background refresh, a missing
 * health URL at save time, a non-http URL never pinged, the default status
 * range and the default thresholds for non-positive settings, the refusal
 * reason, and the cache-less fallback.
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
use OCA\LaunchPad\Service\AllowedSitesService;
use OCA\LaunchPad\Service\EgressGuard;
use OCA\LaunchPad\Service\HealthPingService;
use OCA\LaunchPad\Service\PingSettings;
use OCA\LaunchPad\Service\PingTransport;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\LaunchPad\Service\HealthPingService::class)]
#[UsesClass(\OCA\LaunchPad\Service\PingTransport::class)]
#[UsesClass(\OCA\LaunchPad\Service\PingSettings::class)]
#[UsesClass(\OCA\LaunchPad\Service\HostAllowList::class)]
#[UsesClass(\OCA\LaunchPad\Service\AllowedSitesService::class)]
#[UsesClass(\OCA\LaunchPad\Service\SiteRefusal::class)]
#[UsesClass(\OCA\LaunchPad\Service\PublicAddressGuard::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[UsesClass(\OCA\LaunchPad\Db\ContainerChildKeys::class)]
#[UsesClass(\OCA\LaunchPad\Service\EgressGuard::class)]
#[UsesClass(\OCA\LaunchPad\Service\NoRedirectGet::class)]
#[UsesClass(\OCA\LaunchPad\Exception\BlockedSiteException::class)]
#[Small]
class HealthPingServiceGuardsTest extends TestCase {

	private WidgetPlacementMapper&MockObject $placementMapper;

	private IClientService&MockObject $clientService;

	private ICacheFactory&MockObject $cacheFactory;

	private IAppConfig&MockObject $appConfig;

	private LoggerInterface&MockObject $logger;

	/** @var array<string,int> Integer settings answered by the app config. */
	private array $ints = [];

	protected function setUp(): void {
		$this->placementMapper = $this->createMock(originalClassName: WidgetPlacementMapper::class);
		$this->clientService = $this->createMock(originalClassName: IClientService::class);
		$this->cacheFactory = $this->createMock(originalClassName: ICacheFactory::class);
		$this->appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				HealthPingService::CONFIG_KEY_ALLOWED_HOSTS => json_encode(value: ['example.com']),
				default => $default,
			}
		);
		$this->appConfig->method('getValueInt')->willReturnCallback(
			fn (string $app, string $key, int $default = 0): int => $this->ints[$key] ?? $default
		);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	private function service(): HealthPingService {
		return new HealthPingService(
			transport: new PingTransport(clientService: $this->clientService, cacheFactory: $this->cacheFactory),
			settings: new PingSettings(appConfig: $this->appConfig, logger: $this->logger),
			placementMapper: $this->placementMapper
		);
	}//end service()

	private function placement(int $id, array $config): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setId($id);
		$placement->setContentArray($config);

		return $placement;
	}//end placement()

	private function config(array $overrides = []): array {
		return array_merge(
			['healthPingEnabled' => true, 'healthUrl' => 'https://example.com/health', 'expectedStatus' => 200, 'pingInterval' => 300],
			$overrides
		);
	}//end config()

	/**
	 * A cache that remembers writes, so successive pings see each other.
	 *
	 * @param array<string,string> $store The backing store, shared by reference.
	 */
	private function memoryCache(array &$store): void {
		$cache = $this->createMock(originalClassName: ICache::class);
		$cache->method('get')->willReturnCallback(static function (string $key) use (&$store): mixed {
			return $store[$key] ?? null;
		});
		$cache->method('set')->willReturnCallback(static function (string $key, mixed $value) use (&$store): bool {
			$store[$key] = $value;
			return true;
		});
		$this->cacheFactory->method('createDistributed')->willReturn($cache);
	}//end memoryCache()

	/**
	 * @param list<int> $statuses Answers in order; 0 throws.
	 */
	private function clientAnswering(array $statuses): IClient&MockObject {
		$client = $this->createMock(originalClassName: IClient::class);
		$client->method('get')->willReturnCallback(function () use (&$statuses): IResponse {
			$status = array_shift($statuses);
			if ($status === 0) {
				throw new RuntimeException('connection refused');
			}

			$response = $this->createMock(originalClassName: IResponse::class);
			$response->method('getStatusCode')->willReturn($status);
			return $response;
		});
		$this->clientService->method('newClient')->willReturn($client);

		return $client;
	}//end clientAnswering()

	public function testRefreshWithUnreadablePlacementsLogsAndRefreshesNothing(): void {
		$this->placementMapper->method('findAll')->willThrowException(new RuntimeException('db gone'));
		$this->clientService->expects($this->never())->method('newClient');
		$this->logger->expects($this->once())->method('warning')->with(
			'HealthPingService: could not enumerate placements for refresh',
			['app' => 'launchpad', 'exception' => 'db gone']
		);

		$this->assertSame(expected: 0, actual: $this->service()->refreshDuePlacements());
	}//end testRefreshWithUnreadablePlacementsLogsAndRefreshesNothing()

	public function testRefreshIsolatesAFailingPlacement(): void {
		$broken = $this->createMock(originalClassName: WidgetPlacement::class);
		$broken->method('getContentArray')->willThrowException(new RuntimeException('bad content'));
		$broken->method('__call')->willReturn(5);
		$store = [];
		$this->memoryCache(store: $store);
		$this->clientAnswering(statuses: [200]);
		$this->placementMapper->method('findAll')->willReturn([$broken, $this->placement(id: 6, config: $this->config())]);
		$this->logger->expects($this->once())->method('info')->with(
			'HealthPingService: refresh failed for one placement, continuing',
			$this->callback(static fn (array $context): bool => $context['app'] === 'launchpad'
				&& $context['exception'] === 'bad content'
				&& array_key_exists('placementId', $context))
		);

		$this->assertSame(expected: 1, actual: $this->service()->refreshDuePlacements());
		$this->assertSame(expected: 'online', actual: json_decode($store['badge_6'], true)['state']);
	}//end testRefreshIsolatesAFailingPlacement()

	public function testValidateConfigRequiresAHealthUrl(): void {
		$this->assertSame(
			expected: ['health_url_required'],
			actual: $this->service()->validateConfig(config: $this->config(overrides: ['healthUrl' => '   ']))
		);
	}//end testValidateConfigRequiresAHealthUrl()

	public function testANonHttpUrlIsNeverPingedAndServedStale(): void {
		$this->placementMapper->method('find')->willReturn($this->placement(id: 3, config: $this->config(overrides: ['healthUrl' => 'ftp://example.com/x'])));
		$this->cacheFactory->method('createDistributed')->willReturn($this->createMock(originalClassName: ICache::class));
		$this->clientService->expects($this->never())->method('newClient');
		$this->logger->expects($this->never())->method('warning');

		$this->assertSame(
			expected: ['state' => null, 'checkedAt' => null, 'latencyMs' => null, 'stale' => true, 'downSince' => null],
			actual: $this->service()->resolveForPlacement(placementId: 3)
		);
	}//end testANonHttpUrlIsNeverPingedAndServedStale()

	public function testWithoutExpectedStatusAnyStatusUpTo399IsOnline(): void {
		$this->placementMapper->method('find')->willReturn($this->placement(id: 4, config: $this->config(overrides: ['expectedStatus' => 0])));
		$store = [];
		$this->memoryCache(store: $store);
		$this->clientAnswering(statuses: [302]);
		// A non-positive threshold falls back to the 2000 ms default, so a mock answer is not degraded.
		$this->ints[HealthPingService::CONFIG_KEY_LATENCY_THRESHOLD_MS] = 0;

		$result = $this->service()->resolveForPlacement(placementId: 4);

		$this->assertSame(expected: 'online', actual: $result['state']);
		$this->assertFalse($result['stale']);
	}//end testWithoutExpectedStatusAnyStatusUpTo399IsOnline()

	public function testWithoutExpectedStatusA400IsAFailedPing(): void {
		$this->placementMapper->method('find')->willReturn($this->placement(id: 4, config: $this->config(overrides: ['expectedStatus' => -1])));
		$store = [];
		$this->memoryCache(store: $store);
		$this->clientAnswering(statuses: [400]);
		$this->ints[HealthPingService::CONFIG_KEY_OFFLINE_AFTER_FAILURES] = 1;

		$this->assertSame(expected: 'offline', actual: $this->service()->resolveForPlacement(placementId: 4)['state']);
	}//end testWithoutExpectedStatusA400IsAFailedPing()

	public function testNonPositiveOfflineThresholdFallsBackToThreeFailures(): void {
		$this->placementMapper->method('find')->willReturn($this->placement(id: 8, config: $this->config(overrides: ['pingInterval' => 15])));
		$store = [];
		$this->memoryCache(store: $store);
		$this->clientAnswering(statuses: [0, 0, 0]);
		$this->ints[HealthPingService::CONFIG_KEY_OFFLINE_AFTER_FAILURES] = -4;
		$service = $this->service();

		$states = [];
		for ($attempt = 0; $attempt < 3; $attempt++) {
			$states[] = $service->resolveForPlacement(placementId: 8)['state'];
			// Make the reading due again for the next round.
			$reading = json_decode($store['badge_8'], true);
			$reading['attemptedAtTs'] = 0;
			$reading['checkedAtTs'] = null;
			$store['badge_8'] = json_encode($reading);
		}

		$this->assertSame(expected: [null, null, 'offline'], actual: $states);
	}//end testNonPositiveOfflineThresholdFallsBackToThreeFailures()

	public function testRefusalOfNamesWhyAHostIsRefused(): void {
		$service = $this->service();

		$this->assertNull($service->refusalOf(url: 'https://example.com/health'));
		$this->assertSame(
			expected: AllowedSitesService::REASON_HOST_NOT_ALLOWED,
			actual: $service->refusalOf(url: 'https://elsewhere.example.org/health')
		);
	}//end testRefusalOfNamesWhyAHostIsRefused()

	public function testCacheSubsystemFailureFallsBackToADirectPing(): void {
		$this->cacheFactory->expects($this->once())->method('createDistributed')
			->with('launchpad_healthping_')->willThrowException(new RuntimeException('no redis'));
		$this->placementMapper->method('find')->willReturn($this->placement(id: 9, config: $this->config()));
		$client = $this->clientAnswering(statuses: [200]);
		$client->expects($this->once())->method('get');
		$this->logger->expects($this->once())->method('info')->with(
			'HealthPingService: cache subsystem unavailable, falling back to direct ping',
			['app' => 'launchpad', 'exception' => 'no redis']
		);

		$result = $this->service()->resolveForPlacement(placementId: 9);

		$this->assertSame(expected: 'online', actual: $result['state']);
		$this->assertFalse($result['stale']);
	}//end testCacheSubsystemFailureFallsBackToADirectPing()

	/**
	 * Answer the app config with an allow-list holding a private literal host and the given escape hatch.
	 *
	 * @param string $hatch The `allowed_sites_reach_private` value.
	 *
	 * @return void
	 */
	private function allowingPrivateHost(string $hatch): void {
		$this->appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = '') => match ($key) {
				HealthPingService::CONFIG_KEY_ALLOWED_HOSTS => json_encode(value: ['10.0.0.5']),
				EgressGuard::CONFIG_REACH_PRIVATE => $hatch,
				default => $default,
			}
		);
		$this->appConfig->method('getValueInt')->willReturnCallback(
			static fn (string $app, string $key, int $default = 0): int => $default
		);
	}//end allowingPrivateHost()

	/**
	 * The escape hatch decides whether a listed private host is pinged.
	 *
	 * @return void
	 */
	public function testAPrivateHostIsPingedOnlyWhenTheEscapeHatchIsOn(): void {
		$this->allowingPrivateHost(hatch: 'yes');
		$this->placementMapper->method('find')->willReturn($this->placement(
			id: 11,
			config: $this->config(overrides: ['healthUrl' => 'https://10.0.0.5/health'])
		));
		$this->cacheFactory->method('createDistributed')->willReturn($this->createMock(originalClassName: ICache::class));
		$client = $this->clientAnswering(statuses: [200]);
		$client->expects($this->once())->method('get');

		$result = $this->service()->resolveForPlacement(placementId: 11);
		$this->assertSame(expected: 'online', actual: $result['state']);
	}//end testAPrivateHostIsPingedOnlyWhenTheEscapeHatchIsOn()

	/**
	 * Without the escape hatch a listed private host is never reached.
	 *
	 * @return void
	 */
	public function testAPrivateHostIsNeverReachedWithoutTheEscapeHatch(): void {
		$this->allowingPrivateHost(hatch: '');
		$this->placementMapper->method('find')->willReturn($this->placement(
			id: 12,
			config: $this->config(overrides: ['healthUrl' => 'https://10.0.0.5/health'])
		));
		$this->cacheFactory->method('createDistributed')->willReturn($this->createMock(originalClassName: ICache::class));
		$client = $this->clientAnswering(statuses: [200]);
		$client->expects($this->never())->method('get');

		$result = $this->service()->resolveForPlacement(placementId: 12);
		$this->assertNotSame(expected: 'online', actual: $result['state']);
	}//end testAPrivateHostIsNeverReachedWithoutTheEscapeHatch()
}//end class

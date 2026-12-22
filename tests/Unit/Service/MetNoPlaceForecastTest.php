<?php

/**
 * MetNoPlaceForecast test
 *
 * The geocoding path of a placement location: Nominatim turns the name
 * into coordinates (cached, a miss too), met.no answers the forecast, and
 * every failure is null rather than an exception. HTTP is a double.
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

use OCA\LaunchPad\Service\MetNoPlaceForecast;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class MetNoPlaceForecastTest extends TestCase {
	private IClient $client;
	private ICache $cache;
	private ICacheFactory $cacheFactory;
	private LoggerInterface $logger;

	/** @var list<string> */
	private array $urls = [];

	/** @var array<string,string> */
	private array $stored = [];

	protected function setUp(): void {
		$this->client = $this->createMock(originalClassName: IClient::class);
		$this->cache = $this->createMock(originalClassName: ICache::class);
		$this->cacheFactory = $this->createMock(originalClassName: ICacheFactory::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$this->cacheFactory->method('createDistributed')->willReturn($this->cache);
		$this->cache->method('get')->willReturnCallback(fn (string $key) => $this->stored[$key] ?? null);
		$this->cache->method('set')->willReturnCallback(function (string $key, $value) {
			$this->stored[$key] = $value;
			return true;
		});
	}//end setUp()

	private function forecast(): MetNoPlaceForecast {
		$clientService = $this->createMock(originalClassName: IClientService::class);
		$clientService->method('newClient')->willReturn($this->client);

		return new MetNoPlaceForecast($clientService, $this->cacheFactory, $this->logger);
	}//end forecast()

	private function response(int $status, string $body): IResponse {
		$response = $this->createMock(originalClassName: IResponse::class);
		$response->method('getStatusCode')->willReturn($status);
		$response->method('getBody')->willReturn($body);

		return $response;
	}//end response()

	/**
	 * Answer the geocoder and met.no by URL.
	 *
	 * @param IResponse $geocode The Nominatim answer.
	 * @param IResponse $metNo   The met.no answer.
	 */
	private function answers(IResponse $geocode, IResponse $metNo): void {
		$this->client->method('get')->willReturnCallback(function (string $uri, array $options) use ($geocode, $metNo) {
			$this->urls[] = $uri;
			$this->assertSame(MetNoPlaceForecast::USER_AGENT, $options['headers']['User-Agent']);
			return str_starts_with($uri, MetNoPlaceForecast::GEOCODE_URL) ? $geocode : $metNo;
		});
	}//end answers()

	private function timeseries(): string {
		return json_encode(['properties' => ['timeseries' => [['data' => ['instant' => ['details' => ['air_temperature' => 6.4]]]]]]]);
	}//end timeseries()

	public function testGeocodesThenAsksMetNoForTheCoordinates(): void {
		$this->answers(
			$this->response(200, json_encode([['lat' => '52.3730796', 'lon' => '4.8924534']])),
			$this->response(200, $this->timeseries())
		);

		$result = $this->forecast()->forecastFor('Amsterdam');

		$this->assertSame(6.4, $result[0]['data']['instant']['details']['air_temperature']);
		$this->assertStringContainsString('q=Amsterdam', $this->urls[0]);
		$this->assertSame(MetNoPlaceForecast::FORECAST_URL . '?lat=52.37&lon=4.89', $this->urls[1]);
	}

	public function testCoordinatesAreCachedSoTheGeocoderIsAskedOnce(): void {
		$this->answers(
			$this->response(200, json_encode([['lat' => '52.37', 'lon' => '4.89']])),
			$this->response(200, $this->timeseries())
		);
		$forecast = $this->forecast();

		$forecast->forecastFor('Amsterdam');
		$forecast->forecastFor(' amsterdam ');

		$geocodeCalls = array_filter($this->urls, static fn (string $url) => str_starts_with($url, MetNoPlaceForecast::GEOCODE_URL));
		$this->assertCount(1, $geocodeCalls);
	}

	public function testAnUnknownPlaceIsNullAndCachedAsAMiss(): void {
		$this->answers($this->response(200, '[]'), $this->response(200, $this->timeseries()));
		$forecast = $this->forecast();

		$this->assertNull($forecast->forecastFor('Nowhere-at-all'));
		$this->assertNull($forecast->forecastFor('Nowhere-at-all'));
		$this->assertCount(1, $this->urls);
		$this->assertContains('', $this->stored);
	}

	public function testAnUnreachableGeocoderIsNullAndNotCached(): void {
		$this->client->method('get')->willThrowException(new RuntimeException('down'));
		$this->logger->expects($this->once())->method('info');

		$this->assertNull($this->forecast()->forecastFor('Amsterdam'));
		$this->assertSame([], $this->stored);
	}

	public function testAMetNoErrorStatusIsNull(): void {
		$this->answers(
			$this->response(200, json_encode([['lat' => '52.37', 'lon' => '4.89']])),
			$this->response(503, 'busy')
		);

		$this->assertNull($this->forecast()->forecastFor('Amsterdam'));
	}

	public function testAMetNoAnswerWithoutTimeseriesIsNull(): void {
		$this->answers(
			$this->response(200, json_encode([['lat' => '52.37', 'lon' => '4.89']])),
			$this->response(200, json_encode(['properties' => ['timeseries' => []]]))
		);

		$this->assertNull($this->forecast()->forecastFor('Amsterdam'));
	}

	public function testWithoutACacheItStillAnswers(): void {
		$this->cacheFactory = $this->createMock(originalClassName: ICacheFactory::class);
		$this->cacheFactory->method('createDistributed')->willThrowException(new RuntimeException('no cache'));
		$this->answers(
			$this->response(200, json_encode([['lat' => '52.37', 'lon' => '4.89']])),
			$this->response(200, $this->timeseries())
		);

		$this->assertNotNull($this->forecast()->forecastFor('Amsterdam'));
	}
}//end class

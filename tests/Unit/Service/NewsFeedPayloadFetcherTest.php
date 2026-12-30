<?php

/**
 * NewsFeedPayloadFetcherTest
 *
 * The cached, size-capped fetch of one News widget feed body and how it is reported.
 *
 * @category  Test
 * @package   Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\Connection\ConnectionReporter;
use OCA\LaunchPad\Service\FeedFetchTools;
use OCA\LaunchPad\Service\NewsFeedPayloadFetcher;
use OCA\LaunchPad\Service\UrlSafetyValidator;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(NewsFeedPayloadFetcher::class)]
class NewsFeedPayloadFetcherTest extends TestCase {

	private const URL = 'https://news.example.com/rss';

	private IClientService&MockObject $clientService;

	private IClient&MockObject $client;

	private ICache&MockObject $cache;

	private ICacheFactory&MockObject $cacheFactory;

	private ConnectionReporter&MockObject $reporter;

	private NewsFeedPayloadFetcher $fetcher;

	protected function setUp(): void {
		$this->client = $this->createMock(IClient::class);
		$this->clientService = $this->createMock(IClientService::class);
		$this->clientService->method('newClient')->willReturn($this->client);
		$this->cache = $this->createMock(ICache::class);
		$this->cacheFactory = $this->createMock(ICacheFactory::class);
		$this->cacheFactory->method('createDistributed')->willReturn($this->cache);
		$this->reporter = $this->createMock(ConnectionReporter::class);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueInt')->willReturn(90);

		$this->fetcher = new NewsFeedPayloadFetcher(
			fetch: new FeedFetchTools(
				clientService: $this->clientService,
				cacheFactory: $this->cacheFactory,
				urlValidator: $this->createMock(UrlSafetyValidator::class),
				connectionReporter: $this->reporter
			),
			appConfig: $appConfig,
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end setUp()

	private function respond(int $status, string $body): void {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn($status);
		$response->method('getBody')->willReturn($body);
		$this->client->method('get')->willReturn($response);
	}//end respond()

	public function testACachedBodyIsReturnedWithoutTheNetwork(): void {
		$this->cache->method('get')->with('feed_' . sha1(self::URL))->willReturn('<rss/>');
		$this->clientService->expects($this->never())->method('newClient');
		$this->reporter->expects($this->never())->method('reportCall');

		$this->assertSame('<rss/>', $this->fetcher->fetchFeedPayload(url: self::URL));
	}//end testACachedBodyIsReturnedWithoutTheNetwork()

	public function testALiveBodyIsCachedForTheConfiguredTtlAndReported(): void {
		$this->cache->method('get')->willReturn(null);
		$this->respond(status: 200, body: '<rss/>');
		$this->client->expects($this->once())->method('get')
			->with(self::URL, $this->callback(static fn (array $options): bool => $options['allow_redirects'] === false));
		$this->cache->expects($this->once())->method('set')->with('feed_' . sha1(self::URL), '<rss/>', 90);
		$this->reporter->expects($this->once())->method('reportCall')->with(ConnectionReporter::KEY_NEWS_FEEDS, self::URL, 200);

		$this->assertSame('<rss/>', $this->fetcher->fetchFeedPayload(url: self::URL));
	}//end testALiveBodyIsCachedForTheConfiguredTtlAndReported()

	public function testANonSuccessStatusIsReportedAndNothingIsCached(): void {
		$this->cache->method('get')->willReturn(null);
		$this->respond(status: 503, body: 'down');
		$this->cache->expects($this->never())->method('set');
		$this->reporter->expects($this->once())->method('reportCall')->with(ConnectionReporter::KEY_NEWS_FEEDS, self::URL, 503);

		$this->assertNull($this->fetcher->fetchFeedPayload(url: self::URL));
	}//end testANonSuccessStatusIsReportedAndNothingIsCached()

	public function testAnOversizedBodyIsRefused(): void {
		$this->cache->method('get')->willReturn(null);
		$this->cache->expects($this->never())->method('set');
		$this->respond(status: 200, body: str_repeat('x', 1048577));

		$this->assertNull($this->fetcher->fetchFeedPayload(url: self::URL), 'a body over 1 MB never reaches the parser');
	}//end testAnOversizedBodyIsRefused()

	public function testAFetchThatThrowsIsReportedWithTheStatusOfItsException(): void {
		$this->cache->method('get')->willReturn(null);
		$failure = new RuntimeException('timed out');
		$this->client->method('get')->willThrowException($failure);
		$this->reporter->method('httpStatusOf')->with($failure)->willReturn(null);
		$this->reporter->expects($this->once())->method('reportCall')->with(ConnectionReporter::KEY_NEWS_FEEDS, self::URL, null);

		$this->assertNull($this->fetcher->fetchFeedPayload(url: self::URL));
	}//end testAFetchThatThrowsIsReportedWithTheStatusOfItsException()

	public function testWithoutACacheTheBodyIsFetchedLive(): void {
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willThrowException(new RuntimeException('no cache'));
		$this->respond(status: 200, body: '<rss/>');
		$fetcher = new NewsFeedPayloadFetcher(
			fetch: new FeedFetchTools(
				clientService: $this->clientService,
				cacheFactory: $cacheFactory,
				urlValidator: $this->createMock(UrlSafetyValidator::class)
			),
			appConfig: $this->createMock(IAppConfig::class),
			logger: $this->createMock(LoggerInterface::class)
		);

		$this->assertSame('<rss/>', $fetcher->fetchFeedPayload(url: self::URL));
	}//end testWithoutACacheTheBodyIsFetchedLive()
}//end class

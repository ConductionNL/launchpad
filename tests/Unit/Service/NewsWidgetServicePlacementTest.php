<?php

/**
 * NewsWidgetService placement / guard test
 *
 * Pins getItemsForPlacement() (missing and unreadable placements, the
 * metadata-filter short-circuit, the clamped limit), the metadata filter's
 * unreadable-dashboard branch, the cache-less fetch path, a parse failure
 * being contained per feed, the pubDate ordering of undated items, the
 * legacy/content config precedence and the Atom link without href.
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

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\FeedFetchTools;
use OCA\LaunchPad\Service\MetadataService;
use OCA\LaunchPad\Service\NewsMetadataFilter;
use OCA\LaunchPad\Service\NewsWidgetService;
use OCA\LaunchPad\Service\UrlSafetyValidator;
use OCP\AppFramework\Db\DoesNotExistException;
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

#[CoversClass(\OCA\LaunchPad\Service\NewsWidgetService::class)]
#[UsesClass(\OCA\LaunchPad\Service\FeedFetchTools::class)]
#[UsesClass(\OCA\LaunchPad\Service\FeedSource::class)]
#[UsesClass(\OCA\LaunchPad\Service\AllowedSitesService::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Service\BlockedSiteReason::class)]
#[UsesClass(\OCA\LaunchPad\Service\EgressGuard::class)]
#[Small]
#[UsesClass(\OCA\LaunchPad\Service\NewsFeedParser::class)]
#[UsesClass(\OCA\LaunchPad\Service\NewsItemDateOrder::class)]
#[UsesClass(\OCA\LaunchPad\Service\NewsSummarySanitiser::class)]
#[UsesClass(\OCA\LaunchPad\Service\NewsWidgetConfigReader::class)]
class NewsWidgetServicePlacementTest extends TestCase {

	private const RSS = '<?xml version="1.0"?>
<rss version="2.0"><channel><title>Chan</title>
<item><title>One</title><guid>g-1</guid><pubDate>Mon, 01 May 2026 10:00:00 +0000</pubDate></item>
<item><title>Two</title><guid>g-2</guid><pubDate>Mon, 01 May 2026 18:00:00 +0000</pubDate></item>
<item><title>Three</title><guid>g-3</guid><pubDate>Mon, 01 May 2026 12:00:00 +0000</pubDate></item>
</channel></rss>';

	private WidgetPlacementMapper&MockObject $placementMapper;

	private IClientService&MockObject $clientService;

	private ICacheFactory&MockObject $cacheFactory;

	private IAppConfig&MockObject $appConfig;

	private LoggerInterface&MockObject $logger;

	private MetadataService&MockObject $metadata;

	private DashboardMapper&MockObject $dashboards;

	protected function setUp(): void {
		$this->placementMapper = $this->createMock(WidgetPlacementMapper::class);
		$this->clientService = $this->createMock(IClientService::class);
		$this->cacheFactory = $this->createMock(ICacheFactory::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		// Allow all websites, so checkAllowList() passes every host.
		$this->appConfig->method('getValueString')->willReturn('all');
		$this->appConfig->method('getValueInt')->willReturn(60);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->metadata = $this->createMock(MetadataService::class);
		$this->dashboards = $this->createMock(DashboardMapper::class);
	}//end setUp()

	private function service(bool $withMetadata = true): NewsWidgetService {
		$validator = $this->createMock(UrlSafetyValidator::class);
		$validator->method('isSafe')->willReturn(true);

		return new NewsWidgetService(
			placementMapper: $this->placementMapper,
			fetch: new FeedFetchTools(
				clientService: $this->clientService,
				cacheFactory: $this->cacheFactory,
				urlValidator: $validator
			),
			appConfig: $this->appConfig,
			logger: $this->logger,
			metadataFilter: $withMetadata === true
				? new NewsMetadataFilter(metadata: $this->metadata, dashboards: $this->dashboards, logger: $this->logger)
				: null
		);
	}//end service()

	private function placement(array $content, int $dashboardId = 7): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setDashboardId($dashboardId);
		$placement->setContent(json_encode(value: $content));

		return $placement;
	}//end placement()

	private function cacheHolding(?string $payload): ICache&MockObject {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturn($payload);
		$this->cacheFactory->method('createDistributed')->willReturn($cache);

		return $cache;
	}//end cacheHolding()

	private static function empty(): array {
		return ['items' => [], 'feedsFailed' => 0, 'failedUrls' => []];
	}//end empty()

	public function testMissingPlacementIsEmpty(): void {
		$this->placementMapper->expects($this->once())->method('find')->with(42)
			->willThrowException(new DoesNotExistException('gone'));
		$this->logger->expects($this->never())->method('warning');
		$this->clientService->expects($this->never())->method('newClient');

		$this->assertSame(expected: self::empty(), actual: $this->service()->getItemsForPlacement(placementId: 42));
	}//end testMissingPlacementIsEmpty()

	public function testUnreadablePlacementIsLoggedAndEmpty(): void {
		$this->placementMapper->method('find')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects($this->once())->method('warning')
			->with('NewsWidget: failed to resolve placement 9', $this->callback(
				static fn (array $context): bool => $context['exception'] instanceof RuntimeException
			));

		$this->assertSame(expected: self::empty(), actual: $this->service()->getItemsForPlacement(placementId: 9));
	}//end testUnreadablePlacementIsLoggedAndEmpty()

	public function testNonMatchingMetadataFilterSkipsEveryFetch(): void {
		$this->placementMapper->method('find')->willReturn($this->placement(content: [
			'feedUrls' => ['https://a.example.com/rss'],
			'metadataFilter' => ['fieldKey' => 'dept', 'value' => 'hr'],
		]));
		$dashboard = new Dashboard();
		$dashboard->setUuid('dash-uuid');
		$this->dashboards->expects($this->once())->method('find')->with(7)->willReturn($dashboard);
		$this->metadata->expects($this->once())->method('getMetadataForDashboard')
			->with('dash-uuid')->willReturn(['dept' => 'finance']);
		$this->cacheFactory->expects($this->never())->method('createDistributed');
		$this->clientService->expects($this->never())->method('newClient');

		$this->assertSame(expected: self::empty(), actual: $this->service()->getItemsForPlacement(placementId: 1));
	}//end testNonMatchingMetadataFilterSkipsEveryFetch()

	public function testMatchingMetadataFilterFetchesAndClampsTheLimitToOne(): void {
		$this->placementMapper->method('find')->willReturn($this->placement(content: [
			'feedUrls' => ['https://a.example.com/rss'],
			'metadataFilter' => ['fieldKey' => 'dept', 'value' => 'hr'],
		]));
		$dashboard = new Dashboard();
		$dashboard->setUuid('dash-uuid');
		$this->dashboards->method('find')->willReturn($dashboard);
		$this->metadata->method('getMetadataForDashboard')->willReturn(['dept' => 'hr']);
		$this->cacheHolding(payload: self::RSS);

		$result = $this->service()->getItemsForPlacement(placementId: 1, limit: -5);

		$this->assertSame(expected: ['g-2'], actual: array_column($result['items'], 'guid'));
		$this->assertSame(expected: 0, actual: $result['feedsFailed']);
	}//end testMatchingMetadataFilterFetchesAndClampsTheLimitToOne()

	public function testPlacementWithoutFilterReturnsTheRequestedNumberOfItems(): void {
		$this->placementMapper->method('find')->willReturn($this->placement(content: [
			'feedUrls' => ['https://a.example.com/rss'],
		]));
		$this->dashboards->expects($this->never())->method('find');
		$this->cacheHolding(payload: self::RSS);

		$result = $this->service()->getItemsForPlacement(placementId: 1, limit: 2);

		$this->assertSame(expected: ['g-2', 'g-3'], actual: array_column($result['items'], 'guid'));
	}//end testPlacementWithoutFilterReturnsTheRequestedNumberOfItems()

	public function testMetadataFilterFailsWhenTheDashboardIsUnreadable(): void {
		$this->dashboards->method('find')->willThrowException(new RuntimeException('no such dashboard'));
		$this->metadata->expects($this->never())->method('getMetadataForDashboard');
		$this->logger->expects($this->once())->method('warning')
			->with(
				'News widget: dashboard metadata unreadable, metadata filter fails',
				['app' => 'launchpad', 'dashboardId' => 3, 'exception' => 'no such dashboard']
			);

		$this->assertFalse($this->service()->checkMetadataFilter(
			dashboardId: 3,
			metadataFilter: ['fieldKey' => 'dept', 'value' => 'hr']
		));
	}//end testMetadataFilterFailsWhenTheDashboardIsUnreadable()

	public function testMetadataFilterNeverMatchesWithoutTheMetadataServices(): void {
		$this->assertFalse($this->service(withMetadata: false)->checkMetadataFilter(
			dashboardId: 3,
			metadataFilter: ['fieldKey' => 'dept', 'value' => 'hr']
		));
	}//end testMetadataFilterNeverMatchesWithoutTheMetadataServices()

	public function testCacheSubsystemFailureFallsBackToADirectFetch(): void {
		$exception = new RuntimeException('no cache');
		$this->cacheFactory->expects($this->exactly(2))->method('createDistributed')
			->with('launchpad_news_')->willThrowException($exception);
		$this->logger->expects($this->exactly(2))->method('info')
			->with('NewsWidget: cache subsystem unavailable, falling back to direct fetch', ['exception' => $exception]);
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn(200);
		$response->method('getBody')->willReturn(self::RSS);
		$client = $this->createMock(IClient::class);
		$client->expects($this->exactly(2))->method('get')->willReturn($response);
		$this->clientService->method('newClient')->willReturn($client);

		$service = $this->service();
		$first = $service->fetchAndMergeFeeds(feedUrls: ['https://a.example.com/rss'], limit: 10);
		// The second fetch retries the factory (cache stays null) and fetches live again.
		$second = $service->fetchAndMergeFeeds(feedUrls: ['https://b.example.com/rss'], limit: 10);

		$this->assertSame(expected: ['g-2', 'g-3', 'g-1'], actual: array_column($first['items'], 'guid'));
		$this->assertSame(expected: 0, actual: $second['feedsFailed']);
	}//end testCacheSubsystemFailureFallsBackToADirectFetch()

	public function testParseFailureFailsOnlyThatFeed(): void {
		$this->cacheHolding(payload: '<?xml version="1.0"?><opml/>');
		$parseError = new RuntimeException('logger broke');
		// The unsupported-root info log throws, which escapes parseRssFeed().
		$this->logger->method('info')->willThrowException($parseError);
		$this->logger->expects($this->once())->method('warning')
			->with('NewsWidget: feed parse failed for https://a.example.com/rss', ['exception' => $parseError]);

		$result = $this->service()->fetchAndMergeFeeds(feedUrls: ['https://a.example.com/rss'], limit: 10);

		$this->assertSame(expected: [], actual: $result['items']);
		$this->assertSame(expected: 1, actual: $result['feedsFailed']);
		$this->assertSame(expected: ['https://a.example.com/rss'], actual: $result['failedUrls']);
	}//end testParseFailureFailsOnlyThatFeed()

	public function testUndatedItemsSinkBelowDatedOnes(): void {
		$items = [
			['guid' => 'none-a'],
			['guid' => 'dated-old', 'pubDate' => '2026-05-01T10:00:00Z'],
			['guid' => 'none-b'],
			['guid' => 'dated-new', 'pubDate' => '2026-05-02T10:00:00Z'],
			['guid' => 'bad', 'pubDate' => 'not a date'],
		];

		$sorted = $this->service()->sortItemsByDate(items: $items);

		$this->assertSame(expected: ['dated-new', 'dated-old'], actual: array_slice(array_column($sorted, 'guid'), 0, 2));
		$this->assertEqualsCanonicalizing(
			expected: ['none-a', 'none-b', 'bad'],
			actual: array_slice(array_column($sorted, 'guid'), 2)
		);
	}//end testUndatedItemsSinkBelowDatedOnes()

	public function testTwoUndatedItemsCompareEqual(): void {
		$sorted = $this->service()->sortItemsByDate(items: [['guid' => 'a'], ['guid' => 'b', 'pubDate' => '']]);

		$this->assertSame(expected: ['a', 'b'], actual: array_column($sorted, 'guid'));
	}//end testTwoUndatedItemsCompareEqual()

	public function testDatedItemStaysAboveAFollowingUndatedOne(): void {
		$sorted = $this->service()->sortItemsByDate(items: [['guid' => 'dated', 'pubDate' => '2026-05-01'], ['guid' => 'undated']]);

		$this->assertSame(expected: ['dated', 'undated'], actual: array_column($sorted, 'guid'));
	}//end testDatedItemStaysAboveAFollowingUndatedOne()

	public function testContentWithFeedUrlsWinsOverLegacyStyleConfig(): void {
		$placement = $this->placement(content: ['feedUrls' => ['https://content.example.com/rss'], 'layout' => 'grid']);
		$placement->setStyleConfig(json_encode(value: ['feedUrls' => ['https://legacy.example.com/rss']]));

		$config = $this->service()->extractNewsConfig(placement: $placement);

		$this->assertSame(expected: ['https://content.example.com/rss'], actual: $config['feedUrls']);
		$this->assertSame(expected: 'grid', actual: $config['layout']);
	}//end testContentWithFeedUrlsWinsOverLegacyStyleConfig()

	public function testNonObjectJsonAndIncompleteFilterFallBackToDefaults(): void {
		$placement = new WidgetPlacement();
		$placement->setContent('"just a string"');
		$placement->setStyleConfig(json_encode(value: [
			'feedUrls' => ['https://legacy.example.com/rss'],
			'metadataFilter' => ['fieldKey' => '', 'value' => 'hr'],
		]));

		$config = $this->service()->extractNewsConfig(placement: $placement);

		$this->assertSame(expected: ['https://legacy.example.com/rss'], actual: $config['feedUrls']);
		$this->assertNull($config['metadataFilter']);
	}//end testNonObjectJsonAndIncompleteFilterFallBackToDefaults()

	public function testAtomLinkWithoutHrefIsEmpty(): void {
		$atom = '<?xml version="1.0"?><feed xmlns="http://www.w3.org/2005/Atom"><title>F</title>'
			. '<entry><id>e-1</id><title>T</title><link rel="alternate"/></entry>'
			. '<entry><id>e-2</id><title>U</title><link href="https://x.example.com/2"/></entry></feed>';

		$items = $this->service()->parseRssFeed(feedContent: $atom, sourceUrl: 'https://x.example.com/atom', sourceTitle: 'x');

		$this->assertSame(expected: '', actual: $items[0]['link']);
		$this->assertSame(expected: 'https://x.example.com/2', actual: $items[1]['link']);
	}//end testAtomLinkWithoutHrefIsEmpty()
}//end class

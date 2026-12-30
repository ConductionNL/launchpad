<?php

/**
 * NewsFeedAllowListTest
 *
 * Which News widget feed hosts may be fetched, and why a failed feed was blocked.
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

use OCA\LaunchPad\Service\AllowedSitesService;
use OCA\LaunchPad\Service\FeedFetchTools;
use OCA\LaunchPad\Service\NewsFeedAllowList;
use OCA\LaunchPad\Service\UrlSafetyValidator;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(NewsFeedAllowList::class)]
class NewsFeedAllowListTest extends TestCase {

	private UrlSafetyValidator&MockObject $validator;

	/**
	 * The allow-list over a stored mode and stored allowed websites.
	 *
	 * @param string $mode  The stored allowed-websites mode ('' for none stored).
	 * @param array<int, array<string, mixed>> $sites The stored allowed websites.
	 *
	 * @return NewsFeedAllowList
	 */
	private function allowList(string $mode, array $sites=[]): NewsFeedAllowList {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => match ($key) {
				AllowedSitesService::MODE_KEY => $mode,
				AllowedSitesService::CONFIG_KEY => json_encode($sites),
				default => $default,
			}
		);

		$this->validator ??= $this->createMock(UrlSafetyValidator::class);

		return new NewsFeedAllowList(
			fetch: new FeedFetchTools(
				clientService: $this->createMock(IClientService::class),
				cacheFactory: $this->createMock(ICacheFactory::class),
				urlValidator: $this->validator
			),
			appConfig: $appConfig
		);
	}//end allowList()

	public function testAllowAllPassesEveryFeedWithoutAskingTheFeedList(): void {
		$this->validator = $this->createMock(UrlSafetyValidator::class);
		$this->validator->expects($this->never())->method('checkAllowList');

		$this->assertTrue($this->allowList(mode: AllowedSitesService::MODE_ALL)->checkAllowList(url: 'https://news.example.com/rss'));
	}//end testAllowAllPassesEveryFeedWithoutAskingTheFeedList()

	public function testAllowNoneRefusesEveryFeed(): void {
		$this->validator = $this->createMock(UrlSafetyValidator::class);
		$this->validator->expects($this->never())->method('checkAllowList');

		$this->assertFalse($this->allowList(mode: AllowedSitesService::MODE_NONE)->checkAllowList(url: 'https://news.example.com/rss'));
	}//end testAllowNoneRefusesEveryFeed()

	public function testAnAllowedWebsiteWithPurposeFetchPassesWhateverItsCase(): void {
		$this->validator = $this->createMock(UrlSafetyValidator::class);
		$this->validator->expects($this->never())->method('checkAllowList');

		$list = $this->allowList(mode: AllowedSitesService::MODE_LIST, sites: [['host' => 'news.example.com', 'fetch' => true]]);

		$this->assertTrue($list->checkAllowList(url: 'https://NEWS.example.com/rss'));
	}//end testAnAllowedWebsiteWithPurposeFetchPassesWhateverItsCase()

	public function testAHostOnlyAllowedForEmbeddingFallsBackToTheFeedList(): void {
		$this->validator = $this->createMock(UrlSafetyValidator::class);
		$this->validator->expects($this->once())->method('checkAllowList')
			->with('https://news.example.com/rss', 'launchpad', 'news_widget_allowed_feed_hosts')
			->willReturn(false);

		$list = $this->allowList(mode: AllowedSitesService::MODE_LIST, sites: [['host' => 'news.example.com', 'embed' => true]]);

		$this->assertFalse($list->checkAllowList(url: 'https://news.example.com/rss'));
	}//end testAHostOnlyAllowedForEmbeddingFallsBackToTheFeedList()

	public function testUnderAllowNoneEveryFailedFeedIsBlockedForThatReason(): void {
		$list = $this->allowList(mode: AllowedSitesService::MODE_NONE);

		$this->assertSame(
			[
				['host' => 'a.example.com', 'reason' => AllowedSitesService::REASON_SITES_NONE],
				['host' => 'b.example.com', 'reason' => AllowedSitesService::REASON_SITES_NONE],
			],
			$list->blockedFeeds(failedUrls: ['https://a.example.com/rss', 'https://b.example.com/feed'])
		);
	}//end testUnderAllowNoneEveryFailedFeedIsBlockedForThatReason()

	public function testAFeedTheListRefusesIsBlockedAsNotAllowed(): void {
		$this->validator = $this->createMock(UrlSafetyValidator::class);
		$this->validator->method('checkAllowList')->willReturn(false);

		$blocked = $this->allowList(mode: AllowedSitesService::MODE_LIST)->blockedFeeds(failedUrls: ['https://a.example.com/rss']);

		$this->assertSame([['host' => 'a.example.com', 'reason' => AllowedSitesService::REASON_HOST_NOT_ALLOWED]], $blocked);
	}//end testAFeedTheListRefusesIsBlockedAsNotAllowed()
}//end class

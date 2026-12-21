<?php

/**
 * Unit tests for WidgetTitleCache: a widget's title is asked once per language and app versions.
 *
 * @category Test
 * @package  Unit\Service
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\WidgetFormatter;
use OCA\LaunchPad\Service\WidgetTitleCache;
use OCP\Dashboard\IWidget;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Service\WidgetTitleCache::class)]
#[CoversClass(\OCA\LaunchPad\Service\WidgetFormatter::class)]
class WidgetTitleCacheTest extends TestCase {
	/** @var array<string, mixed> What the fake local cache holds. */
	private array $store = [];

	/**
	 * A cache factory over an in-memory local cache.
	 *
	 * @param bool $available Whether the server has a local cache.
	 *
	 * @return ICacheFactory The factory.
	 */
	private function cacheFactory(bool $available=true): ICacheFactory {
		$cache = $this->createMock(originalClassName: ICache::class);
		$cache->method('get')->willReturnCallback(fn (string $key): mixed => ($this->store[$key] ?? null));
		$cache->method('set')->willReturnCallback(function (string $key, mixed $value): bool {
			$this->store[$key] = $value;
			return true;
		});
		$factory = $this->createMock(originalClassName: ICacheFactory::class);
		$factory->method('isLocalCacheAvailable')->willReturn($available);
		$factory->method('createLocal')->willReturn($cache);
		return $factory;
	}//end cacheFactory()

	/**
	 * The cache under test, for one language and set of installed app versions.
	 *
	 * @param string                $language  The reader's language.
	 * @param array<string, string> $versions  The installed app versions.
	 * @param bool                  $available Whether the server has a local cache.
	 *
	 * @return WidgetTitleCache The cache.
	 */
	private function titles(string $language, array $versions, bool $available=true): WidgetTitleCache {
		$l10n = $this->createMock(originalClassName: IFactory::class);
		$l10n->method('findLanguage')->willReturn($language);
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getAppInstalledVersions')->willReturn($versions);
		return new WidgetTitleCache(cacheFactory: $this->cacheFactory(available: $available), l10nFactory: $l10n, appConfig: $config);
	}//end titles()

	/**
	 * A widget whose title is asked exactly `$calls` times.
	 *
	 * @param string $title The title.
	 * @param int    $calls How often getTitle() may be called.
	 *
	 * @return IWidget The widget.
	 */
	private function widget(string $title, int $calls): IWidget {
		$widget = $this->createMock(originalClassName: IWidget::class);
		$widget->method('getId')->willReturn('cases');
		$widget->expects($this->exactly(count: $calls))->method('getTitle')->willReturn($title);
		return $widget;
	}//end widget()

	/**
	 * The second request reads the title from the cache.
	 *
	 * @return void
	 */
	public function testSecondRequestReadsTheTitleFromTheCache(): void {
		$first = $this->titles(language: 'nl', versions: ['dossiq' => '1.0'])->title(widget: $this->widget(title: 'Zaken', calls: 1));
		$second = $this->titles(language: 'nl', versions: ['dossiq' => '1.0'])->title(widget: $this->widget(title: 'Zaken', calls: 0));

		$this->assertSame(expected: 'Zaken', actual: $first);
		$this->assertSame(expected: 'Zaken', actual: $second);
	}//end testSecondRequestReadsTheTitleFromTheCache()

	/**
	 * Another language asks the widget again.
	 *
	 * @return void
	 */
	public function testOtherLanguageAsksTheWidgetAgain(): void {
		$this->titles(language: 'nl', versions: ['dossiq' => '1.0'])->title(widget: $this->widget(title: 'Zaken', calls: 1));
		$english = $this->titles(language: 'en', versions: ['dossiq' => '1.0'])->title(widget: $this->widget(title: 'Cases', calls: 1));

		$this->assertSame(expected: 'Cases', actual: $english);
	}//end testOtherLanguageAsksTheWidgetAgain()

	/**
	 * An app upgrade asks the widget again.
	 *
	 * @return void
	 */
	public function testAppUpgradeAsksTheWidgetAgain(): void {
		$this->titles(language: 'nl', versions: ['dossiq' => '1.0'])->title(widget: $this->widget(title: 'Zaken', calls: 1));
		$upgraded = $this->titles(language: 'nl', versions: ['dossiq' => '1.1'])->title(widget: $this->widget(title: 'Dossiers', calls: 1));

		$this->assertSame(expected: 'Dossiers', actual: $upgraded);
	}//end testAppUpgradeAsksTheWidgetAgain()

	/**
	 * Without a local cache every call asks the widget and nothing is kept.
	 *
	 * @return void
	 */
	public function testWithoutALocalCacheEveryCallAsksTheWidget(): void {
		$this->titles(language: 'nl', versions: [], available: false)->title(widget: $this->widget(title: 'Zaken', calls: 1));
		$again = $this->titles(language: 'nl', versions: [], available: false)->title(widget: $this->widget(title: 'Zaken', calls: 1));

		$this->assertSame(expected: 'Zaken', actual: $again);
		$this->assertSame(expected: [], actual: $this->store);
	}//end testWithoutALocalCacheEveryCallAsksTheWidget()

	/**
	 * The formatter takes the title from the cache.
	 *
	 * @return void
	 */
	public function testFormatterTakesTheTitleFromTheCache(): void {
		$this->titles(language: 'nl', versions: ['dossiq' => '1.0'])->title(widget: $this->widget(title: 'Zaken', calls: 1));
		$formatter = new WidgetFormatter(titles: $this->titles(language: 'nl', versions: ['dossiq' => '1.0']));

		$this->assertSame(expected: 'Zaken', actual: $formatter->format(widget: $this->widget(title: 'Zaken', calls: 0), userId: 'alice')['title']);
	}//end testFormatterTakesTheTitleFromTheCache()
}//end class

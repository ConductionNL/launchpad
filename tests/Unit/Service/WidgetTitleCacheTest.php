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
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\LaunchPad\Service\WidgetTitleCache
 * @covers \OCA\LaunchPad\Service\WidgetFormatter
 */
class WidgetTitleCacheTest extends TestCase {
	/** @var array<string, mixed> */
	private array $store = [];

	private function cacheFactory(bool $available = true): ICacheFactory {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(fn (string $key) => $this->store[$key] ?? null);
		$cache->method('set')->willReturnCallback(function (string $key, mixed $value): bool {
			$this->store[$key] = $value;
			return true;
		});
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isLocalCacheAvailable')->willReturn($available);
		$factory->method('createLocal')->willReturn($cache);
		return $factory;
	}

	private function titles(string $language, array $versions, bool $available = true): WidgetTitleCache {
		$l10n = $this->createMock(IFactory::class);
		$l10n->method('findLanguage')->willReturn($language);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getAppInstalledVersions')->willReturn($versions);
		return new WidgetTitleCache(cacheFactory: $this->cacheFactory(available: $available), l10nFactory: $l10n, appConfig: $config);
	}

	private function widget(string $title, int $calls): IWidget {
		$widget = $this->createMock(IWidget::class);
		$widget->method('getId')->willReturn('cases');
		$widget->expects($this->exactly($calls))->method('getTitle')->willReturn($title);
		return $widget;
	}

	public function testSecondRequestReadsTheTitleFromTheCache(): void {
		$this->assertSame('Zaken', $this->titles('nl', ['dossiq' => '1.0'])->title(widget: $this->widget('Zaken', 1)));
		$this->assertSame('Zaken', $this->titles('nl', ['dossiq' => '1.0'])->title(widget: $this->widget('Zaken', 0)));
	}

	public function testOtherLanguageAsksTheWidgetAgain(): void {
		$this->titles('nl', ['dossiq' => '1.0'])->title(widget: $this->widget('Zaken', 1));
		$this->assertSame('Cases', $this->titles('en', ['dossiq' => '1.0'])->title(widget: $this->widget('Cases', 1)));
	}

	public function testAppUpgradeAsksTheWidgetAgain(): void {
		$this->titles('nl', ['dossiq' => '1.0'])->title(widget: $this->widget('Zaken', 1));
		$this->assertSame('Dossiers', $this->titles('nl', ['dossiq' => '1.1'])->title(widget: $this->widget('Dossiers', 1)));
	}

	public function testWithoutALocalCacheEveryCallAsksTheWidget(): void {
		$this->titles('nl', [], false)->title(widget: $this->widget('Zaken', 1));
		$this->assertSame('Zaken', $this->titles('nl', [], false)->title(widget: $this->widget('Zaken', 1)));
		$this->assertSame([], $this->store);
	}

	public function testFormatterTakesTheTitleFromTheCache(): void {
		$this->titles('nl', ['dossiq' => '1.0'])->title(widget: $this->widget('Zaken', 1));
		$formatter = new WidgetFormatter(titles: $this->titles('nl', ['dossiq' => '1.0']));
		$this->assertSame('Zaken', $formatter->format(widget: $this->widget('Zaken', 0), userId: 'alice')['title']);
	}
}

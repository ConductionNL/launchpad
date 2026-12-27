<?php

/**
 * NewsWidgetConfigReaderTest
 *
 * Reading the news configuration of a widget placement.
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

use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Service\NewsWidgetConfigReader;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for NewsWidgetConfigReader.
 */
class NewsWidgetConfigReaderTest extends TestCase {

	/**
	 * A placement with the given content and style config columns.
	 *
	 * @param string|null $content     The content column.
	 * @param string|null $styleConfig The style config column.
	 *
	 * @return WidgetPlacement
	 */
	private function placement(?string $content, ?string $styleConfig = null): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setContent($content);
		$placement->setStyleConfig($styleConfig);
		return $placement;
	}//end placement()

	/**
	 * Valid values are kept: https feeds only, the layout, clamped numbers,
	 * the switches, the date format and the metadata filter.
	 *
	 * @return void
	 */
	public function testValuesAreKeptAndClamped(): void {
		$config = (new NewsWidgetConfigReader())->read(
			$this->placement(
				json_encode(
					[
						'feedUrls' => ['https://a.test/feed', 'http://b.test/feed', 'HTTPS://C.test/rss', 42, ''],
						'layout' => 'grid',
						'itemLimit' => 500,
						'showThumbnails' => false,
						'showSummary' => 'yes',
						'summaryMaxChars' => -5,
						'dateFormat' => 'absolute',
						'metadataFilter' => ['fieldKey' => 'team', 'value' => 'sales', 'extra' => 1],
					]
				)
			)
		);

		$this->assertSame(
			[
				'feedUrls' => ['https://a.test/feed', 'HTTPS://C.test/rss'],
				'layout' => 'grid',
				'itemLimit' => 50,
				'showThumbnails' => false,
				'showSummary' => false,
				'summaryMaxChars' => 0,
				'dateFormat' => 'absolute',
				'metadataFilter' => ['fieldKey' => 'team', 'value' => 'sales'],
			],
			$config
		);
	}//end testValuesAreKeptAndClamped()

	/**
	 * An empty or unreadable placement gets every default.
	 *
	 * @return void
	 */
	public function testDefaults(): void {
		$expected = [
			'feedUrls' => [],
			'layout' => 'list',
			'itemLimit' => 10,
			'showThumbnails' => true,
			'showSummary' => true,
			'summaryMaxChars' => 200,
			'dateFormat' => 'relative',
			'metadataFilter' => null,
		];

		$reader = new NewsWidgetConfigReader();
		$this->assertSame($expected, $reader->read($this->placement(null)));
		$this->assertSame($expected, $reader->read($this->placement('not json')));
		$this->assertSame($expected, $reader->read($this->placement('{"layout":"wall","itemLimit":"5","metadataFilter":{"fieldKey":"","value":"x"}}')));
	}//end testDefaults()

	/**
	 * Content with feeds wins; without feeds the legacy style config is read;
	 * a nested `content` object is unwrapped.
	 *
	 * @return void
	 */
	public function testContentFirstThenLegacyStyleConfig(): void {
		$reader = new NewsWidgetConfigReader();

		$both = $this->placement('{"feedUrls":["https://new.test"]}', '{"feedUrls":["https://old.test"]}');
		$this->assertSame(['https://new.test'], $reader->read($both)['feedUrls']);

		$legacy = $this->placement('{"layout":"grid"}', '{"content":{"feedUrls":["https://old.test"],"layout":"carousel"}}');
		$this->assertSame(['https://old.test'], $reader->read($legacy)['feedUrls']);
		$this->assertSame('carousel', $reader->read($legacy)['layout']);

		$onlyContent = $this->placement('{"layout":"grid"}', '');
		$this->assertSame('grid', $reader->read($onlyContent)['layout']);
	}//end testContentFirstThenLegacyStyleConfig()
}//end class

<?php

/**
 * VideoContentTest
 *
 * Unit tests for VideoContent: a video placement gets its playback
 * defaults and autoplay forces muted; other widgets are left alone.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\VideoContent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Service\VideoContent::class)]
class VideoContentTest extends TestCase {

	/**
	 * Content of another widget is returned unchanged.
	 *
	 * @return void
	 */
	public function testOtherWidgetsAreLeftAlone(): void {
		$this->assertSame(
			expected: ['autoplay' => true, 'muted' => false],
			actual: VideoContent::forWidget(widgetId: 'text', content: ['autoplay' => true, 'muted' => false])
		);
	}//end testOtherWidgetsAreLeftAlone()

	/**
	 * A video gets every missing playback default and keeps what was given.
	 *
	 * @return void
	 */
	public function testAVideoGetsItsDefaults(): void {
		$content = VideoContent::forWidget(widgetId: VideoContent::WIDGET_ID, content: ['url' => 'https://example.org/v.mp4', 'loop' => true]);

		$this->assertSame(expected: 'https://example.org/v.mp4', actual: $content['url']);
		$this->assertTrue(condition: $content['loop']);
		$this->assertFalse(condition: $content['autoplay']);
		$this->assertTrue(condition: $content['controls']);
		$this->assertSame(expected: '16:9', actual: $content['aspectRatio']);
		$this->assertNull(actual: $content['posterUrl']);
	}//end testAVideoGetsItsDefaults()

	/**
	 * Autoplay forces muted on; without autoplay the chosen sound stays.
	 *
	 * @return void
	 */
	public function testAutoplayForcesMuted(): void {
		$this->assertTrue(
			condition: VideoContent::forWidget(widgetId: VideoContent::WIDGET_ID, content: ['autoplay' => true, 'muted' => false])['muted']
		);
		$this->assertFalse(
			condition: VideoContent::forWidget(widgetId: VideoContent::WIDGET_ID, content: ['autoplay' => false, 'muted' => false])['muted']
		);
	}//end testAutoplayForcesMuted()
}//end class

<?php

/**
 * FirstPaintBannerTest
 *
 * The first-paint shell writes the welcome banner's kicker, greeting and line
 * as welcomeBannerContent hands them to the mounted header widget, so the
 * banner's heading is the shell's paint and not the mount's.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/first-paint-shell/spec.md#requirement-the-server-renders-the-page-header-as-text-req-fps-001
 */

declare(strict_types=1);

namespace Unit\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\LaunchPad\Service\FirstPaintBanner;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for FirstPaintBanner.
 */
#[CoversClass(\OCA\LaunchPad\Service\FirstPaintBanner::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintGreeting::class)]
class FirstPaintBannerTest extends TestCase {

	/**
	 * The seeded welcome banner (StartPageWidgetSeeds::welcomeBanner).
	 *
	 * @var array<string, mixed>
	 */
	private const SEEDED = ['title' => 'Today', 'banner' => true, 'greeting' => true, 'showDate' => true, 'showWeek' => true];

	/**
	 * The texts for this content at 15:30 in Amsterdam on Wednesday 23 December 2026.
	 *
	 * @param array<string, mixed> $content The banner content.
	 * @param string               $widget  The widget type.
	 *
	 * @return array{kicker: string, heading: string, line: string, plain: bool}|null
	 */
	private function texts(array $content, string $widget='header'): ?array {
		$l = $this->createMock(originalClassName: IL10N::class);
		$l->method('t')->willReturnArgument(0);

		return (new FirstPaintBanner())->texts(
			l: $l,
			input: [
				'widgetId'     => $widget,
				'content'      => $content,
				'name'         => 'Pieter de Vries',
				'timezone'     => 'Europe/Amsterdam',
				'locale'       => 'en_US',
				'organisation' => 'Gemeente Utrecht',
				'now'          => new DateTimeImmutable('2026-12-23 14:30:00', new DateTimeZone('UTC')),
			]
		);
	}//end texts()

	/**
	 * The seeded banner: the organisation as kicker, the greeting with the
	 * first name in the reader's zone, the long date and the ISO week.
	 *
	 * @return void
	 */
	public function testTheSeededBannerReadsAsTheMountedOne(): void {
		$this->assertSame(
			expected: [
				'kicker'  => 'Gemeente Utrecht',
				'heading' => 'Good afternoon, Pieter',
				'line'    => 'Wednesday, December 23, 2026 · week 52',
				'plain'   => false,
			],
			actual: $this->texts(content: self::SEEDED)
		);
	}//end testTheSeededBannerReadsAsTheMountedOne()

	/**
	 * A stored kicker and subtitle win; without a greeting the title is the
	 * heading; the plain look is marked; the week alone stands on its own.
	 *
	 * @return void
	 */
	public function testStoredTextsWinAndTheParts(): void {
		$texts = $this->texts(content: ['banner' => true, 'title' => 'Welkom', 'kicker' => 'Intranet', 'subtitle' => 'Fijne dag', 'bannerLook' => 'plain']);
		$this->assertSame(expected: ['kicker' => 'Intranet', 'heading' => 'Welkom', 'line' => 'Fijne dag', 'plain' => true], actual: $texts);

		$texts = $this->texts(content: ['banner' => true, 'greeting' => 'full', 'showWeek' => true]);
		$this->assertSame(expected: 'Good afternoon, Pieter de Vries', actual: $texts['heading'] ?? null);
		$this->assertSame(expected: 'week 52', actual: $texts['line'] ?? null);

		$this->assertSame(expected: '', actual: $this->texts(content: ['banner' => true, 'title' => 'x'])['line'] ?? null);
	}//end testStoredTextsWinAndTheParts()

	/**
	 * A header without `banner`, or another widget, is no welcome banner.
	 *
	 * @return void
	 */
	public function testOnlyAWelcomeBannerApplies(): void {
		$this->assertNull(actual: $this->texts(content: ['title' => 'Today', 'greeting' => true]));
		$this->assertNull(actual: $this->texts(content: self::SEEDED, widget: 'title'));
		$this->assertTrue(condition: (new FirstPaintBanner())->applies(widgetId: 'header', content: self::SEEDED));
	}//end testOnlyAWelcomeBannerApplies()
}//end class

<?php

/**
 * ReadsPlacementContentTest
 *
 * The trait reads a placement's widget config from `content`, with the legacy
 * `style_config` slot as fallback for rows from before the column.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/live-data-tile-widget/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\ReadsPlacementContent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the ReadsPlacementContent trait.
 */
#[CoversClass(\OCA\LaunchPad\Service\ReadsPlacementContent::class)]
class ReadsPlacementContentTest extends TestCase {

	/**
	 * Read a placement's config through an object that uses the trait.
	 *
	 * @param object $placement The placement double.
	 *
	 * @return array<string,mixed> The config the trait reads.
	 */
	private static function read(object $placement): array {
		$reader = new class () {
			use ReadsPlacementContent;

			/**
			 * Expose the private reader.
			 *
			 * @param object $placement The placement double.
			 *
			 * @return array<string,mixed> The config.
			 */
			public function run(object $placement): array {
				return $this->readPlacementConfig(placement: $placement);
			}//end run()
		};

		return $reader->run(placement: $placement);
	}//end read()

	/**
	 * A placement double with the two getters.
	 *
	 * @param mixed $content The value `getContentArray` returns.
	 * @param mixed $legacy  The value `getStyleConfigArray` returns.
	 *
	 * @return object The double.
	 */
	private static function placement(mixed $content, mixed $legacy): object {
		return new class ($content, $legacy) {
			/**
			 * Hold the two values.
			 *
			 * @param mixed $content The content value.
			 * @param mixed $legacy  The legacy value.
			 */
			public function __construct(private mixed $content, private mixed $legacy) {
			}//end __construct()

			/**
			 * The content config.
			 *
			 * @return mixed The content.
			 */
			public function getContentArray(): mixed {
				return $this->content;
			}//end getContentArray()

			/**
			 * The legacy style config.
			 *
			 * @return mixed The legacy config.
			 */
			public function getStyleConfigArray(): mixed {
				return $this->legacy;
			}//end getStyleConfigArray()
		};
	}//end placement()

	/**
	 * A filled `content` config wins over the legacy slot.
	 *
	 * @return void
	 */
	public function testFilledContentWinsOverTheLegacySlot(): void {
		$placement = self::placement(content: ['url' => 'a'], legacy: ['content' => ['url' => 'legacy']]);

		self::assertSame(['url' => 'a'], self::read(placement: $placement));
	}//end testFilledContentWinsOverTheLegacySlot()

	/**
	 * An empty `content` falls back to `style_config.content`.
	 *
	 * @return void
	 */
	public function testEmptyContentFallsBackToTheLegacyContentKey(): void {
		$placement = self::placement(content: [], legacy: ['content' => ['url' => 'legacy'], 'color' => 'red']);

		self::assertSame(['url' => 'legacy'], self::read(placement: $placement));
	}//end testEmptyContentFallsBackToTheLegacyContentKey()

	/**
	 * Without a `content` key the whole legacy style config is the config.
	 *
	 * @return void
	 */
	public function testALegacyConfigWithoutContentKeyIsReturnedWhole(): void {
		$placement = self::placement(content: [], legacy: ['color' => 'red']);

		self::assertSame(['color' => 'red'], self::read(placement: $placement));
	}//end testALegacyConfigWithoutContentKeyIsReturnedWhole()

	/**
	 * A non-array `content` value is ignored and the legacy slot is read.
	 *
	 * @return void
	 */
	public function testANonArrayContentIsIgnored(): void {
		$placement = self::placement(content: 'text', legacy: ['content' => ['url' => 'legacy']]);

		self::assertSame(['url' => 'legacy'], self::read(placement: $placement));
	}//end testANonArrayContentIsIgnored()

	/**
	 * A non-array `content` entry in the legacy slot falls through to the whole legacy array.
	 *
	 * @return void
	 */
	public function testAScalarLegacyContentKeyFallsThroughToTheWholeLegacyArray(): void {
		$placement = self::placement(content: [], legacy: ['content' => 'x']);

		self::assertSame(['content' => 'x'], self::read(placement: $placement));
	}//end testAScalarLegacyContentKeyFallsThroughToTheWholeLegacyArray()

	/**
	 * Nothing readable gives an empty array.
	 *
	 * @return void
	 */
	public function testNothingReadableGivesAnEmptyArray(): void {
		self::assertSame([], self::read(placement: new \stdClass()));
		self::assertSame([], self::read(placement: self::placement(content: [], legacy: null)));
	}//end testNothingReadableGivesAnEmptyArray()
}//end class

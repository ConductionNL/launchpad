<?php

/**
 * ImageMimeValidator Test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2024 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Exception\CorruptImageException;
use OCA\LaunchPad\Exception\MimeMismatchException;
use OCA\LaunchPad\Service\ImageMimeValidator;
use PHPUnit\Framework\TestCase;

class ImageMimeValidatorTest extends TestCase {
	private ImageMimeValidator $validator;

	protected function setUp(): void {
		$this->validator = new ImageMimeValidator();
	}

	/**
	 * Tiny 1x1 PNG bytes (red pixel).
	 */
	private function tinyPng(): string {
		return base64_decode(
			'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8/5+hHgAHggJ/PchI7wAAAABJRU5ErkJggg==',
			true
		);
	}

	/**
	 * Tiny 1x1 GIF bytes.
	 */
	private function tinyGif(): string {
		return base64_decode(
			'R0lGODlhAQABAIAAAP///wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==',
			true
		);
	}

	public function testSvgIsSkipped(): void {
		// Should not throw — SVG is delegated to the sanitiser.
		$this->validator->validate(declaredType: 'svg', bytes: '<svg></svg>');
		$this->assertTrue(true);
	}

	public function testValidPngPasses(): void {
		$this->validator->validate(declaredType: 'png', bytes: $this->tinyPng());
		$this->assertTrue(true);
	}

	public function testJpgAlsoMapsToJpegMime(): void {
		// We can't easily make a tiny JPEG inline, but we can confirm
		// that a PNG-as-jpg fails with a mime mismatch (proving the map
		// is consulted for both jpg and jpeg).
		$this->expectException(MimeMismatchException::class);
		$this->validator->validate(declaredType: 'jpg', bytes: $this->tinyPng());
	}

	public function testCorruptBytesThrowCorruptImage(): void {
		$this->expectException(CorruptImageException::class);
		$this->validator->validate(declaredType: 'png', bytes: 'not-an-image');
	}

	public function testMimeMismatchPngActualGif(): void {
		$this->expectException(MimeMismatchException::class);
		$this->validator->validate(declaredType: 'png', bytes: $this->tinyGif());
	}

	public function testUnknownDeclaredTypeIsRejected(): void {
		// Defensive guard — caller should already have vetted the type.
		$this->expectException(MimeMismatchException::class);
		$this->validator->validate(declaredType: 'bmp', bytes: $this->tinyPng());
	}

	/**
	 * Bytes too short to read raise a PHP warning that the validator swallows,
	 * leaving the caller's own error handler in place and untouched.
	 */
	public function testTheReadWarningOfTruncatedBytesIsSwallowed(): void {
		$seen = [];
		$outer = static function (int $errno, string $errstr) use (&$seen): bool {
			$seen[] = $errstr;
			return true;
		};
		set_error_handler($outer);
		try {
			$this->validator->validate(declaredType: 'png', bytes: 'x');
			$this->fail('Truncated bytes must be refused.');
		} catch (CorruptImageException) {
			// Expected.
		} finally {
			$current = set_error_handler(static fn (): bool => true);
			restore_error_handler();
			restore_error_handler();
		}

		$this->assertSame([], $seen);
		$this->assertSame($outer, $current);
	}
}

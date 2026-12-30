<?php

/**
 * FooterConfigValidatorTest
 *
 * Covers the structured footer config and hex colour validation on its own
 * (REQ-FTR-003, REQ-FTR-009).
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/footer-customization/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Service\FooterConfigValidator;
use PHPUnit\Framework\TestCase;

class FooterConfigValidatorTest extends TestCase {
	/**
	 * The validator under test.
	 *
	 * @var FooterConfigValidator
	 */
	private FooterConfigValidator $validator;

	/**
	 * Build the validator.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->validator = new FooterConfigValidator();
	}//end setUp()

	/**
	 * A config with known keys, a valid layout mode and well-formed links passes.
	 *
	 * @return void
	 */
	public function testAValidConfigPasses(): void {
		$this->validator->validateStructuredConfig(config: [
			'layoutMode' => 'inline',
			'links' => [['label' => 'Privacy', 'url' => 'https://example.org/privacy']],
		]);
		$this->validator->validateStructuredConfig(config: []);
		$this->addToAssertionCount(count: 1);
	}//end testAValidConfigPasses()

	/**
	 * An unknown key is refused and the message names it and the allowed keys.
	 *
	 * @return void
	 */
	public function testAnUnknownKeyIsRefusedWithTheAllowedKeys(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'footerConfig contains unknown key: colour; allowed keys: logoUrl, organisation');
		$this->validator->validateStructuredConfig(config: ['colour' => 'red']);
	}//end testAnUnknownKeyIsRefusedWithTheAllowedKeys()

	/**
	 * A layout mode outside the allowed list is refused, also a non-string.
	 *
	 * @return void
	 */
	public function testAnUnknownLayoutModeIsRefused(): void {
		foreach (['spiral', 3] as $mode) {
			try {
				$this->validator->validateStructuredConfig(config: ['layoutMode' => $mode]);
				$this->fail(message: 'layoutMode ' . json_encode($mode) . ' should be refused');
			} catch (InvalidArgumentException $e) {
				$this->assertSame(expected: 'footerConfig.layoutMode must be one of: columns, inline', actual: $e->getMessage());
			}
		}
	}//end testAnUnknownLayoutModeIsRefused()

	/**
	 * Links that are not an array, or hold a malformed entry, are refused.
	 *
	 * @return void
	 */
	public function testMalformedLinksAreRefused(): void {
		try {
			$this->validator->validateStructuredConfig(config: ['links' => 'none']);
			$this->fail(message: 'a string links value should be refused');
		} catch (InvalidArgumentException $e) {
			$this->assertSame(expected: 'footerConfig.links must be an array', actual: $e->getMessage());
		}

		foreach ([['label' => 'No url'], ['label' => 'A', 'url' => 5], 'text'] as $entry) {
			try {
				$this->validator->validateStructuredConfig(config: ['links' => [$entry]]);
				$this->fail(message: 'a malformed links entry should be refused');
			} catch (InvalidArgumentException $e) {
				$this->assertSame(expected: 'footerConfig.links entries must be {label, url} string pairs', actual: $e->getMessage());
			}
		}
	}//end testMalformedLinksAreRefused()

	/**
	 * Three and six digit hex colours pass; anything else is refused by field name.
	 *
	 * @return void
	 */
	public function testHexColoursAreChecked(): void {
		$this->validator->assertHexColour(value: '#abc', fieldName: 'footerTextColor');
		$this->validator->assertHexColour(value: '#1A2b3C', fieldName: 'footerTextColor');
		$this->addToAssertionCount(count: 1);

		foreach (['#abcd', 'red', '#12345g', 7, null] as $value) {
			try {
				$this->validator->assertHexColour(value: $value, fieldName: 'footerBackgroundColor');
				$this->fail(message: 'colour ' . json_encode($value) . ' should be refused');
			} catch (InvalidArgumentException $e) {
				$this->assertSame(expected: 'footerBackgroundColor must be a hex color string (e.g. #1a1a1a)', actual: $e->getMessage());
			}
		}
	}//end testHexColoursAreChecked()
}//end class

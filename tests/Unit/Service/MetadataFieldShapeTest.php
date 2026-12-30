<?php

/**
 * MetadataFieldShapeTest
 *
 * The shape rules of a dashboard metadata field definition: key, label, type
 * and options.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard-metadata-fields/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\MetadataField;
use OCA\LaunchPad\Exception\InvalidMetadataFieldException;
use OCA\LaunchPad\Service\MetadataFieldShape;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for MetadataFieldShape.
 */
#[CoversClass(\OCA\LaunchPad\Service\MetadataFieldShape::class)]
class MetadataFieldShapeTest extends TestCase {

	/**
	 * Keys that break the slug rule.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function badKeys(): array {
		return [
			'empty'        => ['', 'Field key must be 1..64 characters'],
			'too long'     => [str_repeat('a', 65), 'Field key must be 1..64 characters'],
			'upper case'   => ['Region', 'Field key must be lowercase alphanumeric with underscores only'],
			'with a dash'  => ['re-gion', 'Field key must be lowercase alphanumeric with underscores only'],
		];
	}//end badKeys()

	/**
	 * A malformed key is refused with the reason.
	 *
	 * @param string $key     The key.
	 * @param string $message The expected message.
	 *
	 * @return void
	 */
	#[DataProvider('badKeys')]
	public function testAMalformedKeyIsRefused(string $key, string $message): void {
		$this->expectException(exception: InvalidMetadataFieldException::class);
		$this->expectExceptionMessage(message: $message);

		(new MetadataFieldShape())->assertKey(key: $key);
	}//end testAMalformedKeyIsRefused()

	/**
	 * Keys at the boundary of the rule pass.
	 *
	 * @return void
	 */
	public function testAKeyOfTheAllowedShapePasses(): void {
		$shape = new MetadataFieldShape();
		$shape->assertKey(key: 'a');
		$shape->assertKey(key: str_repeat('a_1', 21).'x');

		$this->addToAssertionCount(count: 1);
	}//end testAKeyOfTheAllowedShapePasses()

	/**
	 * A label is 1 to 255 characters.
	 *
	 * @return void
	 */
	public function testALabelIsOneToTwoHundredFiftyFiveCharacters(): void {
		$shape = new MetadataFieldShape();
		$shape->assertLabel(label: 'x');
		$shape->assertLabel(label: str_repeat('x', 255));

		$this->expectException(exception: InvalidMetadataFieldException::class);
		$this->expectExceptionMessage(message: 'Field label must be 1..255 characters');
		$shape->assertLabel(label: str_repeat('x', 256));
	}//end testALabelIsOneToTwoHundredFiftyFiveCharacters()

	/**
	 * An empty label is refused.
	 *
	 * @return void
	 */
	public function testAnEmptyLabelIsRefused(): void {
		$this->expectException(exception: InvalidMetadataFieldException::class);

		(new MetadataFieldShape())->assertLabel(label: '');
	}//end testAnEmptyLabelIsRefused()

	/**
	 * Every supported type passes and an unknown one is named in the message.
	 *
	 * @return void
	 */
	public function testOnlyASupportedTypePasses(): void {
		$shape = new MetadataFieldShape();
		foreach (MetadataField::VALID_TYPES as $type) {
			$shape->assertType(type: $type);
		}

		$this->expectException(exception: InvalidMetadataFieldException::class);
		$this->expectExceptionMessage(message: "Unsupported field type 'colour'");
		$shape->assertType(type: 'colour');
	}//end testOnlyASupportedTypePasses()

	/**
	 * Select types need a non-empty list of non-empty strings.
	 *
	 * @return void
	 */
	public function testSelectTypesNeedNonEmptyStringOptions(): void {
		$shape = new MetadataFieldShape();
		$shape->assertOptions(type: MetadataField::TYPE_SELECT, options: ['north', 'south']);
		$shape->assertOptions(type: MetadataField::TYPE_MULTI_SELECT, options: ['a']);

		foreach ([null, [], ['a', ''], ['a', 3]] as $options) {
			try {
				$shape->assertOptions(type: MetadataField::TYPE_SELECT, options: $options);
				$this->fail(message: 'Options '.json_encode($options).' should have been refused');
			} catch (InvalidMetadataFieldException $exception) {
				$this->assertNotSame(expected: '', actual: $exception->getMessage());
			}
		}
	}//end testSelectTypesNeedNonEmptyStringOptions()

	/**
	 * A type that takes no options refuses a filled list and accepts none.
	 *
	 * @return void
	 */
	public function testOtherTypesTakeNoOptions(): void {
		$shape = new MetadataFieldShape();
		$type  = MetadataField::TYPE_TEXT;
		$shape->assertOptions(type: $type, options: null);
		$shape->assertOptions(type: $type, options: []);

		$this->expectException(exception: InvalidMetadataFieldException::class);
		$this->expectExceptionMessage(message: "Type 'text' does not support options");
		$shape->assertOptions(type: $type, options: ['a']);
	}//end testOtherTypesTakeNoOptions()
}//end class

<?php

/**
 * MetadataFieldShapeTest
 *
 * Unit tests for the shape rules of a metadata field definition.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\MetadataField;
use OCA\LaunchPad\Exception\InvalidMetadataFieldException;
use OCA\LaunchPad\Service\MetadataFieldShape;
use PHPUnit\Framework\TestCase;

class MetadataFieldShapeTest extends TestCase {
	private MetadataFieldShape $shape;

	protected function setUp(): void {
		$this->shape = new MetadataFieldShape();
	}

	public function testKeyAcceptsLowercaseSlug(): void {
		$this->shape->assertKey(key: 'case_number_2');
		$this->addToAssertionCount(1);
	}

	public function testKeyRefusesEmptyOverlongAndMalformed(): void {
		foreach (['', str_repeat('a', 65), 'Upper', 'has space', 'dash-ed'] as $key) {
			try {
				$this->shape->assertKey(key: $key);
				$this->fail('Expected a refusal for key ' . $key);
			} catch (InvalidMetadataFieldException $e) {
				$this->assertStringContainsString('Field key', $e->getMessage());
			}
		}
	}

	public function testLabelBounds(): void {
		$this->shape->assertLabel(label: str_repeat('a', 255));
		$this->expectException(InvalidMetadataFieldException::class);
		$this->shape->assertLabel(label: str_repeat('a', 256));
	}

	public function testLabelRefusesEmpty(): void {
		$this->expectException(InvalidMetadataFieldException::class);
		$this->shape->assertLabel(label: '');
	}

	public function testTypeRefusesUnknown(): void {
		$this->shape->assertType(type: MetadataField::TYPE_SELECT);
		$this->expectExceptionMessage("Unsupported field type 'bogus'");
		$this->shape->assertType(type: 'bogus');
	}

	public function testSelectTypesNeedNonEmptyStringOptions(): void {
		$this->shape->assertOptions(type: MetadataField::TYPE_SELECT, options: ['a', 'b']);
		$this->shape->assertOptions(type: MetadataField::TYPE_MULTI_SELECT, options: ['a']);
		foreach ([null, [], ['a', ''], ['a', 3]] as $options) {
			try {
				$this->shape->assertOptions(type: MetadataField::TYPE_SELECT, options: $options);
				$this->fail('Expected a refusal');
			} catch (InvalidMetadataFieldException $e) {
				$this->assertStringContainsString('options', strtolower($e->getMessage()));
			}
		}
	}

	public function testPlainTypesRefuseOptions(): void {
		$this->shape->assertOptions(type: MetadataField::TYPE_TEXT, options: null);
		$this->shape->assertOptions(type: MetadataField::TYPE_TEXT, options: []);
		$this->expectExceptionMessage("Type 'text' does not support options");
		$this->shape->assertOptions(type: MetadataField::TYPE_TEXT, options: ['x']);
	}
}

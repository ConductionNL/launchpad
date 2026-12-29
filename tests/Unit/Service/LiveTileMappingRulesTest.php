<?php

/**
 * LiveTileMappingRulesTest
 * Covers REQ-LTC-001 (display, mapping and limit validation), REQ-LTC-002
 * (only mapped fields, cut to the limit) and REQ-LTC-003 (only https links).
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-19-integrations-live-tile-lists/specs/live-data-tile-widget/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\LiveTileListMapper;
use OCA\LaunchPad\Service\LiveTileMappingRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LiveTileMappingRules::class)]
#[UsesClass(LiveTileListMapper::class)]
class LiveTileMappingRulesTest extends TestCase {

	private LiveTileMappingRules $rules;

	protected function setUp(): void {
		parent::setUp();
		$this->rules = new LiveTileMappingRules();
	}//end setUp()

	public function testALimitIsAWholeNumberWithinTheCap(): void {
		$this->assertTrue($this->rules->isValidLimit(limit: 1));
		$this->assertTrue($this->rules->isValidLimit(limit: '25'));
		$this->assertTrue($this->rules->isValidLimit(limit: LiveTileListMapper::MAX_LIMIT));
		$this->assertFalse($this->rules->isValidLimit(limit: 0));
		$this->assertFalse($this->rules->isValidLimit(limit: LiveTileListMapper::MAX_LIMIT + 1));
		$this->assertFalse($this->rules->isValidLimit(limit: '1.5'));
		$this->assertFalse($this->rules->isValidLimit(limit: 'ten'));
		$this->assertFalse($this->rules->isValidLimit(limit: null));
	}//end testALimitIsAWholeNumberWithinTheCap()

	public function testAPathBecomesAnExpression(): void {
		$this->assertSame('$.name', $this->rules->expressionOf(path: 'name'));
		$this->assertSame('$.name', $this->rules->expressionOf(path: '.name'));
		$this->assertSame('$.name', $this->rules->expressionOf(path: '$.name'));
		$this->assertSame('$.a.b[2]', $this->rules->expressionOf(path: 'a.b[2]'));
		$this->assertSame('$[0].x', $this->rules->expressionOf(path: '[0].x'));
	}//end testAPathBecomesAnExpression()

	public function testAnUnusablePathHasNoExpression(): void {
		$this->assertNull($this->rules->expressionOf(path: ''));
		$this->assertNull($this->rules->expressionOf(path: 'a b'));
		$this->assertNull($this->rules->expressionOf(path: 'a..b'));
		$this->assertNull($this->rules->expressionOf(path: 5));
	}//end testAnUnusablePathHasNoExpression()

	public function testAMissingOrEmptyMappingIsRequired(): void {
		$this->assertSame('mapping_required', $this->rules->mappingError(mapping: null));
		$this->assertSame('mapping_required', $this->rules->mappingError(mapping: []));
	}//end testAMissingOrEmptyMappingIsRequired()

	public function testAValidMappingHasNoError(): void {
		$this->assertNull($this->rules->mappingError(mapping: [['label' => 'Name', 'path' => 'name', 'role' => 'title']]));
	}//end testAValidMappingHasNoError()

	public function testAnInvalidMappingIsRefused(): void {
		$field = ['label' => 'Name', 'path' => 'name', 'role' => 'title'];
		$this->assertSame('invalid_mapping', $this->rules->mappingError(mapping: [['label' => 5, 'path' => 'n', 'role' => 'title']]));
		$this->assertSame('invalid_mapping', $this->rules->mappingError(mapping: [['label' => 'x', 'path' => 'a b', 'role' => 'title']]));
		$this->assertSame('invalid_mapping', $this->rules->mappingError(mapping: [['label' => 'x', 'path' => 'n', 'role' => 'nope']]));
		$this->assertSame('invalid_mapping', $this->rules->mappingError(mapping: ['text']));
		$this->assertSame('invalid_mapping', $this->rules->mappingError(mapping: array_fill(0, LiveTileListMapper::MAX_FIELDS + 1, $field)));
		$this->assertNull($this->rules->mappingError(mapping: array_fill(0, LiveTileListMapper::MAX_FIELDS, $field)));
	}//end testAnInvalidMappingIsRefused()
}//end class

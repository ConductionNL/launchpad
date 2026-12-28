<?php

/**
 * Unit tests for MetadataCriterionMatch.
 *
 * @category  Test
 * @package   Unit\Db
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Db;

use OCA\LaunchPad\Db\MetadataCriterionMatch;
use OCA\LaunchPad\Db\MetadataField;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * One metadata filter criterion against one stored value, per field type.
 *
 * @spec openspec/specs/dashboard-metadata-fields/spec.md
 */
class MetadataCriterionMatchTest extends TestCase {

	/**
	 * Field type, stored value, criterion and whether it matches.
	 *
	 * @return array<string, array{0: string, 1: string, 2: mixed, 3: bool}>
	 */
	public static function cases(): array {
		return [
			'text equal'               => [MetadataField::TYPE_TEXT, 'finance', 'finance', true],
			'text different'           => [MetadataField::TYPE_TEXT, 'finance', 'hr', false],
			'text never a range'       => [MetadataField::TYPE_TEXT, 'finance', ['min' => 1], false],
			'boolean as text'          => [MetadataField::TYPE_BOOLEAN, '1', 1, true],
			'number equal'             => [MetadataField::TYPE_NUMBER, '3', '3.0', true],
			'number not numeric'       => [MetadataField::TYPE_NUMBER, 'three', '3', false],
			'number criterion text'    => [MetadataField::TYPE_NUMBER, '3', 'three', false],
			'number inside range'      => [MetadataField::TYPE_NUMBER, '5', ['min' => 1, 'max' => 5], true],
			'number below range'       => [MetadataField::TYPE_NUMBER, '0', ['min' => 1], false],
			'number above range'       => [MetadataField::TYPE_NUMBER, '6', ['max' => 5], false],
			'date equal'               => [MetadataField::TYPE_DATE, '2026-12-01', '2026-12-01', true],
			'date inside range'        => [MetadataField::TYPE_DATE, '2026-12-01', ['after' => '2026-12-01', 'before' => '2026-12-31'], true],
			'date before range'        => [MetadataField::TYPE_DATE, '2026-11-30', ['after' => '2026-12-01'], false],
			'date after range'         => [MetadataField::TYPE_DATE, '2027-01-01', ['before' => '2026-12-31'], false],
			'multi-select member'      => [MetadataField::TYPE_MULTI_SELECT, '["red","blue"]', 'blue', true],
			'multi-select not member'  => [MetadataField::TYPE_MULTI_SELECT, '["red","blue"]', 'green', false],
			'multi-select plain text'  => [MetadataField::TYPE_MULTI_SELECT, 'red,blue', 'blue', true],
			'multi-select never array' => [MetadataField::TYPE_MULTI_SELECT, '["red"]', ['red'], false],
		];
	}//end cases()

	/**
	 * A stored value matches a criterion by its field's type.
	 *
	 * @param string $type      The field type.
	 * @param string $stored    The stored value.
	 * @param mixed  $criterion The filter criterion.
	 * @param bool   $expected  Whether it matches.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testAStoredValueMatchesByType(string $type, string $stored, mixed $criterion, bool $expected): void {
		$field = new MetadataField();
		$field->setType($type);

		$this->assertSame(
			expected: $expected,
			actual: (new MetadataCriterionMatch())->matches(field: $field, candidate: ['stored' => $stored, 'criterion' => $criterion])
		);
		$this->assertSame(expected: $expected, actual: $field->matches(storedValue: $stored, criterion: $criterion), message: 'through the field');
	}//end testAStoredValueMatchesByType()
}//end class

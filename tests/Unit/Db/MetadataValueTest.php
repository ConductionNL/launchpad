<?php

/**
 * MetadataValueTest
 *
 * Unit tests for the MetadataValue entity: the integer column types, the
 * empty defaults and the serialised shape the metadata endpoints return.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Db
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard-metadata-fields/spec.md
 */

declare(strict_types=1);

namespace Unit\Db;

use OCA\LaunchPad\Db\MetadataValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the typed columns and the JSON shape of a stored metadata value.
 */
#[CoversClass(\OCA\LaunchPad\Db\MetadataValue::class)]
class MetadataValueTest extends TestCase {

	/**
	 * The id and the field id are integer columns.
	 *
	 * @return void
	 */
	public function testIdAndFieldIdAreIntegerColumns(): void {
		$types = (new MetadataValue())->getFieldTypes();
		$this->assertSame('integer', $types['id']);
		$this->assertSame('integer', $types['fieldId']);
	}

	/**
	 * A new record has an empty dashboard, field zero and an empty value.
	 *
	 * @return void
	 */
	public function testANewRecordIsEmpty(): void {
		$value = new MetadataValue();
		$this->assertSame('', $value->getDashboardUuid());
		$this->assertSame(0, $value->getFieldId());
		$this->assertSame('', $value->getValue());
	}

	/**
	 * A field id set from a numeric string is stored as an integer.
	 *
	 * @return void
	 */
	public function testAStringFieldIdIsCastToInteger(): void {
		$value = new MetadataValue();
		$value->setFieldId('7');
		$this->assertSame(7, $value->getFieldId());
	}

	/**
	 * The serialised record carries exactly the id, dashboard, field and value.
	 *
	 * @return void
	 */
	public function testJsonSerializeCarriesTheTupleAndTheValue(): void {
		$value = new MetadataValue();
		$value->setId(12);
		$value->setDashboardUuid('d-1');
		$value->setFieldId(3);
		$value->setValue('2026-12-29');
		$this->assertSame(
			['id' => 12, 'dashboardUuid' => 'd-1', 'fieldId' => 3, 'value' => '2026-12-29'],
			$value->jsonSerialize()
		);
	}
}//end class

<?php

/**
 * CalculatedFieldServerFieldsTest
 *
 * @category  Test
 * @package   Unit\Service\CalculatedFields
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

namespace Unit\Service\CalculatedFields;

use OCA\LaunchPad\Service\CalculatedFields\CalculatedFieldMaterialiser;
use OCA\LaunchPad\Service\CalculatedFields\CalculatedFieldServerFields;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Server-side calculated fields: the plan before a save, the write to the source
 * schema after it, and what happens when the schema is gone or cannot be written.
 */
#[CoversClass(CalculatedFieldServerFields::class)]
class CalculatedFieldServerFieldsTest extends TestCase {

	/**
	 * @var CalculatedFieldMaterialiser&MockObject
	 */
	private CalculatedFieldMaterialiser $materialiser;

	/**
	 * Build the materialiser double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->materialiser = $this->createMock(type: CalculatedFieldMaterialiser::class);
	}//end setUp()

	/**
	 * A plan that needs one server property on the fields given.
	 *
	 * @param array<int, array<string, mixed>> $fields     The planned fields.
	 * @param array<string, mixed>             $properties The properties to write.
	 *
	 * @return array<string, mixed>
	 */
	private static function planned(array $fields, array $properties): array {
		return ['fields' => $fields, 'properties' => $properties, 'warnings' => []];
	}//end planned()

	/**
	 * Without a materialiser the fields pass through unchanged.
	 *
	 * @return void
	 */
	public function testPlanPassesFieldsThroughWithoutAMaterialiser(): void {
		$result = (new CalculatedFieldServerFields())->plan(id: 'w1', fields: [['key' => 'a']]);

		$this->assertSame(expected: ['fields' => [['key' => 'a']], 'warnings' => []], actual: $result);
	}//end testPlanPassesFieldsThroughWithoutAMaterialiser()

	/**
	 * With OpenRegister available the plan's fields and warnings are returned.
	 *
	 * @return void
	 */
	public function testPlanReturnsThePlannedFieldsWhenAvailable(): void {
		$this->materialiser->method('plan')->willReturn(
			['fields' => [['key' => 'a', 'serverComputedFieldId' => 'w1_a']], 'properties' => ['w1_a' => []], 'warnings' => ['w']]
		);
		$this->materialiser->method('isAvailable')->willReturn(true);
		$this->materialiser->expects($this->never())->method('downgradeAll');

		$result = (new CalculatedFieldServerFields(materialiser: $this->materialiser))->plan(id: 'w1', fields: [['key' => 'a']]);

		$this->assertSame(expected: [['key' => 'a', 'serverComputedFieldId' => 'w1_a']], actual: $result['fields']);
		$this->assertSame(expected: ['w'], actual: $result['warnings']);
	}//end testPlanReturnsThePlannedFieldsWhenAvailable()

	/**
	 * When server properties are planned but OpenRegister is down, every field is downgraded and the warnings are joined.
	 *
	 * @return void
	 */
	public function testPlanDowngradesWhenOpenRegisterIsUnavailable(): void {
		$this->materialiser->method('plan')->willReturn(self::planned(fields: [['key' => 'a']], properties: ['w1_a' => []]) + []);
		$this->materialiser->method('isAvailable')->willReturn(false);
		$this->materialiser->expects($this->once())->method('downgradeAll')
			->with([['key' => 'a']], 'OpenRegister is unavailable')
			->willReturn(['fields' => [['key' => 'a', 'client' => true]], 'warnings' => ['down']]);

		$result = (new CalculatedFieldServerFields(materialiser: $this->materialiser))->plan(id: 'w1', fields: [['key' => 'a']]);

		$this->assertSame(expected: [['key' => 'a', 'client' => true]], actual: $result['fields']);
		$this->assertSame(expected: ['down'], actual: $result['warnings']);
	}//end testPlanDowngradesWhenOpenRegisterIsUnavailable()

	/**
	 * A plan with no server properties is not downgraded even when OpenRegister is down.
	 *
	 * @return void
	 */
	public function testPlanWithoutServerPropertiesIsNotDowngraded(): void {
		$this->materialiser->method('plan')->willReturn(self::planned(fields: [['key' => 'a']], properties: []));
		$this->materialiser->method('isAvailable')->willReturn(false);
		$this->materialiser->expects($this->never())->method('downgradeAll');

		$result = (new CalculatedFieldServerFields(materialiser: $this->materialiser))->plan(id: 'w1', fields: [['key' => 'a']]);

		$this->assertSame(expected: [['key' => 'a']], actual: $result['fields']);
	}//end testPlanWithoutServerPropertiesIsNotDowngraded()

	/**
	 * Materialising does nothing without a materialiser or while OpenRegister is down.
	 *
	 * @return void
	 */
	public function testMaterialiseDoesNothingWhenUnavailable(): void {
		$expected = ['fields' => [['key' => 'a']], 'warnings' => [], 'changed' => false];

		$none = (new CalculatedFieldServerFields())->materialise(id: 'w1', fields: [['key' => 'a']], source: 'register/schema');
		$this->materialiser->method('isAvailable')->willReturn(false);
		$this->materialiser->expects($this->never())->method('write');
		$down = (new CalculatedFieldServerFields(materialiser: $this->materialiser))
			->materialise(id: 'w1', fields: [['key' => 'a']], source: 'register/schema');

		$this->assertSame(expected: $expected, actual: $none);
		$this->assertSame(expected: $expected, actual: $down);
	}//end testMaterialiseDoesNothingWhenUnavailable()

	/**
	 * The planned properties are written to the schema of the source, and a changed plan reports changed.
	 *
	 * @return void
	 */
	public function testMaterialiseWritesThePlannedProperties(): void {
		$planned = [['key' => 'a', 'serverComputedFieldId' => 'w1_a']];
		$this->materialiser->method('isAvailable')->willReturn(true);
		$this->materialiser->method('plan')->willReturn(self::planned(fields: $planned, properties: ['w1_a' => ['type' => 'number']]));
		$this->materialiser->expects($this->once())->method('write')->with('schema9', 'w1', ['w1_a' => ['type' => 'number']])->willReturn(true);

		$result = (new CalculatedFieldServerFields(materialiser: $this->materialiser))
			->materialise(id: 'w1', fields: [['key' => 'a']], source: 'reg/schema9');

		$this->assertSame(expected: ['fields' => $planned, 'warnings' => [], 'changed' => true], actual: $result);
	}//end testMaterialiseWritesThePlannedProperties()

	/**
	 * A source without a schema part, or a plan with nothing to write, writes nothing.
	 *
	 * @return void
	 */
	public function testMaterialiseWritesNothingWithoutASchemaOrProperties(): void {
		$this->materialiser->method('isAvailable')->willReturn(true);
		$this->materialiser->method('plan')->willReturn(self::planned(fields: [['key' => 'a']], properties: ['w1_a' => []]));
		$this->materialiser->expects($this->never())->method('write');
		$tool = new CalculatedFieldServerFields(materialiser: $this->materialiser);

		$noSchema = $tool->materialise(id: 'w1', fields: [['key' => 'a']], source: 'noslash');

		$this->assertSame(expected: ['fields' => [['key' => 'a']], 'warnings' => [], 'changed' => false], actual: $noSchema);
	}//end testMaterialiseWritesNothingWithoutASchemaOrProperties()

	/**
	 * When the schema cannot be updated the fields are downgraded, and changed follows the downgrade warnings.
	 *
	 * @return void
	 */
	public function testMaterialiseDowngradesWhenTheWriteFails(): void {
		$this->materialiser->method('isAvailable')->willReturn(true);
		$this->materialiser->method('plan')->willReturn(self::planned(fields: [['key' => 'a']], properties: ['w1_a' => []]));
		$this->materialiser->method('write')->willThrowException(new RuntimeException('schema locked'));
		$this->materialiser->expects($this->once())->method('downgradeAll')
			->with([['key' => 'a']], 'the source schema could not be updated')
			->willReturn(['fields' => [['key' => 'a', 'client' => true]], 'warnings' => ['down']]);

		$result = (new CalculatedFieldServerFields(materialiser: $this->materialiser))
			->materialise(id: 'w1', fields: [['key' => 'a']], source: 'reg/schema9');

		$this->assertSame(
			expected: ['fields' => [['key' => 'a', 'client' => true]], 'warnings' => ['down'], 'changed' => true],
			actual: $result
		);
	}//end testMaterialiseDowngradesWhenTheWriteFails()

	/**
	 * Moving a widget to another schema removes its properties from the old schema first.
	 *
	 * @return void
	 */
	public function testMaterialiseLeavesTheOldSchemaWhenTheSourceMoves(): void {
		$this->materialiser->method('isAvailable')->willReturn(true);
		$this->materialiser->method('plan')->willReturn(self::planned(fields: [['key' => 'a']], properties: []));
		$this->materialiser->expects($this->once())->method('remove')->with('old', 'w1')->willReturn(true);

		$result = (new CalculatedFieldServerFields(materialiser: $this->materialiser))->materialise(
			id: 'w1',
			fields: [['key' => 'a']],
			source: 'reg/new',
			previous: ['source' => 'reg/old', 'calculatedFields' => [['serverComputedFieldId' => 'w1_a']]]
		);

		$this->assertSame(expected: [], actual: $result['warnings']);
		$this->assertFalse(condition: $result['changed']);
	}//end testMaterialiseLeavesTheOldSchemaWhenTheSourceMoves()

	/**
	 * A failed removal is reported as a warning naming the problem; a successful or impossible one is silent.
	 *
	 * @return void
	 */
	public function testCleanupReportsAFailedRemovalOnly(): void {
		$this->materialiser->method('isAvailable')->willReturn(true);
		$this->materialiser->method('remove')->willThrowException(new RuntimeException('gone'));
		$tool = new CalculatedFieldServerFields(materialiser: $this->materialiser);

		$this->assertSame(
			expected: [[
				'warning' => 'server_fields_not_removed',
				'field'   => '',
				'reason'  => 'the calculated properties on the source schema could not be removed',
			]],
			actual: $tool->cleanup(id: 'w1', source: 'reg/schema9')
		);
		$this->assertSame(expected: [], actual: $tool->cleanup(id: 'w1', source: 'noslash'));
		$this->assertSame(expected: [], actual: (new CalculatedFieldServerFields())->cleanup(id: 'w1', source: 'reg/schema9'));
	}//end testCleanupReportsAFailedRemovalOnly()

	/**
	 * Only a list that holds a field with a non-empty server id has server fields.
	 *
	 * @return void
	 */
	public function testHasServerFieldsNeedsANonEmptyServerId(): void {
		$tool = new CalculatedFieldServerFields();

		$this->assertTrue(condition: $tool->hasServerFields(fields: [['key' => 'a'], ['serverComputedFieldId' => 'w1_b']]));
		$this->assertFalse(condition: $tool->hasServerFields(fields: [['serverComputedFieldId' => '']]));
		$this->assertFalse(condition: $tool->hasServerFields(fields: [['serverComputedFieldId' => 5], 'text']));
		$this->assertFalse(condition: $tool->hasServerFields(fields: 'nope'));
	}//end testHasServerFieldsNeedsANonEmptyServerId()

	/**
	 * The schema is whatever follows the first slash of the source key, and empty without one.
	 *
	 * @return void
	 */
	public function testSchemaOfTakesTheTextAfterTheFirstSlash(): void {
		$tool = new CalculatedFieldServerFields();

		$this->assertSame(expected: 'schema9', actual: $tool->schemaOf(sourceKey: 'reg/schema9'));
		$this->assertSame(expected: 'a/b', actual: $tool->schemaOf(sourceKey: 'reg/a/b'));
		$this->assertSame(expected: '', actual: $tool->schemaOf(sourceKey: 'noslash'));
		$this->assertSame(expected: '', actual: $tool->schemaOf(sourceKey: ''));
	}//end testSchemaOfTakesTheTextAfterTheFirstSlash()
}//end class

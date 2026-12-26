<?php

/**
 * CalculatedFieldMaterialiserTest
 *
 * The materialiser on its own: a date field becomes a date-time string
 * property, downgradeAll() leaves fields that were never materialised
 * alone, and without OpenRegister (no container, or a container that
 * cannot resolve the mapper) it is unavailable and refuses to write.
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
 *
 * @spec openspec/changes/widget-calculated-fields/tasks.md#task-26
 */

declare(strict_types=1);

namespace Unit\Service\CalculatedFields;

use OCA\LaunchPad\Service\CalculatedFields\CalculatedFieldCalculationTranslator;
use OCA\LaunchPad\Service\CalculatedFields\CalculatedFieldMaterialiser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Direct tests of CalculatedFieldMaterialiser.
 */
#[CoversClass(CalculatedFieldMaterialiser::class)]
#[UsesClass(CalculatedFieldCalculationTranslator::class)]
class CalculatedFieldMaterialiserTest extends TestCase {

	/**
	 * A date field is declared as a string with the date-time format; its calculation keeps type date.
	 *
	 * @return void
	 */
	public function testADateFieldBecomesADateTimeStringProperty(): void {
		$materialiser = new CalculatedFieldMaterialiser(translator: new CalculatedFieldCalculationTranslator());

		$plan = $materialiser->plan(
			widgetId: 'w1',
			fields: [
				[
					'name'               => 'due',
					'label'              => 'Due',
					'expression'         => 'deadline',
					'compiledExpression' => ['type' => 'fieldRef', 'source' => 'self', 'path' => 'deadline'],
					'returnType'         => 'date',
					'evaluationMode'     => 'server',
				],
			]
		);

		$key = CalculatedFieldMaterialiser::fieldKey(widgetId: 'w1', name: 'due');
		$this->assertSame($key, $plan['fields'][0]['serverComputedFieldId']);
		$this->assertSame('string', $plan['properties'][$key]['type']);
		$this->assertSame('date-time', $plan['properties'][$key]['format']);
		$this->assertSame(['type' => 'date', 'expression' => ['prop' => 'deadline']], $plan['properties'][$key]['calculation']);
	}//end testADateFieldBecomesADateTimeStringProperty()

	/**
	 * A field that uses another calculated field is listed after it, whatever order they were declared in.
	 *
	 * @return void
	 */
	public function testAFieldComesAfterTheFieldItDependsOn(): void {
		$materialiser = new CalculatedFieldMaterialiser(translator: new CalculatedFieldCalculationTranslator());

		$plan = $materialiser->plan(
			widgetId: 'w1',
			fields: [
				['name' => 'b', 'compiledExpression' => ['type' => 'calculatedRef', 'name' => 'a'], 'returnType' => 'number', 'evaluationMode' => 'both'],
				['name' => 'a', 'compiledExpression' => ['type' => 'literal', 'value' => 1], 'returnType' => 'number', 'evaluationMode' => 'both'],
			]
		);

		$this->assertSame(
			[
				CalculatedFieldMaterialiser::fieldKey(widgetId: 'w1', name: 'a'),
				CalculatedFieldMaterialiser::fieldKey(widgetId: 'w1', name: 'b'),
			],
			array_keys($plan['properties'])
		);
	}//end testAFieldComesAfterTheFieldItDependsOn()

	/**
	 * A number field gets no format.
	 *
	 * @return void
	 */
	public function testANumberFieldHasNoFormat(): void {
		$materialiser = new CalculatedFieldMaterialiser(translator: new CalculatedFieldCalculationTranslator());

		$plan = $materialiser->plan(
			widgetId: 'w1',
			fields: [['name' => 'n', 'compiledExpression' => ['type' => 'literal', 'value' => 1], 'returnType' => 'number', 'evaluationMode' => 'both']]
		);

		$property = $plan['properties'][CalculatedFieldMaterialiser::fieldKey(widgetId: 'w1', name: 'n')];
		$this->assertSame('number', $property['type']);
		$this->assertArrayNotHasKey('format', $property);
		$this->assertSame('n', $property['title']);
	}//end testANumberFieldHasNoFormat()

	/**
	 * The format options belong to the widget renderer: the materialised property is the raw number or date, with
	 * no pattern, locale or currency on it.
	 *
	 * @return void
	 */
	public function testFormatOptionsDoNotReachTheMaterialisedProperty(): void {
		$materialiser = new CalculatedFieldMaterialiser(translator: new CalculatedFieldCalculationTranslator());

		$plan = $materialiser->plan(
			widgetId: 'w1',
			fields: [
				[
					'name'               => 'due',
					'compiledExpression' => ['type' => 'fieldRef', 'source' => 'self', 'path' => 'deadline'],
					'returnType'         => 'date',
					'evaluationMode'     => 'server',
					'formatOptions'      => ['pattern' => 'dd MMM yyyy', 'locale' => 'nl-NL'],
				],
				[
					'name'               => 'total',
					'compiledExpression' => ['type' => 'literal', 'value' => 1],
					'returnType'         => 'number',
					'evaluationMode'     => 'server',
					'formatOptions'      => ['style' => 'currency', 'currency' => 'EUR', 'locale' => 'nl-NL'],
				],
			]
		);

		$date   = $plan['properties'][CalculatedFieldMaterialiser::fieldKey(widgetId: 'w1', name: 'due')];
		$number = $plan['properties'][CalculatedFieldMaterialiser::fieldKey(widgetId: 'w1', name: 'total')];
		$this->assertSame('date-time', $date['format']);
		$this->assertSame('number', $number['type']);
		$this->assertArrayNotHasKey('format', $number);
		$this->assertStringNotContainsString('nl-NL', (string) json_encode($plan['properties']));
		$this->assertStringNotContainsString('currency', (string) json_encode($plan['properties']));
	}//end testFormatOptionsDoNotReachTheMaterialisedProperty()

	/**
	 * Only materialised fields are downgraded; a client field passes through without a warning.
	 *
	 * @return void
	 */
	public function testDowngradeAllSkipsFieldsThatWereNotMaterialised(): void {
		$materialiser = new CalculatedFieldMaterialiser(translator: new CalculatedFieldCalculationTranslator());

		$result = $materialiser->downgradeAll(
			fields: [
				['name' => 'a', 'evaluationMode' => 'client', 'serverComputedFieldId' => null],
				['name' => 'b', 'evaluationMode' => 'server', 'serverComputedFieldId' => 'lp_calc__w1__b'],
			],
			reason: 'Schema refused'
		);

		$this->assertSame('client', $result['fields'][0]['evaluationMode']);
		$this->assertSame('client', $result['fields'][1]['evaluationMode']);
		$this->assertNull($result['fields'][1]['serverComputedFieldId']);
		$this->assertCount(1, $result['warnings']);
		$this->assertSame('b', $result['warnings'][0]['field']);
		$this->assertSame("Schema refused; evaluationMode downgraded from 'server' to 'client'", $result['warnings'][0]['reason']);
	}//end testDowngradeAllSkipsFieldsThatWereNotMaterialised()

	/**
	 * Without a container OpenRegister is unavailable and write() refuses.
	 *
	 * @return void
	 */
	public function testWithoutAContainerWriteRefuses(): void {
		$materialiser = new CalculatedFieldMaterialiser(translator: new CalculatedFieldCalculationTranslator());

		$this->assertFalse($materialiser->isAvailable());
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('OpenRegister is unavailable.');
		$materialiser->write(schemaId: 'orders', widgetId: 'w1', properties: []);
	}//end testWithoutAContainerWriteRefuses()

	/**
	 * A container that cannot resolve the mapper, or resolves it to a non-object, is unavailable.
	 *
	 * @return void
	 */
	public function testAnUnresolvableMapperIsUnavailable(): void {
		$throwing = $this->createMock(ContainerInterface::class);
		$throwing->expects($this->once())->method('get')->with('OCA\\OpenRegister\\Db\\SchemaMapper')->willThrowException(new RuntimeException('no app'));
		$this->assertFalse((new CalculatedFieldMaterialiser(translator: new CalculatedFieldCalculationTranslator(), container: $throwing))->isAvailable());

		$scalar = $this->createMock(ContainerInterface::class);
		$scalar->method('get')->willReturn('not a mapper');
		$this->assertFalse((new CalculatedFieldMaterialiser(translator: new CalculatedFieldCalculationTranslator(), container: $scalar))->isAvailable());
	}//end testAnUnresolvableMapperIsUnavailable()

	/**
	 * A schema whose properties are not an array is treated as having none, and is written.
	 *
	 * @return void
	 */
	public function testASchemaWithoutPropertiesIsWritten(): void {
		$schema = new class {
			/**
			 * The properties written.
			 *
			 * @var array<string,mixed>|null
			 */
			public ?array $written = null;

			/**
			 * No properties at all.
			 *
			 * @return null
			 */
			public function getProperties(): mixed {
				return null;
			}

			/**
			 * Record the properties.
			 *
			 * @param array<string,mixed> $properties The properties.
			 *
			 * @return void
			 */
			public function setProperties(array $properties): void {
				$this->written = $properties;
			}
		};
		$mapper = new class ($schema) {
			/**
			 * Constructor.
			 *
			 * @param object $schema The schema find() returns.
			 */
			public function __construct(public object $schema) {
			}

			/**
			 * Find the schema.
			 *
			 * @param string $id            The id.
			 * @param bool   $_rbac         RBAC.
			 * @param bool   $_multitenancy Multitenancy.
			 *
			 * @return object
			 */
			public function find(string $id, bool $_rbac=false, bool $_multitenancy=false): object {
				return $this->schema;
			}

			/**
			 * Write the schema.
			 *
			 * @param object $schema The schema.
			 *
			 * @return object
			 */
			public function update(object $schema): object {
				return $schema;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($mapper);

		$materialiser = new CalculatedFieldMaterialiser(translator: new CalculatedFieldCalculationTranslator(), container: $container);
		$this->assertTrue($materialiser->write(schemaId: 'orders', widgetId: 'w1', properties: ['lp_x' => ['type' => 'number']]));
		$this->assertSame(['lp_x' => ['type' => 'number']], $schema->written);
	}//end testASchemaWithoutPropertiesIsWritten()
}//end class

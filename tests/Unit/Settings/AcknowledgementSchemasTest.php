<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The receipt and request schemas of the acknowledgements-report-template register fragment.
 *
 * @spec openspec/changes/acknowledgements-report-template/proposal.md
 */
#[CoversNothing]
class AcknowledgementSchemasTest extends TestCase {

	/**
	 * The decoded fragment.
	 *
	 * @return array<string, mixed>
	 */
	private static function fragment(): array {
		return json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/acknowledgements-report-template.json'), true, 512, JSON_THROW_ON_ERROR);
	}//end fragment()

	/**
	 * Both schemas are declared and listed on the launchpad register.
	 *
	 * @return void
	 */
	public function testBothSchemasAreDeclaredAndRegistered(): void {
		$fragment = self::fragment();
		$names    = ['acknowledgement_receipt', 'acknowledgement_request'];
		foreach ($names as $name) {
			$this->assertSame($name, $fragment['components']['schemas'][$name]['slug'] ?? null, $name);
		}

		$this->assertSame($names, $fragment['components']['registers']['launchpad']['schemas']);
	}//end testBothSchemasAreDeclaredAndRegistered()

	/**
	 * A receipt carries the four fields of the table it replaces, all required, and nothing secret.
	 *
	 * @return void
	 */
	public function testAReceiptCarriesTheFieldsOfTheOldTable(): void {
		$receipt = self::fragment()['components']['schemas']['acknowledgement_receipt'];

		$this->assertSame(['announcementKey', 'contentVersion', 'userId', 'acknowledgedAt'], $receipt['required']);
		$this->assertSame(['announcementKey', 'contentVersion', 'userId', 'acknowledgedAt'], array_keys($receipt['properties']));
		$this->assertSame('integer', $receipt['properties']['contentVersion']['type']);
		$this->assertSame('date-time', $receipt['properties']['acknowledgedAt']['format']);
	}//end testAReceiptCarriesTheFieldsOfTheOldTable()

	/**
	 * A request names its audience as user ids, so the report can subtract the receipts from it.
	 *
	 * @return void
	 */
	public function testARequestNamesItsAudience(): void {
		$request = self::fragment()['components']['schemas']['acknowledgement_request'];

		$this->assertSame(['announcementKey', 'contentVersion', 'audience'], $request['required']);
		$this->assertSame('array', $request['properties']['audience']['type']);
		$this->assertSame('string', $request['properties']['audience']['items']['type']);
		$this->assertArrayHasKey('deadline', $request['properties']);
	}//end testARequestNamesItsAudience()

	/**
	 * Every property has an English title and a description.
	 *
	 * @return void
	 */
	public function testEveryPropertyHasATitleAndDescription(): void {
		foreach (self::fragment()['components']['schemas'] as $slug => $schema) {
			foreach ($schema['properties'] as $key => $property) {
				$this->assertNotSame('', (string)($property['title'] ?? ''), "$slug.$key title");
				$this->assertNotSame('', (string)($property['description'] ?? ''), "$slug.$key description");
			}
		}
	}//end testEveryPropertyHasATitleAndDescription()
	/**
	 * The template counts the receipts of one announcement version, which the render names as parameters.
	 *
	 * @return void
	 */
	public function testTheTemplateCountsTheReceiptsOfOneVersion(): void {
		$template = self::fragment()['components']['objects'][0];

		$this->assertSame('acknowledgements', $template['slug']);
		$this->assertSame(['register' => 'report-templates', 'schema' => 'report-templates', 'slug' => 'acknowledgements'], $template['@self']);
		$this->assertSame('acknowledgement_receipt', $template['dataSource']['schema']);
		$this->assertSame(['announcementKey', 'contentVersion'], array_column($template['parameters'], 'name'));
		$this->assertSame(['$param' => 'contentVersion'], $template['dataSource']['filters']['contentVersion']);
		$this->assertSame(['acknowledged', 'pending', 'overdue', 'perReader', 'perDay'], array_column($template['sections'], 'key'));
		$this->assertContains('csv', $template['formats']);
	}//end testTheTemplateCountsTheReceiptsOfOneVersion()

	/**
	 * Pending and overdue are the audience of the version minus its receipts, worked out by the engine.
	 *
	 * @return void
	 */
	public function testPendingAndOverdueSubtractTheReceiptsFromTheAudience(): void {
		$sections = array_column(self::fragment()['components']['objects'][0]['sections'], null, 'key');
		$expected = [
			'from'     => ['schema' => 'acknowledgement_request', 'expand' => 'audience'],
			'subtract' => 'acknowledgement_receipt',
			'on'       => [['from' => 'audience', 'subtract' => 'userId'], 'announcementKey', 'contentVersion'],
		];

		foreach (['pending', 'overdue'] as $key) {
			$this->assertSame('metric', $sections[$key]['type']);
			$this->assertSame($expected, $sections[$key]['difference']);
			$this->assertSame('resolvedAt', $sections[$key]['dateField']);
		}

		$this->assertArrayNotHasKey('condition', $sections['pending']);
		$this->assertSame('deadline < TODAY', $sections['overdue']['condition']);
	}//end testPendingAndOverdueSubtractTheReceiptsFromTheAudience()
}//end class

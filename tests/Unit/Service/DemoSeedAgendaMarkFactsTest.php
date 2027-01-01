<?php

/**
 * DemoSeedAgendaMarkFactsTest
 *
 * The seed facts behind two kvk Dashboard agenda scenarios (a counter
 * appointment, a call back) and the Zuiddrecht Start dashboard's "My work"
 * row.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use PHPUnit\Framework\TestCase;

/**
 * Reads the seed files the scenarios name.
 */
class DemoSeedAgendaMarkFactsTest extends TestCase {

	/**
	 * The folder of the seed files.
	 *
	 * @var string
	 */
	private const SEEDS = __DIR__ . '/../../../data/demo-seed/';

	/**
	 * The widgets of one dashboard of a seed.
	 *
	 * @param string $seed The seed file name without `.json`.
	 * @param string $name The dashboard name.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function widgetsOf(string $seed, string $name): array {
		$data = json_decode(json: (string)file_get_contents(self::SEEDS . $seed . '.json'), associative: true);
		foreach ($data['dashboards'] as $dashboard) {
			if ($dashboard['name'] === $name) {
				return $dashboard['widgets'];
			}
		}

		self::fail(message: 'No dashboard ' . $name . ' in ' . $seed);
	}//end widgetsOf()

	/**
	 * The kvk Dashboard's agenda placement.
	 *
	 * @return array<string, mixed>
	 */
	private static function kvkAgenda(): array {
		$agendas = array_values(
			array_filter(
				self::widgetsOf(seed: 'kvk-boards', name: 'Dashboard'),
				static fn (array $widget): bool => ($widget['customTitle'] ?? null) === 'Agenda'
			)
		);
		self::assertCount(expectedCount: 1, haystack: $agendas);

		return $agendas[0];
	}//end kvkAgenda()

	/**
	 * The variant an appointment at this place is marked with.
	 *
	 * @param string $location The appointment's place.
	 *
	 * @return string|null The first matching rule's variant.
	 */
	private static function variantFor(string $location): ?string {
		foreach (self::kvkAgenda()['content']['markVariantWhen'] as $rule) {
			self::assertSame(expected: 'location', actual: $rule['field']);
			if (str_contains(haystack: $location, needle: $rule['contains']) === true) {
				return $rule['variant'];
			}
		}

		return null;
	}//end variantFor()

	/**
	 * An appointment at "balie 2" takes the counter mark, drawn in the kvk action colour.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#scenario-a-counter-appointment
	 */
	public function testACounterAppointmentTakesTheCounterMark(): void {
		$this->assertSame(expected: 'counter', actual: self::variantFor(location: 'balie 2'));
		$this->assertStringContainsString(
			needle: 'kvk-basis-color-action-1-bg-default',
			haystack: self::kvkAgenda()['styleConfig']['cssVars']['--cn-calendar-mark-counter']
		);
	}//end testACounterAppointmentTakesTheCounterMark()

	/**
	 * An appointment at place "telefonisch" takes the phone mark, drawn in the kvk warning colour.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#scenario-a-call-back
	 */
	public function testACallBackTakesThePhoneMark(): void {
		$this->assertSame(expected: 'phone', actual: self::variantFor(location: 'telefonisch'));
		$this->assertStringContainsString(
			needle: 'kvk-basis-color-warning-bg-default',
			haystack: self::kvkAgenda()['styleConfig']['cssVars']['--cn-calendar-mark-phone']
		);
	}//end testACallBackTakesThePhoneMark()

	/**
	 * The Start dashboard's "My work" heading draws no rule and its four count cards stand in one row of equal width.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-seed/spec.md#scenario-pieter-opens-start
	 */
	public function testMyWorkHasNoRuleAndFourEqualCards(): void {
		$widgets = self::widgetsOf(seed: 'zuiddrecht-boards', name: 'Start');
		$headings = array_values(
			array_filter(
				$widgets,
				static fn (array $widget): bool => $widget['widgetId'] === 'section-heading'
					&& ($widget['content']['title'] ?? null) === 'My work'
			)
		);
		$this->assertCount(expectedCount: 1, haystack: $headings);
		$this->assertFalse(condition: $headings[0]['content']['showRule']);

		$cards = array_values(
			array_filter(
				$widgets,
				static fn (array $widget): bool => $widget['widgetId'] === 'stat'
			)
		);
		$this->assertCount(expectedCount: 4, haystack: $cards);
		$this->assertSame(expected: [0, 3, 6, 9], actual: array_column(array: $cards, column_key: 'gridX'));
		$this->assertSame(expected: [3, 3, 3, 3], actual: array_column(array: $cards, column_key: 'gridWidth'));
		$this->assertCount(expectedCount: 1, haystack: array_unique(array_column(array: $cards, column_key: 'gridY')));
	}//end testMyWorkHasNoRuleAndFourEqualCards()
}//end class

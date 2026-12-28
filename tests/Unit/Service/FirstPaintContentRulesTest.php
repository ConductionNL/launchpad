<?php

/**
 * FirstPaintContentRulesTest
 *
 * Unit tests for FirstPaintContentRules: the shape the first matching content rule names.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\FirstPaintContentRules;
use PHPUnit\Framework\TestCase;

/**
 * Which content rule names a placement's shape.
 */
class FirstPaintContentRulesTest extends TestCase {

	/**
	 * A rule matches on equals, on in, or on a present non-empty field; the first match wins.
	 *
	 * @return void
	 */
	public function testTheFirstMatchingRuleNamesTheShape(): void {
		$rules = [
			['field' => 'mode', 'equals' => 'grid', 'shape' => 'tiles'],
			['field' => 'mode', 'in' => ['list', 'compact'], 'shape' => 'rows'],
			['field' => 'image', 'shape' => 'block'],
		];
		$shapes = new FirstPaintContentRules();

		$this->assertSame(expected: 'tiles', actual: $shapes->shapeFor(rules: $rules, content: ['mode' => 'grid']));
		$this->assertSame(expected: 'rows', actual: $shapes->shapeFor(rules: $rules, content: ['mode' => 'compact']));
		$this->assertSame(expected: 'block', actual: $shapes->shapeFor(rules: $rules, content: ['image' => 'a.png']));
		$this->assertNull($shapes->shapeFor(rules: $rules, content: ['image' => '']));
		$this->assertNull($shapes->shapeFor(rules: $rules, content: ['image' => false]));
	}//end testTheFirstMatchingRuleNamesTheShape()

	/**
	 * A rule without a field always matches; a rule without a shape, or not an array, is skipped.
	 *
	 * @return void
	 */
	public function testARuleWithoutAFieldMatchesAndOneWithoutAShapeIsSkipped(): void {
		$shapes = new FirstPaintContentRules();

		$this->assertSame(expected: 'lines', actual: $shapes->shapeFor(rules: ['x', ['shape' => null], ['shape' => 'lines']], content: []));
		$this->assertNull($shapes->shapeFor(rules: [], content: ['mode' => 'grid']));
	}//end testARuleWithoutAFieldMatchesAndOneWithoutAShapeIsSkipped()
}//end class

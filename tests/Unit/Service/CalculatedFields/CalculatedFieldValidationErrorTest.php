<?php

/**
 * CalculatedFieldValidationError test
 *
 * Pins the save-time error envelope and how it learns the field it was
 * found in (REQ-CALC-002).
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service\CalculatedFields
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service\CalculatedFields;

use OCA\LaunchPad\Service\CalculatedFields\CalculatedFieldValidationError;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Service\CalculatedFields\CalculatedFieldValidationError::class)]
class CalculatedFieldValidationErrorTest extends TestCase {

	public function testForFieldAddsTheFieldToACopy(): void {
		$error = new CalculatedFieldValidationError(detail: ['error' => 'type_error', 'message' => 'needs a number']);
		$named = $error->forField(field: 'total');

		$this->assertNotSame(expected: $error, actual: $named);
		$this->assertSame(expected: ['error' => 'type_error', 'message' => 'needs a number', 'field' => 'total'], actual: $named->getDetail());
		$this->assertSame(expected: 'needs a number', actual: $named->getMessage());
		$this->assertArrayNotHasKey(key: 'field', array: $error->getDetail());
	}//end testForFieldAddsTheFieldToACopy()

	public function testForFieldKeepsAFieldAlreadyNamed(): void {
		$error = new CalculatedFieldValidationError(detail: ['error' => 'cycle', 'field' => 'a']);

		$this->assertSame(expected: $error, actual: $error->forField(field: 'b'));
		$this->assertSame(expected: 'Invalid calculated field', actual: $error->getMessage());
	}//end testForFieldKeepsAFieldAlreadyNamed()
}//end class

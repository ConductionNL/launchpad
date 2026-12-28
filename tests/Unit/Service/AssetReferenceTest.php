<?php

/**
 * Tests for AssetReference.
 *
 * @category Test
 * @package  OCA\LaunchPad\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard-export-import/spec.md#requirement-req-exim-001-zip-format-definition
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\AssetReference;
use PHPUnit\Framework\TestCase;

/**
 * A reference keeps its value and its folder apart.
 */
final class AssetReferenceTest extends TestCase {

	/**
	 * @return void
	 */
	public function testCarriesTheValueAndTheFolder(): void {
		$reference = new AssetReference(value: '/apps/launchpad/resource/a.png', folder: 'assets/icons');

		$this->assertSame(expected: '/apps/launchpad/resource/a.png', actual: $reference->value);
		$this->assertSame(expected: 'assets/icons', actual: $reference->folder);
	}//end testCarriesTheValueAndTheFolder()
}//end class

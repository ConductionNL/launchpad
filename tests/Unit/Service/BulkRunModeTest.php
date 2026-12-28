<?php

/**
 * BulkRunModeTest
 *
 * Unit tests for the preview and cascade choices of a bulk run.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\BulkRunMode;
use PHPUnit\Framework\TestCase;

/**
 * A bulk run keeps its preview and cascade choices.
 *
 * @spec openspec/specs/dashboard-bulk-operations/spec.md
 */
class BulkRunModeTest extends TestCase {

	/**
	 * A real run that does not recurse says so.
	 *
	 * @return void
	 */
	public function testARealRunWithoutCascade(): void {
		$mode = new BulkRunMode(dryRun: false, cascade: false);

		self::assertFalse(condition: $mode->dryRun);
		self::assertFalse(condition: $mode->cascade);
	}//end testARealRunWithoutCascade()

	/**
	 * A preview with cascade keeps both choices, independently.
	 *
	 * @return void
	 */
	public function testEachChoiceIsKeptOnItsOwn(): void {
		$preview = new BulkRunMode(dryRun: true, cascade: false);
		$cascade = new BulkRunMode(dryRun: false, cascade: true);

		self::assertTrue(condition: $preview->dryRun);
		self::assertFalse(condition: $preview->cascade);
		self::assertFalse(condition: $cascade->dryRun);
		self::assertTrue(condition: $cascade->cascade);
	}//end testEachChoiceIsKeptOnItsOwn()
}//end class

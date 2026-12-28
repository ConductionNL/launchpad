<?php

/**
 * ImportOwnershipTest
 *
 * Unit tests for who runs an import and whether it keeps the archive's identities.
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

use OCA\LaunchPad\Service\ImportOwnership;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The values ImportOwnership carries are the ones it was given.
 *
 * @spec openspec/specs/dashboard-export-import/spec.md
 */
#[CoversClass(ImportOwnership::class)]
final class ImportOwnershipTest extends TestCase {

	/**
	 * Both values read back as given, for each combination that matters.
	 *
	 * @return void
	 */
	public function testItKeepsTheImporterAndThePreserveChoice(): void {
		$restore = new ImportOwnership(currentUserId: 'admin', preserveUuids: true);
		self::assertSame(expected: 'admin', actual: $restore->currentUserId);
		self::assertTrue(condition: $restore->preserveUuids);

		$copy = new ImportOwnership(currentUserId: 'importer', preserveUuids: false);
		self::assertSame(expected: 'importer', actual: $copy->currentUserId);
		self::assertFalse(condition: $copy->preserveUuids);
	}//end testItKeepsTheImporterAndThePreserveChoice()
}//end class

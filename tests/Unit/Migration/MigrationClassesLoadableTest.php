<?php

/**
 * MigrationClassesLoadableTest
 *
 * Every file in lib/Migration/ whose name starts with `Version` must declare
 * one concrete class of the same name in the app namespace.
 *
 * Nextcloud builds a migration step from its file name and the app namespace.
 * A file whose class is missing, misnamed, in another namespace or abstract
 * fails an install with "Could not resolve ... Class can not be instantiated"
 * (ConductionNL/launchpad#320). The test reads the source, so it needs no
 * Nextcloud.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Migration
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Migration;

use PHPUnit\Framework\TestCase;

/**
 * Checks that each migration file can be turned into its migration step.
 */
class MigrationClassesLoadableTest extends TestCase {
	/**
	 * Each migration file declares its own concrete class in OCA\LaunchPad\Migration.
	 *
	 * @return void
	 */
	public function testEveryMigrationFileDeclaresItsConcreteClass(): void {
		$files = glob(dirname(__DIR__, 3).'/lib/Migration/Version*.php');
		$this->assertNotEmpty($files, 'no migration files found');

		foreach ($files as $file) {
			$name   = basename($file, '.php');
			$source = (string) file_get_contents($file);

			$this->assertSame(
				1,
				preg_match('/^namespace OCA\\\\LaunchPad\\\\Migration;$/m', $source),
				$name.' is not in the OCA\LaunchPad\Migration namespace'
			);
			$this->assertSame(
				1,
				preg_match('/^class '.preg_quote($name, '/').' extends SimpleMigrationStep\b/m', $source),
				$name.' does not declare a concrete class of its own name extending SimpleMigrationStep'
			);
		}
	}//end testEveryMigrationFileDeclaresItsConcreteClass()
}//end class

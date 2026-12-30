<?php

/**
 * FileOptionCheckTest
 *
 * A command's file option is refused when it is empty or names no file, with
 * the error line the command prints.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/cli-commands/spec.md
 */

declare(strict_types=1);

namespace Unit\Command;

use OCA\LaunchPad\Command\FileOptionCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for FileOptionCheck.
 */
#[CoversClass(\OCA\LaunchPad\Command\FileOptionCheck::class)]
class FileOptionCheckTest extends TestCase {

	/**
	 * An empty value says the option is required and names it.
	 *
	 * @return void
	 */
	public function testAnEmptyValueIsReportedAsRequired(): void {
		$error = (new FileOptionCheck())->error(option: 'input', path: '');

		$this->assertSame('<error>--input parameter is required</error>', $error);
	}//end testAnEmptyValueIsReportedAsRequired()

	/**
	 * A path that does not exist is reported with that path.
	 *
	 * @return void
	 */
	public function testAMissingFileIsReportedWithItsPath(): void {
		$path = sys_get_temp_dir() . '/launchpad-no-such-file-' . bin2hex(random_bytes(4)) . '.json';

		$error = (new FileOptionCheck())->error(option: 'input', path: $path);

		$this->assertSame('<error>File not found: ' . $path . '</error>', $error);
	}//end testAMissingFileIsReportedWithItsPath()

	/**
	 * An existing file gives no error.
	 *
	 * @return void
	 */
	public function testAnExistingFileGivesNoError(): void {
		$this->assertNull((new FileOptionCheck())->error(option: 'input', path: __FILE__));
	}//end testAnExistingFileGivesNoError()
}//end class

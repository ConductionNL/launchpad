<?php

/**
 * PreferenceKeyTest
 *
 * The preference key is reduced to a safe, namespaced user value key.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\PreferenceKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/shell-boot-reads-from-initial-state/tasks.md#task-1
 */
#[CoversClass(PreferenceKey::class)]
class PreferenceKeyTest extends TestCase {
	/**
	 * A key is lower-cased and stripped to letters, digits and hyphens.
	 *
	 * @return void
	 */
	public function testSafeLowercasesAndStripsUnsafeCharacters(): void {
		$key = new PreferenceKey();

		$this->assertSame(expected: 'sidebaropen2', actual: $key->safe(key: 'Sidebar_Open!2'));
		$this->assertSame(expected: '', actual: $key->safe(key: '../_ !'));
	}//end testSafeLowercasesAndStripsUnsafeCharacters()

	/**
	 * A key is cut at 59 characters so `pref_` plus the key fits in 64.
	 *
	 * @return void
	 */
	public function testSafeTruncatesToFiftyNineCharacters(): void {
		$key = new PreferenceKey();

		$this->assertSame(expected: str_repeat('a', 59), actual: $key->safe(key: str_repeat('a', 100)));
		$this->assertSame(expected: 64, actual: strlen($key->stored(key: str_repeat('a', 100))));
	}//end testSafeTruncatesToFiftyNineCharacters()

	/**
	 * The stored key carries the `pref_` prefix; nothing safe left gives ''.
	 *
	 * @return void
	 */
	public function testStoredPrefixesTheSafeKeyAndRefusesAnEmptyOne(): void {
		$key = new PreferenceKey();

		$this->assertSame(expected: 'pref_darkmode', actual: $key->stored(key: 'Dark_Mode'));
		$this->assertSame(expected: '', actual: $key->stored(key: '___'));
	}//end testStoredPrefixesTheSafeKeyAndRefusesAnEmptyOne()
}//end class

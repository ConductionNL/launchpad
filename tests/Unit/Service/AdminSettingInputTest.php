<?php

/**
 * AdminSettingInputTest
 *
 * @category  Test
 * @package   Unit\Service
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

use OCA\LaunchPad\Service\AdminSettingInput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Single entries of submitted admin settings: extension tokens, and the text
 * a refusal message shows for a refused value.
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-update-admin-settings-req-aset-002
 */
#[CoversClass(AdminSettingInput::class)]
class AdminSettingInputTest extends TestCase {

	/**
	 * An extension is trimmed, lower-cased and stripped of leading dots.
	 *
	 * @return void
	 */
	public function testAnExtensionIsNormalised(): void {
		$this->assertSame(expected: 'pdf', actual: AdminSettingInput::extensionToken(value: ' ..PDF '));
		$this->assertSame(expected: 'mp4', actual: AdminSettingInput::extensionToken(value: 'mp4'));
		$this->assertSame(expected: '7z', actual: AdminSettingInput::extensionToken(value: '.7Z'));
	}//end testAnExtensionIsNormalised()

	/**
	 * An entry that is not a bare alphanumeric token is dropped.
	 *
	 * @return void
	 */
	public function testAnEntryThatIsNotABareTokenIsDropped(): void {
		foreach (['', '.', 'tar.gz', 'a b', 'pdf;', '../x', 'é'] as $value) {
			$this->assertNull(actual: AdminSettingInput::extensionToken(value: $value), message: $value);
		}
	}//end testAnEntryThatIsNotABareTokenIsDropped()

	/**
	 * An entry that is not text is dropped, a number included.
	 *
	 * @return void
	 */
	public function testAnEntryThatIsNotTextIsDropped(): void {
		foreach ([null, 12, 1.5, true, ['pdf'], new \stdClass()] as $value) {
			$this->assertNull(actual: AdminSettingInput::extensionToken(value: $value));
		}
	}//end testAnEntryThatIsNotTextIsDropped()

	/**
	 * A scalar is shown as text; anything else as "(not text)".
	 *
	 * @return void
	 */
	public function testShownValue(): void {
		$this->assertSame(expected: 'abc', actual: AdminSettingInput::shownValue(value: 'abc'));
		$this->assertSame(expected: '12', actual: AdminSettingInput::shownValue(value: 12));
		$this->assertSame(expected: '1', actual: AdminSettingInput::shownValue(value: true));
		$this->assertSame(expected: '(not text)', actual: AdminSettingInput::shownValue(value: ['a']));
		$this->assertSame(expected: '(not text)', actual: AdminSettingInput::shownValue(value: null));
	}//end testShownValue()
}//end class

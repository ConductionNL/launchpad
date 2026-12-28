<?php

/**
 * ProfileAudienceTest
 *
 * Unit tests for who a projected profile is for, and whether it may show birthdates.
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

use OCA\LaunchPad\Service\ProfileAudience;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The values ProfileAudience carries are the ones it was given.
 *
 * @spec openspec/specs/people-widget/spec.md
 */
#[CoversClass(ProfileAudience::class)]
final class ProfileAudienceTest extends TestCase {

	/**
	 * Both values read back as given, for each combination that matters.
	 *
	 * @return void
	 */
	public function testItKeepsTheViewerAndTheBirthdaySetting(): void {
		$viewer = new ProfileAudience(showBirthdays: true, viewerId: 'bob');
		self::assertTrue(condition: $viewer->showBirthdays);
		self::assertSame(expected: 'bob', actual: $viewer->viewerId);

		$anonymous = new ProfileAudience(showBirthdays: false, viewerId: null);
		self::assertFalse(condition: $anonymous->showBirthdays);
		self::assertNull(actual: $anonymous->viewerId);
	}//end testItKeepsTheViewerAndTheBirthdaySetting()
}//end class

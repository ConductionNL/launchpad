<?php

/**
 * FireTriggerTest
 *
 * What started a scheduled export fire: the background runner or a user's "Run now".
 *
 * @category  Test
 * @package   Unit\Service\ScheduledExport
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

namespace Unit\Service\ScheduledExport;

use OCA\LaunchPad\Service\ScheduledExport\FireTrigger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A fire is either the background schedule, with no user, or a manual run of one user.
 *
 * @spec openspec/changes/scheduled-exports/specs/scheduled-exports/spec.md#requirement-req-sch-009-manual-run-now-and-preview-actions
 */
#[CoversClass(FireTrigger::class)]
final class FireTriggerTest extends TestCase {

	/**
	 * The background runner's fire is scheduled and names no user.
	 *
	 * @return void
	 */
	public function testAScheduleFireIsScheduledAndHasNoUser(): void {
		$trigger = FireTrigger::schedule();

		$this->assertSame(expected: 'schedule', actual: $trigger->kind);
		$this->assertNull(actual: $trigger->userId);
		$this->assertTrue(condition: $trigger->isScheduled());
	}//end testAScheduleFireIsScheduledAndHasNoUser()

	/**
	 * A "Run now" keeps the user who pressed it and is not a scheduled fire.
	 *
	 * @return void
	 */
	public function testAManualFireKeepsItsUserAndIsNotScheduled(): void {
		$trigger = FireTrigger::manual(userId: 'alice');

		$this->assertSame(expected: 'manual', actual: $trigger->kind);
		$this->assertSame(expected: 'alice', actual: $trigger->userId);
		$this->assertFalse(condition: $trigger->isScheduled());
	}//end testAManualFireKeepsItsUserAndIsNotScheduled()
}//end class

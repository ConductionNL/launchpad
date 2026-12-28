<?php

/**
 * ExportRecipientsTest
 *
 * Reading a scheduled export's recipients: by id, and grouped by filter context
 * so each context renders once (REQ-SCH-004).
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
 *
 * @spec openspec/changes/scheduled-exports/specs/scheduled-exports/spec.md
 */

declare(strict_types=1);

namespace Unit\Service\ScheduledExport;

use OCA\LaunchPad\Service\ScheduledExport\ExportRecipients;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExportRecipients::class)]
class ExportRecipientsTest extends TestCase {

	/**
	 * A recipient is keyed by its own id, else by its position; entries that are not arrays are dropped.
	 *
	 * @return void
	 */
	public function testRecipientsAreKeyedByIdOrPosition(): void {
		$byId = (new ExportRecipients())->byId(export: [
			'recipients' => [
				['id' => 'anna', 'email' => 'anna@example.nl'],
				['email' => 'bram@example.nl'],
				'not a recipient',
			],
		]);

		$this->assertSame(['anna', 1], array_keys($byId), 'A numeric id is an integer array key in PHP.');
		$this->assertSame('bram@example.nl', $byId['1']['email']);
	}//end testRecipientsAreKeyedByIdOrPosition()

	/**
	 * An export without recipients has none.
	 *
	 * @return void
	 */
	public function testAnExportWithoutRecipientsHasNone(): void {
		$this->assertSame([], (new ExportRecipients())->byId(export: []));
		$this->assertSame([], (new ExportRecipients())->groups(export: []));
	}//end testAnExportWithoutRecipientsHasNone()

	/**
	 * Recipients with the same filter context share one group, whatever the order of the context's keys.
	 *
	 * @return void
	 */
	public function testRecipientsWithTheSameContextShareAGroup(): void {
		$groups = (new ExportRecipients())->groups(export: [
			'recipients' => [
				['id' => 'a', 'filterContext' => ['team' => 'zorg', 'year' => 2026]],
				['id' => 'b', 'filterContext' => ['year' => 2026, 'team' => 'zorg']],
				['id' => 'c', 'filterContext' => ['team' => 'sociaal']],
			],
		]);

		$this->assertCount(2, $groups);
		$this->assertSame(['team' => 'zorg', 'year' => 2026], $groups[0]['filterContext']);
		$this->assertSame(['a', 'b'], array_keys($groups[0]['recipients']));
		$this->assertSame(['c'], array_keys($groups[1]['recipients']));
	}//end testRecipientsWithTheSameContextShareAGroup()

	/**
	 * A disabled recipient is left out; a recipient without a context is grouped under the empty one.
	 *
	 * @return void
	 */
	public function testADisabledRecipientIsLeftOutAndNoContextIsTheEmptyOne(): void {
		$groups = (new ExportRecipients())->groups(export: [
			'recipients' => [
				['id' => 'off', 'enabled' => false, 'filterContext' => ['team' => 'zorg']],
				['id' => 'plain'],
				['id' => 'on', 'enabled' => true],
			],
		]);

		$this->assertCount(1, $groups);
		$this->assertSame([], $groups[0]['filterContext']);
		$this->assertSame(['plain', 'on'], array_keys($groups[0]['recipients']));
	}//end testADisabledRecipientIsLeftOutAndNoContextIsTheEmptyOne()
}//end class

<?php

/**
 * ExportRecipientsGroupingTest
 *
 * A scheduled export's recipients: their ids and the groups that share a filter context.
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
class ExportRecipientsGroupingTest extends TestCase {

	public function testRecipientsAreKeyedByTheirOwnIdElseTheirPosition(): void {
		$byId = (new ExportRecipients())->byId(export: ['recipients' => [
			['id' => 'r-a', 'email' => 'a@example.com'],
			['email' => 'b@example.com'],
			'not-a-recipient',
		]]);

		$this->assertSame(['r-a', 1], array_keys($byId));
		$this->assertSame('b@example.com', $byId['1']['email']);
	}

	public function testAnExportWithoutRecipientsHasNone(): void {
		$this->assertSame([], (new ExportRecipients())->byId(export: []));
		$this->assertSame([], (new ExportRecipients())->groups(export: []));
	}

	public function testDisabledRecipientsAreLeftOut(): void {
		$groups = (new ExportRecipients())->groups(export: ['recipients' => [
			['id' => 'on', 'enabled' => true],
			['id' => 'off', 'enabled' => false],
			['id' => 'default'],
		]]);

		$this->assertCount(1, $groups);
		$this->assertSame(['on', 'default'], array_keys($groups[0]['recipients']));
	}

	public function testRecipientsWithTheSameFilterContextShareAGroupWhateverTheKeyOrder(): void {
		$groups = (new ExportRecipients())->groups(export: ['recipients' => [
			['id' => 'one', 'filterContext' => ['team' => 'a', 'year' => 2026]],
			['id' => 'two', 'filterContext' => ['year' => 2026, 'team' => 'a']],
			['id' => 'three', 'filterContext' => ['team' => 'b']],
			['id' => 'four'],
		]]);

		$this->assertCount(3, $groups);
		$this->assertSame(['one', 'two'], array_keys($groups[0]['recipients']));
		$this->assertSame(['team' => 'a', 'year' => 2026], $groups[0]['filterContext']);
		$this->assertSame(['three'], array_keys($groups[1]['recipients']));
		$this->assertSame([], $groups[2]['filterContext']);
	}
}

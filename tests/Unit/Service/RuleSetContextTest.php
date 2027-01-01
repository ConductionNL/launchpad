<?php

/**
 * RuleSetContextTest
 *
 * Unit tests for RuleSetContext: the defaults of one rule-set evaluation and
 * the options it takes over.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-24-visibility-dialog-board-sync/specs/conditional-visibility/spec.md#requirement-all-or-one-rule-must-match-req-vis-014
 */

declare(strict_types=1);

namespace Unit\Service;

use DateTimeImmutable;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Service\RuleSetContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the defaults and the options of a rule-set evaluation context.
 */
#[CoversClass(\OCA\LaunchPad\Service\RuleSetContext::class)]
class RuleSetContextTest extends TestCase {

	/**
	 * Without options the user's own groups and the current moment apply, and one include rule is enough.
	 *
	 * @return void
	 */
	public function testWithoutOptionsTheUsersOwnGroupsAndNowApplyAndAnyMatches(): void {
		$context = new RuleSetContext();
		$this->assertNull($context->groups);
		$this->assertNull($context->now);
		$this->assertSame(WidgetPlacement::RULE_MATCH_ANY, $context->match);
	}

	/**
	 * Groups, moment and match mode given as options are taken over unchanged.
	 *
	 * @return void
	 */
	public function testGivenOptionsAreTakenOver(): void {
		$now = new DateTimeImmutable('2026-12-29 09:30:00');
		$context = new RuleSetContext(['groups' => ['staff', 'admin'], 'now' => $now, 'match' => 'all']);
		$this->assertSame(['staff', 'admin'], $context->groups);
		$this->assertSame($now, $context->now);
		$this->assertSame('all', $context->match);
	}

	/**
	 * An empty group list is kept as given, so it is not mistaken for "use the user's own".
	 *
	 * @return void
	 */
	public function testAnEmptyGroupListStaysEmpty(): void {
		$this->assertSame([], (new RuleSetContext(['groups' => []]))->groups);
	}
}//end class

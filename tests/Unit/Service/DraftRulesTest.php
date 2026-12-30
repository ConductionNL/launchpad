<?php

/**
 * DraftRules unit tests (conditional visibility saved with a draft).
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

namespace OCA\LaunchPad\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Db\ConditionalRule;
use OCA\LaunchPad\Db\RuleEffect;
use OCA\LaunchPad\Exception\ForbiddenException;
use OCA\LaunchPad\Kernel\Contracts\ConditionalServiceInterface;
use OCA\LaunchPad\Service\DraftRules;
use OCA\LaunchPad\Service\PermissionService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Reading, authorising and replacing the rules of a placement.
 *
 * @spec openspec/specs/conditional-visibility/spec.md
 */
#[CoversClass(DraftRules::class)]
#[UsesClass(\OCA\LaunchPad\Db\ConditionalRule::class)]
#[UsesClass(\OCA\LaunchPad\Exception\ForbiddenException::class)]
#[UsesClass(\OCA\LaunchPad\Db\RuleEffect::class)]
class DraftRulesTest extends TestCase {

	private ConditionalServiceInterface&MockObject $rules;

	private PermissionService&MockObject $permissions;

	private DraftRules $draftRules;

	protected function setUp(): void {
		$this->rules       = $this->createMock(ConditionalServiceInterface::class);
		$this->permissions = $this->createMock(PermissionService::class);
		$this->draftRules  = new DraftRules($this->rules, $this->permissions);
	}

	public function testAnItemWithoutRulesLeavesTheRulesUntouched(): void {
		$this->assertNull($this->draftRules->fromItem(item: ['widgetId' => 'w']));
	}

	public function testAnItemWithEmptyRulesClearsThem(): void {
		$this->assertSame([], $this->draftRules->fromItem(item: ['rules' => []]));
	}

	public function testRulesThatAreNoListAreRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('rules must be a list');

		$this->draftRules->fromItem(item: ['rules' => 'group:admins']);
	}

	public function testEachRuleIsNormalisedAndIncludeDefaultsToTrue(): void {
		$rules = $this->draftRules->fromItem(
			item: ['rules' => [
				['ruleType' => 'group', 'ruleConfig' => ['groups' => ['a']], 'extra' => 'dropped'],
				['ruleType' => 'time', 'ruleConfig' => ['from' => '09:00'], 'isInclude' => false],
				['ruleType' => 'date', 'ruleConfig' => [], 'isInclude' => 0],
			]]
		);

		$this->assertSame(
			[
				['ruleType' => 'group', 'ruleConfig' => ['groups' => ['a']], 'isInclude' => true],
				['ruleType' => 'time', 'ruleConfig' => ['from' => '09:00'], 'isInclude' => false],
				['ruleType' => 'date', 'ruleConfig' => [], 'isInclude' => true],
			],
			$rules
		);
	}

	public function testARuleWithAnUnknownTypeIsRefusedNamingTheAllowedTypes(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A rule needs a ruleType of '.implode(', ', ConditionalRule::ALLOWED_TYPES));

		$this->draftRules->fromItem(item: ['rules' => [['ruleType' => 'moon', 'ruleConfig' => []]]]);
	}

	public function testARuleWithoutAConfigArrayIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A rule needs a ruleConfig');

		$this->draftRules->fromItem(item: ['rules' => [['ruleType' => 'group', 'ruleConfig' => 'x']]]);
	}

	public function testTheOwnerOrAnAdminMayReplace(): void {
		$this->permissions->expects($this->once())->method('verifyPlacementOwnership')->with('alice', 7);

		$this->draftRules->assertMayReplace(userId: 'alice', placementId: 7);
	}

	public function testAnyoneElseIsRefusedWithTheOwnerMessage(): void {
		$this->permissions->method('verifyPlacementOwnership')->willThrowException(new \Exception('no'));
		$this->expectException(ForbiddenException::class);
		$this->expectExceptionMessage('Only the dashboard owner or an admin may change who sees this widget');

		$this->draftRules->assertMayReplace(userId: 'bob', placementId: 7);
	}

	public function testReplaceDeletesTheStoredRulesThenAddsTheNewOnesInOrder(): void {
		$old = new ConditionalRule();
		$old->setId(11);
		$this->rules->method('getRules')->with(7)->willReturn([$old]);

		$calls = [];
		$this->rules->expects($this->once())->method('deleteRule')->willReturnCallback(
			function (int $ruleId) use (&$calls) {
				$calls[] = ['delete', $ruleId];
			}
		);
		$this->rules->expects($this->exactly(2))->method('addRule')->willReturnCallback(
			function (int $placementId, string $ruleType, array $ruleConfig, RuleEffect $effect) use (&$calls) {
				$calls[] = ['add', $placementId, $ruleType, $ruleConfig, $effect === RuleEffect::Include];

				return $this->createMock(ConditionalRule::class);
			}
		);

		$this->draftRules->replace(
			placementId: 7,
			rules: [
				['ruleType' => 'group', 'ruleConfig' => ['g' => 1], 'isInclude' => true],
				['ruleType' => 'date', 'ruleConfig' => [], 'isInclude' => false],
			]
		);

		$this->assertSame(
			[['delete', 11], ['add', 7, 'group', ['g' => 1], true], ['add', 7, 'date', [], false]],
			$calls
		);
	}
}

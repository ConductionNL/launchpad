<?php

/**
 * DraftRulesTest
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

use InvalidArgumentException;
use OCA\LaunchPad\Db\ConditionalRule;
use OCA\LaunchPad\Exception\ForbiddenException;
use OCA\LaunchPad\Kernel\Contracts\ConditionalServiceInterface;
use OCA\LaunchPad\Service\DraftRules;
use OCA\LaunchPad\Service\PermissionService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The rules of a draft placement: normalised on the way in, refused to anyone
 * but the dashboard's owner, and replaced as a whole on Save.
 *
 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/dashboards/spec.md#requirement-the-edit-bar-holds-a-draft-req-edit-001
 */
#[CoversClass(DraftRules::class)]
class DraftRulesTest extends TestCase {

	/**
	 * The rule service.
	 *
	 * @var ConditionalServiceInterface&MockObject
	 */
	private ConditionalServiceInterface $service;

	/**
	 * The permission service.
	 *
	 * @var PermissionService&MockObject
	 */
	private PermissionService $permissions;

	/**
	 * Fresh mocks per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->service     = $this->createMock(type: ConditionalServiceInterface::class);
		$this->permissions = $this->createMock(type: PermissionService::class);
	}//end setUp()

	/**
	 * The class under test over the mocks.
	 *
	 * @return DraftRules
	 */
	private function draftRules(): DraftRules {
		return new DraftRules(rules: $this->service, permissions: $this->permissions);
	}//end draftRules()

	/**
	 * A placement without a `rules` key carries no rules, which is not the same as an empty list.
	 *
	 * @return void
	 */
	public function testAPlacementWithoutRulesKeyGivesNull(): void {
		$this->assertNull(actual: $this->draftRules()->fromItem(item: ['id' => 4]));
		$this->assertSame(expected: [], actual: $this->draftRules()->fromItem(item: ['rules' => []]));
	}//end testAPlacementWithoutRulesKeyGivesNull()

	/**
	 * Rules that are not a list are refused.
	 *
	 * @return void
	 */
	public function testRulesThatAreNotAListAreRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'rules must be a list');

		$this->draftRules()->fromItem(item: ['rules' => 'everyone']);
	}//end testRulesThatAreNotAListAreRefused()

	/**
	 * A rule is stored with its type and configuration, and includes unless it says `false`.
	 *
	 * @return void
	 */
	public function testARuleIncludesUnlessItSaysFalse(): void {
		$rules = $this->draftRules()->fromItem(item: ['rules' => [
			['ruleType' => ConditionalRule::TYPE_GROUP, 'ruleConfig' => ['group' => 'staff']],
			['ruleType' => ConditionalRule::TYPE_GROUP, 'ruleConfig' => [], 'isInclude' => false],
			['ruleType' => ConditionalRule::TYPE_GROUP, 'ruleConfig' => ['group' => 'x'], 'isInclude' => 0],
		]]);

		$this->assertSame(
			expected: [
				['ruleType' => 'group', 'ruleConfig' => ['group' => 'staff'], 'isInclude' => true],
				['ruleType' => 'group', 'ruleConfig' => [], 'isInclude' => false],
				['ruleType' => 'group', 'ruleConfig' => ['group' => 'x'], 'isInclude' => true],
			],
			actual: $rules
		);
	}//end testARuleIncludesUnlessItSaysFalse()

	/**
	 * A rule type outside the allowed list is refused, as is a missing one.
	 *
	 * @return void
	 */
	public function testAnUnknownOrMissingRuleTypeIsRefused(): void {
		foreach ([['ruleType' => 'astrology', 'ruleConfig' => []], ['ruleConfig' => []]] as $rule) {
			try {
				$this->draftRules()->fromItem(item: ['rules' => [$rule]]);
				$this->fail(message: 'A rule without an allowed type must be refused');
			} catch (InvalidArgumentException $exception) {
				$this->assertStringStartsWith(prefix: 'A rule needs a ruleType of ', string: $exception->getMessage());
			}
		}
	}//end testAnUnknownOrMissingRuleTypeIsRefused()

	/**
	 * A rule without a configuration list is refused.
	 *
	 * @return void
	 */
	public function testARuleWithoutConfigurationIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'A rule needs a ruleConfig');

		$this->draftRules()->fromItem(item: ['rules' => [['ruleType' => ConditionalRule::TYPE_GROUP, 'ruleConfig' => 'staff']]]);
	}//end testARuleWithoutConfigurationIsRefused()

	/**
	 * Anyone the ownership check refuses gets a forbidden answer; the owner passes.
	 *
	 * @return void
	 */
	public function testOnlyTheOwnerMayReplace(): void {
		$this->permissions->expects($this->once())->method(constraint: 'verifyPlacementOwnership')->with('ann', 9);
		$this->draftRules()->assertMayReplace(userId: 'ann', placementId: 9);

		$this->permissions = $this->createMock(type: PermissionService::class);
		$this->permissions->method(constraint: 'verifyPlacementOwnership')->willThrowException(exception: new \RuntimeException(message: 'no'));

		$this->expectException(exception: ForbiddenException::class);
		$this->expectExceptionMessage(message: 'Only the dashboard owner or an admin may change who sees this widget');
		$this->draftRules()->assertMayReplace(userId: 'bea', placementId: 9);
	}//end testOnlyTheOwnerMayReplace()

	/**
	 * Save deletes every stored rule of the widget, then adds the draft's in order.
	 *
	 * @return void
	 */
	public function testReplaceDeletesTheStoredRulesAndAddsTheDraftsInOrder(): void {
		$first  = new ConditionalRule();
		$first->setId(11);
		$second = new ConditionalRule();
		$second->setId(12);
		$this->service->method(constraint: 'getRules')->with(placementId: 9)->willReturn(value: [$first, $second]);

		$calls = [];
		$this->service->method(constraint: 'deleteRule')->willReturnCallback(callback: function (int $ruleId) use (&$calls): void {
			$calls[] = 'delete '.$ruleId;
		});
		$this->service->method(constraint: 'addRule')->willReturnCallback(
			callback: function (int $placementId, string $ruleType, array $ruleConfig, bool $isInclude=true) use (&$calls): ConditionalRule {
				$side    = 'out';
				if ($isInclude === true) {
					$side = 'in';
				}

				$calls[] = 'add '.$placementId.' '.$ruleType.' '.json_encode($ruleConfig).' '.$side;
				return new ConditionalRule();
			}
		);

		$this->draftRules()->replace(placementId: 9, rules: [
			['ruleType' => 'group', 'ruleConfig' => ['group' => 'staff'], 'isInclude' => true],
			['ruleType' => 'group', 'ruleConfig' => [], 'isInclude' => false],
		]);

		$this->assertSame(
			expected: ['delete 11', 'delete 12', 'add 9 group {"group":"staff"} in', 'add 9 group [] out'],
			actual: $calls
		);
	}//end testReplaceDeletesTheStoredRulesAndAddsTheDraftsInOrder()
}//end class

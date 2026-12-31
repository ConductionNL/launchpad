<?php

/**
 * VisibilityChecker Test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\RuleSetContext;
use OCA\LaunchPad\Db\ConditionalRule;
use OCA\LaunchPad\Service\RuleEvaluatorService;
use OCA\LaunchPad\Service\VisibilityChecker;
use PHPUnit\Framework\TestCase;

class VisibilityCheckerTest extends TestCase {
	private VisibilityChecker $checker;
	private RuleEvaluatorService $ruleEvaluator;

	protected function setUp(): void {
		$this->ruleEvaluator = $this->createMock(RuleEvaluatorService::class);
		$this->checker = new VisibilityChecker(
			ruleEvaluator: $this->ruleEvaluator,
		);
	}

	private function createRule(bool $isInclude): ConditionalRule {
		$rule = new ConditionalRule();
		$rule->setIsInclude($isInclude);
		$rule->setRuleType('group');
		return $rule;
	}

	private function createRuleWithId(bool $isInclude, int $id): ConditionalRule {
		$rule = $this->createRule(isInclude: $isInclude);
		$rule->setId($id);
		return $rule;
	}

	public function testNoRulesReturnsVisible(): void {
		$this->assertTrue(
			condition: $this->checker->checkRules(rules: [], userId: 'alice')
		);
	}

	public function testSingleIncludeRuleMatching(): void {
		$rule = $this->createRule(isInclude: true);
		$this->ruleEvaluator->method('evaluateRule')->willReturn(true);

		$this->assertTrue(
			condition: $this->checker->checkRules(rules: [$rule], userId: 'alice')
		);
	}

	public function testSingleIncludeRuleNotMatching(): void {
		$rule = $this->createRule(isInclude: true);
		$this->ruleEvaluator->method('evaluateRule')->willReturn(false);

		$this->assertFalse(
			condition: $this->checker->checkRules(rules: [$rule], userId: 'alice')
		);
	}

	/**
	 * Two include rules, the first not matching and the second matching, show the widget.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/conditional-visibility/spec.md#scenario-multiple-include-rules----at-least-one-matches
	 */
	public function testIncludeRulesOrLogicOneMatches(): void {
		$rule1 = $this->createRule(isInclude: true);
		$rule2 = $this->createRule(isInclude: true);

		$this->ruleEvaluator->method('evaluateRule')
			->willReturnOnConsecutiveCalls(false, true);

		$this->assertTrue(
			condition: $this->checker->checkRules(
				rules: [$rule1, $rule2],
				userId: 'alice'
			)
		);
	}

	/**
	 * Two include rules that both fail hide the widget.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/conditional-visibility/spec.md#scenario-multiple-include-rules----none-match
	 */
	public function testIncludeRulesOrLogicNoneMatch(): void {
		$rule1 = $this->createRule(isInclude: true);
		$rule2 = $this->createRule(isInclude: true);

		$this->ruleEvaluator->method('evaluateRule')->willReturn(false);

		$this->assertFalse(
			condition: $this->checker->checkRules(
				rules: [$rule1, $rule2],
				userId: 'alice'
			)
		);
	}

	public function testSingleExcludeRuleMatching(): void {
		$rule = $this->createRule(isInclude: false);
		$this->ruleEvaluator->method('evaluateRule')->willReturn(true);

		$this->assertFalse(
			condition: $this->checker->checkRules(rules: [$rule], userId: 'alice')
		);
	}

	public function testSingleExcludeRuleNotMatching(): void {
		$rule = $this->createRule(isInclude: false);
		$this->ruleEvaluator->method('evaluateRule')->willReturn(false);

		$this->assertTrue(
			condition: $this->checker->checkRules(rules: [$rule], userId: 'alice')
		);
	}

	public function testExcludeRulesAndLogicAnyMatchHides(): void {
		$rule1 = $this->createRule(isInclude: false);
		$rule2 = $this->createRule(isInclude: false);

		$this->ruleEvaluator->method('evaluateRule')
			->willReturnOnConsecutiveCalls(true, false);

		$this->assertFalse(
			condition: $this->checker->checkRules(
				rules: [$rule1, $rule2],
				userId: 'alice'
			)
		);
	}

	public function testMixedRulesIncludePassesExcludeFails(): void {
		$include = $this->createRule(isInclude: true);
		$exclude = $this->createRule(isInclude: false);

		$this->ruleEvaluator->method('evaluateRule')
			->willReturnCallback(function ($rule) {
				// Include rule matches, exclude rule also matches
				return true;
			});

		// Include passes (OR: one matches), but exclude fails (match = hide)
		$this->assertFalse(
			condition: $this->checker->checkRules(
				rules: [$include, $exclude],
				userId: 'alice'
			)
		);
	}

	public function testMixedRulesIncludePassesExcludePasses(): void {
		$include = $this->createRule(isInclude: true);
		$exclude = $this->createRule(isInclude: false);

		$this->ruleEvaluator->method('evaluateRule')
			->willReturnCallback(function ($rule) {
				// Include matches, exclude does NOT match
				return $rule->getIsInclude();
			});

		$this->assertTrue(
			condition: $this->checker->checkRules(
				rules: [$include, $exclude],
				userId: 'alice'
			)
		);
	}

	// -----------------------------------------------------------------------
	// evaluateRuleSet() — conditional-visibility-editor REQ-CVUI-005.
	// checkRules() above proves the boolean is unchanged; these prove the
	// SAME method also reports which rules matched, and that checkRules()
	// is a thin wrapper over it (no forked combination logic).
	// -----------------------------------------------------------------------

	public function testEvaluateRuleSetReportsMatchedIncludeRuleId(): void {
		$rule = $this->createRuleWithId(isInclude: true, id: 1);
		$this->ruleEvaluator->method('evaluateRule')->willReturn(true);

		$result = $this->checker->evaluateRuleSet(rules: [$rule], userId: 'alice');

		$this->assertTrue(condition: $result['visible']);
		$this->assertSame(expected: [1], actual: $result['matchedIncludeRuleIds']);
		$this->assertSame(expected: [], actual: $result['matchedExcludeRuleIds']);
	}

	public function testEvaluateRuleSetReportsMatchedExcludeRuleIdAsOverrideReason(): void {
		$include = $this->createRuleWithId(isInclude: true, id: 1);
		$exclude = $this->createRuleWithId(isInclude: false, id: 2);
		$this->ruleEvaluator->method('evaluateRule')->willReturn(true);

		$result = $this->checker->evaluateRuleSet(
			rules: [$include, $exclude],
			userId: 'alice'
		);

		$this->assertFalse(condition: $result['visible']);
		$this->assertSame(expected: [1], actual: $result['matchedIncludeRuleIds']);
		$this->assertSame(expected: [2], actual: $result['matchedExcludeRuleIds']);
	}

	public function testCheckRulesIsAThinWrapperOverEvaluateRuleSet(): void {
		$rule = $this->createRuleWithId(isInclude: true, id: 1);
		$this->ruleEvaluator->method('evaluateRule')->willReturn(true);

		$bool = $this->checker->checkRules(rules: [$rule], userId: 'alice');
		$set = $this->checker->evaluateRuleSet(rules: [$rule], userId: 'alice');

		$this->assertSame(expected: $set['visible'], actual: $bool);
	}

	public function testEvaluateRuleSetForwardsGroupsOverrideToRuleEvaluator(): void {
		$rule = $this->createRuleWithId(isInclude: true, id: 1);
		$this->ruleEvaluator->expects($this->once())
			->method('evaluateRule')
			->with(
				rule: $rule,
				userId: 'alice',
				groupsOverride: ['marketing'],
				nowOverride: null
			)
			->willReturn(true);

		$result = $this->checker->evaluateRuleSet(
			rules: [$rule],
			userId: 'alice',
			context: new RuleSetContext(options: ['groups' => ['marketing']])
		);

		$this->assertTrue(condition: $result['visible']);
	}

	/**
	 * In `all` mode every include rule must match; in `any` mode one does.
	 *
	 * @spec openspec/changes/archive/2026-11-24-visibility-dialog-board-sync/specs/conditional-visibility/spec.md#requirement-all-or-one-rule-must-match-req-vis-014
	 *
	 * @return void
	 */
	public function testAllModeNeedsEveryIncludeRule(): void {
		$rules = [$this->createRuleWithId(isInclude: true, id: 1), $this->createRuleWithId(isInclude: true, id: 2)];
		$this->ruleEvaluator->method('evaluateRule')
			->willReturnCallback(static fn (ConditionalRule $rule): bool => $rule->getId() === 1);

		$all = $this->checker->evaluateRuleSet(rules: $rules, userId: 'alice', context: new RuleSetContext(options: ['match' => 'all']));
		$any = $this->checker->evaluateRuleSet(rules: $rules, userId: 'alice', context: new RuleSetContext(options: ['match' => 'any']));

		$this->assertFalse(condition: $all['visible']);
		$this->assertSame(expected: [1], actual: $all['matchedIncludeRuleIds']);
		$this->assertTrue(condition: $any['visible']);
		$this->assertFalse(condition: $this->checker->checkRules(rules: $rules, userId: 'alice', match: 'all'));
		$this->assertTrue(condition: $this->checker->checkRules(rules: $rules, userId: 'alice'));
	}

	/**
	 * In `all` mode a widget shows when every include rule matches, and an
	 * exclude rule that matches still hides it.
	 *
	 * @spec openspec/changes/archive/2026-11-24-visibility-dialog-board-sync/specs/conditional-visibility/spec.md#requirement-all-or-one-rule-must-match-req-vis-014
	 *
	 * @return void
	 */
	public function testAllModeKeepsExcludeRulesHiding(): void {
		$include = [$this->createRuleWithId(isInclude: true, id: 1), $this->createRuleWithId(isInclude: true, id: 2)];
		$exclude = $this->createRuleWithId(isInclude: false, id: 3);
		$this->ruleEvaluator->method('evaluateRule')->willReturn(true);

		$this->assertFalse(condition: $this->checker->checkRules(rules: [...$include, $exclude], userId: 'alice', match: 'all'));
		$this->assertTrue(condition: $this->checker->checkRules(rules: $include, userId: 'alice', match: 'all'));
	}

	/**
	 * In `all` mode no include rules still means no restriction.
	 *
	 * @spec openspec/changes/archive/2026-11-24-visibility-dialog-board-sync/specs/conditional-visibility/spec.md#requirement-all-or-one-rule-must-match-req-vis-014
	 *
	 * @return void
	 */
	public function testAllModeWithoutIncludeRulesIsVisible(): void {
		$this->ruleEvaluator->method('evaluateRule')->willReturn(false);

		$exclude = $this->createRuleWithId(isInclude: false, id: 3);
		$this->assertTrue(condition: $this->checker->checkRules(rules: [$exclude], userId: 'alice', match: 'all'));
		$this->assertTrue(condition: $this->checker->checkRules(rules: [], userId: 'alice', match: 'all'));
	}

	/**
	 * Without a menu filter the placements pass unchanged; with one, its answer is returned.
	 *
	 * @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-2
	 *
	 * @return void
	 */
	public function testFilterMenuItemsUsesTheMenuFilterWhenThereIsOne(): void {
		$placements = [['id' => 1, 'widgetId' => 'menu', 'content' => ['items' => [['label' => 'HR']]]]];
		$this->assertSame(expected: $placements, actual: $this->checker->filterMenuItems(placements: $placements, userId: 'alice'));

		$filter = $this->createMock(\OCA\LaunchPad\Service\MenuItemFilter::class);
		$filter->expects($this->once())
			->method('filterPlacements')
			->with($placements, 'alice')
			->willReturn([['id' => 1, 'widgetId' => 'menu', 'content' => ['items' => []]]]);
		$checker = new VisibilityChecker(ruleEvaluator: $this->ruleEvaluator, menuFilter: $filter);

		$this->assertSame(
			expected: [['id' => 1, 'widgetId' => 'menu', 'content' => ['items' => []]]],
			actual: $checker->filterMenuItems(placements: $placements, userId: 'alice')
		);
	}
}

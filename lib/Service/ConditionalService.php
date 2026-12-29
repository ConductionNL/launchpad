<?php

/**
 * ConditionalService
 *
 * Service for managing conditional rules on widget placements.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use DateTime;
use OCA\LaunchPad\Db\ConditionalRule;
use OCA\LaunchPad\Db\ConditionalRuleMapper;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Kernel\Contracts\ConditionalServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Service for managing conditional rules on widget placements.
 *
 * @spec openspec/specs/conditional-visibility/spec.md
 */
class ConditionalService implements ConditionalServiceInterface {
	/**
	 * Constructor
	 *
	 * @param ConditionalRuleMapper $ruleMapper The conditional rule mapper.
	 * @param RuleEvaluatorService $ruleEvaluator The rule evaluator service.
	 * @param VisibilityChecker $visibilityChecker The visibility checker.
	 * @param WidgetPlacementMapper $placementMapper The widget placement mapper.
	 * @param DashboardMapper $dashboardMapper The dashboard mapper.
	 */
	public function __construct(
		private readonly ConditionalRuleMapper $ruleMapper,
		private readonly RuleEvaluatorService $ruleEvaluator,
		private readonly VisibilityChecker $visibilityChecker,
		private readonly WidgetPlacementMapper $placementMapper,
		private readonly DashboardMapper $dashboardMapper,
	) {
	}//end __construct()

	/**
	 * Evaluate a single rule.
	 *
	 * @param ConditionalRule $rule The rule to evaluate.
	 * @param string $userId The user ID.
	 *
	 * @return bool Whether the rule matches.
	 *
	 * @spec openspec/specs/conditional-visibility/spec.md
	 */
	public function evaluateRule(
		ConditionalRule $rule,
		string $userId,
	): bool {
		return $this->ruleEvaluator->evaluateRule(
			rule: $rule,
			userId: $userId
		);
	}//end evaluateRule()

	/**
	 * Check whether all rules for a placement allow visibility for a user.
	 *
	 * Fetches the rules for the placement and delegates to
	 * {@see VisibilityChecker::checkRules()} for include/exclude
	 * aggregation logic (REQ-VIS-003). Returns `true` when no rules
	 * are configured (no restriction = visible). A placement with
	 * `isVisible: 0` is hidden without evaluating its rules (REQ-VIS-010).
	 *
	 * @param int $placementId The widget placement ID.
	 * @param string $userId The acting user's UID.
	 *
	 * @return bool `true` when the placement is visible for the user.
	 *
	 * @spec openspec/specs/conditional-visibility/spec.md
	 * @spec openspec/changes/archive/2026-11-24-visibility-dialog-board-sync/specs/conditional-visibility/spec.md#requirement-all-or-one-rule-must-match-req-vis-014
	 */
	#[\Override]
	public function checkRulesForPlacement(int $placementId, string $userId): bool {
		$placement = $this->placementMapper->find(id: $placementId);
		if ($placement->getIsVisible() === 0) {
			return false;
		}

		$rules = $this->ruleMapper->findByPlacementId(
			placementId: $placementId
		);

		if (empty($rules) === true) {
			return true;
		}

		return $this->visibilityChecker->checkRules(
			rules: $rules,
			userId: $userId,
			match: $placement->getRuleMatch()
		);
	}//end checkRulesForPlacement()

	/**
	 * Apply the visibility rules to the placements a dashboard renders.
	 *
	 * A placement whose rules hide it for this user, or whose `isVisible`
	 * flag is 0 (REQ-VIS-010), is left out, unless the
	 * user may edit the dashboard: then it stays, marked `hiddenForViewers`,
	 * so the owner and editors still see and edit it. Every other placement
	 * carries `hiddenForViewers: false`. For a viewer who may not edit, a
	 * menu widget's items are filtered by the viewer's groups, so an item
	 * meant for other groups never leaves the server (REQ-MENU-012); an
	 * editor gets the whole tree to edit.
	 *
	 * @param array<int, array<string, mixed>> $placements The serialised placements.
	 * @param string                           $userId     The viewing user, '' for a visitor without an account.
	 * @param bool                             $canEdit    Whether the viewer may edit the dashboard.
	 *
	 * @return array<int, array<string, mixed>> The placements to render, in order.
	 *
	 * @spec openspec/specs/conditional-visibility/spec.md
	 * @spec openspec/changes/archive/2026-11-24-visibility-dialog-board-sync/specs/conditional-visibility/spec.md#requirement-all-or-one-rule-must-match-req-vis-014
	 * @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-2
	 */
	#[\Override]
	public function visiblePlacements(array $placements, string $userId, bool $canEdit): array {
		$visible = $this->annotatedPlacements(placements: $placements, userId: $userId, canEdit: $canEdit);
		if ($canEdit === true) {
			return $visible;
		}

		return $this->visibilityChecker->filterMenuItems(placements: $visible, userId: $userId);
	}//end visiblePlacements()

	/**
	 * The placements the viewer may see, each marked hidden-for-viewers or not.
	 *
	 * @param array<int, array<string, mixed>> $placements The serialised placements.
	 * @param string                           $userId     The viewer.
	 * @param bool                             $canEdit    Whether the viewer edits, and so also sees hidden placements.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function annotatedPlacements(array $placements, string $userId, bool $canEdit): array {
		$rulesByPlacement = $this->rulesByPlacement(placements: $placements);
		$visible = [];
		foreach ($placements as $placement) {
			$rules  = ($rulesByPlacement[(int)($placement['id'] ?? 0)] ?? []);
			$hidden = $this->hiddenByFlag(placement: $placement) ?? $this->rulesRefuse(placement: $placement, rules: $rules, userId: $userId);
			if ($hidden === true && $canEdit === false) {
				continue;
			}

			$placement['hiddenForViewers'] = $hidden;
			$visible[] = $placement;
		}

		return $visible;
	}//end annotatedPlacements()

	/**
	 * Whether a placement's visibility rules refuse the viewer.
	 *
	 * @param array<string, mixed> $placement The serialised placement.
	 * @param array                $rules     Its rules.
	 * @param string               $userId    The viewer.
	 *
	 * @return bool
	 */
	private function rulesRefuse(array $placement, array $rules, string $userId): bool {
		if ($rules === []) {
			return false;
		}

		return $this->visibilityChecker->checkRules(
			rules: $rules,
			userId: $userId,
			match: (string)($placement['ruleMatch'] ?? WidgetPlacement::RULE_MATCH_ANY)
		) === false;
	}//end rulesRefuse()

	/**
	 * Whether the placement's own flags decide its visibility: false for the title
	 * widget (never hidden by rules, REQ-TTL-003), true when it is switched off,
	 * null when its rules decide.
	 *
	 * @param array<string, mixed> $placement The serialised placement.
	 *
	 * @return bool|null The verdict, or null to let the rules decide.
	 */
	private function hiddenByFlag(array $placement): ?bool {
		if (($placement['widgetId'] ?? '') === WidgetPlacement::TITLE_WIDGET_ID) {
			return false;
		}

		if ((int)($placement['isVisible'] ?? 1) === 0) {
			return true;
		}

		return null;
	}//end hiddenByFlag()



	/**
	 * The rules of the given placements, keyed by placement ID.
	 *
	 * @param array<int, array<string, mixed>> $placements The serialised placements.
	 *
	 * @return array<int, ConditionalRule[]> The rules per placement ID.
	 */
	private function rulesByPlacement(array $placements): array {
		$ids = [];
		foreach ($placements as $placement) {
			if (isset($placement['id']) === true) {
				$ids[] = (int)$placement['id'];
			}
		}

		$grouped = [];
		foreach ($this->ruleMapper->findByPlacementIds(placementIds: $ids) as $rule) {
			$grouped[(int)$rule->getWidgetPlacementId()][] = $rule;
		}

		return $grouped;
	}//end rulesByPlacement()

	/**
	 * Evaluate an in-memory (not persisted) rule set against a supplied
	 * `(groups, datetime)` context.
	 *
	 * Backs `POST /api/visibility/preview`
	 * (conditional-visibility-editor spec, REQ-CVUI-005). Delegates to
	 * {@see VisibilityChecker::evaluateRuleSet()} — the SAME method
	 * `checkRulesForPlacement()` uses at render time (via `checkRules()`) —
	 * so a preview verdict can never diverge from the visibility the
	 * dashboard will actually produce for that context. Does not touch the
	 * database: `$rules` are transient `ConditionalRule` entities built by
	 * the controller from the request body, never loaded from or written to
	 * `ConditionalRuleMapper`.
	 *
	 * @param ConditionalRule[] $rules   The candidate rule set (not
	 *                                   persisted).
	 * @param string            $userId  The user to evaluate as: their
	 *                                   profile values for `attribute`
	 *                                   rules, and their own groups when
	 *                                   the context names none.
	 * @param RuleSetContext    $context The groups, moment and match mode
	 *                                   (REQ-VIS-014) to test against.
	 *
	 * @return array{visible: bool, matchedIncludeRuleIds: int[], matchedExcludeRuleIds: int[]}
	 *
	 * @spec openspec/specs/conditional-visibility-editor/spec.md#requirement-req-cvui-005-preview-endpoint-reuses-the-render-time-evaluation-path-and-never-persists
	 * @spec openspec/changes/archive/2026-11-24-visibility-dialog-board-sync/specs/conditional-visibility-editor/spec.md#requirement-the-rules-dialog-as-lpzichtbaarheid-draws-it-req-cvui-006
	 */
	#[\Override]
	public function previewRules(array $rules, string $userId, RuleSetContext $context): array {
		return $this->visibilityChecker->evaluateRuleSet(
			rules: $rules,
			userId: $userId,
			context: $context
		);
	}//end previewRules()

	/**
	 * Get rules for a placement.
	 *
	 * @param int $placementId The placement ID.
	 *
	 * @return ConditionalRule[] The list of rules.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-9
	 */
	#[\Override]
	public function getRules(int $placementId): array {
		return $this->ruleMapper->findByPlacementId(
			placementId: $placementId
		);
	}//end getRules()

	/**
	 * Build the admin Versioning & Audit overview of every placement that
	 * carries at least one conditional rule (conditional-visibility spec).
	 *
	 * Each row aggregates the placement's rule count plus include / exclude
	 * breakdown and resolves the owning dashboard's id, name, and widget
	 * type. Placements or dashboards that no longer exist (orphaned rules)
	 * are skipped defensively so a dangling row never breaks the overview.
	 *
	 * @return array<int, array{placementId:int, dashboardId:(int|null),
	 *               dashboardName:(string|null), widgetType:string,
	 *               ruleCount:int, includeCount:int, excludeCount:int}>
	 *               One entry per rule-bearing placement.
	 *
	 * @spec openspec/specs/conditional-visibility/spec.md
	 */
	#[\Override]
	public function listAllRules(): array {
		$counts = self::countsByPlacement(rules: $this->ruleMapper->findAll());

		$rows = [];
		foreach ($counts as $placementId => $agg) {
			$row = $this->overviewRow(placementId: $placementId, counts: $agg);
			if ($row !== null) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end listAllRules()

	/**
	 * Aggregate the rules per placement id: the rule count and the
	 * include / exclude breakdown, in first-seen order.
	 *
	 * @param ConditionalRule[] $rules Every rule.
	 *
	 * @return array<int, array{placementId: int, ruleCount: int, includeCount: int, excludeCount: int}>
	 */
	private static function countsByPlacement(array $rules): array {
		$byPlacement = [];
		foreach ($rules as $rule) {
			$placementId = $rule->getWidgetPlacementId();
			if (isset($byPlacement[$placementId]) === false) {
				$byPlacement[$placementId] = [
					'placementId' => $placementId,
					'ruleCount' => 0,
					'includeCount' => 0,
					'excludeCount' => 0,
				];
			}

			$byPlacement[$placementId]['ruleCount']++;
			$counterKey = 'excludeCount';
			if ($rule->getIsInclude() === true) {
				$counterKey = 'includeCount';
			}

			$byPlacement[$placementId][$counterKey]++;
		}

		return $byPlacement;
	}//end countsByPlacement()

	/**
	 * The overview row of one rule-bearing placement; null for an
	 * orphaned rule whose placement is gone, so the overview only lists
	 * live placements.
	 *
	 * @param int                $placementId The placement id.
	 * @param array<string, int> $counts      The placement's rule counts.
	 *
	 * @return array<string, mixed>|null The row, or null.
	 *
	 * @spec openspec/specs/conditional-visibility/spec.md#requirement-admin-overview-of-widgets-with-visibility-rules-req-vis-012
	 */
	private function overviewRow(int $placementId, array $counts): array|null {
		try {
			$placement = $this->placementMapper->find(id: $placementId);
		} catch (DoesNotExistException) {
			return null;
		}

		return ['placementId' => $placementId] + $this->owningDashboard(placement: $placement) + [
			'widgetType' => self::widgetType(widgetId: (string)$placement->getWidgetId()),
			'ruleCount' => $counts['ruleCount'],
			'includeCount' => $counts['includeCount'],
			'excludeCount' => $counts['excludeCount'],
		];
	}//end overviewRow()

	/**
	 * The widget type of a placement. A tile placement stores a per-placement
	 * id (`tile-<uniqid>`); its type is `tile` (REQ-VIS-012 lists the type).
	 *
	 * @param string $widgetId The stored widget id.
	 *
	 * @return string The widget type.
	 *
	 * @spec openspec/specs/conditional-visibility/spec.md#requirement-admin-overview-of-widgets-with-visibility-rules-req-vis-012
	 */
	private static function widgetType(string $widgetId): string {
		if (str_starts_with(haystack: $widgetId, needle: 'tile-') === true) {
			return 'tile';
		}

		return $widgetId;
	}//end widgetType()

	/**
	 * The id and name of a placement's dashboard. When the dashboard is
	 * gone but the placement somehow remains, the placement is still
	 * listed, just without a resolved dashboard.
	 *
	 * @param WidgetPlacement $placement The placement.
	 *
	 * @return array{dashboardId: int|null, dashboardName: string|null}
	 */
	private function owningDashboard(WidgetPlacement $placement): array {
		try {
			$dashboard = $this->dashboardMapper->find(id: $placement->getDashboardId());
		} catch (DoesNotExistException) {
			return ['dashboardId' => null, 'dashboardName' => null];
		}

		return ['dashboardId' => $placement->getDashboardId(), 'dashboardName' => $dashboard->getName()];
	}//end owningDashboard()

	/**
	 * Fetch a single rule by its primary key.
	 *
	 * Used by the controller before calling updateRule/deleteRule so that
	 * ownership of the associated placement can be verified first
	 * (C4 fix: REQ-PERM-001).
	 *
	 * @param int $ruleId The rule primary key.
	 *
	 * @return ConditionalRule The found rule.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When the rule does
	 *                                                    not exist.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-10
	 */
	#[\Override]
	public function findRule(int $ruleId): ConditionalRule {
		return $this->ruleMapper->find(id: $ruleId);
	}//end findRule()

	/**
	 * Add a rule to a placement.
	 *
	 * @param int $placementId The placement ID.
	 * @param array{ruleType: string, ruleConfig: array, isInclude?: bool} $definition The rule definition;
	 *                                                                                `isInclude` defaults to true.
	 *
	 * @return ConditionalRule The created rule.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-8
	 * @spec openspec/specs/conditional-visibility/spec.md
	 */
	#[\Override]
	public function addRule(int $placementId, array $definition): ConditionalRule {
		$ruleType = $definition['ruleType'];
		$ruleConfig = $definition['ruleConfig'];
		$isInclude = (($definition['isInclude'] ?? true) !== false);
		$rule = new ConditionalRule();
		$rule->setWidgetPlacementId(
			$placementId
		);
		$rule->setRuleType($ruleType);
		$rule->setRuleConfigArray($ruleConfig);
		$rule->setIsInclude($isInclude);
		// The column is a DATETIME: MySQL and MariaDB refuse an ISO 8601 value
		// with a 'T' and an offset (SQLSTATE 22007), so write the SQL form.
		$rule->setCreatedAt((new DateTime())->format(format: 'Y-m-d H:i:s'));

		return $this->ruleMapper->insert(entity: $rule);
	}//end addRule()

	/**
	 * Update a rule.
	 *
	 * @param int $ruleId The rule ID.
	 * @param array $data The data to update.
	 *
	 * @return ConditionalRule The updated rule.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-10
	 */
	#[\Override]
	public function updateRule(int $ruleId, array $data): ConditionalRule {
		$rule = $this->ruleMapper->find(id: $ruleId);

		if (isset($data['ruleType']) === true) {
			$rule->setRuleType($data['ruleType']);
		}

		if (isset($data['ruleConfig']) === true) {
			$rule->setRuleConfigArray($data['ruleConfig']);
		}

		if (isset($data['isInclude']) === true) {
			$rule->setIsInclude($data['isInclude']);
		}

		return $this->ruleMapper->update(entity: $rule);
	}//end updateRule()

	/**
	 * Delete a rule.
	 *
	 * @param int $ruleId The rule ID.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-11
	 */
	#[\Override]
	public function deleteRule(int $ruleId): void {
		$rule = $this->ruleMapper->find(id: $ruleId);
		$this->ruleMapper->delete(entity: $rule);
	}//end deleteRule()
}//end class

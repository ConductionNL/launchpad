<?php

/**
 * BroadenDefaultWidgetRule Repair Step
 *
 * Instances installed before REQ-RFP-011 carry a `default` widget rule that
 * allows only the activity and recommendations widgets, so every user without
 * a group rule was refused LaunchPad's own widgets. This step widens that rule
 * to what a fresh install seeds, but only while it still holds what was
 * shipped: the two Nextcloud widgets plus no own types or an own-type list an
 * older version shipped, and no denials. So a widget type added since reaches
 * every user too. A rule an administrator edited is kept.
 *
 * @category Repair
 * @package  OCA\LaunchPad\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Repair;

use DateTime;
use OCA\LaunchPad\Db\RoleFeaturePermission;
use OCA\LaunchPad\Db\RoleFeaturePermissionMapper;
use OCA\LaunchPad\Support\WidgetTypeList;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Widen the untouched shipped `default` widget rule to LaunchPad's own widgets.
 *
 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-011-the-shipped-default-rule-lets-every-user-add-launchpads-own-widgets
 */
class BroadenDefaultWidgetRule implements IRepairStep {
	/**
	 * Constructor.
	 *
	 * @param RoleFeaturePermissionMapper $permMapper The widget rule store.
	 * @param LoggerInterface             $logger     PSR-3 logger.
	 */
	public function __construct(
		private readonly RoleFeaturePermissionMapper $permMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Return the human-readable name of this repair step.
	 *
	 * @return string The step name.
	 *
	 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-011-the-shipped-default-rule-lets-every-user-add-launchpads-own-widgets
	 */
	#[\Override]
	public function getName(): string {
		return 'Let every user add Launchpad widgets under the shipped default widget rule';
	}//end getName()

	/**
	 * Run the step. A failure is a warning, never a failed upgrade.
	 *
	 * @param IOutput $output Migration output stream.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-011-the-shipped-default-rule-lets-every-user-add-launchpads-own-widgets
	 */
	#[\Override]
	public function run(IOutput $output): void {
		try {
			$rule = $this->permMapper->findByGroupId(groupId: RoleFeaturePermission::GROUP_DEFAULT);
		} catch (DoesNotExistException) {
			$output->info(message: 'There is no default widget rule, so there is nothing to widen.');
			return;
		} catch (Throwable $e) {
			$this->warn(output: $output, step: 'read the default widget rule', error: $e);
			return;
		}

		try {
			$plan = $this->plan(rule: $rule);
		} catch (Throwable $e) {
			$this->warn(output: $output, step: 'read the widget type lists', error: $e);
			return;
		}

		if ($plan['untouched'] === false) {
			$output->info(message: 'An administrator changed the default widget rule, so LaunchPad keeps it.');
			return;
		}

		if (array_diff($plan['widened'], $plan['allowed']) === []) {
			$output->info(message: 'The default widget rule already lets every user add LaunchPad widgets.');
			return;
		}

		try {
			$this->widen(rule: $rule, widened: $plan['widened']);
		} catch (Throwable $e) {
			$this->warn(output: $output, step: 'widen the default widget rule', error: $e);
			return;
		}

		$output->info(message: 'The default widget rule now lets every user add LaunchPad widgets.');
	}//end run()

	/**
	 * Read what the rule holds and what it would be widened to.
	 *
	 * @param RoleFeaturePermission $rule The stored default rule.
	 *
	 * @return array{untouched: bool, allowed: array, widened: array} The comparison.
	 */
	private function plan(RoleFeaturePermission $rule): array {
		$types = new WidgetTypeList();
		$allowed = $rule->getAllowedWidgetsDecoded();
		$untouched = $types->isUntouchedShippedRule(
			allowed: $allowed,
			denied: $rule->getDeniedWidgetsDecoded(),
			shippedAllowed: WidgetTypeList::DEFAULT_RULE_DASHBOARD_WIDGETS,
			shippedDenied: []
		);
		return [
			'untouched' => $untouched,
			'allowed'   => $allowed,
			'widened'   => $types->defaultRuleWidgets(),
		];
	}//end plan()

	/**
	 * Store the widened widget list on the rule.
	 *
	 * @param RoleFeaturePermission $rule    The stored default rule.
	 * @param array                 $widened The widget types to allow.
	 *
	 * @return void
	 */
	private function widen(RoleFeaturePermission $rule, array $widened): void {
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$rule->setAllowedWidgets(json_encode(value: $widened));
		$rule->setUpdatedAt((new DateTime())->format(format: 'c'));
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$this->permMapper->update(entity: $rule);
	}//end widen()

	/**
	 * Log and report a failed step; a failure is a warning, never a failed upgrade.
	 *
	 * @param IOutput   $output Migration output stream.
	 * @param string    $step   What was being done, as "read the ...".
	 * @param Throwable $error  The failure.
	 *
	 * @return void
	 */
	private function warn(IOutput $output, string $step, Throwable $error): void {
		$this->logger->warning(message: '[BroadenDefaultWidgetRule] could not ' . $step . ': ' . $error->getMessage());
		$output->warning(message: 'The default widget rule was not widened: ' . $error->getMessage());
	}//end warn()
}//end class

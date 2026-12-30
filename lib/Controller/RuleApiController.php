<?php

/**
 * RuleApiController
 *
 * Controller for conditional rule API endpoints.
 *
 * @category  Controller
 * @package   OCA\LaunchPad\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use InvalidArgumentException;
use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Db\ConditionalRule;
use OCA\LaunchPad\Db\RuleEffect;
use OCA\LaunchPad\Exception\ForbiddenException;
use OCA\LaunchPad\Kernel\Contracts\ConditionalServiceInterface;
use OCA\LaunchPad\Service\PermissionService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Controller for conditional rule API endpoints.
 */
class RuleApiController extends Controller {
	/**
	 * Constructor
	 *
	 * @param IRequest $request The request.
	 * @param ConditionalServiceInterface $conditionalService The conditional service.
	 * @param PermissionService $permissionService The permission service.
	 * @param CallerResponses $context Holds the caller, userId and responseHelper.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	public function __construct(
		IRequest $request,
		private readonly ConditionalServiceInterface $conditionalService,
		private readonly PermissionService $permissionService,
		private readonly CallerResponses $context,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Get conditional rules for a widget placement.
	 *
	 * @param int $placementId The placement ID.
	 *
	 * @return JSONResponse The conditional rules.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-9
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	#[NoAdminRequired]
	public function getRules(int $placementId): JSONResponse {
		$refusal = $this->actionRefusal(action: 'rule.get-rules');
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$this->permissionService->verifyPlacementOwnership(
				userId: $this->context->userId,
				placementId: $placementId
			);
			$rules = $this->conditionalService->getRules(
				placementId: $placementId
			);
			$isVisible = $this->conditionalService->checkRulesForPlacement(
				placementId: $placementId,
				userId: $this->context->userId
			);

			return $this->context->responseHelper->success(
				data: [
					'rules' => $this->context->responseHelper->serializeList(entities: $rules),
					'isVisible' => $isVisible,
				]
			);
		} catch (ForbiddenException $e) {
			return $this->context->responseHelper->forbidden();
		} catch (\Exception $e) {
			return $this->context->responseHelper->error(exception: $e);
		}//end try
	}//end getRules()

	/**
	 * Add a conditional rule to a widget placement.
	 *
	 * @param int $placementId The placement ID.
	 * @param string|null $ruleType The rule type.
	 * @param array|null $ruleConfig The rule configuration.
	 * @param bool|null $isInclude Whether this is an include rule; omitted means include.
	 *
	 * @return JSONResponse The created rule.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) $isInclude is a request field that Nextcloud binds to
	 *                                               this parameter by name; the route's contract fixes it.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-8
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 * @SuppressWarnings(PHPMD.StaticAccess) RuleEffect::fromIncludeFlag is the enum's named constructor for the request flag.
	 */
	#[NoAdminRequired]
	public function addRule(
		int $placementId,
		?string $ruleType = null,
		?array $ruleConfig = null,
		?bool $isInclude = null,
	): JSONResponse {
		$refusal = $this->actionRefusal(action: 'rule.add-rule');
		if ($refusal !== null) {
			return $refusal;
		}

		$bodyRefusal = $this->ruleBodyRefusal(ruleType: ($ruleType ?? ''), hasConfig: $ruleConfig !== null);
		if ($bodyRefusal !== null) {
			return $bodyRefusal;
		}

		try {
			$this->permissionService->verifyPlacementOwnership(
				userId: $this->context->userId,
				placementId: $placementId
			);
			$rule = $this->conditionalService->addRule(
				placementId: $placementId,
				ruleType: (string) $ruleType,
				ruleConfig: (array) $ruleConfig,
				effect: RuleEffect::fromIncludeFlag(isInclude: $isInclude)
			);

			return $this->context->responseHelper->success(
				data: $rule->jsonSerialize(),
				statusCode: Http::STATUS_CREATED
			);
		} catch (ForbiddenException $e) {
			return $this->context->responseHelper->forbidden();
		} catch (\Exception $e) {
			return $this->context->responseHelper->error(exception: $e);
		}//end try
	}//end addRule()

	/**
	 * Refuse a rule body with a missing field or an unknown rule type.
	 *
	 * @param string $ruleType  The rule type from the request, '' when it was not given.
	 * @param bool   $hasConfig Whether the request carried a rule configuration.
	 *
	 * @return JSONResponse|null The 400 response, or null when the body is valid.
	 */
	private function ruleBodyRefusal(string $ruleType, bool $hasConfig): ?JSONResponse {
		// Validate body shape explicitly so missing fields return a clean
		// 400 instead of a TypeError 500 from the dispatcher. Mirrors the
		// hardening on WidgetApiController::addWidget.
		if ($ruleType === '') {
			return $this->missingField(field: 'ruleType');
		}

		if ($hasConfig === false) {
			return $this->missingField(field: 'ruleConfig');
		}

		if (self::isAllowedRuleType(ruleType: $ruleType) === false) {
			return $this->invalidRuleType();
		}

		return null;
	}//end ruleBodyRefusal()

	/**
	 * The 400 for a rule body without a required field.
	 *
	 * @param string $field The missing field.
	 *
	 * @return JSONResponse The 400 response.
	 */
	private function missingField(string $field): JSONResponse {
		return $this->context->responseHelper->error(
			exception: new InvalidArgumentException('Missing required field: ' . $field),
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end missingField()

	/**
	 * Update a conditional rule.
	 *
	 * C4 fix (REQ-PERM-001): the rule's owning placement is resolved and
	 * `verifyPlacementOwnership` is called before any mutation, mirroring
	 * the guard already present on `addRule`. Without this check any
	 * authenticated user could overwrite rules on other users' placements
	 * by iterating rule IDs.
	 *
	 * @param int $ruleId The rule ID.
	 * @param string|null $ruleType The rule type.
	 * @param array|null $ruleConfig The rule configuration.
	 * @param bool|null $isInclude Whether this is an include rule.
	 *
	 * @return JSONResponse The updated rule.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-10
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	#[NoAdminRequired]
	public function updateRule(
		int $ruleId,
		?string $ruleType = null,
		?array $ruleConfig = null,
		?bool $isInclude = null,
	): JSONResponse {
		$refusal = $this->actionRefusal(action: 'rule.update-rule');
		if ($refusal !== null) {
			return $refusal;
		}

		if ($ruleType !== null && self::isAllowedRuleType(ruleType: $ruleType) === false) {
			return $this->invalidRuleType();
		}

		try {
			// C4 fix: load the rule first to get its placement, then verify
			// the caller owns that placement before applying any update.
			$rule = $this->conditionalService->findRule(ruleId: $ruleId);
			$this->permissionService->verifyPlacementOwnership(
				userId: $this->context->userId,
				placementId: $rule->getWidgetPlacementId()
			);

			$data = $this->buildRuleUpdateData(ruleType: $ruleType, ruleConfig: $ruleConfig, isInclude: $isInclude);
			$rule = $this->conditionalService->updateRule(ruleId: $ruleId, data: $data);

			return $this->context->responseHelper->success(data: $rule->jsonSerialize());
		} catch (ForbiddenException $e) {
			return $this->context->responseHelper->forbidden();
		} catch (\Exception $e) {
			return $this->context->responseHelper->error(exception: $e);
		}//end try
	}//end updateRule()

	/**
	 * Delete a conditional rule.
	 *
	 * C4 fix (REQ-PERM-001): the rule's owning placement is resolved and
	 * `verifyPlacementOwnership` is called before the deletion, mirroring
	 * the guard already present on `addRule`. Without this check any
	 * authenticated user could permanently delete conditional display
	 * logic on other users' widget placements by iterating rule IDs.
	 *
	 * @param int $ruleId The rule ID.
	 *
	 * @return JSONResponse The deletion confirmation.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-11
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	#[NoAdminRequired]
	public function deleteRule(int $ruleId): JSONResponse {
		$refusal = $this->actionRefusal(action: 'rule.delete-rule');
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			// C4 fix: load the rule first to get its placement, then verify
			// the caller owns that placement before deleting.
			$rule = $this->conditionalService->findRule(ruleId: $ruleId);
			$this->permissionService->verifyPlacementOwnership(
				userId: $this->context->userId,
				placementId: $rule->getWidgetPlacementId()
			);

			$this->conditionalService->deleteRule(ruleId: $ruleId);

			return $this->context->responseHelper->success(data: ['status' => 'ok']);
		} catch (ForbiddenException $e) {
			return $this->context->responseHelper->forbidden();
		} catch (\Exception $e) {
			return $this->context->responseHelper->error(exception: $e);
		}
	}//end deleteRule()

	/**
	 * Whether a rule type is one the evaluator knows.
	 *
	 * @param string $ruleType The rule type.
	 *
	 * @return bool True for group, time, date and attribute.
	 */
	private static function isAllowedRuleType(string $ruleType): bool {
		return in_array($ruleType, ConditionalRule::ALLOWED_TYPES, true);
	}//end isAllowedRuleType()

	/**
	 * The 400 answer for a rule type outside the allowed set.
	 *
	 * @return JSONResponse The invalid-argument response.
	 */
	private function invalidRuleType(): JSONResponse {
		return $this->context->responseHelper->invalidArgument(
			message: 'Invalid ruleType: only group, time, date and attribute are accepted'
		);
	}//end invalidRuleType()

	/**
	 * Build rule update data from nullable parameters.
	 *
	 * @param string|null $ruleType The rule type.
	 * @param array|null $ruleConfig The rule configuration.
	 * @param bool|null $isInclude Whether include rule.
	 *
	 * @return array The non-null update data.
	 */
	private function buildRuleUpdateData(
		?string $ruleType,
		?array $ruleConfig,
		?bool $isInclude,
	): array {
		$data = [];
		if ($ruleType !== null) {
			$data['ruleType'] = $ruleType;
		}

		if ($ruleConfig !== null) {
			$data['ruleConfig'] = $ruleConfig;
		}

		if ($isInclude !== null) {
			$data['isInclude'] = $isInclude;
		}

		return $data;
	}//end buildRuleUpdateData()

	/**
	 * The caller guard: the 401/403 refusal for a caller who may not perform the action, or NULL.
	 *
	 * @param string $action The action identifier to require.
	 *
	 * @return JSONResponse|null The refusal, or NULL to proceed.
	 *
	 * @see ActionCaller::refusal()
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function actionRefusal(string $action): ?JSONResponse {
		return $this->context->caller->refusal(userId: $this->context->userId, action: $action);
	}//end actionRefusal()
}//end class

<?php

/**
 * PlacementUpdateEndpoint
 *
 * The placement update behind WidgetApiController::updatePlacement().
 *
 * @category  Controller
 * @package   OCA\LaunchPad\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Exception\InvalidWidgetContentException;
use OCA\LaunchPad\ResponseDefinitions;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Updates a widget placement for the signed-in user: the guards, the
 * calculated fields and the server-kept fields. The route stays on
 * WidgetApiController.
 *
 * @psalm-import-type LaunchPadPlacement from ResponseDefinitions
 *
 * @spec openspec/specs/rest-api-reference/spec.md
 */
class PlacementUpdateEndpoint {
	use WidgetContentRefusals;

	/**
	 * Constructor
	 *
	 * @param IRequest         $request The request.
	 * @param WidgetApiSources $sources The widget, news, calendar and placement services.
	 * @param WidgetApiAccess  $access  Holds the permissionService and policy.
	 * @param ActorResponses   $context Holds the actor, userId and responseHelper.
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly WidgetApiSources $sources,
		private readonly WidgetApiAccess $access,
		private readonly ActorResponses $context,
	) {
	}//end __construct()

	/**
	 * Update a widget placement.
	 *
	 * @param int $placementId The placement ID.
	 *
	 * @return JSONResponse The updated widget placement.
	 *
	 * @psalm-return JSONResponse<Http::STATUS_OK, LaunchPadPlacement, array<string, mixed>>|
	 *     JSONResponse<Http::STATUS_*, array<string, mixed>, array<string, mixed>>
	 * @openapi-stability public
	 * @spec openspec/specs/rest-api-reference/spec.md
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-35
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	public function update(int $placementId): JSONResponse {
		$user = $this->context->actor->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], \OCP\AppFramework\Http::STATUS_UNAUTHORIZED);
		}

		$this->context->actor->actionAuth->requireAction($user, 'widget.update-placement');

		if ($this->context->userId === null) {
			return $this->context->responseHelper->unauthorized();
		}

		$denial = $this->denyPlacementUpdate(placementId: $placementId);
		if ($denial !== null) {
			return $denial;
		}

		try {
			return (new PlacementUpdateWriter(request: $this->request, sources: $this->sources, context: $this->context))->respond(placementId: $placementId);
		} catch (InvalidWidgetContentException $e) {
			return self::invalidContentResponse(exception: $e);
		} catch (\Exception $e) {
			return $this->context->responseHelper->error(exception: $e);
		}
	}//end update()

	/**
	 * Refuse a placement update the user may not style, one that sets an
	 * acknowledgement requirement the user may not manage, or one whose
	 * container content nests too deep.
	 *
	 * @param int $placementId The placement ID.
	 *
	 * @return JSONResponse|null The refusal, or NULL to proceed.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 * @spec openspec/changes/archive/2026-11-24-visibility-dialog-board-sync/specs/conditional-visibility/spec.md#requirement-all-or-one-rule-must-match-req-vis-014
	 */
	private function denyPlacementUpdate(int $placementId): ?JSONResponse {
		if ($this->mayStyle(placementId: $placementId) === false) {
			return $this->context->responseHelper->forbidden();
		}

		$ackDenial = $this->denyAcknowledgementChange(placementId: $placementId)
			?? $this->denyRuleMatchChange(placementId: $placementId);
		if ($ackDenial !== null) {
			return $ackDenial;
		}

		// REQ-CONT-006: validate the container depth invariant on
		// update too — a placement can grow nested children via PUT
		// without ever going through addWidget.
		return $this->denyContainerDepth(
			content: $this->request->getParam(key: 'content')
		);
	}//end denyPlacementUpdate()

	/**
	 * Refuse a `ruleMatch` that is not `any` or `all` (400), or one set by
	 * someone who may not edit the placement's rules (403): the dashboard
	 * owner or an administrator, as for the rules themselves.
	 *
	 * @param int $placementId The placement ID.
	 *
	 * @return JSONResponse|null The refusal, or NULL to proceed.
	 *
	 * @spec openspec/changes/archive/2026-11-24-visibility-dialog-board-sync/specs/conditional-visibility/spec.md#requirement-all-or-one-rule-must-match-req-vis-014
	 */
	private function denyRuleMatchChange(int $placementId): ?JSONResponse {
		$ruleMatch = $this->request->getParam(key: 'ruleMatch');
		if ($ruleMatch === null) {
			return null;
		}

		if (in_array($ruleMatch, WidgetPlacement::RULE_MATCHES, true) === false) {
			return $this->context->responseHelper->invalidArgument(message: 'ruleMatch must be any or all');
		}

		try {
			$this->access->permissionService->verifyPlacementOwnership(
				userId: (string)$this->context->userId,
				placementId: $placementId
			);
		} catch (\Exception $e) {
			return $this->context->responseHelper->forbidden(
				message: 'Only the dashboard owner or an admin may change how the rules combine'
			);
		}

		return null;
	}//end denyRuleMatchChange()

	/**
	 * Whether the user may restyle a placement.
	 *
	 * @param int $placementId The placement ID.
	 *
	 * @return bool True when allowed.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function mayStyle(int $placementId): bool {
		return $this->access->permissionService->canStyleWidget(
			userId: $this->context->userId,
			placementId: $placementId
		) !== false;
	}//end mayStyle()

	/**
	 * Guard the mandatory-read acknowledgement fields on a placement
	 * update.
	 *
	 * REQ-ACK-001: setting/changing/clearing the acknowledgement
	 * requirement is restricted to an admin or the template owner — a
	 * non-author who can otherwise style the widget MUST be rejected
	 * (ADR-005, no privilege bleed through the styling gate). The guard
	 * only engages when the payload actually touches an
	 * acknowledgement-requirement field, so ordinary styling updates are
	 * unaffected.
	 *
	 * @param int $placementId The placement being updated.
	 *
	 * @return JSONResponse|NULL The refusal, or NULL to proceed.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-34
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function denyAcknowledgementChange(int $placementId): ?JSONResponse {
		if ($this->touchesAcknowledgement() === false) {
			return null;
		}

		if ($this->access->permissionService->canManageAcknowledgement(
			userId: (string)$this->context->userId,
			placementId: $placementId
		) === false
		) {
			return $this->context->responseHelper->forbidden(
				message: 'Only an admin or the template owner may set an acknowledgement requirement'
			);
		}

		return null;
	}//end denyAcknowledgementChange()

	/**
	 * Whether the request sets any acknowledgement field.
	 *
	 * @return bool True when at least one acknowledgement field is present.
	 */
	private function touchesAcknowledgement(): bool {
		$ackFields = [
			'requiresAcknowledgement',
			'acknowledgementPrompt',
			'acknowledgementDeadline',
			'reacknowledgeOnChange',
			'acknowledgementContentVersion',
		];

		foreach ($ackFields as $ackField) {
			if ($this->request->getParam(key: $ackField) !== null) {
				return true;
			}
		}

		return false;
	}//end touchesAcknowledgement()
}//end class

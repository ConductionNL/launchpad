<?php

/**
 * PlacementRemovalEndpoint
 *
 * The placement removal behind WidgetApiController::removePlacement().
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
use OCA\LaunchPad\Exception\TitleWidgetException;
use OCA\LaunchPad\ResponseDefinitions;
use OCA\LaunchPad\Service\CalculatedFields\CalculatedFieldSources;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Removes a widget placement for the signed-in user, and the calculated
 * fields it leaves in its source schema. The route stays on
 * WidgetApiController.
 *
 * @psalm-import-type LaunchPadStatusOk from ResponseDefinitions
 *
 * @spec openspec/specs/rest-api-reference/spec.md
 */
class PlacementRemovalEndpoint {
	use WidgetContentRefusals;

	/**
	 * Constructor
	 *
	 * @param WidgetApiSources $sources The widget, news, calendar and placement services.
	 * @param WidgetApiAccess  $access  Holds the permissionService and policy.
	 * @param ActorResponses   $context Holds the actor, userId and responseHelper.
	 */
	public function __construct(
		private readonly WidgetApiSources $sources,
		private readonly WidgetApiAccess $access,
		private readonly ActorResponses $context,
	) {
	}//end __construct()

	/**
	 * Remove a widget placement.
	 *
	 * @param int $placementId The placement ID.
	 *
	 * @return JSONResponse The removal confirmation.
	 *
	 * @psalm-return JSONResponse<Http::STATUS_OK, LaunchPadStatusOk, array<string, mixed>>|
	 *     JSONResponse<Http::STATUS_*, array<string, mixed>, array<string, mixed>>
	 * @openapi-stability public
	 * @spec openspec/specs/rest-api-reference/spec.md
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-36
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CalculatedFieldService is a stateless helper of pure functions.
	 */
	public function remove(int $placementId): JSONResponse {
		$user = $this->context->actor->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], \OCP\AppFramework\Http::STATUS_UNAUTHORIZED);
		}

		$this->context->actor->actionAuth->requireAction($user, 'widget.remove-placement');

		if ($this->context->userId === null) {
			return $this->context->responseHelper->unauthorized();
		}

		if ($this->access->permissionService->canRemoveWidget(
			userId: $this->context->userId,
			placementId: $placementId
		) === false
		) {
			return $this->context->responseHelper->forbidden(
				message: $this->access->permissionService->widgetRefusal(userId: $this->context->userId, placementId: $placementId)
			);
		}

		try {
			$warnings = $this->removeServerFields(
				placementId: $placementId,
				placement: $this->sources->widgetService->getPlacement(placementId: $placementId)
			);

			$this->sources->widgetService->removePlacement(
				placementId: $placementId
			);

			return $this->context->responseHelper->success(data: self::removalBody(warnings: $warnings));
		} catch (TitleWidgetException $e) {
			return self::titleConflictResponse(exception: $e);
		} catch (\Exception $e) {
			return $this->context->responseHelper->error(exception: $e);
		}
	}//end remove()

	/**
	 * The body of a successful removal: the status, plus the cleanup warnings when there are any.
	 *
	 * @param list<array<string, string>> $warnings The cleanup warnings.
	 *
	 * @return array<string, mixed> The response body.
	 */
	private static function removalBody(array $warnings): array {
		if ($warnings === []) {
			return ['status' => 'ok'];
		}

		return ['status' => 'ok', 'warnings' => $warnings];
	}//end removalBody()

	/**
	 * Remove the materialised calculated fields a placement leaves in its source schema.
	 *
	 * @param int             $placementId The placement ID.
	 * @param WidgetPlacement $placement   The placement being removed.
	 *
	 * @return list<array<string, string>> The cleanup warnings, empty when there was nothing to remove.
	 */
	private function removeServerFields(int $placementId, WidgetPlacement $placement): array {
		if ($this->sources->calculatedFields->hasServerFields(fields: $placement->getCalculatedFieldsArray()) === false) {
			return [];
		}

		// The widget's materialised fields leave its source schema with it
		// (widget-calculated-fields, task 28).
		return $this->sources->calculatedFields->cleanupServerFields(
			widget: [
				'id'     => (string) $placementId,
				'source' => (new CalculatedFieldSources())->sourceKey(content: $placement->getContentArray()),
			]
		);
	}//end removeServerFields()
}//end class

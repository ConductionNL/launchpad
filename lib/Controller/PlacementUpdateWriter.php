<?php

/**
 * PlacementUpdateWriter
 *
 * Saves a placement update and its calculated fields.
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
use OCA\LaunchPad\Exception\StalePlacementException;
use OCA\LaunchPad\Service\CalculatedFields\CalculatedFieldCycleError;
use OCA\LaunchPad\Service\CalculatedFields\CalculatedFieldSources;
use OCA\LaunchPad\Service\CalculatedFields\CalculatedFieldValidationError;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Reads the update from the request, compiles its calculated fields, saves
 * the placement and writes the server-mode fields to the source schema.
 *
 * @spec openspec/specs/rest-api-reference/spec.md
 */
class PlacementUpdateWriter {
	/**
	 * Constructor
	 *
	 * @param IRequest         $request The request.
	 * @param WidgetApiSources $sources The widget, news, calendar and placement services.
	 * @param ActorResponses   $context Holds the actor, userId and responseHelper.
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly WidgetApiSources $sources,
		private readonly ActorResponses $context,
	) {
	}//end __construct()

	/**
	 * Save the update and answer with it; a calculated field that does not
	 * check, or a placement a colleague saved first, is answered with its own
	 * envelope.
	 *
	 * @param int $placementId The placement ID.
	 *
	 * @return JSONResponse The updated placement, or the refusal.
	 *
	 * @spec openspec/specs/rest-api-reference/spec.md
	 */
	public function respond(int $placementId): JSONResponse {
		try {
			return $this->save(placementId: $placementId);
		} catch (CalculatedFieldValidationError | CalculatedFieldCycleError $e) {
			// A calculated field that does not check is refused before anything is
			// saved, with the editor's error envelope (widget-calculated-fields, task 25).
			return new JSONResponse($e->getDetail(), Http::STATUS_BAD_REQUEST);
		} catch (StalePlacementException $e) {
			// A colleague saved this widget first: refuse, and hand back their
			// version so the editor can make the change again on top of it.
			return new JSONResponse(
				[
					'error'     => 'stale',
					'message'   => $e->getMessage(),
					'placement' => $e->getCurrent()->jsonSerialize(),
				],
				Http::STATUS_CONFLICT
			);
		}
	}//end respond()

	/**
	 * Apply the request's placement fields and answer with the placement.
	 *
	 * @param int $placementId The placement ID.
	 *
	 * @return JSONResponse The updated placement.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RequestDataExtractor is a stateless helper of pure functions.
	 */
	public function save(int $placementId): JSONResponse {
		$data     = (new RequestDataExtractor())->extractPlacementData(request: $this->request);
		$warnings = [];
		$data     = $this->keepingServerFields(placementId: $placementId, data: $data);

		$compiled = null;
		if (isset($data['calculatedFields']) === true && is_array($data['calculatedFields']) === true) {
			$compiled = $this->compiledCalculatedFields(placementId: $placementId, data: $data);
			$data['calculatedFields'] = $compiled['fields'];
			$warnings = $compiled['warnings'];
		}

		$placement = $this->sources->widgetService->updatePlacement(
			placementId: $placementId,
			data: $data
		);

		if ($compiled !== null) {
			$written   = $this->materialisedPlacement(placement: $placement, compiled: $compiled);
			$placement = $written['placement'];
			$warnings  = array_merge($warnings, $written['warnings']);
		}

		$body = $placement->jsonSerialize();
		if ($warnings !== []) {
			// A server-mode field that had to be downgraded (REQ-CALC-007).
			$body['warnings'] = $warnings;
		}

		return $this->context->responseHelper->success(data: $body);
	}//end save()

	/**
	 * Keep a placement's stored server-mode fields when only its source changes.
	 *
	 * A source change moves the widget's materialised fields with it, so its
	 * stored fields are checked again against the new source.
	 *
	 * @param int                 $placementId The placement ID.
	 * @param array<string,mixed> $data        The update request data.
	 *
	 * @return array<string,mixed> The update data, with the stored fields added when they must be re-checked.
	 */
	private function keepingServerFields(int $placementId, array $data): array {
		if (isset($data['calculatedFields']) === true || is_array($data['content'] ?? null) === false) {
			return $data;
		}

		$before = $this->sources->widgetService->getPlacement(placementId: $placementId);
		if ($this->sources->calculatedFields->hasServerFields(fields: $before->getCalculatedFieldsArray()) === true) {
			$data['calculatedFields'] = $before->getCalculatedFieldsArray();
		}

		return $data;
	}//end keepingServerFields()

	/**
	 * Write a placement's server-mode fields to its source schema.
	 *
	 * Written once the widget is persisted (widget-calculated-fields, task 27);
	 * when that downgrades fields the widget is saved again with them as client.
	 *
	 * @param WidgetPlacement     $placement The persisted placement.
	 * @param array<string,mixed> $compiled  The compiled fields, with the `previous` state.
	 *
	 * @return array{placement: object, warnings: list<array<string,string>>} The placement to answer with and the warnings.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CalculatedFieldService is a stateless helper of pure functions.
	 */
	private function materialisedPlacement(WidgetPlacement $placement, array $compiled): array {
		$written = $this->sources->calculatedFields->materializeForOpenRegister(
			widget: self::calculatedWidget(placement: $placement, fields: $compiled['fields']),
			previous: $compiled['previous']
		);
		if ($written['changed'] === true) {
			$placement = $this->sources->widgetService->updatePlacement(
				placementId: (int) $placement->getId(),
				data: ['calculatedFields' => $written['fields']]
			);
		}

		return ['placement' => $placement, 'warnings' => $written['warnings']];
	}//end materialisedPlacement()

	/**
	 * The widget as the calculated-field materializer reads it: its id, its fields and its source.
	 *
	 * @param WidgetPlacement $placement The persisted placement.
	 * @param mixed           $fields    The compiled calculated fields.
	 *
	 * @return array<string,mixed> The widget.
	 */
	private static function calculatedWidget(WidgetPlacement $placement, mixed $fields): array {
		return [
			'id'               => (string) $placement->getId(),
			'calculatedFields' => $fields,
			'source'           => (new CalculatedFieldSources())->sourceKey(content: $placement->getContentArray()),
		];
	}//end calculatedWidget()

	/**
	 * Validate a placement's new calculated fields against its dashboard and
	 * answer them with their `returnType` set, server-mode fields that read
	 * another source downgraded to client mode with a warning.
	 *
	 * A placement is created without calculated fields; they arrive through
	 * this update, so this is where they are checked before persisting.
	 *
	 * @param int                $placementId The placement ID.
	 * @param array<string,mixed> $data       The update: its `calculatedFields`, and its `content` when it
	 *                                        changes the placement's source.
	 *
	 * @return array{fields: list<array<string,mixed>>, warnings: list<array<string,string>>, previous: array<string,mixed>}
	 *         The fields to store, the warnings, and the placement's `source` and `calculatedFields` before this save.
	 *
	 * @throws CalculatedFieldValidationError When a field is malformed or does not type-check.
	 * @throws CalculatedFieldCycleError      When the dashboard's fields form a cycle.
	 *
	 * @spec openspec/changes/widget-calculated-fields/tasks.md#task-24
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CalculatedFieldService is a stateless helper of pure functions.
	 */
	private function compiledCalculatedFields(int $placementId, array $data): array {
		$current     = $this->sources->widgetService->getPlacement(placementId: $placementId);
		$dashboardId = $current->getDashboardId();
		$others      = [];
		$keys        = [];
		foreach ($this->sources->widgetService->getDashboardPlacements(dashboardId: $dashboardId) as $placement) {
			$others[] = ['id' => (string) $placement->getId(), 'calculatedFields' => $placement->getCalculatedFieldsArray()];
			$keys[(string) $placement->getId()] = (new CalculatedFieldSources())->sourceKey(content: $placement->getContentArray());
		}

		if (is_array($data['content'] ?? null) === true) {
			$keys[(string) $placementId] = (new CalculatedFieldSources())->sourceKey(content: $data['content']);
		}

		$result = $this->sources->calculatedFields->validateAndCompile(
			widget: ['id' => (string) $placementId, 'calculatedFields' => $data['calculatedFields']],
			others: $others,
			options: ['sources' => $keys, 'allowedFunctions' => $this->sources->allowedFunctions()]
		);

		$planned = $this->sources->calculatedFields->planServerFields(id: (string) $placementId, fields: $result['fields']);

		return [
			'fields'   => $planned['fields'],
			'warnings' => array_merge($result['warnings'], $planned['warnings']),
			'previous' => [
				'source'           => (new CalculatedFieldSources())->sourceKey(content: $current->getContentArray()),
				'calculatedFields' => $current->getCalculatedFieldsArray(),
			],
		];
	}//end compiledCalculatedFields()
}//end class

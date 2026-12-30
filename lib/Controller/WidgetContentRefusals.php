<?php

/**
 * WidgetContentRefusals
 *
 * The refusals for widget content the widget controllers share.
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

use OCA\LaunchPad\Exception\InvalidWidgetContentException;
use OCA\LaunchPad\Exception\TitleWidgetException;
use OCA\LaunchPad\Service\WidgetPlacementService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Answers content that breaks a widget rule or nests containers too deep.
 *
 * Needs `$this->sources` (WidgetApiSources) and `$this->context` (ActorResponses).
 */
trait WidgetContentRefusals {
	/**
	 * Answer content that breaks its widget type's rules with 400 and the
	 * rule it broke (REQ-MENU-002), so the editor can say what to change.
	 *
	 * @param InvalidWidgetContentException $exception The validation failure.
	 *
	 * @return JSONResponse The 400 response.
	 *
	 * @spec openspec/specs/menu-widget/spec.md
	 */
	protected static function invalidContentResponse(InvalidWidgetContentException $exception): JSONResponse {
		return new JSONResponse(
			data: ['error' => $exception->getMessage()],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end invalidContentResponse()

	/**
	 * Validate the container-nesting depth of an inbound content payload.
	 *
	 * REQ-CONT-006. Returns the refusal response when the payload nests
	 * containers deeper than {@see WidgetPlacementService::MAX_CONTAINER_DEPTH},
	 * or NULL when the payload is acceptable (including when it is not a
	 * container payload at all).
	 *
	 * @param mixed $content The raw `content` request parameter.
	 *
	 * @return JSONResponse|NULL The refusal, or NULL to proceed.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-15
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	protected function denyContainerDepth(mixed $content): ?JSONResponse {
		if (is_array($content) === false) {
			return null;
		}

		try {
			$this->sources->placementService->validateContainerDepth(
				content: $content
			);
		} catch (\InvalidArgumentException $depthError) {
			if ($depthError->getMessage() === 'container_depth_exceeded') {
				return $this->containerDepthExceededResponse();
			}

			return $this->context->responseHelper->error(exception: $depthError);
		}

		return null;
	}//end denyContainerDepth()

	/**
	 * Build the canonical "container_depth_exceeded" error response
	 * (REQ-CONT-006). HTTP 400 with the documented envelope shape:
	 * `{status: 'error', error: 'container_depth_exceeded', maxDepth: 3}`.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-15
	 */
	protected function containerDepthExceededResponse(): JSONResponse {
		return new JSONResponse(
			data: [
				'status' => 'error',
				'error' => 'container_depth_exceeded',
				'maxDepth' => WidgetPlacementService::MAX_CONTAINER_DEPTH,
			],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end containerDepthExceededResponse()

	/**
	 * Answer a refused change to the title widget with 409 (REQ-TTL-002,
	 * REQ-TTL-003).
	 *
	 * @param TitleWidgetException $exception The refusal.
	 *
	 * @return JSONResponse The 409 response.
	 *
	 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-title-widget-cannot-be-removed-duplicated-or-hidden-req-ttl-003
	 */
	protected static function titleConflictResponse(TitleWidgetException $exception): JSONResponse {
		return new JSONResponse(
			data: ['error' => $exception->getMessage()],
			statusCode: Http::STATUS_CONFLICT
		);
	}//end titleConflictResponse()
}//end trait

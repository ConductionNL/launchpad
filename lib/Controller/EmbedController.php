<?php

/**
 * EmbedController
 *
 * The public embed render route (embedded-analytics tasks 9, 26, 28):
 * `GET /apps/launchpad/embed/{subjectType}/{subjectId}` serves the page an
 * iframe shows, `.../data` the subject it renders. EmbedTokenMiddleware has
 * already admitted the token; here the token must name this very subject (a
 * 403 that does not say whether another subject exists), the framing page
 * must be one of its host origins, and the request must fit its rate limit.
 * Every answer, refusals included, is written as a usage event unless
 * telemetry is switched off.
 *
 * @category  Controller
 * @package   OCA\LaunchPad\Controller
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

namespace OCA\LaunchPad\Controller;

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Entity\EmbedToken;
use OCA\LaunchPad\Exception\EmbedRefusalException;
use OCA\LaunchPad\Service\Embed\EmbedGate;
use OCA\LaunchPad\Service\Embed\EmbedRenderService;
use OCA\LaunchPad\Service\Embed\EmbedRequestContext;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

/**
 * Serves embeds to the token that names them.
 *
 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-002--public-render-route-validates-jwt-and-enforces-scope
 */
class EmbedController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest              $request   The request.
	 * @param EmbedRequestContext   $context   The admitted token.
	 * @param EmbedGate             $gate      The subject and origin checks.
	 * @param EmbedRenderService    $renderer  The subject and page.
	 * @param EmbedMeter            $meter     The rate limit and the usage events.
	 */
	public function __construct(
		IRequest $request,
		private readonly EmbedRequestContext $context,
		private readonly EmbedGate $gate,
		private readonly EmbedRenderService $renderer,
		private readonly EmbedMeter $meter,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The page an iframe shows for this subject.
	 *
	 * @param string $subjectType `widget` or `dashboard`.
	 * @param string $subjectId   Its id.
	 *
	 * @return Response
	 *
	 * @throws EmbedRefusalException When the token does not name this subject, the
	 *                               framing origin is not allowed or the rate limit is spent.
	 *
	 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-002--public-render-route-validates-jwt-and-enforces-scope
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 300, period: 60)]
	public function render(string $subjectType, string $subjectId): Response {
		$token    = $this->admitted(subjectType: $subjectType, subjectId: $subjectId);
		$verdict  = $this->meter->spend(token: $token, eventType: 'pageView', request: $this->request);
		$response = $this->renderer->page(subjectType: $subjectType, subjectId: $subjectId, token: $token);
		$this->meter->limitHeaders(response: $response, verdict: $verdict);
		$this->meter->record(token: $token, eventType: 'pageView', status: Http::STATUS_OK, request: $this->request);

		return $response;
	}//end render()

	/**
	 * The subject itself, as the embed page loads it: the widget or dashboard
	 * with the token's scope, the filters in force and the theme.
	 *
	 * @param string $subjectType `widget` or `dashboard`.
	 * @param string $subjectId   Its id.
	 *
	 * @return Response
	 *
	 * @throws EmbedRefusalException When the token does not name this subject, the
	 *                               framing origin is not allowed or the rate limit is spent.
	 *
	 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-002--public-render-route-validates-jwt-and-enforces-scope
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 600, period: 60)]
	public function data(string $subjectType, string $subjectId): Response {
		$token   = $this->admitted(subjectType: $subjectType, subjectId: $subjectId);
		$verdict = $this->meter->spend(token: $token, eventType: 'widgetRendered', request: $this->request);
		$filters = $this->request->getParam('filters', []);
		if (is_array($filters) === false) {
			$filters = [];
		}

		$payload = $this->renderer->render(subjectType: $subjectType, subjectId: $subjectId, token: $token, requestFilters: $filters);
		if ($payload === null) {
			$this->meter->record(token: $token, eventType: 'widgetRendered', status: Http::STATUS_NOT_FOUND, request: $this->request);
			return new JSONResponse(data: ['error' => 'not_found', 'message' => 'The embedded resource no longer exists'], statusCode: Http::STATUS_NOT_FOUND);
		}

		$response = new JSONResponse(data: $this->renderer->inReaderLanguage(payload: $payload, language: (string)$this->request->getParam('lang', '')));
		$this->meter->limitHeaders(response: $response, verdict: $verdict);
		$this->meter->record(token: $token, eventType: 'widgetRendered', status: Http::STATUS_OK, request: $this->request);

		return $response;
	}//end data()

	/**
	 * The admitted token, once it is shown to name this subject and the page
	 * framing it is one of its host origins.
	 *
	 * @param string $subjectType The subject type in the URL.
	 * @param string $subjectId   The subject id in the URL.
	 *
	 * @return EmbedToken
	 *
	 * @throws EmbedRefusalException When either check fails.
	 *
	 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-002--public-render-route-validates-jwt-and-enforces-scope
	 */
	private function admitted(string $subjectType, string $subjectId): EmbedToken {
		$token = $this->context->token();
		if ($token === null || $token->grants(type: $subjectType, id: $subjectId) === false) {
			throw $this->gate->subjectMismatch();
		}

		$refusal = $this->gate->originRefusal(request: $this->request, token: $token, form: $this->context->form());
		if ($refusal !== null) {
			throw $refusal;
		}

		return $token;
	}//end admitted()
}//end class

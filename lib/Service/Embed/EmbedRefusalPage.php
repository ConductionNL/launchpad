<?php

/**
 * EmbedRefusalPage
 *
 * A refused embed, as the iframe shows it (embedded-analytics scenario 6.8):
 * when a browser loads the render route as a frame or a page and the token is
 * refused (forged, expired, revoked, another subject, an unlisted origin), the
 * route answers with the refusal's status and a tiny page instead of bare
 * JSON. The page answers the SDK's init handshake with
 * `launchpad-embed:error` and the refusal's code and message, so
 * `LaunchPadEmbed.render()` rejects at once with that code instead of on its
 * timeout. It holds no subject data; API clients still get the JSON refusal.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service\Embed
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * @spec openspec/specs/embedded-analytics/spec.md#requirement-req-emb-006--js-sdk-exposes-render-event-and-resize-apis
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service\Embed;

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Exception\EmbedRefusalException;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;

/**
 * The page a refused embed shows in its iframe.
 *
 * @spec openspec/specs/embedded-analytics/spec.md#requirement-req-emb-006--js-sdk-exposes-render-event-and-resize-apis
 */
final class EmbedRefusalPage {
	/**
	 * The fetch destinations of a browser loading the route as a page.
	 */
	private const PAGE_DESTINATIONS = ['iframe', 'frame', 'document'];

	/**
	 * Whether the request is a browser loading the route as a frame or page
	 * (Sec-Fetch-Dest, or an Accept that asks for HTML first when the browser
	 * sends no fetch metadata).
	 *
	 * @param IRequest $request The request.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/embedded-analytics/spec.md#requirement-req-emb-006--js-sdk-exposes-render-event-and-resize-apis
	 */
	public function wanted(IRequest $request): bool {
		$destination = strtolower(trim($request->getHeader('Sec-Fetch-Dest')));
		if ($destination !== '') {
			return in_array($destination, self::PAGE_DESTINATIONS, true);
		}

		return str_starts_with(strtolower(trim($request->getHeader('Accept'))), 'text/html');
	}//end wanted()

	/**
	 * The refusal as a page: the refusal's status and headers, its code and
	 * message for the SDK, and nothing of the subject. Any page may frame it,
	 * because the host that framed a refused token must hear why.
	 *
	 * @param EmbedRefusalException $refusal The refusal.
	 *
	 * @return TemplateResponse
	 *
	 * @spec openspec/specs/embedded-analytics/spec.md#requirement-req-emb-006--js-sdk-exposes-render-event-and-resize-apis
	 */
	public function response(EmbedRefusalException $refusal): TemplateResponse {
		$response = new TemplateResponse(
			appName: Application::APP_ID,
			templateName: 'embed-refused',
			params: [
				'error'   => (string) ($refusal->body['error'] ?? 'refused'),
				'message' => (string) ($refusal->body['message'] ?? 'The embed was refused.'),
			],
			renderAs: TemplateResponse::RENDER_AS_BASE
		);
		$response->setStatus(status: $refusal->status);

		$csp = new ContentSecurityPolicy();
		$csp->addAllowedFrameAncestorDomain(domain: '*');
		$response->setContentSecurityPolicy(csp: $csp);
		foreach ($refusal->headers as $name => $value) {
			$response->addHeader($name, $value);
		}

		$response->addHeader('X-Content-Type-Options', 'nosniff');
		$response->addHeader('Referrer-Policy', 'strict-origin');
		$response->addHeader('Cache-Control', 'no-store');

		return $response;
	}//end response()
}//end class

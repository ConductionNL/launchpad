<?php

/**
 * EmbedPage
 *
 * The page that frames an embed (embedded-analytics task 10): served without
 * navigation chrome, under the token's CSP, with the tenant theme's :root block.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service\Embed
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

namespace OCA\LaunchPad\Service\Embed;

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Entity\EmbedToken;
use OCA\LaunchPad\Service\ImageHostService;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\TemplateResponse;

/**
 * Builds the page that frames an embed.
 *
 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-003--csp-frame-ancestors-enforced-from-token-hostorigins
 */
class EmbedPage {

	/**
	 * Constructor.
	 *
	 * @param TenantThemeService    $themes     The tenant themes.
	 * @param ImageHostService|null $imageHosts What image widgets may load from (REQ-ASET-023).
	 */
	public function __construct(
		private readonly TenantThemeService $themes,
		private readonly ?ImageHostService $imageHosts = null,
	) {
	}//end __construct()

	/**
	 * The page that frames an embed: the bare base layout (no navigation),
	 * the tenant theme's :root block, and the token's host origins as the only
	 * frame ancestors. X-Frame-Options stays as the legacy fallback (3.5).
	 * The page URL can carry the token (`?token=`), so the Referer it sends is
	 * only ever its origin, never that URL (`strict-origin`): the token does
	 * not reach access logs through the requests the page makes.
	 *
	 * @param string     $subjectType `widget` or `dashboard`.
	 * @param string     $subjectId   Its id.
	 * @param EmbedToken $token       The token.
	 *
	 * @return TemplateResponse
	 *
	 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-003--csp-frame-ancestors-enforced-from-token-hostorigins
	 */
	public function build(string $subjectType, string $subjectId, EmbedToken $token): TemplateResponse {
		$logo     = $this->themeLogo(themeId: $token->tenantThemeId);
		$response = new TemplateResponse(
			appName: Application::APP_ID,
			templateName: 'embed',
			params: [
				'subjectType' => $subjectType,
				'subjectId'   => $subjectId,
				'themeCss'    => $this->themes->rootCss(themeId: $token->tenantThemeId),
				'themeLogo'   => $logo,
			],
			renderAs: TemplateResponse::RENDER_AS_BASE
		);

		$csp = new ContentSecurityPolicy();
		$csp->addAllowedImageDomain(domain: 'data:');
		if ($logo !== null) {
			$csp->addAllowedImageDomain(domain: $logo['origin']);
		}
		foreach ($token->hostOrigins as $origin) {
			$csp->addAllowedFrameAncestorDomain(domain: (string)$origin);
		}

		$response->setContentSecurityPolicy(csp: $csp);
		$response->addHeader('X-Frame-Options', 'SAMEORIGIN');

		// A refused external image says why in the embed too (REQ-ASET-023).
		$this->imageHosts?->provideImageSites();

		$response->addHeader('X-Content-Type-Options', 'nosniff');
		$response->addHeader('Referrer-Policy', 'strict-origin');

		return $response;
	}//end build()

	/**
	 * The theme's logo for the embed header (5.5): its https URL, the theme's
	 * name as its text alternative and the URL's origin for the image CSP, or
	 * null when the token has no theme or the theme no usable logo.
	 *
	 * @param string|null $themeId The token's theme.
	 *
	 * @return array{url: string, name: string, origin: string}|null
	 *
	 * @spec openspec/specs/embedded-analytics/spec.md#requirement-req-emb-005--per-tenant-theming-via-css-variables
	 */
	private function themeLogo(?string $themeId): ?array {
		if ($themeId === null || $themeId === '') {
			return null;
		}

		$theme = $this->themes->getTheme(id: $themeId);
		$url   = ($theme->logoUrl ?? '');
		$host  = parse_url($url, PHP_URL_HOST);
		if (str_starts_with($url, 'https://') === false || is_string($host) === false || $host === '') {
			return null;
		}

		$origin = 'https://'.$host;
		$port   = parse_url($url, PHP_URL_PORT);
		if (is_int($port) === true) {
			$origin .= ':'.$port;
		}

		return [
			'url'    => $url,
			'name'   => $theme->name,
			'origin' => $origin,
		];
	}//end themeLogo()
}//end class

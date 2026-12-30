<?php

/**
 * WorkspaceLayout
 *
 * How the Workspace page is framed: its content-security policy and whether it
 * drops the Nextcloud chrome for the kiosk screen.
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
 *
 * @spec openspec/specs/runtime-shell/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;

/**
 * The layout and policy of the Workspace and public pages.
 *
 * @spec openspec/specs/runtime-shell/spec.md
 */
final class WorkspaceLayout
{

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request, for the `kiosk` flag.
	 */
	public function __construct(
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The layout a page renders as: bare with the `kiosk=1` flag, else the given one.
	 * The flag only changes the layout; every access check runs unchanged.
	 *
	 * @param string $default The layout without the flag.
	 *
	 * @return string The layout to render as.
	 *
	 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
	 */
	public function renderAs(string $default): string {
		if ($this->request->getParam(key: 'kiosk') === '1') {
			return TemplateResponse::RENDER_AS_BASE;
		}

		return $default;
	}//end renderAs()

	/**
	 * Build the workspace content-security policy.
	 *
	 * REQ-VID: the video widget embeds YouTube/Vimeo players in an
	 * `<iframe>`; Nextcloud's default `frame-src 'self'` blocks them, so
	 * the page must explicitly allow the player origins (and their
	 * poster/thumbnail CDNs) or the widget renders an empty/broken frame.
	 * REQ-MMW: the map widget (CnMapWidget) falls back to OpenStreetMap
	 * tiles when no basemap is configured; Nextcloud's default `img-src`
	 * blocks external images, so allow the OSM tile hosts or the map
	 * paints white.
	 *
	 * @return ContentSecurityPolicy The workspace policy.
	 *
	 * @spec openspec/specs/video-widget/spec.md
	 */
	public function policy(): ContentSecurityPolicy {
		$csp = new ContentSecurityPolicy();
		$csp->addAllowedFrameDomain(domain: 'https://www.youtube.com');
		$csp->addAllowedFrameDomain(domain: 'https://www.youtube-nocookie.com');
		$csp->addAllowedFrameDomain(domain: 'https://player.vimeo.com');
		$csp->addAllowedImageDomain(domain: 'https://i.ytimg.com');
		$csp->addAllowedImageDomain(domain: 'https://i.vimeocdn.com');
		$csp->addAllowedImageDomain(domain: 'https://*.tile.openstreetmap.org');

		return $csp;
	}//end policy()
}//end class

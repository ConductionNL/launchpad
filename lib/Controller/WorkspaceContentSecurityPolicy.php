<?php

/**
 * WorkspaceContentSecurityPolicy
 *
 * The content-security policy of the workspace page.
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
 * @spec openspec/specs/dashboards/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use OCP\AppFramework\Http\ContentSecurityPolicy;

/**
 * Builds the workspace content-security policy.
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
 * @spec openspec/specs/dashboards/spec.md
 */
class WorkspaceContentSecurityPolicy {
	/**
	 * Build the workspace content-security policy.
	 *
	 * @return ContentSecurityPolicy The workspace policy.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function build(): ContentSecurityPolicy {
		$csp = new ContentSecurityPolicy();
		$csp->addAllowedFrameDomain(domain: 'https://www.youtube.com');
		$csp->addAllowedFrameDomain(domain: 'https://www.youtube-nocookie.com');
		$csp->addAllowedFrameDomain(domain: 'https://player.vimeo.com');
		$csp->addAllowedImageDomain(domain: 'https://i.ytimg.com');
		$csp->addAllowedImageDomain(domain: 'https://i.vimeocdn.com');
		$csp->addAllowedImageDomain(domain: 'https://*.tile.openstreetmap.org');

		return $csp;
	}//end build()
}//end class

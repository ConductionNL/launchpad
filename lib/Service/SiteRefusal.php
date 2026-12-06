<?php

/**
 * SiteRefusal
 *
 * The one rule of the allowed websites mode (REQ-ASET-022/024): given the
 * mode, a URL and whether its host is listed, why the URL is refused.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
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

namespace OCA\LaunchPad\Service;

/**
 * Allow none refuses everything (`blocked-none`); a listed host passes under
 * Only this list and Allow all; under Allow all any other `https` URL
 * passes here (the server-side address check is the caller's); everything
 * else is `blocked-list`.
 *
 * @spec openspec/changes/archive/2026-11-29-allowed-websites-mode/specs/admin-settings/spec.md#requirement-a-refused-website-says-why-req-aset-024
 */
final class SiteRefusal {

	/**
	 * Why a URL is refused under a mode, or null when it passes.
	 *
	 * @param string $mode   `all`, `none` or `list`.
	 * @param string $url    The URL.
	 * @param bool   $listed Whether its host is on a list for the purpose.
	 *
	 * @return string|null `blocked-none`, `blocked-list`, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-29-allowed-websites-mode/specs/admin-settings/spec.md#requirement-a-refused-website-says-why-req-aset-024
	 * @spec openspec/changes/archive/2026-11-29-allowed-websites-mode/specs/admin-settings/spec.md#requirement-the-allowed-websites-have-a-mode-req-aset-022
	 */
	public function forMode(string $mode, string $url, bool $listed): ?string {
		if ($this->hostOf(url: $url) === '') {
			return AllowedSitesService::REASON_HOST_NOT_ALLOWED;
		}

		if ($mode === AllowedSitesService::MODE_NONE) {
			return AllowedSitesService::REASON_SITES_NONE;
		}

		if ($listed === true) {
			return null;
		}

		if ($mode === AllowedSitesService::MODE_ALL
			&& strtolower(string: (string)parse_url(url: $url, component: PHP_URL_SCHEME)) === 'https'
		) {
			return null;
		}

		return AllowedSitesService::REASON_HOST_NOT_ALLOWED;
	}//end forMode()

	/**
	 * A URL's host in lower case, '' when it has none.
	 *
	 * @param string $url The URL.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-29-allowed-websites-mode/specs/admin-settings/spec.md#requirement-a-refused-website-says-why-req-aset-024
	 */
	public function hostOf(string $url): string {
		$host = parse_url(url: $url, component: PHP_URL_HOST);
		if (is_string(value: $host) === false) {
			return '';
		}

		return strtolower(string: $host);
	}//end hostOf()
}//end class

<?php

/**
 * RedirectAnswer
 *
 * A feed request is sent without following redirects (REQ-ASET-022). This
 * turns a redirect answer into the refusal the widget reports, so its body is
 * never read as the feed.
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

use Closure;
use OCA\LaunchPad\Exception\BlockedSiteException;
use OCP\Http\Client\IResponse;
use RuntimeException;

/**
 * Refuses a redirect answer: a refused target with its reason, any other as a
 * plain failure.
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-the-server-never-fetches-private-loopback-or-link-local-addresses-req-aset-022
 */
final class RedirectAnswer {
	/**
	 * Constructor.
	 *
	 * @param Closure $reasonFor Maps a target URL to its blocked entry
	 *                           (`{host, reason}`), or null when the target
	 *                           itself is not refused.
	 */
	public function __construct(
		private readonly Closure $reasonFor,
	) {
	}//end __construct()

	/**
	 * Refuse the answer when it is a redirect; a 2xx/4xx/5xx passes.
	 *
	 * @param IResponse $response The answer.
	 * @param string    $url      The URL that was asked.
	 *
	 * @return void
	 *
	 * @throws BlockedSiteException When the redirect points at a refused address.
	 * @throws RuntimeException     When the answer is any other redirect.
	 *
	 * @spec openspec/specs/admin-settings/spec.md#scenario-a-redirect-to-a-private-address
	 */
	public function refuse(IResponse $response, string $url): void {
		$status = (int) $response->getStatusCode();
		if ($status < 300 || $status >= 400) {
			return;
		}

		$target = $this->target(location: $response->getHeader('Location'), url: $url);
		$entry  = null;
		if ($target !== '') {
			$entry = ($this->reasonFor)($target);
		}

		if (is_array(value: $entry) === true) {
			throw new BlockedSiteException(reason: (string) $entry['reason'], host: (string) $entry['host']);
		}

		throw new RuntimeException(message: 'Answered a redirect ('.$status.'), not followed');
	}//end refuse()

	/**
	 * The absolute address a Location header points at: absolute as given,
	 * a root-relative path on the asked URL's scheme, host and port.
	 *
	 * @param string $location The Location header.
	 * @param string $url      The URL that was asked.
	 *
	 * @return string The target, '' when there is none.
	 *
	 * @spec openspec/specs/admin-settings/spec.md#scenario-a-redirect-to-a-private-address
	 */
	public function target(string $location, string $url): string {
		$location = trim(string: $location);
		if ($location === '' || preg_match(pattern: '~^[a-z][a-z0-9+.-]*://~i', subject: $location) === 1) {
			return $location;
		}

		$host = (string) parse_url(url: $url, component: PHP_URL_HOST);
		$port = parse_url(url: $url, component: PHP_URL_PORT);
		if (is_int(value: $port) === true) {
			$host .= ':'.$port;
		}

		return (string) parse_url(url: $url, component: PHP_URL_SCHEME).'://'.$host.'/'.ltrim(string: $location, characters: '/');
	}//end target()
}//end class

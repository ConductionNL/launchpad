<?php

/**
 * FramingHeaders
 *
 * Reads whether a site's response headers refuse to be shown in an iframe
 * (REQ-IFRAME-001, the framable check): `X-Frame-Options` and the
 * `frame-ancestors` directive of `Content-Security-Policy`, fail-closed.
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

use OCP\Http\Client\IResponse;

/**
 * The framing refusal a response's headers carry, if any.
 *
 * @spec openspec/specs/iframe-embed-widget/spec.md
 */
class FramingHeaders {

	/**
	 * The reason the response refuses our frame, or null when it allows it.
	 *
	 * @param IResponse $response The site's response.
	 *
	 * @return string|null `x_frame_options`, `frame_ancestors` or null.
	 *
	 * @spec openspec/specs/iframe-embed-widget/spec.md
	 */
	public function refusal(IResponse $response): ?string {
		$xfo = strtolower(string: trim(string: (string)$response->getHeader('X-Frame-Options')));
		if ($this->xfoRefusesFraming(xfo: $xfo) === true) {
			return 'x_frame_options';
		}

		$csp = strtolower(string: (string)$response->getHeader('Content-Security-Policy'));
		if ($this->cspRefusesFraming(csp: $csp) === true) {
			return 'frame_ancestors';
		}

		return null;
	}//end refusal()

	/**
	 * Whether an `X-Frame-Options` header value refuses our frame.
	 *
	 * Any XFO value refuses: `DENY` outright, and `SAMEORIGIN` /`ALLOW-FROM`
	 * too, because the embedding LaunchPad page is always a different origin
	 * than the target.
	 *
	 * @param string $xfo The lower-cased, trimmed header value (`''` if absent).
	 *
	 * @return bool True when the header refuses framing.
	 */
	private function xfoRefusesFraming(string $xfo): bool {
		if ($xfo === '') {
			return false;
		}

		return str_contains(haystack: $xfo, needle: 'deny') === true
			|| str_contains(haystack: $xfo, needle: 'sameorigin') === true
			|| str_contains(haystack: $xfo, needle: 'allow-from') === true;
	}//end xfoRefusesFraming()

	/**
	 * Whether a `Content-Security-Policy` header's `frame-ancestors`
	 * directive refuses our frame.
	 *
	 * `frame-ancestors 'none'` refuses all framing. A `'self'` or a host-list
	 * that does not name our origin also refuses us; since LaunchPad embeds
	 * arbitrary third parties, anything other than a wildcard is treated as a
	 * refusal (fail-closed).
	 *
	 * @param string $csp The lower-cased header value (`''` if absent).
	 *
	 * @return bool True when the directive refuses framing.
	 */
	private function cspRefusesFraming(string $csp): bool {
		$matches = [];
		if ($csp === '' || preg_match(pattern: '/frame-ancestors\s+([^;]*)/', subject: $csp, matches: $matches) !== 1) {
			return false;
		}

		$directive = trim(string: $matches[1]);
		if ($directive !== '' && $directive !== '*' && str_contains(haystack: $directive, needle: 'http') === false) {
			return true;
		}

		return str_contains(haystack: $directive, needle: "'none'") === true;
	}//end cspRefusesFraming()
}//end class

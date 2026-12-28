<?php

/**
 * NoRedirectGet
 *
 * The bounded, redirect-free GET the services that fetch admin-configured
 * URLs send.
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

use OCA\LaunchPad\Exception\BlockedSiteException;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IResponse;

/**
 * A GET with a connect and a total timeout that never follows a redirect
 * and never throws on an HTTP error status: a 3xx to an unexpected host
 * would bypass the allow-list / scheme check made before the request.
 * With a guard, the URL passes the egress guard before the connection
 * opens (REQ-ASET-022), and Nextcloud's client keeps refusing local
 * addresses at connect time unless the escape hatch is set.
 *
 * @spec openspec/specs/service-health-ping/spec.md
 */
final class NoRedirectGet {
	/**
	 * Constructor
	 *
	 * @param integer          $connectTimeout Connect timeout in seconds.
	 * @param integer          $timeout        Total timeout in seconds.
	 * @param EgressGuard|null $guard          The egress guard; none for a fixed, trusted address.
	 * @param AddressReach     $reach          Whether a private address is allowed (the escape hatch).
	 */
	public function __construct(
		private readonly int $connectTimeout,
		private readonly int $timeout,
		private readonly ?EgressGuard $guard=null,
		private readonly AddressReach $reach=AddressReach::PublicOnly,
	) {
	}//end __construct()

	/**
	 * Send the GET.
	 *
	 * @param IClient $client The HTTP client.
	 * @param string  $url    The URL, already checked by the caller.
	 *
	 * @return IResponse The response, whatever its status.
	 *
	 * @throws BlockedSiteException When the guard refuses the URL.
	 *
	 * @spec openspec/specs/service-health-ping/spec.md
	 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-the-server-never-fetches-private-loopback-or-link-local-addresses-req-aset-022
	 */
	public function send(IClient $client, string $url): IResponse {
		$this->refuseBlocked(url: $url);

		return $client->get(uri: $url, options: $this->requestOptions());
	}//end send()

	/**
	 * Refuse a URL the guard blocks, when only public addresses may be reached.
	 *
	 * @param string $url The URL.
	 *
	 * @return void
	 *
	 * @throws BlockedSiteException When the guard refuses the URL.
	 */
	private function refuseBlocked(string $url): void {
		$reason = null;
		if ($this->reach === AddressReach::PublicOnly) {
			$reason = $this->guard?->refusal(url: $url);
		}

		if ($reason !== null) {
			throw new BlockedSiteException(reason: $reason, host: (string) parse_url(url: $url, component: PHP_URL_HOST));
		}
	}//end refuseBlocked()

	/**
	 * The HTTP client options of the GET.
	 *
	 * @return array<string, mixed>
	 */
	private function requestOptions(): array {
		$options = [
			'connect_timeout' => $this->connectTimeout,
			'timeout'         => $this->timeout,
			'http_errors'     => false,
			'allow_redirects' => false,
		];
		if ($this->guard !== null) {
			$options['nextcloud'] = ['allow_local_address' => $this->reach === AddressReach::PrivateAllowed];
		}

		return $options;
	}//end requestOptions()
}//end class

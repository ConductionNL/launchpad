<?php

/**
 * HealthPingSender
 *
 * Sends one health ping without following redirects, through the egress guard.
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
 *
 * @spec openspec/specs/service-health-ping/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCP\Http\Client\IResponse;
use Throwable;

/**
 * Sends the request of one health ping.
 *
 * @spec openspec/specs/service-health-ping/spec.md#requirement-req-hping-002-ping-the-service-server-side-and-classify-the-result
 */
final class HealthPingSender {
	/**
	 * HTTP connect timeout in seconds for the health-check request.
	 *
	 * @var integer
	 */
	public const CONNECT_TIMEOUT = 5;

	/**
	 * HTTP total request timeout in seconds for the health-check request.
	 *
	 * @var integer
	 */
	public const REQUEST_TIMEOUT = 10;

	/**
	 * Constructor.
	 *
	 * @param PingTransport $transport The HTTP client and cache factory.
	 * @param PingSettings  $settings  The app config and logger.
	 */
	public function __construct(
		private readonly PingTransport $transport,
		private readonly PingSettings $settings,
	) {
	}//end __construct()

	/**
	 * Send the ping without following redirects, through the egress guard.
	 *
	 * @param string $url The URL to ping.
	 *
	 * @return IResponse The response.
	 *
	 * @throws Throwable When the request fails.
	 *
	 * @spec openspec/specs/service-health-ping/spec.md#requirement-req-hping-002-ping-the-service-server-side-and-classify-the-result
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) EgressGuard is a stateless helper of pure functions.
	 */
	public function send(string $url): IResponse {
		$guard = new EgressGuard();
		$reach = AddressReach::PublicOnly;
		if ($guard->allowsPrivateReach(appConfig: $this->settings->appConfig) === true) {
			$reach = AddressReach::PrivateAllowed;
		}

		return (new NoRedirectGet(
			connectTimeout: self::CONNECT_TIMEOUT,
			timeout: self::REQUEST_TIMEOUT,
			guard: $guard,
			reach: $reach
		))
			->send(client: $this->transport->clientService->newClient(), url: $url);
	}//end send()
}//end class

<?php

/**
 * EgressGuard
 *
 * The one rule for every server-side request Launchpad makes to an address
 * an author or administrator entered (admin-settings REQ-ASET-022).
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-the-server-never-fetches-private-loopback-or-link-local-addresses-req-aset-022
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use Closure;
use OCA\LaunchPad\AppInfo\Application;
use OCP\IAppConfig;

/**
 * Resolves every A and AAAA address of a URL's host and refuses the URL
 * when any of them, or the host as an IP literal, is private (RFC 1918,
 * fc00::/7), loopback, link-local, a cloud metadata address, unspecified,
 * multicast, shared (100.64.0.0/10) or reserved. Nextcloud's HTTP client
 * pins the connection to the address it checked and refuses local
 * addresses again at connect time, so a second lookup cannot answer
 * differently.
 *
 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-the-server-never-fetches-private-loopback-or-link-local-addresses-req-aset-022
 */
final class EgressGuard {

	/**
	 * The refusal reason a widget shows (REQ-ASET-023).
	 */
	public const REASON_PRIVATE = 'blocked-private';

	/**
	 * The `occ config:app:set` key that lets Only this list reach a listed intranet host.
	 */
	public const CONFIG_REACH_PRIVATE = 'allowed_sites_reach_private';

	/**
	 * IPv4 ranges PHP's reserved and private filters leave open.
	 */
	private const EXTRA_IPV4_RANGES = [
		['100.64.0.0', 10],
		['224.0.0.0', 4],
	];

	/**
	 * Constructor.
	 *
	 * @param Closure|null $resolver `fn (string $host): string[]`, the host's addresses; DNS when null.
	 */
	public function __construct(
		private readonly ?Closure $resolver=null,
	) {
	}//end __construct()

	/**
	 * Why the server may not request the URL, or null when it may.
	 * A host that does not resolve is left to the transport, which fails.
	 *
	 * @param string $url The URL.
	 *
	 * @return string|null `blocked-private`, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-the-server-never-fetches-private-loopback-or-link-local-addresses-req-aset-022
	 */
	public function refusal(string $url): ?string {
		$host = parse_url(url: $url, component: PHP_URL_HOST);
		if (is_string(value: $host) === false || $host === '') {
			return self::REASON_PRIVATE;
		}

		$host = trim(string: strtolower(string: $host), characters: '[]');
		$addresses = [$host];
		if (filter_var(value: $host, filter: FILTER_VALIDATE_IP) === false) {
			$addresses = $this->resolve(host: $host);
		}

		foreach ($addresses as $address) {
			if ($this->isPublicAddress(address: $address) === false) {
				return self::REASON_PRIVATE;
			}
		}

		return null;
	}//end refusal()

	/**
	 * Why the server may not request the URL under the deployment's escape hatch, or null when it may.
	 *
	 * Null when the deployment lets the server reach private addresses (see mayReachPrivate), else refusal().
	 *
	 * @param string     $url       The URL.
	 * @param IAppConfig $appConfig The app configuration.
	 *
	 * @return string|null `blocked-private`, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-the-server-never-fetches-private-loopback-or-link-local-addresses-req-aset-022
	 */
	public function refusalFor(string $url, IAppConfig $appConfig): ?string {
		if (self::mayReachPrivate(appConfig: $appConfig) === true) {
			return null;
		}

		return $this->refusal(url: $url);
	}//end refusalFor()

	/**
	 * The reach a request gets under the deployment's escape hatch.
	 *
	 * @param IAppConfig $appConfig The app configuration.
	 *
	 * @return AddressReach Private addresses allowed when the escape hatch is on, else public only.
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-the-server-never-fetches-private-loopback-or-link-local-addresses-req-aset-022
	 */
	public static function reachFor(IAppConfig $appConfig): AddressReach {
		if (self::mayReachPrivate(appConfig: $appConfig) === true) {
			return AddressReach::PrivateAllowed;
		}

		return AddressReach::PublicOnly;
	}//end reachFor()

	/**
	 * The reach a request gets when its URL is, or is not, on a list of trusted URLs.
	 *
	 * @param string $url    The URL about to be requested.
	 * @param array  $listed The URLs the administrator listed.
	 *
	 * @return AddressReach Private addresses allowed for a listed URL, else public only.
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-the-server-never-fetches-private-loopback-or-link-local-addresses-req-aset-022
	 */
	public function reachForListed(string $url, array $listed): AddressReach {
		if (in_array(needle: $url, haystack: $listed, strict: true) === true) {
			return AddressReach::PrivateAllowed;
		}

		return AddressReach::PublicOnly;
	}//end reachForListed()

	/**
	 * Whether this deployment lets the server reach a listed intranet host:
	 * `allowed_sites_reach_private` is `yes` and the mode is not Allow all.
	 *
	 * @param IAppConfig $appConfig The app configuration.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-the-server-never-fetches-private-loopback-or-link-local-addresses-req-aset-022
	 */
	public static function mayReachPrivate(IAppConfig $appConfig): bool {
		$hatch = $appConfig->getValueString(app: Application::APP_ID, key: self::CONFIG_REACH_PRIVATE, default: '');
		$mode  = $appConfig->getValueString(app: Application::APP_ID, key: 'allowed_sites_mode', default: '');

		return $hatch === 'yes' && $mode !== 'all';
	}//end mayReachPrivate()

	/**
	 * Whether the deployment lets the server reach private addresses.
	 *
	 * Instance form of mayReachPrivate, for callers that hold a guard.
	 *
	 * @param IAppConfig $appConfig The app configuration.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-the-server-never-fetches-private-loopback-or-link-local-addresses-req-aset-022
	 */
	public function allowsPrivateReach(IAppConfig $appConfig): bool {
		return self::mayReachPrivate(appConfig: $appConfig);
	}//end allowsPrivateReach()

	/**
	 * Whether one address is a public unicast address.
	 *
	 * @param string $address An IPv4 or IPv6 address.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-the-server-never-fetches-private-loopback-or-link-local-addresses-req-aset-022
	 */
	public function isPublicAddress(string $address): bool {
		$public = filter_var(
			value: $address,
			filter: FILTER_VALIDATE_IP,
			options: (FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
		);
		if ($public === false) {
			return false;
		}

		if (filter_var(value: $address, filter: FILTER_VALIDATE_IP, options: FILTER_FLAG_IPV6) !== false) {
			// Multicast, and IPv4 addresses mapped into IPv6.
			$bytes = (string) inet_pton(ip: $address);
			if (ord(character: $bytes[0]) === 0xff) {
				return false;
			}

			if (substr(string: $bytes, offset: 0, length: 12) === str_repeat(string: "\0", times: 10)."\xff\xff") {
				return $this->isPublicAddress(address: (string) inet_ntop(ip: substr(string: $bytes, offset: 12)));
			}

			return true;
		}

		$long = ip2long(ip: $address);
		foreach (self::EXTRA_IPV4_RANGES as [$base, $bits]) {
			$mask = (-1 << (32 - $bits)) & 0xffffffff;
			if (($long & $mask) === (ip2long(ip: $base) & $mask)) {
				return false;
			}
		}

		return true;
	}//end isPublicAddress()

	/**
	 * Every A and AAAA address of a host.
	 *
	 * @param string $host The host.
	 *
	 * @return string[]
	 */
	private function resolve(string $host): array {
		if ($this->resolver !== null) {
			return array_values(array_map('strval', ($this->resolver)($host)));
		}

		return $this->addressesOf(records: $this->dnsRecords(host: $host));
	}//end resolve()

	/**
	 * The A and AAAA records of a host.
	 *
	 * @param string $host The host.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function dnsRecords(string $host): array {
		// A failed lookup warns; it is left to the connection here, not an error.
		set_error_handler(callback: static fn (): bool => true);
		try {
			$records = dns_get_record(hostname: $host, type: (DNS_A | DNS_AAAA));
		} finally {
			restore_error_handler();
		}

		if (is_array(value: $records) === false) {
			return [];
		}

		return $records;
	}//end dnsRecords()

	/**
	 * The addresses named by a list of DNS records.
	 *
	 * @param array<int, array<string, mixed>> $records The records.
	 *
	 * @return string[]
	 */
	private function addressesOf(array $records): array {
		$addresses = [];
		foreach ($records as $record) {
			$address = (string) ($record['ip'] ?? $record['ipv6'] ?? '');
			if ($address !== '') {
				$addresses[] = $address;
			}
		}

		return $addresses;
	}//end addressesOf()
}//end class

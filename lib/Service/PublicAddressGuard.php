<?php

/**
 * PublicAddressGuard
 *
 * Under Allow all, a server-side request may only reach a host whose every
 * address is public (REQ-ASET-023): no private, loopback, link-local,
 * unique-local, carrier-grade NAT, unspecified or reserved address.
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

/**
 * Decides whether a host is public: an IP literal is checked as is, a name
 * is resolved (A and AAAA) and passes only when it resolves and every
 * address is public. FAIL-CLOSED: no address means not public.
 *
 * @spec openspec/changes/archive/2026-11-29-allowed-websites-mode/specs/admin-settings/spec.md#requirement-allow-all-never-reaches-the-servers-own-network-req-aset-023
 */
final class PublicAddressGuard {

	/**
	 * The address blocks that are not public, as CIDR.
	 *
	 * @var string[]
	 */
	private const BLOCKED = [
		'0.0.0.0/8',
		'10.0.0.0/8',
		'100.64.0.0/10',
		'127.0.0.0/8',
		'169.254.0.0/16',
		'172.16.0.0/12',
		'192.0.0.0/24',
		'192.0.2.0/24',
		'192.168.0.0/16',
		'198.18.0.0/15',
		'198.51.100.0/24',
		'203.0.113.0/24',
		'224.0.0.0/4',
		'240.0.0.0/4',
		'::/128',
		'::1/128',
		'::ffff:0:0/96',
		'64:ff9b::/96',
		'100::/64',
		'2001:db8::/32',
		'fc00::/7',
		'fe80::/10',
		'fec0::/10',
		'ff00::/8',
	];

	/**
	 * Resolves a host name to its addresses.
	 *
	 * @var Closure(string): string[]
	 */
	private readonly Closure $resolver;

	/**
	 * Constructor.
	 *
	 * @param Closure(string): string[]|null $resolver Resolves a name to its
	 *                                                 A and AAAA addresses;
	 *                                                 null uses DNS.
	 */
	public function __construct(?Closure $resolver=null) {
		$this->resolver = $resolver ?? static fn (string $host): array => self::resolveDns(host: $host);
	}//end __construct()

	/**
	 * Whether a URL's host is public: every address it is or resolves to.
	 *
	 * @param string $url The URL whose host to check.
	 *
	 * @return bool False for no host, an unresolvable host or any non-public address.
	 *
	 * @spec openspec/changes/archive/2026-11-29-allowed-websites-mode/specs/admin-settings/spec.md#requirement-allow-all-never-reaches-the-servers-own-network-req-aset-023
	 */
	public function permitsUrl(string $url): bool {
		$host = parse_url(url: $url, component: PHP_URL_HOST);
		if (is_string(value: $host) === false || $host === '') {
			return false;
		}

		return $this->isPublicHost(host: $host);
	}//end permitsUrl()

	/**
	 * Whether a host (name or IP literal, IPv6 with or without brackets) is public.
	 *
	 * @param string $host The host.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-29-allowed-websites-mode/specs/admin-settings/spec.md#requirement-allow-all-never-reaches-the-servers-own-network-req-aset-023
	 */
	public function isPublicHost(string $host): bool {
		$host = strtolower(string: trim(string: $host, characters: '[] '));
		$host = rtrim(string: $host, characters: '.');
		if ($host === '') {
			return false;
		}

		if (filter_var(value: $host, filter: FILTER_VALIDATE_IP) !== false) {
			return self::isPublicAddress(address: $host);
		}

		$addresses = ($this->resolver)($host);
		if ($addresses === []) {
			return false;
		}

		foreach ($addresses as $address) {
			if (self::isPublicAddress(address: $address) === false) {
				return false;
			}
		}

		return true;
	}//end isPublicHost()

	/**
	 * Whether one IP address lies outside every blocked block.
	 *
	 * @param string $address An IPv4 or IPv6 address.
	 *
	 * @return bool False for anything that is not an IP address.
	 *
	 * @spec openspec/changes/archive/2026-11-29-allowed-websites-mode/specs/admin-settings/spec.md#requirement-allow-all-never-reaches-the-servers-own-network-req-aset-023
	 */
	public static function isPublicAddress(string $address): bool {
		if (filter_var(value: $address, filter: FILTER_VALIDATE_IP) === false) {
			return false;
		}

		$packed = (string)inet_pton($address);

		foreach (self::BLOCKED as $cidr) {
			if (self::inBlock(packed: $packed, cidr: $cidr) === true) {
				return false;
			}
		}

		return true;
	}//end isPublicAddress()

	/**
	 * Whether a packed address lies in a CIDR block of the same family.
	 *
	 * @param string $packed The address from inet_pton().
	 * @param string $cidr   The block, e.g. `10.0.0.0/8`.
	 *
	 * @return bool
	 */
	private static function inBlock(string $packed, string $cidr): bool {
		[$base, $bits] = explode(separator: '/', string: $cidr);
		$block         = (string)inet_pton($base);
		if (strlen(string: $block) !== strlen(string: $packed)) {
			return false;
		}

		$bits  = (int)$bits;
		$bytes = intdiv(num1: $bits, num2: 8);
		if (substr(string: $packed, offset: 0, length: $bytes) !== substr(string: $block, offset: 0, length: $bytes)) {
			return false;
		}

		$rest = $bits % 8;
		if ($rest === 0) {
			return true;
		}

		$mask = (0xFF << (8 - $rest)) & 0xFF;
		return (ord($packed[$bytes]) & $mask) === (ord($block[$bytes]) & $mask);
	}//end inBlock()

	/**
	 * The A and AAAA addresses of a name from DNS; empty when it does not resolve.
	 *
	 * @param string $host The host name.
	 *
	 * @return string[]
	 */
	private static function resolveDns(string $host): array {
		// A failed lookup warns; it is a refusal here, not an error.
		set_error_handler(callback: static fn (): bool => true);
		try {
			$records = dns_get_record($host, DNS_A | DNS_AAAA);
		} finally {
			restore_error_handler();
		}

		if (is_array(value: $records) === false) {
			return [];
		}

		$addresses = [];
		foreach ($records as $record) {
			$address = $record['ip'] ?? ($record['ipv6'] ?? null);
			if (is_string(value: $address) === true) {
				$addresses[] = $address;
			}
		}

		return $addresses;
	}//end resolveDns()
}//end class

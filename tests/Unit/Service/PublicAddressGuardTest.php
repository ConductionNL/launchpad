<?php

/**
 * PublicAddressGuardTest
 *
 * REQ-ASET-023: under Allow all a server-side request only reaches a host
 * whose every address is public.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-29-allowed-websites-mode/specs/admin-settings/spec.md#requirement-allow-all-never-reaches-the-servers-own-network-req-aset-023
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\PublicAddressGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;

#[Small]
class PublicAddressGuardTest extends TestCase {

	/**
	 * A guard that resolves names from a fixed map, never from DNS.
	 *
	 * @param array<string, string[]> $dns Name to addresses.
	 *
	 * @return PublicAddressGuard
	 */
	private function guardWith(array $dns): PublicAddressGuard {
		return new PublicAddressGuard(resolver: static fn (string $host): array => $dns[$host] ?? []);
	}//end guardWith()

	/**
	 * @return array<string, array{string}>
	 */
	public static function nonPublicAddresses(): array {
		return [
			'loopback'           => ['127.0.0.1'],
			'loopback block'     => ['127.255.0.9'],
			'10/8'               => ['10.1.2.3'],
			'172.16/12 low'      => ['172.16.0.1'],
			'172.16/12 high'     => ['172.31.255.254'],
			'192.168/16'         => ['192.168.1.10'],
			'link-local'         => ['169.254.169.254'],
			'carrier-grade nat'  => ['100.64.0.1'],
			'carrier-grade high' => ['100.127.255.255'],
			'unspecified'        => ['0.0.0.0'],
			'multicast'          => ['224.0.0.1'],
			'reserved'           => ['240.0.0.1'],
			'broadcast'          => ['255.255.255.255'],
			'v6 loopback'        => ['::1'],
			'v6 unspecified'     => ['::'],
			'v6 unique-local fc' => ['fc00::1'],
			'v6 unique-local fd' => ['fd12:3456::1'],
			'v6 link-local'      => ['fe80::1'],
			'v4-mapped loopback' => ['::ffff:127.0.0.1'],
			'documentation'      => ['2001:db8::1'],
		];
	}//end nonPublicAddresses()

	/**
	 * Every non-public block is refused, as a literal and as what a name resolves to.
	 *
	 * @param string $address The address.
	 *
	 * @return void
	 */
	#[DataProvider('nonPublicAddresses')]
	public function testRefusesNonPublicAddresses(string $address): void {
		$guard = $this->guardWith(dns: ['inward.example.com' => [$address]]);

		$this->assertFalse(condition: PublicAddressGuard::isPublicAddress(address: $address));
		$this->assertFalse(condition: $guard->isPublicHost(host: $address));
		$this->assertFalse(condition: $guard->permitsUrl(url: 'https://inward.example.com/status'));
	}//end testRefusesNonPublicAddresses()

	/**
	 * The edges just outside the blocks are public.
	 *
	 * @return array<string, array{string}>
	 */
	public static function publicAddresses(): array {
		return [
			'public v4'          => ['93.184.216.34'],
			'below 172.16'       => ['172.15.255.255'],
			'above 172.31'       => ['172.32.0.1'],
			'above 100.64/10'    => ['100.128.0.1'],
			'public v6'          => ['2606:2800:220:1:248:1893:25c8:1946'],
		];
	}//end publicAddresses()

	/**
	 * A public address passes.
	 *
	 * @param string $address The address.
	 *
	 * @return void
	 */
	#[DataProvider('publicAddresses')]
	public function testAllowsPublicAddresses(string $address): void {
		$this->assertTrue(condition: PublicAddressGuard::isPublicAddress(address: $address));
		$this->assertTrue(condition: $this->guardWith(dns: ['www.example.com' => [$address]])->permitsUrl(url: 'https://www.example.com/'));
	}//end testAllowsPublicAddresses()

	/**
	 * The metadata address as a URL literal, and a bracketed IPv6 literal, are refused.
	 *
	 * @return void
	 */
	public function testRefusesLiteralsInUrls(): void {
		$guard = $this->guardWith(dns: []);

		$this->assertFalse(condition: $guard->permitsUrl(url: 'http://169.254.169.254/latest/meta-data'));
		$this->assertFalse(condition: $guard->permitsUrl(url: 'https://[::1]/x'));
		$this->assertTrue(condition: $guard->permitsUrl(url: 'https://93.184.216.34/x'));
	}//end testRefusesLiteralsInUrls()

	/**
	 * A host that does not resolve, and a URL without a host, are refused.
	 *
	 * @return void
	 */
	public function testRefusesUnresolvableHosts(): void {
		$guard = $this->guardWith(dns: []);

		$this->assertFalse(condition: $guard->permitsUrl(url: 'https://nowhere.invalid/'));
		$this->assertFalse(condition: $guard->permitsUrl(url: 'not a url'));
		$this->assertFalse(condition: $guard->isPublicHost(host: ''));
		$this->assertFalse(condition: PublicAddressGuard::isPublicAddress(address: 'not-an-ip'));
	}//end testRefusesUnresolvableHosts()

	/**
	 * One inward address among public ones refuses the host.
	 *
	 * @return void
	 */
	public function testRefusesAHostWithOneInwardAddress(): void {
		$guard = $this->guardWith(dns: ['mixed.example.com' => ['93.184.216.34', '10.0.0.5']]);

		$this->assertFalse(condition: $guard->permitsUrl(url: 'https://mixed.example.com/'));
	}//end testRefusesAHostWithOneInwardAddress()

	/**
	 * Without a resolver the guard asks DNS; a name that cannot be resolved
	 * (the reserved `.invalid` domain never resolves) is refused and the
	 * failed lookup is no warning.
	 *
	 * @return void
	 */
	public function testTheDefaultResolverRefusesAHostDnsCannotResolve(): void {
		$guard = new PublicAddressGuard();

		$this->assertFalse(condition: $guard->isPublicHost(host: 'no-such-host.invalid'));
		$this->assertFalse(condition: $guard->permitsUrl(url: 'https://no-such-host.invalid/path'));
		$this->assertTrue(condition: $guard->isPublicHost(host: '93.184.216.34'));
	}//end testTheDefaultResolverRefusesAHostDnsCannotResolve()
}//end class

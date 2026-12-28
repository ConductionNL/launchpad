<?php

/**
 * EgressGuardTest
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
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

namespace Unit\Service;

use OCA\LaunchPad\Exception\BlockedSiteException;
use OCA\LaunchPad\Service\AddressReach;
use OCA\LaunchPad\Service\EgressGuard;
use OCA\LaunchPad\Service\NoRedirectGet;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The egress guard refuses every private, loopback, link-local, metadata,
 * shared, multicast and reserved address, an IP literal as well as a name
 * with one such address among public ones, unless the escape hatch is set.
 */
class EgressGuardTest extends TestCase {
	/**
	 * A guard whose DNS answers from the given map.
	 *
	 * @param array<string, string[]> $dns Addresses per host.
	 *
	 * @return EgressGuard
	 */
	private function guard(array $dns=[]): EgressGuard {
		return new EgressGuard(resolver: static fn (string $host): array => $dns[$host] ?? []);
	}//end guard()

	/**
	 * The refused ranges, as IP literals.
	 *
	 * @return array<string, array{string}>
	 */
	public static function refusedUrls(): array {
		return [
			'loopback'         => ['http://127.0.0.1:8080/'],
			'rfc1918 10'       => ['https://10.0.0.5/'],
			'rfc1918 172.16'   => ['https://172.16.4.1/'],
			'rfc1918 192.168'  => ['https://192.168.1.1/'],
			'link-local'       => ['http://169.254.10.10/'],
			'metadata'         => ['http://169.254.169.254/latest/meta-data/'],
			'shared 100.64'    => ['https://100.64.0.1/'],
			'unspecified'      => ['http://0.0.0.0/'],
			'multicast'        => ['http://224.0.0.1/'],
			'ipv6 loopback'    => ['http://[::1]/'],
			'ipv6 unique'      => ['http://[fc00::1]/'],
			'ipv6 metadata'    => ['http://[fd00:ec2::254]/'],
			'ipv6 link-local'  => ['http://[fe80::1]/'],
			'ipv6 multicast'   => ['http://[ff02::1]/'],
			'mapped loopback'  => ['http://[::ffff:127.0.0.1]/'],
			'no host'          => ['https:///path'],
		];
	}//end refusedUrls()

	/**
	 * Each refused range answers blocked-private.
	 *
	 * @param string $url The URL.
	 *
	 * @return void
	 */
	#[DataProvider('refusedUrls')]
	public function testRefusesPrivateAddresses(string $url): void {
		$this->assertSame(expected: 'blocked-private', actual: $this->guard()->refusal(url: $url));
	}//end testRefusesPrivateAddresses()

	/**
	 * A public literal and a name with only public addresses pass.
	 *
	 * @return void
	 */
	public function testAllowsPublicAddresses(): void {
		// Not 2001:db8::/32: PHP's reserved-range filter counts that documentation range as reserved.
		$guard = $this->guard(dns: ['www.zuiddrecht.nl' => ['203.0.113.10', '2606:4700::10']]);
		$this->assertNull(actual: $guard->refusal(url: 'https://8.8.8.8/'));
		$this->assertNull(actual: $guard->refusal(url: 'https://[2606:4700::1111]/'));
		$this->assertNull(actual: $guard->refusal(url: 'https://www.zuiddrecht.nl/nieuws?x=1'));
	}//end testAllowsPublicAddresses()

	/**
	 * One private address among public ones refuses the name.
	 *
	 * @return void
	 */
	public function testRefusesANameWithOnePrivateAddress(): void {
		$guard = $this->guard(dns: ['inside.example.net' => ['203.0.113.10', '10.0.0.5']]);
		$this->assertSame(expected: 'blocked-private', actual: $guard->refusal(url: 'https://inside.example.net/health'));
	}//end testRefusesANameWithOnePrivateAddress()

	/**
	 * The name localhost is refused as blocked-private: it resolves to the server itself.
	 *
	 * @return void
	 */
	public function testRefusesLocalhostByName(): void {
		$guard = $this->guard(dns: ['localhost' => ['127.0.0.1', '::1']]);
		$this->assertSame(expected: 'blocked-private', actual: $guard->refusal(url: 'http://localhost:3000'));
	}//end testRefusesLocalhostByName()

	/**
	 * A name the system resolver cannot resolve is left to the transport (no refusal) and raises no warning.
	 *
	 * @return void
	 */
	public function testAnUnresolvableNameThroughTheSystemResolverIsNotRefused(): void {
		$guard = new EgressGuard();
		$this->assertNull(actual: $guard->refusal(url: 'https://no-such-host.invalid/health'));
	}//end testAnUnresolvableNameThroughTheSystemResolverIsNotRefused()

	/**
	 * The escape hatch lets a listed intranet host through, never in Allow all.
	 *
	 * @return void
	 */
	public function testTheEscapeHatch(): void {
		$guard = $this->guard(dns: ['kcc-api.intern' => ['10.20.4.8']]);
		$url   = 'https://kcc-api.intern/wachttijd';
		$this->assertSame(expected: 'blocked-private', actual: $guard->refusal(url: $url));

		foreach ([['yes', 'list', true], ['yes', '', true], ['yes', 'all', false], ['', 'list', false]] as [$hatch, $mode, $expected]) {
			$config = $this->createMock(IAppConfig::class);
			$config->method('getValueString')->willReturnMap(
				[
					['launchpad', EgressGuard::CONFIG_REACH_PRIVATE, '', $hatch],
					['launchpad', 'allowed_sites_mode', '', $mode],
				]
			);
			$refused = 'blocked-private';
			if ($expected === true) {
				$refused = null;
			}

			$this->assertSame(expected: $expected, actual: EgressGuard::mayReachPrivate(appConfig: $config), message: $hatch.'/'.$mode);
			$this->assertSame(expected: $expected, actual: $guard->allowsPrivateReach(appConfig: $config), message: $hatch.'/'.$mode);
			$this->assertSame(
				expected: $refused,
				actual: $guard->refusalFor(url: $url, appConfig: $config),
				message: $hatch.'/'.$mode
			);
		}
	}//end testTheEscapeHatch()

	/**
	 * The guarded GET refuses before the connection opens, and otherwise
	 * asks Nextcloud's client to keep refusing local addresses and redirects.
	 *
	 * @return void
	 */
	public function testTheGuardedGetRefusesBeforeConnecting(): void {
		$client = $this->createMock(IClient::class);
		$client->expects($this->never())->method('get');
		$get = new NoRedirectGet(connectTimeout: 2, timeout: 4, guard: $this->guard());
		try {
			$get->send(client: $client, url: 'http://169.254.169.254/latest/meta-data/?token=secret');
			$this->fail(message: 'The request was not refused');
		} catch (BlockedSiteException $exception) {
			$this->assertSame(expected: 'blocked-private', actual: $exception->reason);
			$this->assertStringNotContainsString(needle: 'secret', haystack: $exception->getMessage());
		}

		$response = $this->createMock(IResponse::class);
		$open = $this->createMock(IClient::class);
		$open->expects($this->once())->method('get')->with(
			'https://www.zuiddrecht.nl/',
			$this->callback(callback: static fn (array $options): bool => $options['allow_redirects'] === false
				&& $options['nextcloud'] === ['allow_local_address' => false])
		)->willReturn($response);
		$guarded = new NoRedirectGet(connectTimeout: 2, timeout: 4, guard: $this->guard(dns: ['www.zuiddrecht.nl' => ['203.0.113.10']]));
		$this->assertSame(expected: $response, actual: $guarded->send(client: $open, url: 'https://www.zuiddrecht.nl/'));
	}//end testTheGuardedGetRefusesBeforeConnecting()

	/**
	 * With the escape hatch open the guarded GET reaches a private host and tells the client to allow it.
	 *
	 * @return void
	 */
	public function testTheGuardedGetReachesAPrivateHostThroughTheEscapeHatch(): void {
		$response = $this->createMock(IResponse::class);
		$client   = $this->createMock(IClient::class);
		$client->expects($this->once())->method('get')->with(
			'https://kcc-api.intern/wachttijd',
			$this->callback(callback: static fn (array $options): bool => $options['nextcloud'] === ['allow_local_address' => true])
		)->willReturn($response);
		$get = new NoRedirectGet(
			connectTimeout: 2,
			timeout: 4,
			guard: $this->guard(dns: ['kcc-api.intern' => ['10.20.4.8']]),
			reach: AddressReach::PrivateAllowed
		);
		$this->assertSame(expected: $response, actual: $get->send(client: $client, url: 'https://kcc-api.intern/wachttijd'));
	}//end testTheGuardedGetReachesAPrivateHostThroughTheEscapeHatch()

	/**
	 * A guarded GET that is not given the escape hatch keeps Nextcloud's local-address refusal on.
	 *
	 * @return void
	 */
	public function testTheGuardedGetKeepsTheLocalAddressRefusalOnByDefault(): void {
		$response = $this->createMock(IResponse::class);
		$client   = $this->createMock(IClient::class);
		$client->expects($this->once())->method('get')->with(
			'https://example.org/wachttijd',
			$this->callback(callback: static fn (array $options): bool => $options['nextcloud'] === ['allow_local_address' => false])
		)->willReturn($response);
		$get = new NoRedirectGet(
			connectTimeout: 2,
			timeout: 4,
			guard: $this->guard(dns: ['example.org' => ['93.184.216.34']])
		);
		$this->assertSame(expected: $response, actual: $get->send(client: $client, url: 'https://example.org/wachttijd'));
	}//end testTheGuardedGetKeepsTheLocalAddressRefusalOnByDefault()

	/**
	 * Only a URL the administrator listed gets to reach a private address.
	 *
	 * @return void
	 */
	public function testOnlyAListedUrlReachesAPrivateAddress(): void {
		$listed = ['https://kcc-api.intern/wachttijd'];
		$guard = new EgressGuard();
		$this->assertSame(expected: AddressReach::PrivateAllowed, actual: $guard->reachForListed(url: 'https://kcc-api.intern/wachttijd', listed: $listed));
		$this->assertSame(expected: AddressReach::PublicOnly, actual: $guard->reachForListed(url: 'https://other.intern/', listed: $listed));
		$this->assertSame(expected: AddressReach::PublicOnly, actual: $guard->reachForListed(url: 'https://kcc-api.intern/wachttijd', listed: []));
	}//end testOnlyAListedUrlReachesAPrivateAddress()

	/**
	 * Only a public unicast address counts as public.
	 *
	 * @param string $address The address.
	 * @param bool   $public  Whether it is public.
	 *
	 * @return void
	 */
	#[DataProvider('addresses')]
	public function testOnlyAPublicUnicastAddressIsPublic(string $address, bool $public): void {
		$this->assertSame(expected: $public, actual: (new EgressGuard())->isPublicAddress(address: $address), message: $address);
	}//end testOnlyAPublicUnicastAddressIsPublic()

	/**
	 * Addresses and whether they are public.
	 *
	 * @return array<string, array{string, bool}>
	 */
	public static function addresses(): array {
		return [
			'public v4' => ['8.8.8.8', true],
			'loopback' => ['127.0.0.1', false],
			'private 10/8' => ['10.0.0.1', false],
			'link local' => ['169.254.1.1', false],
			'v6 loopback' => ['::1', false],
			'v4 mapped private' => ['::ffff:10.0.0.1', false],
			'not an address' => ['nope', false],
		];
	}//end addresses()
}//end class

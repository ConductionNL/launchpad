<?php

/**
 * EgressGuardReachTest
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

use OCA\LaunchPad\Service\AddressReach;
use OCA\LaunchPad\Service\EgressGuard;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The reach a request gets from the escape hatch, and the host edges of the refusal.
 */
class EgressGuardReachTest extends TestCase {
	/**
	 * An app configuration holding the two settings the escape hatch reads.
	 *
	 * @param string $hatch The `allowed_sites_reach_private` value.
	 * @param string $mode  The `allowed_sites_mode` value.
	 *
	 * @return IAppConfig
	 */
	private function config(string $hatch, string $mode): IAppConfig {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnMap(
			[
				['launchpad', EgressGuard::CONFIG_REACH_PRIVATE, '', $hatch],
				['launchpad', 'allowed_sites_mode', '', $mode],
			]
		);

		return $config;
	}//end config()

	/**
	 * The hatch settings and the reach each one gives.
	 *
	 * @return array<string, array{string, string, AddressReach}>
	 */
	public static function reaches(): array {
		return [
			'hatch on, list mode'     => ['yes', 'list', AddressReach::PrivateAllowed],
			'hatch on, no mode'       => ['yes', '', AddressReach::PrivateAllowed],
			'hatch on, allow all'     => ['yes', 'all', AddressReach::PublicOnly],
			'hatch off, list mode'    => ['', 'list', AddressReach::PublicOnly],
			'hatch not exactly "yes"' => ['true', 'list', AddressReach::PublicOnly],
		];
	}//end reaches()

	/**
	 * Private addresses are reachable only with the hatch on and the mode not Allow all.
	 *
	 * @param string       $hatch    The hatch setting.
	 * @param string       $mode     The mode setting.
	 * @param AddressReach $expected The reach.
	 *
	 * @return void
	 */
	#[DataProvider('reaches')]
	public function testReachFollowsTheEscapeHatch(string $hatch, string $mode, AddressReach $expected): void {
		$this->assertSame(expected: $expected, actual: EgressGuard::reachFor(appConfig: $this->config(hatch: $hatch, mode: $mode)));
	}//end testReachFollowsTheEscapeHatch()

	/**
	 * A public URL is never refused, with the hatch on or off.
	 *
	 * @return void
	 */
	public function testAPublicUrlPassesWhateverTheHatch(): void {
		$guard = new EgressGuard(resolver: static fn (string $host): array => ['203.0.113.10']);

		foreach (['', 'yes'] as $hatch) {
			$this->assertNull(actual: $guard->refusalFor(url: 'https://www.example.org/', appConfig: $this->config(hatch: $hatch, mode: 'list')));
		}
	}//end testAPublicUrlPassesWhateverTheHatch()

	/**
	 * The host is lower-cased before it is resolved, so a shouting host name cannot dodge the lookup.
	 *
	 * @return void
	 */
	public function testTheHostIsResolvedInLowerCase(): void {
		$guard = new EgressGuard(resolver: static fn (string $host): array => (['kcc-api.intern' => ['10.20.4.8']][$host] ?? ['203.0.113.10']));

		$this->assertSame(expected: 'blocked-private', actual: $guard->refusal(url: 'HTTPS://KCC-API.Intern/wachttijd'));
	}//end testTheHostIsResolvedInLowerCase()

	/**
	 * An IPv4 address mapped into IPv6 is refused even when the IPv4 address is public:
	 * PHP's reserved-range filter counts the whole mapped range as reserved, which errs on the safe side.
	 *
	 * @return void
	 */
	public function testAMappedPublicAddressIsRefused(): void {
		$this->assertSame(expected: 'blocked-private', actual: (new EgressGuard())->refusal(url: 'http://[::ffff:8.8.8.8]/'));
	}//end testAMappedPublicAddressIsRefused()

	/**
	 * Text with no host at all is refused, not left to the transport.
	 *
	 * @return void
	 */
	public function testAnAddressWithoutAHostIsRefused(): void {
		$guard = new EgressGuard(resolver: static fn (string $host): array => ['203.0.113.10']);

		foreach (['', '/just/a/path', 'mailto:someone@example.org'] as $url) {
			$this->assertSame(expected: 'blocked-private', actual: $guard->refusal(url: $url), message: $url);
		}
	}//end testAnAddressWithoutAHostIsRefused()
}//end class

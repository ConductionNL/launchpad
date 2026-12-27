<?php

/**
 * The real DNS lookup of the two outbound guards, answered by a shadow.
 *
 * @category Test
 * @package  OCA\LaunchPad\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Tests\Unit\Service;

use OCA\LaunchPad\Service\EgressGuard;
use OCA\LaunchPad\Service\PublicAddressGuard;
use OCA\LaunchPad\Tests\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Without an injected resolver both guards ask DNS for A and AAAA records:
 * a failed lookup resolves to nothing, records without an address are skipped,
 * and every address found is judged.
 */
#[CoversClass(PublicAddressGuard::class)]
#[CoversClass(EgressGuard::class)]
final class OutboundDnsLookupTest extends TestCase {

	/**
	 * Back to the real DNS.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * Answer every lookup from this map; an unknown host fails the lookup.
	 *
	 * @param array<string, list<array<string, string>>> $records The records per host.
	 *
	 * @return void
	 */
	private static function dns(array $records): void {
		FunctionShadow::override(
			name: 'dns_get_record',
			override: static fn (array $args): array|false => ($records[self::host(args: $args)] ?? false)
		);
	}//end dns()

	/**
	 * The host of a dns_get_record() call, passed by position or by name.
	 *
	 * @param array<int|string, mixed> $args The call's arguments.
	 *
	 * @return string
	 */
	private static function host(array $args): string {
		return (string) ($args['hostname'] ?? $args[0]);
	}//end host()

	/**
	 * The hosts looked up so far.
	 *
	 * @return list<string>
	 */
	private static function asked(): array {
		return array_map(callback: static fn (array $args): string => self::host(args: $args), array: (FunctionShadow::$calls['dns_get_record'] ?? []));
	}//end asked()

	/**
	 * A host whose A and AAAA records are public is public; a record without an address is skipped.
	 *
	 * @return void
	 */
	public function testThePublicGuardJudgesEveryAddressDnsAnswers(): void {
		self::dns(
			records: [
				'public.example.com' => [
					['type' => 'A', 'ip' => '93.184.216.34'],
					['type' => 'AAAA', 'ipv6' => '2606:2800:220:1::1'],
					['type' => 'CNAME', 'target' => 'x'],
				],
				'inward.example.com' => [['type' => 'A', 'ip' => '93.184.216.34'], ['type' => 'A', 'ip' => '10.0.0.5']],
				'empty.example.com'  => [['type' => 'CNAME', 'target' => 'x']],
				'v6.example.com'     => [['type' => 'AAAA', 'ipv6' => '2606:2800:220:1::1']],
			]
		);
		$guard = new PublicAddressGuard();

		$this->assertTrue(condition: $guard->permitsUrl(url: 'https://public.example.com/feed'));
		$this->assertFalse(condition: $guard->permitsUrl(url: 'https://inward.example.com/'));
		$this->assertFalse(condition: $guard->permitsUrl(url: 'https://empty.example.com/'));
		$this->assertTrue(condition: $guard->isPublicHost(host: 'v6.example.com'));
		$this->assertSame(expected: ['public.example.com', 'inward.example.com', 'empty.example.com', 'v6.example.com'], actual: self::asked());
	}//end testThePublicGuardJudgesEveryAddressDnsAnswers()

	/**
	 * A failed lookup is a refusal, not an error, and its warning is swallowed.
	 *
	 * @return void
	 */
	public function testThePublicGuardRefusesAFailedLookupWithoutAWarning(): void {
		FunctionShadow::override(name: 'dns_get_record', override: static function (array $args): bool {
			trigger_error(message: 'dns_get_record(): A temporary server error occurred.', error_level: E_USER_WARNING);
			return false;
		});

		$warnings = [];
		set_error_handler(
			callback: static function (int $level, string $message) use (&$warnings): bool {
				$warnings[] = $message;
				return true;
			}
		);
		try {
			$public = (new PublicAddressGuard())->isPublicHost(host: 'nowhere.example.com');
		} finally {
			restore_error_handler();
		}

		$this->assertFalse(condition: $public);
		$this->assertSame(expected: [], actual: $warnings);
	}//end testThePublicGuardRefusesAFailedLookupWithoutAWarning()

	/**
	 * The egress guard refuses a name with one private address and lets a public one through.
	 *
	 * @return void
	 */
	public function testTheEgressGuardJudgesEveryAddressDnsAnswers(): void {
		self::dns(
			records: [
				'public.example.com' => [['type' => 'A', 'ip' => '93.184.216.34'], ['type' => 'TXT', 'txt' => 'v=spf1']],
				'inward.example.com' => [['type' => 'AAAA', 'ipv6' => 'fd00::1']],
			]
		);
		$guard = new EgressGuard();

		$this->assertNull(actual: $guard->refusal(url: 'https://public.example.com/'));
		$this->assertSame(expected: EgressGuard::REASON_PRIVATE, actual: $guard->refusal(url: 'https://inward.example.com/'));
	}//end testTheEgressGuardJudgesEveryAddressDnsAnswers()

	/**
	 * A name the egress guard cannot resolve has no address to refuse; the connection itself fails later.
	 *
	 * @return void
	 */
	public function testTheEgressGuardLeavesAFailedLookupToTheConnection(): void {
		self::dns(records: []);

		$this->assertNull(actual: (new EgressGuard())->refusal(url: 'https://nowhere.example.com/'));
		$this->assertSame(expected: ['nowhere.example.com'], actual: self::asked());
	}//end testTheEgressGuardLeavesAFailedLookupToTheConnection()

	/**
	 * A failed lookup is left to the connection, and the warning PHP raises for it is swallowed.
	 *
	 * @return void
	 */
	public function testTheEgressGuardSwallowsTheWarningOfAFailedLookup(): void {
		FunctionShadow::override(name: 'dns_get_record', override: static function (array $args): bool {
			trigger_error(message: 'dns_get_record(): A temporary server error occurred.', error_level: E_USER_WARNING);
			return false;
		});

		$warnings = [];
		set_error_handler(
			callback: static function (int $level, string $message) use (&$warnings): bool {
				$warnings[] = $message;
				return true;
			}
		);
		try {
			$refusal = (new EgressGuard())->refusal(url: 'https://nowhere.example.com/');
		} finally {
			restore_error_handler();
		}

		$this->assertNull(actual: $refusal);
		$this->assertSame(expected: [], actual: $warnings);
	}//end testTheEgressGuardSwallowsTheWarningOfAFailedLookup()
}//end class

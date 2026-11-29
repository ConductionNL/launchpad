<?php

/**
 * BlockedSiteReasonTest
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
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

namespace Unit\Service;

use OCA\LaunchPad\Service\BlockedSiteReason;
use OCA\LaunchPad\Service\EgressGuard;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;

/**
 * The reason a refused feed is reported with (REQ-ASET-023).
 */
#[Small]
class BlockedSiteReasonTest extends TestCase {

	/**
	 * A reason helper over a stored mode, with a resolver that answers `$addresses`.
	 *
	 * @param string   $mode      The stored allowed websites mode.
	 * @param string[] $addresses What every host resolves to.
	 *
	 * @return BlockedSiteReason
	 */
	private function reasons(string $mode, array $addresses): BlockedSiteReason {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($mode): string {
				if ($key === 'allowed_sites_mode') {
					return $mode;
				}

				return $default;
			}
		);

		return new BlockedSiteReason(
			appConfig: $config,
			guard: new EgressGuard(resolver: static fn (string $host): array => $addresses)
		);
	}//end reasons()

	/**
	 * A feed the list refuses is blocked-list, or blocked-none under Allow none.
	 *
	 * @return void
	 */
	public function testTheListAndTheModeNameTheirReason(): void {
		$this->assertSame(
			expected: ['host' => 'feeds.example.net', 'reason' => 'blocked-list'],
			actual: $this->reasons(mode: 'list', addresses: ['203.0.113.10'])->reasonFor(url: 'https://feeds.example.net/ics', listPasses: false)
		);
		$this->assertSame(
			expected: ['host' => 'feeds.example.net', 'reason' => 'blocked-none'],
			actual: $this->reasons(mode: 'none', addresses: ['203.0.113.10'])->reasonFor(url: 'https://feeds.example.net/ics', listPasses: false)
		);
	}//end testTheListAndTheModeNameTheirReason()

	/**
	 * A listed feed on a private address is blocked-private; on a public one it is not blocked.
	 *
	 * @return void
	 */
	public function testTheGuardNamesAPrivateAddress(): void {
		$this->assertSame(
			expected: ['host' => 'inside.example.net', 'reason' => 'blocked-private'],
			actual: $this->reasons(mode: 'all', addresses: ['203.0.113.10', '10.0.0.5'])->reasonFor(url: 'https://inside.example.net/rss', listPasses: true)
		);
		$this->assertNull(
			actual: $this->reasons(mode: 'all', addresses: ['203.0.113.10'])->reasonFor(url: 'https://feeds.example.net/rss', listPasses: true)
		);
	}//end testTheGuardNamesAPrivateAddress()
}//end class

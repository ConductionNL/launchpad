<?php

/**
 * LiveTileBlockedSiteTest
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

use OCA\LaunchPad\Service\AllowedSitesService;
use OCA\LaunchPad\Service\BlockedSiteReason;
use OCA\LaunchPad\Service\EgressGuard;
use OCA\LaunchPad\Service\HostAllowList;
use OCA\LaunchPad\Service\LiveTileBlockedSite;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;

/**
 * The refusal a live tile in url mode answers (REQ-ASET-023).
 */
#[Small]
class LiveTileBlockedSiteTest extends TestCase {

	/**
	 * A helper under Allow all whose hosts resolve to `$addresses`.
	 *
	 * @param string[] $addresses What every host resolves to.
	 *
	 * @return LiveTileBlockedSite
	 */
	private function blocked(array $addresses): LiveTileBlockedSite {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = ''): string {
				if ($key === 'allowed_sites_mode') {
					return 'all';
				}

				return $default;
			}
		);

		return new LiveTileBlockedSite(
			allowList: new HostAllowList(appConfig: $config, configKey: 'livetile_allowed_hosts', purpose: AllowedSitesService::PURPOSE_FETCH),
			reasons: new BlockedSiteReason(appConfig: $config, guard: new EgressGuard(resolver: static fn (string $host): array => $addresses))
		);
	}//end blocked()

	/**
	 * A public name that also resolves privately is refused by the guard; a connector tile never is.
	 *
	 * @return void
	 */
	public function testTheGuardRefusesAPrivateAddress(): void {
		$blocked = $this->blocked(addresses: ['203.0.113.10', '10.0.0.5']);

		$this->assertSame(
			expected: ['reason' => 'blocked-private', 'host' => 'inside.example.net'],
			actual: $blocked->byGuard(config: ['sourceMode' => 'url', 'url' => 'https://inside.example.net/health'])
		);
		$this->assertNull(actual: $blocked->byGuard(config: ['sourceMode' => 'connector', 'url' => 'https://inside.example.net/x']));
	}//end testTheGuardRefusesAPrivateAddress()

	/**
	 * Under Allow all a plain http address is refused by the mode, a public https address passes.
	 *
	 * @return void
	 */
	public function testTheModeRefusesBeforeTheGuard(): void {
		$blocked = $this->blocked(addresses: ['203.0.113.10']);

		$this->assertSame(
			expected: ['reason' => 'blocked-list', 'host' => 'api.example.net'],
			actual: $blocked->byList(config: ['url' => 'http://api.example.net/n'])
		);
		$this->assertNull(actual: $blocked->byList(config: ['url' => 'https://8.8.8.8/n']));
	}//end testTheModeRefusesBeforeTheGuard()
}//end class

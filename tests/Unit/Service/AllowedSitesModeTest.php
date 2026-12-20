<?php

/**
 * AllowedSitesModeTest
 *
 * REQ-ASET-022/023/024: the allowed websites mode, read by the allow lists,
 * the embedded page and the calendar feeds, with a reason per refusal.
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
 * @spec openspec/changes/archive/2026-11-29-allowed-websites-mode/specs/admin-settings/spec.md#requirement-the-allowed-websites-have-a-mode-req-aset-022
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Exception\InvalidAllowedSiteException;
use OCA\LaunchPad\Service\AllowedSitesService;
use OCA\LaunchPad\Service\HostAllowList;
use OCA\LaunchPad\Service\IframeService;
use OCA\LaunchPad\Service\PublicAddressGuard;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[Small]
class AllowedSitesModeTest extends TestCase {

	/**
	 * The own list key of the live tile used here.
	 *
	 * @var string
	 */
	private const OWN_KEY = 'livetile_allowed_hosts';

	/**
	 * An app config backed by an in-memory map.
	 *
	 * @param array<string, string> $values The stored values.
	 *
	 * @return IAppConfig
	 */
	private function configWith(array &$values): IAppConfig {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use (&$values): string {
				return $values[$key] ?? $default;
			}
		);
		$config->method('setValueString')->willReturnCallback(
			static function (string $app, string $key, string $value) use (&$values): bool {
				$values[$key] = $value;
				return true;
			}
		);

		return $config;
	}//end configWith()

	/**
	 * A guard where `www.example.com` is public and `intranet.example.com` resolves inward.
	 *
	 * @return PublicAddressGuard
	 */
	private function guard(): PublicAddressGuard {
		$dns = ['www.example.com' => ['93.184.216.34'], 'intranet.example.com' => ['10.1.2.3']];
		return new PublicAddressGuard(resolver: static fn (string $host): array => $dns[$host] ?? []);
	}//end guard()

	/**
	 * Stored values for a mode, a list holding kcc-api for fetch and powerbi
	 * for embed, and an own live tile list holding status.example.com.
	 *
	 * @param string $mode The mode, '' for none stored.
	 *
	 * @return array<string, string>
	 */
	private static function valuesFor(string $mode): array {
		$values = [
			AllowedSitesService::CONFIG_KEY => '[{"host":"kcc-api.zuiddrecht.nl","embed":false,"fetch":true},'
				. '{"host":"intranet.example.com","embed":false,"fetch":true},'
				. '{"host":"app.powerbi.com","embed":true,"fetch":false}]',
			self::OWN_KEY => '["status.example.com"]',
		];
		if ($mode !== '') {
			$values[AllowedSitesService::MODE_KEY] = $mode;
		}

		return $values;
	}//end valuesFor()

	/**
	 * No stored mode and an unknown one read Only this list; the three modes round-trip.
	 *
	 * @return void
	 */
	public function testModeReadsListUnlessSet(): void {
		$values  = [];
		$service = new AllowedSitesService(appConfig: $this->configWith(values: $values));
		$this->assertSame(expected: 'list', actual: $service->mode());
		$this->assertFalse(condition: $service->hasStoredMode());

		$values[AllowedSitesService::MODE_KEY] = 'everything';
		$this->assertSame(expected: 'list', actual: $service->mode());

		foreach (['all', 'none', 'list'] as $mode) {
			$this->assertSame(expected: $mode, actual: $service->setMode(mode: $mode));
			$this->assertSame(expected: $mode, actual: $service->mode());
		}

		$this->assertTrue(condition: $service->hasStoredMode());
	}//end testModeReadsListUnlessSet()

	/**
	 * An upgrade stores no mode (the Allow all step runs on install only), so the install
	 * keeps reading its list: both hosts with their purposes, and an unlisted host refused.
	 *
	 * @return void
	 */
	public function testAnUpgradedInstallKeepsItsList(): void {
		$values  = [
			AllowedSitesService::CONFIG_KEY => '[{"host":"kcc-api.zuiddrecht.nl","embed":false,"fetch":true},'
				. '{"host":"app.powerbi.com","embed":true,"fetch":false}]',
		];
		$service = new AllowedSitesService(appConfig: $this->configWith(values: $values));

		$this->assertSame(expected: 'list', actual: $service->mode());
		$this->assertSame(expected: ['kcc-api.zuiddrecht.nl'], actual: $service->hostsFor(purpose: 'fetch'));
		$this->assertSame(expected: ['app.powerbi.com'], actual: $service->hostsFor(purpose: 'embed'));
		$this->assertNull(actual: $service->refusal(url: 'https://app.powerbi.com/r', purpose: 'embed'));
		$this->assertSame(
			expected: AllowedSitesService::REASON_HOST_NOT_ALLOWED,
			actual: $service->refusal(url: 'https://status.example.net/', purpose: 'fetch')
		);
	}//end testAnUpgradedInstallKeepsItsList()

	/**
	 * An upgraded install whose list was empty reads Only this list and admits no host.
	 *
	 * @return void
	 */
	public function testAnUpgradedInstallWithAnEmptyListAdmitsNothing(): void {
		$values  = [AllowedSitesService::CONFIG_KEY => '[]'];
		$service = new AllowedSitesService(appConfig: $this->configWith(values: $values));

		$this->assertSame(expected: 'list', actual: $service->mode());
		$this->assertSame(expected: [], actual: $service->getSites());
		$this->assertSame(
			expected: AllowedSitesService::REASON_HOST_NOT_ALLOWED,
			actual: $service->refusal(url: 'https://app.powerbi.com/r', purpose: 'embed')
		);
		$this->assertSame(
			expected: AllowedSitesService::REASON_HOST_NOT_ALLOWED,
			actual: $service->refusal(url: 'https://www.example.com/', purpose: 'embed')
		);
	}//end testAnUpgradedInstallWithAnEmptyListAdmitsNothing()

	/**
	 * An unknown mode is refused and nothing is stored.
	 *
	 * @return void
	 */
	public function testSetModeRefusesUnknownValues(): void {
		$values  = [];
		$service = new AllowedSitesService(appConfig: $this->configWith(values: $values));

		$this->expectException(exception: InvalidAllowedSiteException::class);
		try {
			$service->setMode(mode: 'some');
		} finally {
			$this->assertArrayNotHasKey(key: AllowedSitesService::MODE_KEY, array: $values);
		}
	}//end testSetModeRefusesUnknownValues()

	/**
	 * @return array<string, array{string, string, string, ?string}>
	 */
	public static function serviceRefusals(): array {
		return [
			'list: listed'           => ['list', 'https://app.powerbi.com/x', 'embed', null],
			'list: other purpose'    => ['list', 'https://app.powerbi.com/x', 'fetch', 'blocked-list'],
			'list: unlisted'         => ['list', 'https://www.example.com/', 'embed', 'blocked-list'],
			'unset: as list'         => ['', 'https://www.example.com/', 'embed', 'blocked-list'],
			'none: listed'           => ['none', 'https://app.powerbi.com/x', 'embed', 'blocked-none'],
			'none: fetch'            => ['none', 'https://kcc-api.zuiddrecht.nl/w', 'fetch', 'blocked-none'],
			'all: any https'         => ['all', 'https://www.example.com/', 'embed', null],
			'all: fetch https'       => ['all', 'https://www.example.com/', 'fetch', null],
			'all: http'              => ['all', 'http://www.example.com/', 'embed', 'blocked-list'],
			'all: unknown purpose'   => ['all', 'https://www.example.com/', 'other', 'blocked-list'],
			'all: no host'           => ['all', 'not a url', 'embed', 'blocked-list'],
		];
	}//end serviceRefusals()

	/**
	 * AllowedSitesService::refusal() and permits() follow the mode.
	 *
	 * @param string      $mode    The mode.
	 * @param string      $url     The URL.
	 * @param string      $purpose The purpose.
	 * @param string|null $reason  The expected reason.
	 *
	 * @return void
	 */
	#[DataProvider('serviceRefusals')]
	public function testServiceRefusalFollowsTheMode(string $mode, string $url, string $purpose, ?string $reason): void {
		$values  = self::valuesFor(mode: $mode);
		$service = new AllowedSitesService(appConfig: $this->configWith(values: $values));

		$this->assertSame(expected: $reason, actual: $service->refusal(url: $url, purpose: $purpose));
		$this->assertSame(expected: $reason === null, actual: $service->permits(url: $url, purpose: $purpose));
	}//end testServiceRefusalFollowsTheMode()

	/**
	 * @return array<string, array{string, string, ?string}>
	 */
	public static function fetchRefusals(): array {
		return [
			'list: own list'               => ['list', 'https://status.example.com/s', null],
			'list: allowed websites'       => ['list', 'https://kcc-api.zuiddrecht.nl/w', null],
			'list: listed intranet'        => ['list', 'https://intranet.example.com/status', null],
			'list: unlisted'               => ['list', 'https://www.example.com/', 'blocked-list'],
			'none: own list'               => ['none', 'https://status.example.com/s', 'blocked-none'],
			'none: allowed websites'       => ['none', 'https://kcc-api.zuiddrecht.nl/w', 'blocked-none'],
			'all: public unlisted'         => ['all', 'https://www.example.com/', null],
			'all: listed intranet'         => ['all', 'https://intranet.example.com/status', null],
			'all: metadata address'        => ['all', 'https://169.254.169.254/latest/meta-data', 'blocked-private'],
			'all: metadata over http'      => ['all', 'http://169.254.169.254/latest/meta-data', 'blocked-list'],
			'all: unresolvable'            => ['all', 'https://nowhere.invalid/', 'blocked-private'],
			'all: no host'                 => ['all', 'https:///x', 'blocked-list'],
		];
	}//end fetchRefusals()

	/**
	 * A per-feature list with a purpose follows the mode, with the guard under Allow all.
	 *
	 * @param string      $mode   The mode.
	 * @param string      $url    The URL.
	 * @param string|null $reason The expected reason.
	 *
	 * @return void
	 */
	#[DataProvider('fetchRefusals')]
	public function testHostAllowListFollowsTheMode(string $mode, string $url, ?string $reason): void {
		$values = self::valuesFor(mode: $mode);
		$list   = new HostAllowList(
			appConfig: $this->configWith(values: $values),
			configKey: self::OWN_KEY,
			purpose: AllowedSitesService::PURPOSE_FETCH,
			guard: $this->guard()
		);

		$this->assertSame(expected: $reason, actual: $list->refusal(url: $url));
		$this->assertSame(expected: $reason === null, actual: $list->permits(url: $url));
	}//end testHostAllowListFollowsTheMode()

	/**
	 * A list without a purpose keeps its own rule in every mode.
	 *
	 * @return void
	 */
	public function testAListWithoutPurposeIgnoresTheMode(): void {
		foreach (['all', 'none', 'list'] as $mode) {
			$values = self::valuesFor(mode: $mode);
			$list   = new HostAllowList(appConfig: $this->configWith(values: $values), configKey: self::OWN_KEY, guard: $this->guard());

			$this->assertTrue(condition: $list->permits(url: 'https://status.example.com/'), message: $mode);
			$this->assertFalse(condition: $list->permits(url: 'https://www.example.com/'), message: $mode);
			$this->assertSame(expected: ['status.example.com'], actual: $list->hosts(), message: $mode);
		}
	}//end testAListWithoutPurposeIgnoresTheMode()

	/**
	 * Allow none empties the hosts of a list with a purpose; the stored list is kept.
	 *
	 * @return void
	 */
	public function testAllowNoneEmptiesTheHostsAndKeepsTheList(): void {
		$values = self::valuesFor(mode: 'none');
		$config = $this->configWith(values: $values);
		$list   = new HostAllowList(appConfig: $config, configKey: self::OWN_KEY, purpose: AllowedSitesService::PURPOSE_FETCH);
		$this->assertSame(expected: [], actual: $list->hosts());

		(new AllowedSitesService(appConfig: $config))->setMode(mode: 'list');
		$this->assertSame(expected: ['status.example.com', 'kcc-api.zuiddrecht.nl', 'intranet.example.com'], actual: $list->hosts());
	}//end testAllowNoneEmptiesTheHostsAndKeepsTheList()

	/**
	 * The embedded page follows the mode; the framing probe runs the guard under Allow all.
	 *
	 * @return void
	 */
	public function testEmbeddedPageFollowsTheMode(): void {
		$values  = self::valuesFor(mode: 'all');
		$config  = $this->configWith(values: $values);
		$clients = $this->createMock(originalClassName: IClientService::class);
		$clients->expects($this->never())->method('newClient');
		$iframe  = new IframeService(
			appConfig: $config,
			clientService: $clients,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			guard: $this->guard()
		);

		$this->assertTrue(condition: $iframe->isHostAllowed(url: 'https://www.example.com/'));
		$this->assertTrue(condition: $iframe->isHostAllowed(url: 'https://intranet.example.com/'));
		$this->assertFalse(condition: $iframe->isHostAllowed(url: 'http://www.example.com/'));
		$this->assertSame(expected: [], actual: $iframe->validateConfig(config: ['url' => 'https://www.example.com/', 'title' => 'Page']));
		$this->assertSame(
			expected: ['framable' => false, 'reason' => 'blocked-private'],
			actual: $iframe->checkFramable(url: 'https://intranet.example.com/')
		);

		$values[AllowedSitesService::MODE_KEY] = 'none';
		$this->assertFalse(condition: $iframe->isHostAllowed(url: 'https://app.powerbi.com/x'));
		$embed = ['url' => 'https://app.powerbi.com/x', 'title' => 'Page'];
		$this->assertSame(expected: ['host_not_allowed'], actual: $iframe->validateConfig(config: $embed));

		$values[AllowedSitesService::MODE_KEY] = 'list';
		$this->assertTrue(condition: $iframe->isHostAllowed(url: 'https://app.powerbi.com/x'));
		$this->assertFalse(condition: $iframe->isHostAllowed(url: 'https://www.example.com/'));
	}//end testEmbeddedPageFollowsTheMode()
}//end class

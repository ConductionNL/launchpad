<?php

/**
 * ImageHostService test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Exception\InvalidAllowedSiteException;
use OCA\LaunchPad\Service\AllowedSitesService;
use OCA\LaunchPad\Service\ImageHostService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The administrator's list of hosts an image widget may load from is kept
 * in the allowed-sites setting: saving it adds and removes the embed purpose
 * and leaves every other site as it was.
 *
 * @spec openspec/specs/image-widget/spec.md#requirement-req-img-006-external-image-hosts-are-allow-listed-by-an-administrator
 */
#[CoversClass(ImageHostService::class)]
#[UsesClass(AllowedSitesService::class)]
class ImageHostServiceTest extends TestCase {

	/**
	 * An app config backed by an in-memory map.
	 *
	 * @param array<string, string> $values The stored values.
	 *
	 * @return IAppConfig The config.
	 */
	private function configWith(array &$values): IAppConfig {
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use (&$values): string {
				return ($values[$key] ?? $default);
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
	 * Saving the embed hosts lists them, lower-cased and trimmed, once each.
	 *
	 * @return void
	 */
	public function testSavingAddsNormalisedHostsOnce(): void {
		$values  = [];
		$service = new ImageHostService(appConfig: $this->configWith(values: $values));

		$saved = $service->setEmbedHosts(hosts: [' Images.Example.com ', 'images.example.com', 'cdn.example.org', '']);

		self::assertSame(['images.example.com', 'cdn.example.org'], $saved);
		self::assertSame($saved, $service->getEmbedHosts());
	}//end testSavingAddsNormalisedHostsOnce()

	/**
	 * A site that is also fetched from keeps that purpose when it leaves the embed list;
	 * a site with no purpose left is dropped.
	 *
	 * @return void
	 */
	public function testSavingKeepsTheFetchPurposeAndDropsUnusedSites(): void {
		$values = [];
		$config = $this->configWith(values: $values);
		(new AllowedSitesService(appConfig: $config))->setSites(
			sites: [
				['host' => 'both.example.com', 'embed' => true, 'fetch' => true],
				['host' => 'embed-only.example.com', 'embed' => true, 'fetch' => false],
				['host' => 'fetch-only.example.com', 'embed' => false, 'fetch' => true],
			]
		);

		$saved = (new ImageHostService(appConfig: $config))->setEmbedHosts(hosts: ['fetch-only.example.com']);

		$sites = new AllowedSitesService(appConfig: $config);
		self::assertSame(['fetch-only.example.com'], $saved);
		self::assertSame(['both.example.com', 'fetch-only.example.com'], $sites->hostsFor(purpose: AllowedSitesService::PURPOSE_FETCH));
		self::assertSame(['fetch-only.example.com'], $sites->hostsFor(purpose: AllowedSitesService::PURPOSE_EMBED));
		self::assertNotContains('embed-only.example.com', array_column($sites->getSites(), 'host'));
	}//end testSavingKeepsTheFetchPurposeAndDropsUnusedSites()

	/**
	 * The image sites the reader's page gets are the mode and the embed hosts.
	 *
	 * @return void
	 */
	public function testImageSitesAreTheModeAndTheEmbedHosts(): void {
		$values  = [];
		$config  = $this->configWith(values: $values);
		$service = new ImageHostService(appConfig: $config);
		$service->setEmbedHosts(hosts: ['img.example.com']);

		self::assertSame(['mode' => 'list', 'hosts' => ['img.example.com']], $service->imageSites());

		(new AllowedSitesService(appConfig: $config))->setMode(mode: AllowedSitesService::MODE_NONE);
		self::assertSame('none', $service->imageSites()['mode']);
	}//end testImageSitesAreTheModeAndTheEmbedHosts()

	/**
	 * Without initial state there is nothing to provide, and nothing fails.
	 *
	 * @return void
	 */
	public function testProvidingWithoutInitialStateDoesNothing(): void {
		$values = [];
		$service = new ImageHostService(appConfig: $this->configWith(values: $values), initialState: null);
		$service->provideImageSites();

		$this->addToAssertionCount(1);
	}//end testProvidingWithoutInitialStateDoesNothing()

	/**
	 * A value that is not a list of host names is refused, naming the host when it is the host that is wrong.
	 *
	 * @param mixed  $hosts    What the administrator sent.
	 * @param string $expected A part of the refusal's message.
	 *
	 * @return void
	 */
	#[DataProvider('refusals')]
	public function testRefusals(mixed $hosts, string $expected): void {
		$values = [];
		$this->expectException(InvalidAllowedSiteException::class);
		$this->expectExceptionMessage($expected);

		(new ImageHostService(appConfig: $this->configWith(values: $values)))->setEmbedHosts(hosts: $hosts);
	}//end testRefusals()

	/**
	 * The refusals.
	 *
	 * @return array<string, array{mixed, string}> Cases.
	 */
	public static function refusals(): array {
		return [
			'a string'        => ['img.example.com', 'must be a list of host names'],
			'a number inside' => [['img.example.com', 5], 'must be a list of host names'],
			'with a scheme'   => [['https://img.example.com'], '"https://img.example.com" is not a host name'],
			'with a path'     => [['img.example.com/a'], 'is not a host name'],
		];
	}//end refusals()
}//end class

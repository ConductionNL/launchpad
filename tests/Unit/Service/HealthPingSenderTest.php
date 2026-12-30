<?php

/**
 * HealthPingSenderTest
 *
 * Unit coverage for the request of one health ping: the timeouts, the
 * refusal of a private address, and the escape hatch that allows it.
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
 * @spec openspec/specs/service-health-ping/spec.md#requirement-req-hping-002-ping-the-service-server-side-and-classify-the-result
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Exception\BlockedSiteException;
use OCA\LaunchPad\Service\HealthPingSender;
use OCA\LaunchPad\Service\PingSettings;
use OCA\LaunchPad\Service\PingTransport;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Tests for {@see HealthPingSender}.
 */
class HealthPingSenderTest extends TestCase {
	/**
	 * A public address is requested with the ping timeouts, no redirects and
	 * no local addresses, and the response is returned as it is.
	 *
	 * @return void
	 */
	public function testSendsAPublicAddressWithTheTimeoutsAndNoLocalAddress(): void {
		$response = $this->createStub(type: IResponse::class);
		$client   = $this->createMock(type: IClient::class);
		$client->expects($this->once())
			->method('get')
			->with(
				'http://93.184.216.34/health',
				[
					'connect_timeout' => 5,
					'timeout'         => 10,
					'http_errors'     => false,
					'allow_redirects' => false,
					'nextcloud'       => ['allow_local_address' => false],
				]
			)
			->willReturn($response);

		$sender = $this->sender(client: $client, hatch: '');

		$this->assertSame(expected: $response, actual: $sender->send(url: 'http://93.184.216.34/health'));
	}//end testSendsAPublicAddressWithTheTimeoutsAndNoLocalAddress()

	/**
	 * A loopback address is refused before any connection opens.
	 *
	 * @return void
	 */
	public function testRefusesALoopbackAddressWithoutConnecting(): void {
		$client = $this->createMock(type: IClient::class);
		$client->expects($this->never())->method('get');

		$sender = $this->sender(client: $client, hatch: '');

		$this->expectException(exception: BlockedSiteException::class);
		$sender->send(url: 'http://127.0.0.1/health');
	}//end testRefusesALoopbackAddressWithoutConnecting()

	/**
	 * With the escape hatch on, a private address is requested and the client
	 * is told local addresses are allowed.
	 *
	 * @return void
	 */
	public function testTheEscapeHatchAllowsALoopbackAddress(): void {
		$response = $this->createStub(type: IResponse::class);
		$client   = $this->createMock(type: IClient::class);
		$client->expects($this->once())
			->method('get')
			->with(
				'http://127.0.0.1/health',
				$this->callback(static fn (array $options): bool => $options['nextcloud'] === ['allow_local_address' => true])
			)
			->willReturn($response);

		$sender = $this->sender(client: $client, hatch: 'yes');

		$this->assertSame(expected: $response, actual: $sender->send(url: 'http://127.0.0.1/health'));
	}//end testTheEscapeHatchAllowsALoopbackAddress()

	/**
	 * A sender over the given client and escape-hatch setting.
	 *
	 * @param IClient $client The HTTP client every request goes through.
	 * @param string  $hatch  The reach-private setting, `yes` to allow it.
	 *
	 * @return HealthPingSender
	 */
	private function sender(IClient $client, string $hatch): HealthPingSender {
		$clientService = $this->createStub(type: IClientService::class);
		$clientService->method('newClient')->willReturn($client);
		$appConfig = $this->createStub(type: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($key === 'allowed_sites_reach_private') ? $hatch : $default
		);

		return new HealthPingSender(
			transport: new PingTransport(clientService: $clientService, cacheFactory: $this->createStub(type: ICacheFactory::class)),
			settings: new PingSettings(appConfig: $appConfig, logger: new NullLogger())
		);
	}//end sender()
}//end class

<?php

/**
 * LiveTileConnectorSourceTest
 *
 * Reading a connector-mode live tile through the connector app.
 *
 * @category  Test
 * @package   Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\LiveTileConnectorSource;
use OCA\LaunchPad\Service\ReadingSources;
use OCP\App\IAppManager;
use OCP\Http\Client\IClientService;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Unit tests for LiveTileConnectorSource.
 */
class LiveTileConnectorSourceTest extends TestCase {

	private const SERVICE = 'OCA\Integriq\Service\Datasource\DashboardDatasourceService';

	/**
	 * The source over an app manager and container.
	 *
	 * @param bool        $enabled Whether the connector app is enabled.
	 * @param object|null $service The datasource service the container holds, if any.
	 *
	 * @return LiveTileConnectorSource
	 */
	private function source(bool $enabled, ?object $service): LiveTileConnectorSource {
		$apps = $this->createStub(IAppManager::class);
		$apps->method('isInstalled')->willReturnCallback(static fn (string $id): bool => $enabled && $id === 'integriq');
		$apps->method('isEnabledForUser')->willReturnCallback(static fn (string $id): bool => $enabled && $id === 'integriq');

		$container = $this->createStub(ContainerInterface::class);
		$container->method('has')->willReturnCallback(static fn (string $id): bool => $service !== null && $id === self::SERVICE);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => ($service !== null && $id === self::SERVICE) ? $service : throw new RuntimeException('absent')
		);

		return new LiveTileConnectorSource(
			sources: new ReadingSources(
				appManager: $apps,
				container: $container,
				clientService: $this->createStub(IClientService::class),
				cacheFactory: $this->createStub(ICacheFactory::class)
			),
			logger: $this->createStub(LoggerInterface::class)
		);
	}//end source()

	/**
	 * A datasource service answering with the given value, or throwing.
	 *
	 * @param mixed $answer What resolve returns; a Throwable is thrown.
	 *
	 * @return object
	 */
	private function service(mixed $answer): object {
		return new class($answer) {
			/** @var array<int, array{0: string, 1: string}> */
			public array $calls = [];

			public function __construct(private mixed $answer) {
			}

			public function resolve(string $sourceId, string $valueExpr): mixed {
				$this->calls[] = [$sourceId, $valueExpr];
				if ($this->answer instanceof \Throwable) {
					throw $this->answer;
				}

				return $this->answer;
			}
		};
	}//end service()

	/**
	 * Available only when the app is enabled and its service is registered.
	 *
	 * @return void
	 */
	public function testAvailability(): void {
		$this->assertTrue($this->source(true, $this->service(['value' => 1]))->isAvailable());
		$this->assertFalse($this->source(false, $this->service(['value' => 1]))->isAvailable());
		$this->assertFalse($this->source(true, null)->isAvailable());
	}//end testAvailability()

	/**
	 * A connector answer with a value becomes the raw reading, asked with
	 * the tile's source id and value expression.
	 *
	 * @return void
	 */
	public function testReadPassesTheSourceAndReturnsTheValue(): void {
		$service = $this->service(['value' => 0, 'unit' => 'x']);

		$reading = $this->source(true, $service)->read(['sourceId' => 'src-1', 'valueExpr' => '$.count']);

		$this->assertSame(['rawValue' => 0], $reading);
		$this->assertSame([['src-1', '$.count']], $service->calls);
	}//end testReadPassesTheSourceAndReturnsTheValue()

	/**
	 * Every failure reads as no value: app absent, no source id, an answer
	 * without a value, and a call that throws.
	 *
	 * @return void
	 */
	public function testFailuresReadAsNoValue(): void {
		$config = ['sourceId' => 'src-1', 'valueExpr' => ''];

		$this->assertNull($this->source(false, $this->service(['value' => 1]))->read($config));
		$this->assertNull($this->source(true, $this->service(['value' => 1]))->read(['sourceId' => '']));
		$this->assertNull($this->source(true, $this->service(['count' => 1]))->read($config));
		$this->assertNull($this->source(true, $this->service('7'))->read($config));
		$this->assertNull($this->source(true, $this->service(new RuntimeException('down')))->read($config));
	}//end testFailuresReadAsNoValue()
}//end class

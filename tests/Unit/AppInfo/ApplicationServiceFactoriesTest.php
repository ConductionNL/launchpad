<?php

/**
 * Application service factories test
 *
 * Pins the lazy DI factories Registrations registers for the store plane
 * (ADR-080) and the AppHost observability controllers (ADR-040): each
 * resolves its OpenRegister collaborators through optional(), so an absent
 * or broken OpenRegister yields a degraded service, never an exception.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\AppInfo
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\AppInfo;

use OCA\LaunchPad\AppInfo\Registrations;
use OCA\LaunchPad\Controller\HealthController;
use OCA\LaunchPad\Controller\MetricsController;
use OCA\LaunchPad\Listener\McpToolProvidersListener;
use OCA\LaunchPad\Service\Connection\ConnectionReporter;
use OCA\LaunchPad\Service\ImportService;
use OCA\LaunchPad\Service\StoreService;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\IAppConfig;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionProperty;
use RuntimeException;
use stdClass;

#[CoversClass(\OCA\LaunchPad\AppInfo\Registrations::class)]
#[UsesClass(\OCA\LaunchPad\Controller\HealthController::class)]
#[UsesClass(\OCA\LaunchPad\Controller\MetricsController::class)]
#[UsesClass(\OCA\LaunchPad\Service\StoreService::class)]
class ApplicationServiceFactoriesTest extends TestCase {

	/** @var array<string, callable> Factories by service id. */
	private array $factories = [];

	/**
	 * Run one of Registrations' private register steps against a context
	 * that records each registered factory.
	 *
	 * @param string $step The private method name.
	 *
	 * @return void
	 */
	private function registerVia(string $step): void {
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			function (string $name, callable $factory, bool $shared = true): void {
				$this->factories[$name] = $factory;
			}
		);
		(new ReflectionClass(Registrations::class))->getMethod($step)->invoke(new Registrations(), $context);
	}//end registerVia()

	/**
	 * A container answering the given ids; any other id throws.
	 *
	 * @param array<string, mixed> $services Services by id.
	 *
	 * @return ContainerInterface
	 */
	private function container(array $services): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($services): mixed {
				if (array_key_exists($id, $services) === false) {
					throw new RuntimeException('no ' . $id);
				}

				return $services[$id];
			}
		);

		return $container;
	}//end container()

	private static function property(object $object, string $name): mixed {
		return (new ReflectionProperty($object, $name))->getValue($object);
	}//end property()

	/**
	 * @return array<string, mixed>
	 */
	private function storeDependencies(): array {
		return [
			ImportService::class => $this->createMock(ImportService::class),
			IAppConfig::class => $this->createMock(IAppConfig::class),
			LoggerInterface::class => $this->createMock(LoggerInterface::class),
			ConnectionReporter::class => $this->createMock(ConnectionReporter::class),
		];
	}//end storeDependencies()

	public function testStoreFactoryWiresTheOpenRegisterDiscoveryClient(): void {
		$this->registerVia(step: 'registerStore');
		$discovery = new stdClass();
		$deps = $this->storeDependencies();

		$store = ($this->factories[StoreService::class])($this->container(
			services: $deps + ['OCA\\OpenRegister\\AppHost\\Service\\GenericStoreService' => $discovery]
		));

		$this->assertInstanceOf(expected: StoreService::class, actual: $store);
		$this->assertTrue($store->isAvailable());
		$this->assertSame(expected: $discovery, actual: self::property(object: $store, name: 'discovery'));
		$this->assertSame(expected: $deps[ImportService::class], actual: self::property(object: $store, name: 'importService'));
		$this->assertSame(expected: $deps[ConnectionReporter::class], actual: self::property(object: $store, name: 'connectionReporter'));
	}//end testStoreFactoryWiresTheOpenRegisterDiscoveryClient()

	public function testStoreFactoryDegradesWithoutOpenRegister(): void {
		$this->registerVia(step: 'registerStore');

		$store = ($this->factories[StoreService::class])($this->container(services: $this->storeDependencies()));

		$this->assertFalse($store->isAvailable());
	}//end testStoreFactoryDegradesWithoutOpenRegister()

	public function testStoreFactoryTreatsANonObjectServiceAsAbsent(): void {
		$this->registerVia(step: 'registerStore');

		$store = ($this->factories[StoreService::class])($this->container(
			services: $this->storeDependencies() + ['OCA\\OpenRegister\\AppHost\\Service\\GenericStoreService' => 'not an object']
		));

		$this->assertFalse($store->isAvailable());
	}//end testStoreFactoryTreatsANonObjectServiceAsAbsent()

	public function testObservabilityFactoriesWireTheEngineUnderTheLaunchpadId(): void {
		$this->registerVia(step: 'registerObservability');
		$loader = new stdClass();
		$executor = new stdClass();
		$engine = new stdClass();
		$container = $this->container(services: [
			IRequest::class => $this->createMock(IRequest::class),
			'OCA\\OpenRegister\\AppHost\\Observability\\ManifestLoader' => $loader,
			'OCA\\OpenRegister\\AppHost\\Observability\\HealthCheckExecutor' => $executor,
			'OCA\\OpenRegister\\AppHost\\Observability\\MetricsEngine' => $engine,
		]);

		$health = ($this->factories[HealthController::class])($container);
		$metrics = ($this->factories[MetricsController::class])($container);

		$this->assertInstanceOf(expected: HealthController::class, actual: $health);
		$this->assertSame(expected: 'launchpad', actual: self::property(object: $health, name: 'appName'));
		$this->assertSame(expected: $loader, actual: self::property(object: $health, name: 'manifestLoader'));
		$this->assertSame(expected: $executor, actual: self::property(object: $health, name: 'executor'));
		$this->assertInstanceOf(expected: MetricsController::class, actual: $metrics);
		$this->assertSame(expected: 'launchpad', actual: self::property(object: $metrics, name: 'appName'));
		$this->assertSame(expected: $loader, actual: self::property(object: $metrics, name: 'manifestLoader'));
		$this->assertSame(expected: $engine, actual: self::property(object: $metrics, name: 'engine'));
	}//end testObservabilityFactoriesWireTheEngineUnderTheLaunchpadId()

	public function testHealthWithoutOpenRegisterIsUnavailable(): void {
		$this->registerVia(step: 'registerObservability');
		$container = $this->container(services: [IRequest::class => $this->createMock(IRequest::class)]);

		$health = ($this->factories[HealthController::class])($container);
		$metrics = ($this->factories[MetricsController::class])($container);
		$response = $health->index();

		$this->assertSame(expected: 503, actual: $response->getStatus());
		$this->assertSame(expected: 'unavailable', actual: $response->getData()['status']);
		$this->assertSame(expected: 'launchpad', actual: $response->getData()['app']);
		$this->assertNull(self::property(object: $metrics, name: 'engine'));
	}//end testHealthWithoutOpenRegisterIsUnavailable()

	/**
	 * The MCP tool provider is announced on OpenRegister's event by name only: registering it loads
	 * no OpenRegister class, so the app boots where OpenRegister is not installed (mcp-tools REQ-MCP-001).
	 *
	 * @return void
	 */
	public function testTheMcpProviderIsAnnouncedWithoutLoadingOpenRegister(): void {
		$event      = 'OCA\\OpenRegister\\Mcp\\RegisterMcpToolProvidersEvent';
		$registered = [];
		$context    = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			function (string $event, string $listener) use (&$registered): void {
				$registered[] = [$event, $listener];
			}
		);
		$loaded = class_exists(class: $event, autoload: false);

		(new ReflectionClass(Registrations::class))->getMethod('registerMcpToolProvider')->invoke(new Registrations(), $context);

		$this->assertSame(expected: [[$event, McpToolProvidersListener::class]], actual: $registered);
		$this->assertSame(expected: $loaded, actual: class_exists(class: $event, autoload: false), message: 'registering must not autoload the event');
	}//end testTheMcpProviderIsAnnouncedWithoutLoadingOpenRegister()
}//end class

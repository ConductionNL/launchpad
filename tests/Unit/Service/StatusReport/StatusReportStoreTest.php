<?php

/**
 * StatusReportStore Test
 *
 * REQ-DWMS-004: a kept report goes to the launchpad register's status_report schema through OpenRegister.
 *
 * @category  Test
 * @package   Unit\Service\StatusReport
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/specs/dashboards-and-who-may-see-them/spec.md
 */

declare(strict_types=1);

namespace Unit\Service\StatusReport;

use JsonSerializable;
use OCA\LaunchPad\Service\StatusReport\StatusReportStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

require_once dirname(__DIR__, 3) . '/Stubs/OpenRegisterValueStubs.php';

#[CoversClass(StatusReportStore::class)]
class StatusReportStoreTest extends TestCase {

	/**
	 * A container holding this object service, or none.
	 */
	private function container(?object $service, string $bound=StatusReportStore::OBJECT_SERVICE): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturnCallback(static fn (string $id): bool => $service !== null && $id === $bound);
		$container->method('get')->with($bound)->willReturn($service);
		return $container;
	}

	public function testTheConcreteObjectServiceIsAskedForBecauseTheInterfaceHasNoBinding(): void {
		// OpenRegister binds nothing to its published interface, so a lookup by interface always answered 409 (#3731).
		$this->assertSame('OCA\\OpenRegister\\Service\\ObjectService', StatusReportStore::OBJECT_SERVICE);
	}

	public function testTheInterfaceIsTheFallbackWhenOnlyItIsBound(): void {
		$service = new class {
			public function saveObject(array $object, object $options): array {
				return $object + ['id' => 'uuid-2'];
			}
		};

		$store = new StatusReportStore($this->container($service, StatusReportStore::OBJECT_SERVICE_CONTRACT), $this->createMock(LoggerInterface::class));

		$this->assertSame(['health' => 'on-track', 'id' => 'uuid-2'], $store->save(['health' => 'on-track']));
	}

	public function testTheReportIsSavedToTheStatusReportSchemaOfTheLaunchpadRegister(): void {
		$service = new class {
			public array $calls = [];

			public function saveObject(array $object, object $options): JsonSerializable {
				$this->calls[] = [$object, $options->target->register, $options->target->schema];
				return new class($object) implements JsonSerializable {
					public function __construct(private array $object) {
					}

					public function jsonSerialize(): array {
						return $this->object + ['id' => 'uuid-1'];
					}
				};
			}
		};

		$stored = (new StatusReportStore($this->container($service), $this->createMock(LoggerInterface::class)))->save(['health' => 'at-risk']);

		$this->assertSame(['health' => 'at-risk', 'id' => 'uuid-1'], $stored);
		$this->assertSame([[['health' => 'at-risk'], 'launchpad', 'status_report']], $service->calls);
	}

	public function testAReportWithoutADeadlineIsStoredWithoutTheKey(): void {
		// #3731: the schema types subject.deadline as a string, so a null was refused.
		$service = new class {
			public array $objects = [];

			public function saveObject(array $object, object $options): array {
				$this->objects[] = $object;
				return $object;
			}
		};

		$store = new StatusReportStore($this->container($service), $this->createMock(LoggerInterface::class));
		$store->save(['subject' => ['title' => 'Programme', 'deadline' => null]]);
		$store->save(['subject' => ['title' => 'Programme', 'deadline' => '2026-12-15']]);

		$this->assertSame([['subject' => ['title' => 'Programme']], ['subject' => ['title' => 'Programme', 'deadline' => '2026-12-15']]], $service->objects);
	}

	public function testAReportWithoutFiltersOrDeadlineIsStoredWithoutThoseKeys(): void {
		// #3731 recheck: OpenRegister refused subject.filters as an empty object and
		// figures.daysToDeadline as null, so every Keep failed.
		$service = new class {
			public array $objects = [];

			public function saveObject(array $object, object $options): array {
				$this->objects[] = $object;
				return $object;
			}
		};

		$store = new StatusReportStore($this->container($service), $this->createMock(LoggerInterface::class));
		$store->save([
			'subject' => ['title' => 'Programme', 'deadline' => null, 'filters' => []],
			'figures' => ['total' => 7, 'daysToDeadline' => null],
		]);
		$store->save([
			'subject' => ['title' => 'Programme', 'deadline' => '2026-12-31', 'filters' => ['status' => 'open']],
			'figures' => ['total' => 7, 'daysToDeadline' => 20],
		]);

		$this->assertSame([
			['subject' => ['title' => 'Programme'], 'figures' => ['total' => 7]],
			[
				'subject' => ['title' => 'Programme', 'deadline' => '2026-12-31', 'filters' => ['status' => 'open']],
				'figures' => ['total' => 7, 'daysToDeadline' => 20],
			],
		], $service->objects);
	}

	public function testItIsAvailableOnlyWithAnObjectService(): void {
		$service = new class {
		};
		$this->assertTrue((new StatusReportStore($this->container($service), $this->createMock(LoggerInterface::class)))->available());
		$this->assertFalse((new StatusReportStore($this->container(null), $this->createMock(LoggerInterface::class)))->available());
	}

	public function testWithoutOpenRegisterNothingIsStored(): void {
		$this->assertNull((new StatusReportStore($this->container(null), $this->createMock(LoggerInterface::class)))->save(['health' => 'on-track']));
	}

	public function testAFailedSaveIsLoggedAndAnswersNull(): void {
		$service = new class {
			public function saveObject(array $object, object $options): never {
				throw new RuntimeException('validation failed');
			}
		};
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('launchpad.status_report.save_failed', ['exception' => 'validation failed']);

		$this->assertNull((new StatusReportStore($this->container($service), $logger))->save([]));
	}

	public function testAnAnswerThatIsNoObjectIsNotTakenForAStoredReport(): void {
		$service = new class {
			public function saveObject(array $object, object $options): string {
				return 'saved';
			}
		};

		$this->assertNull((new StatusReportStore($this->container($service), $this->createMock(LoggerInterface::class)))->save([]));
	}
	/**
	 * A service that cannot be built is passed over for the next binding.
	 *
	 * @return void
	 */
	public function testAServiceThatCannotBeBuiltIsPassedOver(): void {
		$service = new class {
			public function saveObject(array $object, object $options): array {
				return $object + ['id' => 'uuid-3'];
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturn(true);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => match ($id) {
				StatusReportStore::OBJECT_SERVICE => throw new RuntimeException('OpenRegister is disabled'),
				StatusReportStore::OBJECT_SERVICE_CONTRACT => $service,
			}
		);

		$this->assertSame(['health' => 'late', 'id' => 'uuid-3'], (new StatusReportStore($container, $this->createMock(LoggerInterface::class)))->save(['health' => 'late']));
	}
}

<?php

/**
 * ExportObjectStoreTest
 *
 * The OpenRegister adapter of scheduled exports (tasks.md task 3): the
 * launchpad register and schema on every call, RBAC off on every call, `id`/`owner` lifted from `@self`, and an absent OpenRegister read
 * as no objects.
 *
 * @category  Test
 * @package   Unit\Service\ScheduledExport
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

namespace Unit\Service\ScheduledExport;

use OCA\LaunchPad\Service\ScheduledExport\ExportObjectStore;
use OCA\OpenRegister\Service\SystemOperationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

require_once __DIR__ . '/../../../Stubs/OpenRegisterValueStubs.php';
require_once __DIR__ . '/../../../Stubs/OpenRegisterSystemStubs.php';

/**
 *
 * @spec openspec/changes/scheduled-exports/tasks.md#task-3
 */
#[CoversClass(\OCA\LaunchPad\Service\ScheduledExport\ExportObjectStore::class)]
class ExportObjectStoreTest extends TestCase {

	/**
	 * A fake ObjectService recording every call.
	 *
	 * @return object
	 */
	private function objectService(?SystemOperationContext $context=null): object {
		return new class($context) {
			/** @var list<array<string, mixed>> */
			public array $calls = [];

			public function __construct(private readonly ?SystemOperationContext $context) {
			}

			/** @var mixed */
			public mixed $found = null;

			public function findAll(array $config, bool $_rbac = true): array {
				$this->calls[] = ['findAll', $config, $_rbac];
				if ($this->found instanceof \Throwable) {
					throw $this->found;
				}

				return $this->found ?? [['name' => 'A', '@self' => ['id' => 'u1', 'owner' => 'alice']], 'junk'];
			}

			public function find(string $id, object $options, bool $_rbac = true): mixed {
				$this->calls[] = ['find', $id, $options, $_rbac];
				return null;
			}

			public function saveObject(array $object, object $options, bool $_rbac = true): object {
				$this->calls[] = ['save', $object, $options, $_rbac, $this->context?->isActive() ?? false];
				return new class($object, $options->uuid ?? 'new') implements \JsonSerializable {
					public function __construct(private array $o, private string $id) {
					}

					public function jsonSerialize(): array {
						return $this->o + ['@self' => ['id' => $this->id, 'owner' => 'alice']];
					}
				};
			}

			public function deleteObject(object $deletion, bool $_rbac = true): bool {
				$this->calls[] = ['delete', $deletion->uuid, $_rbac, $deletion->target];
				return true;
			}
		};
	}//end objectService()

	/**
	 * A store over the given ObjectService.
	 *
	 * @param object|null $service The service, or null for "OpenRegister is not enabled".
	 *
	 * @return ExportObjectStore
	 */
	private function store(?object $service, ?SystemOperationContext $context=null): ExportObjectStore {
		$container = $this->createMock(ContainerInterface::class);
		if ($service === null) {
			$container->method('get')->willThrowException(new RuntimeException('no'));
		} else {
			$container->method('get')->willReturnCallback(
				static function (string $id) use ($service, $context): object {
					if ($id === 'OCA\OpenRegister\Service\ObjectService') {
						return $service;
					}

					if ($id === SystemOperationContext::class && $context !== null) {
						return $context;
					}

					throw new RuntimeException('not registered: '.$id);
				}
			);
		}

		return new ExportObjectStore($container);
	}//end store()

	/**
	 * findAll scopes to the register and schema, reads with RBAC off and normalises the rows.
	 *
	 * @return void
	 */
	public function testFindAllScopesAndNormalises(): void {
		$service = $this->objectService();
		$rows    = $this->store($service)->findAll(schema: 'scheduled_export', filters: ['enabled' => true]);

		$this->assertSame([['name' => 'A', 'id' => 'u1', 'owner' => 'alice']], $rows);
		$this->assertSame(['enabled' => true, 'register' => 'launchpad', 'schema' => 'scheduled_export'], $service->calls[0][1]['filters']);
		$this->assertFalse($service->calls[0][2]);
	}//end testFindAllScopesAndNormalises()

	/**
	 * find returns the object, null for an empty id, and null when OpenRegister throws.
	 *
	 * @return void
	 */
	public function testFindReturnsObjectOrNull(): void {
		$service        = $this->objectService();
		$service->found = [['name' => 'B', '@self' => ['uuid' => 'u2']]];
		$store          = $this->store($service);

		$this->assertSame(['name' => 'B', 'id' => 'u2', 'owner' => null], $store->find(schema: 'scheduled_export', uuid: 'u2'));
		$this->assertSame(
			['filters' => ['@self' => ['uuid' => 'u2'], 'register' => 'launchpad', 'schema' => 'scheduled_export'], 'limit' => 1],
			$service->calls[0][1]
		);
		$this->assertFalse($service->calls[0][2]);

		$service->found = [];
		$this->assertNull($store->find(schema: 'scheduled_export', uuid: 'gone'));

		$this->assertNull($store->find(schema: 'scheduled_export', uuid: ''));
		$this->assertCount(2, $service->calls, 'an empty uuid asks OpenRegister nothing');

		$service->found = new RuntimeException('Object not found');
		$this->assertNull($store->find(schema: 'scheduled_export', uuid: 'gone'));
	}//end testFindReturnsObjectOrNull()

	/**
	 * find searches the schema's own table and never calls OpenRegister's
	 * find(), which retries a miss across every table of the instance.
	 *
	 * @return void
	 */
	public function testFindNeverUsesTheUnscopedFind(): void {
		$service        = $this->objectService();
		$service->found = [];
		$this->store($service)->find(schema: 'dashboard', uuid: 'missing');

		$this->assertSame(['findAll'], array_column($service->calls, 0));
	}//end testFindNeverUsesTheUnscopedFind()

	/**
	 * save passes the id as the uuid to update and strips the metadata from the data.
	 *
	 * @return void
	 */
	public function testSaveUpdatesByUuidWithoutMetadata(): void {
		$service = $this->objectService();
		$saved   = $this->store($service)->save(schema: 'scheduled_export_run', data: ['id' => 'u3', 'owner' => 'x', '@self' => [], 'status' => 'running']);

		$this->assertSame(['status' => 'running'], $service->calls[0][1]);
		$this->assertSame('u3', $service->calls[0][2]->uuid);
		$this->assertSame('scheduled_export_run', $service->calls[0][2]->target->schema);
		$this->assertFalse($service->calls[0][3]);
		$this->assertSame(['status' => 'running', 'id' => 'u3', 'owner' => 'alice'], $saved);

		$this->store($service)->save(schema: 'scheduled_export', data: ['name' => 'n']);
		$this->assertNull($service->calls[1][2]->uuid);
		$this->assertFalse($service->calls[1][3]);
	}//end testSaveUpdatesByUuidWithoutMetadata()

	/**
	 * saveAsSystem writes inside OpenRegister's system scope, so readOnly
	 * properties can be stamped; a plain save does not.
	 *
	 * @return void
	 */
	public function testSaveAsSystemStampsInsideTheSystemScope(): void {
		$context = new SystemOperationContext();
		$service = $this->objectService(context: $context);
		$store   = $this->store(service: $service, context: $context);

		$saved = $store->saveAsSystem(schema: 'scheduled_export', data: ['id' => 'u5', 'nextRunAt' => 'T']);
		$store->save(schema: 'scheduled_export', data: ['id' => 'u5', 'name' => 'n']);

		$this->assertSame(['nextRunAt' => 'T'], $service->calls[0][1]);
		$this->assertTrue($service->calls[0][4], 'the app\'s own stamp is written inside the system scope');
		$this->assertFalse($service->calls[0][3]);
		$this->assertSame(['nextRunAt' => 'T', 'id' => 'u5', 'owner' => 'alice'], $saved);
		$this->assertFalse($service->calls[1][4], 'a plain save is not elevated');
		$this->assertFalse($context->isActive(), 'the scope ends with the save');
	}//end testSaveAsSystemStampsInsideTheSystemScope()

	/**
	 * Without OpenRegister's system scope in the container, saveAsSystem is a plain save.
	 *
	 * @return void
	 */
	public function testSaveAsSystemWithoutTheScopeIsAPlainSave(): void {
		$service = $this->objectService();
		$saved   = $this->store(service: $service)->saveAsSystem(schema: 'scheduled_export', data: ['id' => 'u6', 'nextRunAt' => 'T']);

		$this->assertSame(['nextRunAt' => 'T'], $service->calls[0][1]);
		$this->assertFalse($service->calls[0][4]);
		$this->assertSame(['nextRunAt' => 'T', 'id' => 'u6', 'owner' => 'alice'], $saved);
	}//end testSaveAsSystemWithoutTheScopeIsAPlainSave()

	/**
	 * delete soft-deletes the uuid in its register and schema through OpenRegister.
	 *
	 * @return void
	 */
	public function testDelete(): void {
		$service = $this->objectService();
		$this->assertTrue($this->store($service)->delete(schema: 'scheduled_export_run', uuid: 'u4'));
		$this->assertSame(['delete', 'u4', false], array_slice($service->calls[0], 0, 3));
		$this->assertSame('launchpad', $service->calls[0][3]->register);
		$this->assertSame('scheduled_export_run', $service->calls[0][3]->schema);
	}//end testDelete()

	/**
	 * Without OpenRegister reads are empty, a delete is false and a save is refused.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegister(): void {
		$store = $this->store(null);
		$this->assertSame([], $store->findAll(schema: 'scheduled_export'));
		$this->assertNull($store->find(schema: 'scheduled_export', uuid: 'u1'));
		$this->assertFalse($store->delete(schema: 'scheduled_export', uuid: 'u1'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('OpenRegister is not available');
		$store->save(schema: 'scheduled_export', data: []);
	}//end testWithoutOpenRegister()

	/**
	 * OpenRegister is available exactly when its ObjectService can be built as an object.
	 *
	 * @return void
	 */
	public function testIsAvailableNeedsAnObjectService(): void {
		$this->assertTrue($this->store($this->objectService())->isAvailable());
		$this->assertFalse($this->store(null)->isAvailable());

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn('not a service');
		$store = new ExportObjectStore($container);
		$this->assertFalse($store->isAvailable());
		$this->assertSame([], $store->findAll(schema: 'scheduled_export'));
	}//end testIsAvailableNeedsAnObjectService()

	/**
	 * A find that answers nothing usable is null; a findAll that answers no list is empty.
	 *
	 * @return void
	 */
	public function testUnusableAnswersReadAsNothing(): void {
		$service        = $this->objectService();
		$service->found = ['junk'];
		$this->assertNull($this->store($service)->find(schema: 'scheduled_export', uuid: 'u9'));
		$this->assertSame(['uuid' => 'u9'], $service->calls[0][1]['filters']['@self']);

		$odd = new class {
			public function findAll(array $config, bool $_rbac = true): string {
				return 'no rows';
			}
		};
		$this->assertSame([], $this->store($odd)->findAll(schema: 'scheduled_export'));
	}//end testUnusableAnswersReadAsNothing()
}//end class

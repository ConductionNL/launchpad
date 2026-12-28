<?php

/**
 * ExportObjectStore
 *
 * The one place scheduled exports touch OpenRegister (design D3, Reuse
 * Analysis): exports and their run-rows are objects of the `launchpad`
 * register, read and written through OpenRegister's ObjectService, never a
 * LaunchPad table. OpenRegister is a soft dependency, so the service is
 * resolved lazily and its absence reads as "no objects".
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service\ScheduledExport
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/scheduled-exports/specs/scheduled-exports/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service\ScheduledExport;

use Psr\Container\ContainerInterface;
use RuntimeException;
use Throwable;

/**
 * Object CRUD on the `launchpad` register for the scheduled-export schemas.
 *
 * Every call reads and writes with OpenRegister's RBAC off: the background
 * runner and janitor run without a session user, which OpenRegister denies,
 * and every request path checks visibility itself in
 * {@see ScheduledExportService} (owner or admin) before it reaches the store.
 *
 * @spec openspec/changes/scheduled-exports/specs/scheduled-exports/spec.md
 */
class ExportObjectStore {

	public const REGISTER = 'launchpad';

	public const SCHEMA_EXPORT = 'scheduled_export';

	public const SCHEMA_RUN = 'scheduled_export_run';

	private const OBJECT_SERVICE = 'OCA\OpenRegister\Service\ObjectService';

	private const VALUE_NS = 'OCA\OpenRegister\Kernel\Contracts\Value\\';

	/**
	 * OpenRegister's scope for writes the app makes itself, under which the
	 * schema's readOnly properties may be stamped. Absent before OpenRegister 2.2.
	 */
	private const SYSTEM_CONTEXT = 'OCA\OpenRegister\Service\SystemOperationContext';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves OpenRegister's ObjectService lazily.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Whether OpenRegister is there to read and write objects.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/openregister-leaf-integrations/tasks.md#task-6
	 */
	public function isAvailable(): bool {
		return $this->objectService() !== null;
	}//end isAvailable()

	/**
	 * Every object of a schema matching the filters.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters Property filters; metadata filters nested under `@self`.
	 *
	 * @return list<array<string, mixed>> The objects, each with its `id` and `owner`.
	 *
	 * @spec openspec/changes/scheduled-exports/tasks.md#task-3
	 */
	public function findAll(string $schema, array $filters = []): array {
		return $this->search(schema: $schema, filters: $filters, limit: 1000);
	}//end findAll()

	/**
	 * The objects of one schema in the launchpad register matching the filters.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters Property filters; metadata filters nested under `@self`.
	 * @param int                  $limit   The most objects to return.
	 *
	 * @return list<array<string, mixed>> The objects, each with its `id` and `owner`.
	 */
	private function search(string $schema, array $filters, int $limit): array {
		$service = $this->objectService();
		if ($service === null) {
			return [];
		}

		$filters['register'] = self::REGISTER;
		$filters['schema']   = $schema;
		$rows = $service->findAll(config: ['filters' => $filters, 'limit' => $limit], _rbac: false);
		if (is_array($rows) === false) {
			return [];
		}

		return array_values(array_filter(array_map(fn ($row): array => $this->normalise(item: $row), $rows)));
	}//end search()

	/**
	 * One object by uuid, or null when it does not exist or may not be read.
	 *
	 * A search on the schema's own table. OpenRegister's find() retries a miss
	 * without the schema and probes every table of the instance, one query per
	 * table, for an object that is not there.
	 *
	 * @param string $schema The schema slug.
	 * @param string $uuid   The object uuid.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/scheduled-exports/tasks.md#task-3
	 */
	public function find(string $schema, string $uuid): ?array {
		if ($uuid === '') {
			return null;
		}

		try {
			$rows = $this->search(schema: $schema, filters: ['@self' => ['uuid' => $uuid]], limit: 1);
		} catch (Throwable) {
			return null;
		}

		return $rows[0] ?? null;
	}//end find()

	/**
	 * Create or update an object.
	 *
	 * @param string               $schema The schema slug.
	 * @param array<string, mixed> $data   The object's properties; an `id` updates that object.
	 *
	 * @return array<string, mixed> The saved object.
	 *
	 * @throws RuntimeException When OpenRegister is not available.
	 *
	 * @spec openspec/changes/scheduled-exports/tasks.md#task-3
	 */
	public function save(string $schema, array $data): array {
		$service = $this->objectService();
		if ($service === null) {
			throw new RuntimeException('OpenRegister is not available');
		}

		$uuid = null;
		if (is_string($data['id'] ?? null) === true && $data['id'] !== '') {
			$uuid = $data['id'];
		}

		unset($data['id'], $data['owner'], $data['@self']);

		$target  = $this->value(name: 'ObjectFindTarget', args: ['register' => self::REGISTER, 'schema' => $schema]);
		$options = $this->value(name: 'ObjectSaveOptions', args: ['target' => $target, 'uuid' => $uuid]);
		$saved   = $service->saveObject(object: $data, options: $options, _rbac: false);

		return $this->normalise(item: $saved);
	}//end save()

	/**
	 * Create or update an object as the app itself, so the properties the
	 * schema marks readOnly (`nextRunAt`, `lastRunAt`, `lastRunStatus`,
	 * `createdBy`) can be stamped. Only for values the app computes: callers
	 * strip those fields from user input first. On an OpenRegister without
	 * the system scope this is a plain save.
	 *
	 * @param string               $schema The schema slug.
	 * @param array<string, mixed> $data   The object's properties; an `id` updates that object.
	 *
	 * @return array<string, mixed> The saved object.
	 *
	 * @throws RuntimeException When OpenRegister is not available.
	 *
	 * @spec openspec/changes/scheduled-exports/tasks.md#task-8
	 */
	public function saveAsSystem(string $schema, array $data): array {
		$save = fn (): array => $this->save(schema: $schema, data: $data);
		// OpenRegister's system scope is a service since openregister#16497 (its
		// static API is gone): take the instance from the container. Calling
		// run() on the instance also works on an older OpenRegister whose run()
		// is still static.
		try {
			$context = $this->container->get(self::SYSTEM_CONTEXT);
		} catch (Throwable) {
			return $save();
		}

		if (is_object($context) === false || method_exists($context, 'run') === false) {
			return $save();
		}

		return $context->run($save);
	}//end saveAsSystem()

	/**
	 * Soft-delete an object (OpenRegister's standard delete) in its schema's table.
	 *
	 * @param string $schema The schema slug.
	 * @param string $uuid   The object uuid.
	 *
	 * @return bool Whether it was deleted.
	 *
	 * @spec openspec/changes/scheduled-exports/tasks.md#task-3
	 */
	public function delete(string $schema, string $uuid): bool {
		$service = $this->objectService();
		if ($service === null) {
			return false;
		}

		$target   = $this->value(name: 'ObjectFindTarget', args: ['register' => self::REGISTER, 'schema' => $schema]);
		$deletion = $this->value(name: 'ObjectDeletion', args: ['uuid' => $uuid, 'target' => $target]);
		return $service->deleteObject(deletion: $deletion, _rbac: false) === true;
	}//end delete()

	/**
	 * A plain array from an ObjectService result, with `id` and `owner` lifted
	 * out of `@self`.
	 *
	 * @param mixed $item An ObjectEntity, a serialisable object or an array.
	 *
	 * @return array<string, mixed> The data, or [] for anything else.
	 */
	private function normalise(mixed $item): array {
		if (is_object($item) === true && method_exists($item, 'jsonSerialize') === true) {
			$item = $item->jsonSerialize();
		}

		if (is_array($item) === false) {
			return [];
		}

		$self = [];
		if (is_array($item['@self'] ?? null) === true) {
			$self = $item['@self'];
		}

		$item['id']    = $item['id'] ?? $self['id'] ?? $self['uuid'] ?? null;
		$item['owner'] = $self['owner'] ?? $item['owner'] ?? null;
		unset($item['@self']);

		return $item;
	}//end normalise()

	/**
	 * One of OpenRegister's request value objects, built by name so the
	 * soft dependency stays soft.
	 *
	 * @param string               $name The class name under the value namespace.
	 * @param array<string, mixed> $args Its named constructor arguments.
	 *
	 * @return object
	 */
	private function value(string $name, array $args): object {
		$class = self::VALUE_NS . $name;
		return new $class(...$args);
	}//end value()

	/**
	 * OpenRegister's ObjectService, or null when OpenRegister is not enabled.
	 *
	 * @return object|null
	 */
	private function objectService(): ?object {
		try {
			$service = $this->container->get(self::OBJECT_SERVICE);
		} catch (Throwable) {
			return null;
		}

		if (is_object($service) === false) {
			return null;
		}

		return $service;
	}//end objectService()
}//end class

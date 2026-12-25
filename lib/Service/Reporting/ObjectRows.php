<?php

/**
 * ObjectRows
 *
 * Reads objects from OpenRegister for the shipped reports, through its
 * published object service, with the caller's own access applied.
 *
 * Launchpad runs without OpenRegister, so the service is looked up by name at
 * call time and never imported: on an instance without it every read answers
 * null, which a report shows as "unavailable" rather than as an error.
 *
 * @category Service
 * @package  OCA\LaunchPad\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/specs/dashboards-and-who-may-see-them/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service\Reporting;

use JsonSerializable;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Object reads for reports, null when OpenRegister or the schema is not there.
 *
 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/specs/dashboards-and-who-may-see-them/spec.md
 */
class ObjectRows {

	/**
	 * OpenRegister's object service, held as a string so nothing loads it on an instance without OpenRegister.
	 *
	 * The concrete class: OpenRegister registers no container binding for its
	 * published interface, so resolving the interface alone always failed (#3731).
	 */
	public const OBJECT_SERVICE = 'OCA\\OpenRegister\\Service\\ObjectService';

	/**
	 * The published interface, tried when the concrete class is not there.
	 */
	public const OBJECT_SERVICE_CONTRACT = 'OCA\\OpenRegister\\Contract\\ObjectServiceInterface';

	/**
	 * The most rows one report reads.
	 */
	public const MAX_ROWS = 5000;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves OpenRegister's object service at call time.
	 * @param LoggerInterface    $logger    Logs a read that failed.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The objects of one schema in one register, as arrays, or null when they cannot be read.
	 *
	 * @param string               $register The register slug.
	 * @param string               $schema   The schema slug.
	 * @param array<string, mixed> $filters  Property filters, passed to the search as they are.
	 * @param int                  $limit    The most rows to read, capped at MAX_ROWS.
	 *
	 * @return list<array<string, mixed>>|null
	 *
	 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/specs/dashboards-and-who-may-see-them/spec.md#requirement-req-dwms-003-reports-the-product-ships
	 */
	public function rows(string $register, string $schema, array $filters=[], int $limit=self::MAX_ROWS): ?array {
		$query = array_merge(
			$filters,
			['@self' => ['register' => $register, 'schema' => $schema], '_limit' => max(1, min($limit, self::MAX_ROWS))]
		);

		return $this->search(query: $query);
	}//end rows()

	/**
	 * Run one search and turn the found objects into arrays; see {@see self::rows()}.
	 *
	 * @param array<string, mixed> $query The search query, with `@self` naming the register and schema.
	 *
	 * @return list<array<string, mixed>>|null
	 */
	private function search(array $query): ?array {
		$register = $query['@self']['register'];
		$schema   = $query['@self']['schema'];
		$service  = $this->service();
		if ($service === null || $register === '' || $schema === '') {
			return null;
		}

		try {
			$found = $service->searchObjects(query: $query);
		} catch (Throwable $e) {
			$this->logger->info(
				message: 'launchpad.report.read_failed',
				context: ['register' => $register, 'schema' => $schema, 'exception' => $e->getMessage()]
			);
			return null;
		}

		if (is_array($found) === false) {
			return null;
		}

		return $this->toRows(found: $found);
	}//end search()

	/**
	 * Turn the found objects into arrays, leaving out any that cannot be read.
	 *
	 * @param array<mixed> $found The objects the search returned.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function toRows(array $found): array {
		$rows = [];
		foreach ($found as $object) {
			$row = $this->toArray(object: $object);
			if ($row !== null) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end toRows()

	/**
	 * Whether OpenRegister's object service is installed.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/specs/dashboards-and-who-may-see-them/spec.md#requirement-req-dwms-003-reports-the-product-ships
	 */
	public function isInstalled(): bool {
		return ($this->service() !== null);
	}//end isInstalled()

	/**
	 * The object service, or null without OpenRegister.
	 *
	 * @return object|null
	 */
	private function service(): ?object {
		foreach ([self::OBJECT_SERVICE, self::OBJECT_SERVICE_CONTRACT] as $name) {
			try {
				if ($this->container->has($name) === false) {
					continue;
				}

				$service = $this->container->get($name);
			} catch (Throwable) {
				continue;
			}

			if (is_object($service) === true) {
				return $service;
			}
		}

		return null;
	}//end service()

	/**
	 * One search result as an array.
	 *
	 * @param mixed $object An entity or an array.
	 *
	 * @return array<string, mixed>|null
	 */
	private function toArray(mixed $object): ?array {
		if (is_array($object) === true) {
			return $object;
		}

		if ($object instanceof JsonSerializable) {
			$data = $object->jsonSerialize();
			if (is_array($data) === true) {
				return $data;
			}
		}

		return null;
	}//end toArray()
}//end class

<?php

/**
 * StatusReportStore
 *
 * Keeps a status report as an OpenRegister object (REQ-DWMS-004).
 *
 * @category Service
 * @package  OCA\LaunchPad\Service\StatusReport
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

namespace OCA\LaunchPad\Service\StatusReport;

use OCP\DB\QueryBuilder\IQueryBuilder;
use JsonSerializable;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes a kept status report to launchpad's register through OpenRegister's published object service.
 *
 * Nothing loads OpenRegister's classes on an instance without it: the
 * service and its option values are named as strings and resolved at call
 * time, and without them the store answers null.
 *
 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/specs/dashboards-and-who-may-see-them/spec.md#requirement-req-dwms-004-a-dated-status-report-with-a-health-rating
 */
class StatusReportStore {

	/**
	 * The register.
	 */
	public const REGISTER = 'launchpad';

	/**
	 * The schema.
	 */
	public const SCHEMA = 'status_report';

	/**
	 * OpenRegister's object service: the concrete class, since OpenRegister binds no service to its published interface (#3731).
	 */
	public const OBJECT_SERVICE = 'OCA\\OpenRegister\\Service\\ObjectService';

	/**
	 * The published interface, tried when the concrete class is not there.
	 */
	public const OBJECT_SERVICE_CONTRACT = 'OCA\\OpenRegister\\Contract\\ObjectServiceInterface';

	/**
	 * The save options it takes.
	 */
	public const SAVE_OPTIONS = 'OCA\\OpenRegister\\Kernel\\Contracts\\Value\\ObjectSaveOptions';

	/**
	 * The register and schema a save names.
	 */
	public const FIND_TARGET = 'OCA\\OpenRegister\\Kernel\\Contracts\\Value\\ObjectFindTarget';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves OpenRegister's object service at call time.
	 * @param LoggerInterface    $logger    Logs a save that failed.
	 *
	 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/tasks.md#task-3.1
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The report without the optional values it has none of (#3731).
	 *
	 * OpenRegister refuses a typed property that is null or an empty object:
	 * a report without a deadline has no `subject.deadline` and no
	 * `figures.daysToDeadline`, and one without filters no `subject.filters`.
	 *
	 * @param array<string,mixed> $report The report.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/tasks.md#task-3.1
	 */
	public static function withoutEmptyOptionals(array $report): array {
		$empty = [
			'subject' => ['deadline', 'filters'],
			'figures' => ['daysToDeadline'],
		];
		foreach ($empty as $part => $keys) {
			if (is_array($report[$part] ?? null) === false) {
				continue;
			}

			foreach ($keys as $key) {
				if (array_key_exists($key, $report[$part]) === true
					&& ($report[$part][$key] === null || $report[$part][$key] === [])
				) {
					unset($report[$part][$key]);
				}
			}
		}

		return $report;
	}//end withoutEmptyOptionals()

	/**
	 * Store the report; the stored object as an array, or null when it could not be stored.
	 *
	 * @param array<string,mixed> $report The report.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/tasks.md#task-3.1
	 */
	public function save(array $report): ?array {
		if (class_exists(self::SAVE_OPTIONS) === false || class_exists(self::FIND_TARGET) === false) {
			return null;
		}

		$service = $this->service();
		if ($service === null) {
			return null;
		}

		$report = self::withoutEmptyOptionals(report: $report);

		try {
			$target  = new (self::FIND_TARGET)(register: self::REGISTER, schema: self::SCHEMA);
			$stored  = $service->saveObject(object: $report, options: new (self::SAVE_OPTIONS)(target: $target));
		} catch (Throwable $e) {
			$this->logger->warning(message: 'launchpad.status_report.save_failed', context: ['exception' => $e->getMessage()]);
			return null;
		}

		if ($stored instanceof JsonSerializable) {
			$stored = $stored->jsonSerialize();
		}

		if (is_array($stored) === false) {
			return null;
		}

		return $stored;
	}//end save()

	/**
	 * Whether OpenRegister is there to keep a report, so a failed save can say why it failed.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/tasks.md#task-3.1
	 */
	public function available(): bool {
		return class_exists(self::SAVE_OPTIONS) === true
			&& class_exists(self::FIND_TARGET) === true
			&& $this->service() !== null;
	}//end available()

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
}//end class

<?php

/**
 * StatusReportSubject
 *
 * Reads the body of work a status report is about from a request.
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

/**
 * The subject parsing of StatusReportService: register, schema, deadline, filters and closed values.
 *
 * Needs the using class's `CLOSED_VALUES` constant and its `day()` helper.
 */
trait StatusReportSubject {

	/**
	 * The request's body of work, checked and with its defaults.
	 *
	 * @param array<string,mixed> $input The request.
	 *
	 * @return array{register:string,schema:string,title:string,deadline:string|null,filters:array<string,mixed>,statusProperty:string,closedValues:list<string>,dueProperty:string}
	 *
	 * @throws StatusReportRefusedException When the register, the schema or the deadline is not usable.
	 *
	 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/tasks.md#task-3.2
	 */
	public static function subject(array $input): array {
		$register = trim((string) ($input['register'] ?? ''));
		$schema   = trim((string) ($input['schema'] ?? ''));
		if ($register === '' || $schema === '') {
			throw new StatusReportRefusedException(message: 'A status report needs the register and the schema of the body of work.');
		}

		$deadline = self::deadlineOf(input: $input);
		$closed   = self::closedValuesOf(input: $input);

		$filters = $input['filters'] ?? [];
		if (is_array($filters) === false) {
			$filters = [];
		}

		return [
			'register'       => $register,
			'schema'         => $schema,
			'title'          => trim((string) ($input['title'] ?? '')),
			'deadline'       => $deadline,
			'filters'        => $filters,
			'statusProperty' => self::nameOr(value: $input['statusProperty'] ?? '', default: 'status'),
			'closedValues'   => $closed,
			'dueProperty'    => self::nameOr(value: $input['dueProperty'] ?? '', default: 'deadline'),
		];
	}//end subject()

	/**
	 * The deadline of a request: a day as YYYY-MM-DD, or null when it names none.
	 *
	 * @param array<string,mixed> $input The request.
	 *
	 * @return string|null The deadline.
	 *
	 * @throws StatusReportRefusedException When the deadline is not a day.
	 */
	private static function deadlineOf(array $input): ?string {
		$deadline = trim((string) ($input['deadline'] ?? ''));
		if ($deadline === '') {
			return null;
		}

		if (self::day(value: $deadline) === null) {
			throw new StatusReportRefusedException(message: 'The deadline must be a day, as YYYY-MM-DD.');
		}

		return $deadline;
	}//end deadlineOf()

	/**
	 * The status values that count as closed: the request's non-blank ones, else the defaults.
	 *
	 * @param array<string,mixed> $input The request.
	 *
	 * @return list<string> The values.
	 */
	private static function closedValuesOf(array $input): array {
		$closed = array_values(
			array_filter(array_map('strval', (array) ($input['closedValues'] ?? [])), static fn (string $value): bool => trim($value) !== '')
		);
		if ($closed === []) {
			return self::CLOSED_VALUES;
		}

		return $closed;
	}//end closedValuesOf()

	/**
	 * A property name from the request, or the default when it names none.
	 *
	 * @param mixed  $value   The request's value.
	 * @param string $default The default.
	 *
	 * @return string
	 */
	private static function nameOr(mixed $value, string $default): string {
		$name = trim((string) $value);
		if ($name === '') {
			return $default;
		}

		return $name;
	}//end nameOr()
}//end trait

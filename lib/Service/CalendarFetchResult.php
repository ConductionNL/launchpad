<?php

/**
 * CalendarFetchResult
 *
 * The result shape of one calendar source fetch for the calendar widget: the
 * events it found and at most one failure message.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/calendar-widget/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Builds the `{events, failures}` array a calendar source fetch returns.
 *
 * @spec openspec/specs/calendar-widget/spec.md
 */
final class CalendarFetchResult {

	/**
	 * The result of a fetch: its events and, when it failed, the failure message.
	 *
	 * @param array<int, array<string, mixed>> $events  The events.
	 * @param string|null                      $failure The failure message, or null.
	 *
	 * @return array{events: array<int, array<string, mixed>>, failures: array<int, string>}
	 *
	 * @spec openspec/specs/calendar-widget/spec.md
	 */
	public static function build(array $events, ?string $failure=null): array {
		$failures = [];
		if ($failure !== null) {
			$failures[] = $failure;
		}

		return [
			'events' => $events,
			'failures' => $failures,
		];
	}//end build()

	/**
	 * One source's events and failures appended to those gathered so far.
	 *
	 * @param array{events: array<int, array<string, mixed>>, failures: array<int, string>} $result The result so far.
	 * @param array{events: array<int, array<string, mixed>>, failures: array<int, string>} $source One source's result.
	 *
	 * @return array{events: array<int, array<string, mixed>>, failures: array<int, string>}
	 *
	 * @spec openspec/specs/calendar-widget/spec.md
	 */
	public static function merged(array $result, array $source): array {
		return [
			'events' => array_merge($result['events'], $source['events']),
			'failures' => array_merge($result['failures'], $source['failures']),
		];
	}//end merged()

	/**
	 * Logs a failed internal fetch and returns it as a result without events.
	 *
	 * @param Throwable            $exception The failure.
	 * @param array<string, mixed> $log       The logger (`logger`), the message before the exception's message (`message`)
	 *                                        and the optional log context (`context`).
	 *
	 * @psalm-param array{logger: LoggerInterface, message: string, context?: array<string, mixed>} $log
	 *
	 * @return array{events: array<int, array<string, mixed>>, failures: array<int, string>}
	 *
	 * @spec openspec/specs/calendar-widget/spec.md
	 */
	public static function internalFailure(Throwable $exception, array $log): array {
		$log['logger']->warning(message: $log['message'] . $exception->getMessage(), context: ($log['context'] ?? []));
		return self::build(events: [], failure: 'internal: ' . $exception->getMessage());
	}//end internalFailure()
}//end class

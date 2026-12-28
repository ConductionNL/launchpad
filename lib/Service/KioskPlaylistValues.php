<?php

/**
 * KioskPlaylistValues
 *
 * The value rules of a kiosk playlist: the dwell and refresh bounds, the
 * transitions a screen knows, and how one raw entry names its dashboard and
 * dwell time. KioskService applies them when a playlist is stored.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/dashboard-kiosk-mode/tasks.md#task-3
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use InvalidArgumentException;

/**
 * Clamps a playlist's dwell and refresh times and checks its transition.
 *
 * @spec openspec/changes/dashboard-kiosk-mode/tasks.md#task-3
 */
final class KioskPlaylistValues {

	/**
	 * Minimum dwell time per entry, in seconds.
	 *
	 * @var integer
	 */
	public const DWELL_MIN = 10;

	/**
	 * Maximum dwell time per entry, in seconds (24h).
	 *
	 * @var integer
	 */
	public const DWELL_MAX = 86400;

	/**
	 * Minimum playlist refresh interval, in seconds.
	 *
	 * @var integer
	 */
	public const REFRESH_MIN = 30;

	/**
	 * Maximum playlist refresh interval, in seconds (24h).
	 *
	 * @var integer
	 */
	public const REFRESH_MAX = 86400;

	/**
	 * Refresh interval used when none (or 0) is given, in seconds.
	 *
	 * @var integer
	 */
	public const REFRESH_DEFAULT = 300;

	/**
	 * The transitions a screen may use between dashboards (REQ-KIOSK-002).
	 *
	 * @var list<string>
	 */
	public const TRANSITIONS = ['instant', 'fade', 'scroll', 'build'];

	/**
	 * Check a requested transition against TRANSITIONS (REQ-KIOSK-002).
	 *
	 * @param string $transition The requested transition.
	 *
	 * @return string The transition.
	 *
	 * @throws InvalidArgumentException When it is not one of TRANSITIONS (HTTP 400, naming `transition`).
	 *
	 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-1
	 */
	public function transition(string $transition): string {
		if (in_array(needle: $transition, haystack: self::TRANSITIONS, strict: true) === false) {
			throw new InvalidArgumentException(
				message: 'transition must be one of: '.implode(separator: ', ', array: self::TRANSITIONS)
			);
		}

		return $transition;
	}//end transition()

	/**
	 * Clamp a refresh value to [REFRESH_MIN, REFRESH_MAX]; zero or less is REFRESH_DEFAULT.
	 *
	 * @param int $refresh Requested refresh seconds.
	 *
	 * @return int Clamped refresh seconds.
	 *
	 * @spec openspec/changes/dashboard-kiosk-mode/tasks.md#task-3
	 */
	public function refresh(int $refresh): int {
		if ($refresh <= 0) {
			return self::REFRESH_DEFAULT;
		}

		return max(self::REFRESH_MIN, min(self::REFRESH_MAX, $refresh));
	}//end refresh()

	/**
	 * The dashboard UUID of one raw playlist entry, empty when it has none.
	 *
	 * @param mixed $entry The raw entry.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/dashboard-kiosk-mode/tasks.md#task-3
	 */
	public function entryUuid(mixed $entry): string {
		if (is_array($entry) === true && isset($entry['dashboardUuid']) === true) {
			return (string)$entry['dashboardUuid'];
		}

		return '';
	}//end entryUuid()

	/**
	 * The dwell time of one raw playlist entry, clamped to [DWELL_MIN, DWELL_MAX]; DWELL_MIN when it has none.
	 *
	 * @param mixed $entry The raw entry.
	 *
	 * @return int Dwell seconds.
	 *
	 * @spec openspec/changes/dashboard-kiosk-mode/tasks.md#task-3
	 */
	public function entryDwell(mixed $entry): int {
		if (is_array($entry) === false || isset($entry['dwellSeconds']) === false) {
			return self::DWELL_MIN;
		}

		return max(self::DWELL_MIN, min(self::DWELL_MAX, (int)$entry['dwellSeconds']));
	}//end entryDwell()
}//end class

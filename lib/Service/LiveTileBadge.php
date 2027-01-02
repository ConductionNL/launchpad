<?php

/**
 * LiveTileBadge
 *
 * The threshold badge of a live tile (REQ-LIVETILE-004 "Threshold badge is
 * not colour-only"): which configured threshold a value falls in, as a state
 * and a label.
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
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

/**
 * Resolves a live tile value to its threshold badge.
 *
 * @spec openspec/specs/live-data-tile-widget/spec.md
 */
class LiveTileBadge {

	/**
	 * Badge threshold states, in priority order for icon/label fallback.
	 *
	 * @var array<int,string>
	 */
	private const BADGE_STATES = ['ok', 'warn', 'alert'];

	/**
	 * Resolve the threshold badge for a raw value (REQ-LIVETILE-004
	 * "Threshold badge is not colour-only"). Thresholds are evaluated in
	 * ascending `max` order; the first threshold whose `max` the value
	 * does not exceed wins. Returns `null` when no thresholds are
	 * configured or the value is non-numeric.
	 *
	 * @param mixed $value The raw resolved value.
	 * @param array<string,mixed> $badge `{thresholds?: array<int,array{max:int|float,state:string,label:string}>}`.
	 *
	 * @return array<string,string>|null `{state, label}` or `null`.
	 *
	 * @spec openspec/specs/live-data-tile-widget/spec.md
	 */
	public function forValue(mixed $value, array $badge): ?array {
		$thresholds = $badge['thresholds'] ?? null;
		if (is_array(value: $thresholds) === false || $thresholds === [] || is_numeric(value: $value) === false) {
			return null;
		}

		return $this->badgeFor(number: (float)$value, sorted: $this->sortedThresholds(thresholds: $thresholds));
	}//end forValue()

	/**
	 * The thresholds in ascending `max` order.
	 *
	 * @param array<int|string,mixed> $thresholds The configured thresholds.
	 *
	 * @return array<int,mixed> The sorted thresholds.
	 */
	private function sortedThresholds(array $thresholds): array {
		// A tier that is not an object is dropped first: the sort callback takes arrays only.
		$sorted = array_values(array: array_filter(array: $thresholds, callback: static fn (mixed $entry): bool => is_array(value: $entry)));
		usort(
			array: $sorted,
			callback: static fn (array $a, array $b): int => ((float)($a['max'] ?? 0)) <=> ((float)($b['max'] ?? 0))
		);

		return $sorted;
	}//end sortedThresholds()

	/**
	 * The badge of the first sorted threshold whose `max` the number does
	 * not exceed, else of the highest tier.
	 *
	 * @param float            $number The numeric value.
	 * @param array<int,mixed> $sorted The thresholds in ascending `max` order.
	 *
	 * @return array<string,string>|null `{state, label}` or `null`.
	 */
	private function badgeFor(float $number, array $sorted): ?array {
		foreach ($sorted as $threshold) {
			if (is_array(value: $threshold) === false) {
				continue;
			}

			if ($number <= (float)($threshold['max'] ?? 0)) {
				return $this->badgeShape(threshold: $threshold);
			}
		}

		return $this->highestTierBadge(sorted: $sorted);
	}//end badgeFor()

	/**
	 * The badge of the highest-max (last) threshold, used when the value
	 * exceeds every threshold; that tier is conventionally the "alert" one.
	 *
	 * @param array<int,mixed> $sorted The thresholds in ascending `max` order.
	 *
	 * @return array<string,string>|null `{state, label}` or `null`.
	 */
	private function highestTierBadge(array $sorted): ?array {
		$last = end($sorted);
		if (is_array(value: $last) === true) {
			return $this->badgeShape(threshold: $last);
		}

		return null;
	}//end highestTierBadge()

	/**
	 * Shape one threshold entry into the public badge contract.
	 *
	 * @param array<string,mixed> $threshold `{state?, label?}`.
	 *
	 * @return array<string,string> `{state, label}`.
	 */
	private function badgeShape(array $threshold): array {
		$state = (string)($threshold['state'] ?? 'ok');
		if (in_array(needle: $state, haystack: self::BADGE_STATES, strict: true) === false) {
			$state = 'ok';
		}

		$label = (string)($threshold['label'] ?? ucfirst(string: $state));

		return ['state' => $state, 'label' => $label];
	}//end badgeShape()
}//end class

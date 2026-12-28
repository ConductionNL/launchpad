<?php

/**
 * FirstPaintContentRules
 *
 * The content rules of first-paint placeholders: the shape a placement's
 * content asks for, from the `byContent` rules of first-paint-kinds.json.
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

/**
 * Names the placeholder shape the first matching content rule gives.
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
 */
final class FirstPaintContentRules {

	/**
	 * The shape the first matching content rule names: a rule matches when its
	 * `field` equals `equals`, is one of `in`, or (`present`) is set and not
	 * empty; a rule without `field` always matches. Null when none matches.
	 *
	 * @param array<int|string, mixed> $rules   The type's rules, in order.
	 * @param array<string, mixed>     $content The placement's content.
	 *
	 * @return string|null The rule's shape, or null.
	 *
	 * @spec openspec/changes/archive/2026-12-04-skeletons-follow-the-loaded-layout/tasks.md#task-1
	 */
	public function shapeFor(array $rules, array $content): ?string {
		foreach ($rules as $rule) {
			if (is_array($rule) === false || is_string($rule['shape'] ?? null) === false) {
				continue;
			}

			if ($this->matches(rule: $rule, content: $content) === false) {
				continue;
			}

			return $rule['shape'];
		}//end foreach

		return null;
	}//end shapeFor()

	/**
	 * Whether one content rule matches: without `field` it always does; with
	 * one, the field's value equals `equals`, is one of `in`, or (neither
	 * given) is set and not empty.
	 *
	 * @param array<string, mixed> $rule    The rule.
	 * @param array<string, mixed> $content The placement's content.
	 *
	 * @return bool True when the rule applies.
	 *
	 * @spec openspec/changes/archive/2026-12-04-skeletons-follow-the-loaded-layout/tasks.md#task-1
	 */
	private function matches(array $rule, array $content): bool {
		if (isset($rule['field']) === false) {
			return true;
		}

		$value = $content[(string) $rule['field']] ?? null;
		return match (true) {
			array_key_exists('equals', $rule) => $value === $rule['equals'],
			isset($rule['in']) === true       => in_array($value, (array) $rule['in'], true),
			default                           => $this->isFilled(value: $value),
		};
	}//end matches()

	/**
	 * Whether a field value is set and not empty.
	 *
	 * @param mixed $value The field's value.
	 *
	 * @return bool True when it is neither null, an empty string, an empty array nor false.
	 */
	private function isFilled(mixed $value): bool {
		return $value !== null && $value !== '' && $value !== [] && $value !== false;
	}//end isFilled()
}//end class

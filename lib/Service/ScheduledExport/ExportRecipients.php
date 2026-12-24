<?php

/**
 * ExportRecipients
 *
 * The recipients of a scheduled export: by id, and the enabled ones grouped
 * by identical filter context so each context renders once (REQ-SCH-004).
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
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service\ScheduledExport;

/**
 * Reads an export's recipient list.
 *
 * @spec openspec/changes/scheduled-exports/specs/scheduled-exports/spec.md
 */
class ExportRecipients {

	/**
	 * Enabled recipients grouped by identical filter context (REQ-SCH-004), so each context renders once.
	 *
	 * @param array<string, mixed> $export The export, secrets revealed.
	 *
	 * @spec openspec/changes/scheduled-exports/specs/scheduled-exports/spec.md
	 *
	 * @return list<array{filterContext: array<string, mixed>, recipients: array<string, array<string, mixed>>}>
	 */
	public function groups(array $export): array {
		$groups = [];
		foreach ($this->byId(export: $export) as $id => $recipient) {
			if (($recipient['enabled'] ?? true) === false) {
				continue;
			}

			$context = (array)($recipient['filterContext'] ?? []);
			ksort($context);
			$key = (string)json_encode($context);
			$groups[$key] ??= ['filterContext' => $context, 'recipients' => []];
			$groups[$key]['recipients'][$id] = $recipient;
		}

		return array_values($groups);
	}//end groups()

	/**
	 * The export's recipients by id: their own `id`, else their position.
	 *
	 * @param array<string, mixed> $export The export.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/changes/scheduled-exports/specs/scheduled-exports/spec.md
	 */
	public function byId(array $export): array {
		$byId = [];
		foreach ((array)($export['recipients'] ?? []) as $index => $recipient) {
			if (is_array($recipient) === true) {
				$byId[(string)($recipient['id'] ?? $index)] = $recipient;
			}
		}

		return $byId;
	}//end byId()
}//end class

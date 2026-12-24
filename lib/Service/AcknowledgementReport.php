<?php

/**
 * AcknowledgementReport
 *
 * The read-receipt report of one announcement (REQ-ACK-004): a row per
 * audience member, acknowledged or pending, the two lists and counts, and
 * whether the deadline has passed.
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

use DateTimeImmutable;

/**
 * Shapes an announcement's audience and receipts into its report.
 *
 * @spec openspec/changes/dashboard-acknowledgements/specs/dashboard-acknowledgements/spec.md
 */
class AcknowledgementReport {

	/**
	 * One report row per audience member, in audience order.
	 *
	 * @param string[]                   $audience The audience user IDs.
	 * @param array<string, string|null> $ackMap   userId => acknowledgedAt.
	 *
	 * @return array<int, array{userId: string, status: string, acknowledgedAt: string|null}>
	 *
	 * @spec openspec/changes/dashboard-acknowledgements/specs/dashboard-acknowledgements/spec.md
	 */
	public function rows(array $audience, array $ackMap): array {
		$rows = [];
		foreach ($audience as $uid) {
			if (array_key_exists($uid, $ackMap) === true) {
				$rows[] = [
					'userId' => $uid,
					'status' => 'acknowledged',
					'acknowledgedAt' => $ackMap[$uid],
				];
				continue;
			}

			$rows[] = [
				'userId' => $uid,
				'status' => 'pending',
				'acknowledgedAt' => null,
			];
		}

		return $rows;
	}//end rows()

	/**
	 * The report of one announcement, built from its audience rows.
	 *
	 * @param string      $announcementKey The announcement key.
	 * @param mixed       $contentVersion  The content version of the blueprint placement.
	 * @param string|null $deadline        The deadline, when one is set.
	 * @param array       $rows            The per-user report rows.
	 *
	 * @return array The report.
	 *
	 * @spec openspec/changes/dashboard-acknowledgements/specs/dashboard-acknowledgements/spec.md
	 */
	public function payload(string $announcementKey, mixed $contentVersion, ?string $deadline, array $rows): array {
		$acknowledged = $this->acknowledgedEntries(rows: $rows);
		$pending = $this->pendingUserIds(rows: $rows);

		return [
			'announcementKey' => $announcementKey,
			'contentVersion' => $contentVersion,
			'deadline' => $deadline,
			'overdue' => $this->isOverdue(deadline: $deadline),
			'acknowledgedCount' => count($acknowledged),
			'pendingCount' => count($pending),
			'pending' => $pending,
			'acknowledged' => $acknowledged,
			'rows' => $rows,
		];
	}//end payload()

	/**
	 * The acknowledged rows as `{userId, acknowledgedAt}`.
	 *
	 * @param array<int, array{userId: string, status: string, acknowledgedAt: string|null}> $rows The report rows.
	 *
	 * @return array<int, array{userId: string, acknowledgedAt: string|null}>
	 */
	private function acknowledgedEntries(array $rows): array {
		$acknowledged = [];
		foreach ($rows as $row) {
			if ($row['status'] === 'acknowledged') {
				$acknowledged[] = [
					'userId' => $row['userId'],
					'acknowledgedAt' => $row['acknowledgedAt'],
				];
			}
		}

		return $acknowledged;
	}//end acknowledgedEntries()

	/**
	 * The user IDs of the pending rows.
	 *
	 * @param array<int, array{userId: string, status: string, acknowledgedAt: string|null}> $rows The report rows.
	 *
	 * @return string[]
	 */
	private function pendingUserIds(array $rows): array {
		$pending = [];
		foreach ($rows as $row) {
			if ($row['status'] === 'pending') {
				$pending[] = $row['userId'];
			}
		}

		return $pending;
	}//end pendingUserIds()

	/**
	 * Whether an ISO `Y-m-d` deadline lies strictly in the past. A null or
	 * empty deadline is never overdue. REQ-ACK-004 (overdue reporting).
	 *
	 * @param string|null $deadline The `Y-m-d` deadline or null.
	 *
	 * @return bool True when the deadline has passed.
	 */
	private function isOverdue(?string $deadline): bool {
		if ($deadline === null || $deadline === '') {
			return false;
		}

		$today = (new DateTimeImmutable('today'))->format('Y-m-d');

		return $deadline < $today;
	}//end isOverdue()
}//end class

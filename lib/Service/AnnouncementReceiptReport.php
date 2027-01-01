<?php

/**
 * AnnouncementReceiptReport
 *
 * The manager's side of an announcement's receipts (REQ-ANN-009, board
 * LpReadReceipts): per person in the audience whether and when they saw
 * and confirmed it and how (check or x), with names and departments, the
 * figures, and the seen and confirmed counts on the Announcements tab's list
 * (REQ-ANN-008). Send reminder is AnnouncementReminder.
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
 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Support\AnnouncementTexts;
use OCP\L10N\IFactory;
use DateTime;
use DateTimeInterface;
use OCA\LaunchPad\Db\Announcement;
use OCA\LaunchPad\Db\AnnouncementReceipt;
use OCA\LaunchPad\Db\AnnouncementReceiptMapper;
use OCA\LaunchPad\Exception\ForbiddenException;
use OCA\LaunchPad\Kernel\Contracts\AnnouncementServiceInterface;

/**
 * Reports and counts for announcement managers.
 *
 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
 * @SuppressWarnings(PHPMD.StaticAccess) AnnouncementTexts and WidgetTexts are stateless helpers of pure functions over the text value shape.
 */
class AnnouncementReceiptReport {

	/**
	 * Seconds between two reminders of one announcement.
	 */
	public const REMINDER_INTERVAL = 86400;

	/**
	 * Constructor.
	 *
	 * @param AnnouncementServiceInterface $announcements The announcements and who manages them.
	 * @param AnnouncementReceiptMapper    $receipts      The stored receipts.
	 * @param AnnouncementAudience         $audience      Who an announcement is for.
	 * @param ReadReceiptPeople            $people        Names and departments on the rows.
	 * @param IFactory|null                $l10nFactory   The manager's language, for the title (REQ-ATL-004).
	 */
	public function __construct(
		private readonly AnnouncementServiceInterface $announcements,
		private readonly AnnouncementReceiptMapper $receipts,
		private readonly AnnouncementAudience $audience,
		private readonly ReadReceiptPeople $people,
		private readonly ?IFactory $l10nFactory = null,
	) {
	}//end __construct()

	/**
	 * Seen and confirmed for one announcement: one row per person in the
	 * audience, and the figures. Keeps the keys of the earlier read
	 * confirmations report (acknowledgedCount, pending, rows[].status) so
	 * the receipts view reads both.
	 *
	 * @param string $userId The manager.
	 * @param string $uuid   The announcement.
	 *
	 * @return array<string, mixed> The report.
	 *
	 * @throws ForbiddenException When the user does not manage announcements.
	 *
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
	 */
	public function report(string $userId, string $uuid): array {
		$announcement = $this->managed(userId: $userId, uuid: $uuid);
		$rows         = $this->audienceRows(announcement: $announcement);
		$counts       = $this->counts(rows: $rows);
		$pending      = array_values(array_filter($rows, static fn (array $row): bool => $row['status'] === 'pending'));

		return $this->people->withPeople(report: [
			...$this->heading(announcement: $announcement),
			...$counts,
			'remindedAt'         => $announcement->getRemindedAt()?->format(DateTimeInterface::ATOM),
			'canRemind'          => $this->mayRemind(announcement: $announcement),
			'acknowledgedCount'  => $counts['confirmedCount'],
			'pendingCount'       => count($pending),
			'pending'            => array_column($pending, 'userId'),
			'rows'               => $rows,
		], viewerId: $userId);
	}//end report()

	/**
	 * One row per person in the announcement's audience, with their receipt when they have one.
	 *
	 * @param Announcement $announcement The announcement.
	 *
	 * @return list<array<string, mixed>> The rows.
	 *
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
	 */
	private function audienceRows(Announcement $announcement): array {
		$byUser = [];
		foreach ($this->receipts->findByAnnouncement(uuid: (string) $announcement->getUuid()) as $receipt) {
			$byUser[(string) $receipt->getUserId()] = $receipt;
		}

		$rows = [];
		foreach ($this->audience->members(announcement: $announcement) as $member) {
			$rows[] = $this->row(userId: $member, receipt: $byUser[$member] ?? null);
		}

		return $rows;
	}//end audienceRows()

	/**
	 * The report's heading: which announcement, its title in the reader's
	 * language, and whether and by when it must be confirmed.
	 *
	 * @param Announcement $announcement The announcement.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
	 */
	private function heading(Announcement $announcement): array {
		$deadline = $announcement->getConfirmBefore()?->format('Y-m-d');

		return [
			'uuid'                 => (string) $announcement->getUuid(),
			'title'                => AnnouncementTexts::textFor(
				announcement: $announcement,
				field: 'title',
				language: (string)$this->l10nFactory?->findLanguage()
			),
			'requiresConfirmation' => $announcement->getRequiresConfirmation() === 1,
			'deadline'             => $deadline,
			'overdue'              => $deadline !== null && $deadline < (new DateTime('today'))->format('Y-m-d'),
		];
	}//end heading()

	/**
	 * Seen and confirmed counts over the audience rows.
	 *
	 * @param list<array<string, mixed>> $rows The audience rows.
	 *
	 * @return array{audienceCount: int, seenCount: int, notSeenCount: int, confirmedCount: int,
	 *     confirmedViaCheck: int, confirmedViaX: int, notConfirmedCount: int}
	 *
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
	 */
	private function counts(array $rows): array {
		$figures = ['seen' => 0, 'check' => 0, 'x' => 0];
		foreach ($rows as $row) {
			$figures['seen'] += (int) ($row['seenAt'] !== null);
			if ($row['confirmedVia'] !== null) {
				$figures[$row['confirmedVia']]++;
			}
		}

		$audience  = count($rows);
		$confirmed = ($figures['check'] + $figures['x']);

		return [
			'audienceCount'     => $audience,
			'seenCount'         => $figures['seen'],
			'notSeenCount'      => ($audience - $figures['seen']),
			'confirmedCount'    => $confirmed,
			'confirmedViaCheck' => $figures['check'],
			'confirmedViaX'     => $figures['x'],
			'notConfirmedCount' => ($audience - $confirmed),
		];
	}//end counts()

	/**
	 * The seen and confirmed counts of the given announcements, for the
	 * Announcements tab's list (REQ-ANN-008), and with a manager the number
	 * of people each one reaches, so the list reads "151 of 164"
	 * (board LpAnnouncements).
	 *
	 * @param string[] $uuids  The announcements.
	 * @param string   $userId The manager, '' for the counts alone.
	 *
	 * @return array<string, array{seen: int, confirmed: int, audience?: int}> Keyed by uuid; zero for one without receipts.
	 *
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
	 * @spec openspec/changes/archive/2026-11-29-admin-sections-one-pattern/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
	 */
	public function countsFor(array $uuids, string $userId=''): array {
		$stored    = $this->receipts->countsFor(uuids: $uuids);
		$audiences = $this->audiencesFor(uuids: $uuids, userId: $userId);
		$counts    = [];
		foreach ($uuids as $uuid) {
			$counts[$uuid] = $stored[$uuid] ?? ['seen' => 0, 'confirmed' => 0];
			if (array_key_exists(key: $uuid, array: $audiences) === true) {
				$counts[$uuid]['audience'] = $audiences[$uuid];
			}
		}

		return $counts;
	}//end countsFor()

	/**
	 * How many people each of the manager's announcements among `uuids`
	 * reaches, counted once per set of target groups.
	 *
	 * @param string[] $uuids  The announcements.
	 * @param string   $userId The manager, '' for none.
	 *
	 * @return array<string, int> Keyed by uuid.
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-sections-one-pattern/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
	 */
	private function audiencesFor(array $uuids, string $userId): array {
		if ($userId === '' || $uuids === []) {
			return [];
		}

		$wanted    = array_flip($uuids);
		$byGroups  = [];
		$audiences = [];
		foreach ($this->announcements->allFor(userId: $userId) as $announcement) {
			$uuid = (string) $announcement->getUuid();
			if (isset($wanted[$uuid]) === false) {
				continue;
			}

			$groups = $announcement->getTargetGroupList();
			sort($groups);
			$key = implode("\n", $groups);
			if (array_key_exists(key: $key, array: $byGroups) === false) {
				$byGroups[$key] = $this->announcements->reach(groups: $groups);
			}

			$audiences[$uuid] = $byGroups[$key];
		}

		return $audiences;
	}//end audiencesFor()

	/**
	 * The audience members who have not confirmed the announcement.
	 *
	 * @param Announcement $announcement The announcement.
	 *
	 * @return string[] User ids.
	 *
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
	 */
	public function unconfirmed(Announcement $announcement): array {
		$confirmed = [];
		foreach ($this->receipts->findByAnnouncement(uuid: (string) $announcement->getUuid()) as $receipt) {
			if ($receipt->getConfirmedAt() !== null) {
				$confirmed[(string) $receipt->getUserId()] = true;
			}
		}

		return array_values(
			array_filter(
				$this->audience->members(announcement: $announcement),
				static fn (string $member): bool => isset($confirmed[$member]) === false
			)
		);
	}//end unconfirmed()

	/**
	 * The announcement, when the user manages announcements.
	 *
	 * @param string $userId The user.
	 * @param string $uuid   The announcement.
	 *
	 * @return Announcement
	 *
	 * @throws ForbiddenException When the user does not manage announcements.
	 *
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
	 */
	public function managed(string $userId, string $uuid): Announcement {
		if ($this->announcements->isAuthor(userId: $userId) === false) {
			throw new ForbiddenException(message: 'Only an announcements manager may read the receipts');
		}

		return $this->announcements->findFor(userId: $userId, uuid: $uuid);
	}//end managed()

	/**
	 * Whether a reminder may be sent now: none yet, or the last one a day ago or more.
	 *
	 * @param Announcement $announcement The announcement.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
	 */
	public function mayRemind(Announcement $announcement): bool {
		$last = $announcement->getRemindedAt();

		return $last === null || (time() - $last->getTimestamp()) >= self::REMINDER_INTERVAL;
	}//end mayRemind()

	/**
	 * One person's row.
	 *
	 * @param string                   $userId  The person.
	 * @param AnnouncementReceipt|null $receipt Their receipt, if any.
	 *
	 * @return array<string, string|bool|null> userId, status, seen, seenAt, confirmedAt, confirmedVia, acknowledgedAt.
	 */
	private function row(string $userId, ?AnnouncementReceipt $receipt): array {
		$confirmedAt = $receipt?->getConfirmedAt()?->format(DateTimeInterface::ATOM);
		$status      = 'pending';
		if ($confirmedAt !== null) {
			$status = 'acknowledged';
		}

		$seenAt = $receipt?->getSeenAt()?->format(DateTimeInterface::ATOM);
		$via    = null;
		if ($confirmedAt !== null) {
			$via = $receipt?->getConfirmedVia();
		}

		return [
			'userId'         => $userId,
			'status'         => $status,
			'seen'           => $seenAt !== null,
			'seenAt'         => $seenAt,
			'confirmedAt'    => $confirmedAt,
			'confirmedVia'   => $via,
			'acknowledgedAt' => $confirmedAt,
		];
	}//end row()
}//end class

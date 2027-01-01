<?php

/**
 * Writes acknowledgement receipts as objects of the launchpad register.
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/acknowledgements-report-template/proposal.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use DateTimeInterface;
use OCA\LaunchPad\Db\Acknowledgement;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Throwable;

/**
 * The register side of the acknowledgement receipts: one object per confirmation.
 */
class AcknowledgementReceiptStore {

	public const REGISTER = 'launchpad';

	public const SCHEMA = 'acknowledgement_receipt';

	/**
	 * App config key set once the one-off copy of the stored receipts has finished.
	 */
	public const COPIED = 'acknowledgement_receipts_copied';

	private const SERVICE = 'OCA\\OpenRegister\\Service\\ObjectService';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves OpenRegister's object service when it is installed.
	 * @param IAppConfig|null    $config    Tells whether the one-off copy has finished; null when only the copy uses the store.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly ?IAppConfig $config=null,
	) {
	}//end __construct()

	/**
	 * The receipt object for one stored confirmation: its four fields and nothing else.
	 *
	 * @param Acknowledgement $row The stored confirmation.
	 *
	 * @return array{announcementKey: string, contentVersion: int, userId: string, acknowledgedAt: string|null}
	 *
	 * @spec openspec/changes/acknowledgements-report-template/specs/dashboard-acknowledgements/spec.md#req-ack-014
	 */
	public static function receiptOf(Acknowledgement $row): array {
		$moment = $row->getAcknowledgedAt();
		if ($moment instanceof DateTimeInterface) {
			$moment = $moment->format(format: DateTimeInterface::ATOM);
		}

		return [
			'announcementKey' => (string)$row->getAnnouncementKey(),
			'contentVersion'  => (int)$row->getContentVersion(),
			'userId'          => (string)$row->getUserId(),
			'acknowledgedAt'  => $moment,
		];
	}//end receiptOf()

	/**
	 * Write a receipt that was just recorded into the register as well.
	 *
	 * Until the one-off copy has finished, nothing is written here: the copy walks the
	 * table by id and brings the new receipt over itself, so writing it now would store it twice.
	 *
	 * @param Acknowledgement $row The receipt just recorded.
	 *
	 * @return bool True when the receipt was written to the register now.
	 *
	 * @throws RuntimeException When OpenRegister is missing or the save fails.
	 *
	 * @spec openspec/changes/acknowledgements-report-template/specs/dashboard-acknowledgements/spec.md#req-ack-014
	 */
	public function recordNew(Acknowledgement $row): bool {
		if ($this->config === null || $this->config->getValueBool(app: 'launchpad', key: self::COPIED) !== true) {
			return false;
		}

		$this->save(receipt: self::receiptOf(row: $row));
		return true;
	}//end recordNew()

	/**
	 * Save one receipt in the launchpad register, outside any user's rights (a system write).
	 *
	 * @param array<string, mixed> $receipt The receipt object.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When OpenRegister is missing or the save fails.
	 *
	 * @spec openspec/changes/acknowledgements-report-template/specs/dashboard-acknowledgements/spec.md#req-ack-014
	 */
	public function save(array $receipt): void {
		try {
			$service = $this->container->get(self::SERVICE);
		} catch (Throwable $failure) {
			throw new RuntimeException(message: 'Acknowledgement receipts need OpenRegister, which is not available.', previous: $failure);
		}

		try {
			$service->setRegister(register: self::REGISTER)->setSchema(schema: self::SCHEMA)
				->saveObject(object: $receipt, _rbac: false, _multitenancy: false);
		} catch (Throwable $failure) {
			throw new RuntimeException(message: 'An acknowledgement receipt could not be saved.', previous: $failure);
		}
	}//end save()
}//end class

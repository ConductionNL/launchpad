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
use Psr\Container\ContainerInterface;
use RuntimeException;
use Throwable;

/**
 * The register side of the acknowledgement receipts: one object per confirmation.
 */
class AcknowledgementReceiptStore {

	public const REGISTER = 'launchpad';

	public const SCHEMA = 'acknowledgement_receipt';

	private const SERVICE = 'OCA\\OpenRegister\\Service\\ObjectService';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves OpenRegister's object service when it is installed.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The receipt object for one stored confirmation: its four fields and nothing else.
	 *
	 * @param Acknowledgement $row The stored confirmation.
	 *
	 * @return array{announcementKey: string, contentVersion: int, userId: string, acknowledgedAt: string|null}
	 */
	public static function receiptOf(Acknowledgement $row): array {
		$at = $row->getAcknowledgedAt();
		if ($at instanceof DateTimeInterface) {
			$at = $at->format(format: DateTimeInterface::ATOM);
		}

		return [
			'announcementKey' => (string)$row->getAnnouncementKey(),
			'contentVersion'  => (int)$row->getContentVersion(),
			'userId'          => (string)$row->getUserId(),
			'acknowledgedAt'  => $at,
		];
	}//end receiptOf()

	/**
	 * Save one receipt in the launchpad register, outside any user's rights (a system write).
	 *
	 * @param array<string, mixed> $receipt The receipt object.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When OpenRegister is missing or the save fails.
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

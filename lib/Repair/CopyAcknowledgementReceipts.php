<?php

/**
 * Copies the stored read confirmations into the launchpad register, once.
 *
 * @category Repair
 * @package  OCA\LaunchPad\Repair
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

namespace OCA\LaunchPad\Repair;

use OCA\LaunchPad\Db\AcknowledgementMapper;
use OCA\LaunchPad\Service\AcknowledgementReceiptStore;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Each row of launchpad_acknowledgements becomes an acknowledgement_receipt object. Only the four
 * fields of a confirmation are copied. The id of the last copied row is kept after each save, so a
 * run that fails part-way continues after that row on the next upgrade and copies nothing twice.
 */
class CopyAcknowledgementReceipts implements IRepairStep {

	public const DONE = AcknowledgementReceiptStore::COPIED;

	public const CURSOR = 'acknowledgement_receipts_copied_upto';

	/**
	 * Constructor.
	 *
	 * @param AcknowledgementMapper       $receipts The stored confirmations.
	 * @param AcknowledgementReceiptStore $store    The register side.
	 * @param IAppConfig                  $config   Holds the done flag.
	 * @param LoggerInterface             $logger   Logs a failed copy.
	 */
	public function __construct(
		private readonly AcknowledgementMapper $receipts,
		private readonly AcknowledgementReceiptStore $store,
		private readonly IAppConfig $config,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The step's name in the upgrade output.
	 *
	 * @return string The name.
	 */
	#[\Override]
	public function getName(): string {
		return 'Copy the read confirmations into the launchpad register';
	}//end getName()

	/**
	 * Copy every stored confirmation once.
	 *
	 * @param IOutput $output The upgrade output.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AcknowledgementReceiptStore::receiptOf is a pure function over one stored row.
	 *
	 * @spec openspec/changes/acknowledgements-report-template/specs/dashboard-acknowledgements/spec.md#req-ack-014
	 */
	#[\Override]
	public function run(IOutput $output): void {
		if ($this->config->getValueBool(app: 'launchpad', key: self::DONE) === true) {
			return;
		}

		try {
			$copied = 0;
			$upTo   = $this->config->getValueInt(app: 'launchpad', key: self::CURSOR);
			foreach ($this->receipts->findAllReceipts() as $row) {
				if ((int)$row->getId() <= $upTo) {
					continue;
				}

				$this->store->save(receipt: AcknowledgementReceiptStore::receiptOf(row: $row));
				$this->config->setValueInt(app: 'launchpad', key: self::CURSOR, value: (int)$row->getId());
				$copied++;
			}
		} catch (Throwable $e) {
			$this->logger->warning(message: '[CopyAcknowledgementReceipts] the copy stopped: ' . $e->getMessage());
			$output->warning(message: 'The read confirmations were not copied into the register: ' . $e->getMessage());
			return;
		}

		$this->config->setValueBool(app: 'launchpad', key: self::DONE, value: true);
		$output->info(message: sprintf('%d read confirmation(s) copied into the register.', $copied));
	}//end run()
}//end class

<?php

/**
 * Writes the acknowledgement records the report template reads into the register.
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

use OCA\LaunchPad\Db\Acknowledgement;

/**
 * Keeps the register copy of receipts and requests in step with the acknowledgement table.
 *
 * A failed register write never fails the caller: the table row stays the record, and the
 * register copy is written again the next time the receipt or the audience is stored.
 *
 * @spec openspec/changes/acknowledgements-report-template/proposal.md
 */
class AcknowledgementRegisterCopy {

	/**
	 * Constructor.
	 *
	 * @param AcknowledgementRequestStore $requests Keeps the resolved audience of each announcement version.
	 * @param AcknowledgementReceiptStore $receipts Writes each new receipt into the register.
	 */
	public function __construct(
		private readonly AcknowledgementRequestStore $requests,
		private readonly AcknowledgementReceiptStore $receipts,
	) {
	}//end __construct()

	/**
	 * Keep the audience of one announcement version in the register, so the report template can subtract the receipts from it.
	 *
	 * @param AcknowledgementRequestDraft $draft Who must confirm which version, and by when.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/acknowledgements-report-template/proposal.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AcknowledgementRequestStore::requestOf is a pure function over the resolved audience.
	 */
	public function storeRequest(AcknowledgementRequestDraft $draft): void {
		$request = AcknowledgementRequestStore::requestOf(draft: $draft, resolvedAt: gmdate(format: \DATE_ATOM));

		try {
			$this->requests->save(uuid: $request['uuid'], object: $request['object']);
		} catch (\RuntimeException) {
			return;
		}
	}//end storeRequest()

	/**
	 * Write a new receipt into the register as well, so the report template counts it.
	 *
	 * @param Acknowledgement $receipt The receipt just recorded.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/acknowledgements-report-template/specs/dashboard-acknowledgements/spec.md#req-ack-014
	 */
	public function storeReceipt(Acknowledgement $receipt): void {
		try {
			$this->receipts->recordNew(row: $receipt);
		} catch (\RuntimeException) {
			return;
		}
	}//end storeReceipt()
}//end class

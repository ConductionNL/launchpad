<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\Acknowledgement;
use OCA\LaunchPad\Service\AcknowledgementReceiptStore;
use OCA\LaunchPad\Service\AcknowledgementRegisterCopy;
use OCA\LaunchPad\Service\AcknowledgementRequestDraft;
use OCA\LaunchPad\Service\AcknowledgementRequestStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Receipts and resolved audiences reach the register, and a failed write never reaches the caller.
 *
 * @spec openspec/changes/acknowledgements-report-template/proposal.md
 */
#[CoversClass(AcknowledgementRegisterCopy::class)]
#[UsesClass(AcknowledgementRequestDraft::class)]
#[UsesClass(Acknowledgement::class)]
#[UsesClass(\OCA\LaunchPad\Service\AcknowledgementRequestStore::class)]
class AcknowledgementRegisterCopyTest extends TestCase {

	/**
	 * A request is saved under the uuid derived from its key and version, with its audience.
	 *
	 * @return void
	 */
	public function testARequestIsSavedUnderItsDerivedUuid(): void {
		$draft    = new AcknowledgementRequestDraft('policy-2026', 3, ['alice', 'bob'], null);
		$expected = AcknowledgementRequestStore::requestOf(draft: $draft, resolvedAt: 'x')['uuid'];

		$saved    = [];
		$requests = $this->createMock(AcknowledgementRequestStore::class);
		$requests->expects($this->once())->method('save')->willReturnCallback(
			function (string $uuid, array $object) use (&$saved): void {
				$saved = [$uuid, $object];
			}
		);
		$copy = new AcknowledgementRegisterCopy(requests: $requests, receipts: $this->createMock(AcknowledgementReceiptStore::class));

		$copy->storeRequest(draft: $draft);

		$this->assertSame(expected: $expected, actual: $saved[0]);
		$this->assertSame(expected: ['alice', 'bob'], actual: $saved[1]['audience']);
		$this->assertSame(expected: 3, actual: $saved[1]['contentVersion']);
	}//end testARequestIsSavedUnderItsDerivedUuid()

	/**
	 * A failed request save is swallowed.
	 *
	 * @return void
	 */
	public function testAFailedRequestSaveIsIgnored(): void {
		$requests = $this->createMock(AcknowledgementRequestStore::class);
		$requests->expects($this->once())->method('save')->willThrowException(new RuntimeException('register down'));
		$copy = new AcknowledgementRegisterCopy(requests: $requests, receipts: $this->createMock(AcknowledgementReceiptStore::class));

		$copy->storeRequest(draft: new AcknowledgementRequestDraft('policy-2026', 1, [], null));

		$this->addToAssertionCount(1);
	}//end testAFailedRequestSaveIsIgnored()

	/**
	 * A receipt is passed to the receipt store, and a failed write is swallowed.
	 *
	 * @return void
	 */
	public function testAReceiptIsRecordedAndAFailedWriteIsIgnored(): void {
		$row      = new Acknowledgement();
		$receipts = $this->createMock(AcknowledgementReceiptStore::class);
		$receipts->expects($this->once())->method('recordNew')->with($row)->willThrowException(new RuntimeException('register down'));
		$copy = new AcknowledgementRegisterCopy(requests: $this->createMock(AcknowledgementRequestStore::class), receipts: $receipts);

		$copy->storeReceipt(receipt: $row);

		$this->addToAssertionCount(1);
	}//end testAReceiptIsRecordedAndAFailedWriteIsIgnored()
}//end class

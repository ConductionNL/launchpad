<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Repair;

use DateTime;
use OCA\LaunchPad\Db\Acknowledgement;
use OCA\LaunchPad\Db\AcknowledgementMapper;
use OCA\LaunchPad\Repair\CopyAcknowledgementReceipts;
use OCA\LaunchPad\Service\AcknowledgementReceiptStore;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The one-off copy of the read confirmations into the register.
 *
 * @spec openspec/changes/acknowledgements-report-template/proposal.md
 */
#[CoversClass(CopyAcknowledgementReceipts::class)]
#[UsesClass(Acknowledgement::class)]
#[UsesClass(AcknowledgementReceiptStore::class)]
class CopyAcknowledgementReceiptsTest extends TestCase {

	/**
	 * Saved receipts, in order.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * The app config values the step wrote.
	 *
	 * @var array<string, bool|int>
	 */
	private array $config = [];

	/**
	 * A stored confirmation.
	 *
	 * @param int    $id   The row id.
	 * @param string $user The reader.
	 *
	 * @return Acknowledgement The row.
	 */
	private static function row(int $id, string $user): Acknowledgement {
		$row = new Acknowledgement();
		$row->setId($id);
		$row->setAnnouncementKey('policy-2026');
		$row->setContentVersion(2);
		$row->setUserId($user);
		$row->setAcknowledgedAt(new DateTime('2026-12-01T09:30:00+00:00'));

		return $row;
	}//end row()

	/**
	 * The step over the given rows, with a store that fails on the row id given.
	 *
	 * @param list<Acknowledgement> $rows   The stored confirmations.
	 * @param int|null              $failOn A row id whose save fails.
	 * @param list<Acknowledgement>|null $rowsAfterFlag The stored confirmations read after the done flag is set.
	 *
	 * @return CopyAcknowledgementReceipts The step.
	 */
	private function step(array $rows, ?int $failOn = null, ?array $rowsAfterFlag = null): CopyAcknowledgementReceipts {
		$mapper = $this->createMock(AcknowledgementMapper::class);
		$mapper->method('findAllReceipts')->willReturnOnConsecutiveCalls($rows, $rowsAfterFlag ?? $rows);

		$store = $this->createMock(AcknowledgementReceiptStore::class);
		$store->method('save')->willReturnCallback(function (array $receipt) use ($failOn): void {
			if ($failOn !== null && $receipt['userId'] === 'user-' . $failOn) {
				throw new RuntimeException('register down');
			}

			$this->saved[] = $receipt;
		});

		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueBool')->willReturnCallback(fn (string $app, string $key): bool => (bool)($this->config[$key] ?? false));
		$config->method('getValueInt')->willReturnCallback(fn (string $app, string $key): int => (int)($this->config[$key] ?? 0));
		$config->method('setValueBool')->willReturnCallback(function (string $app, string $key, bool $value): bool {
			$this->config[$key] = $value;
			return true;
		});
		$config->method('setValueInt')->willReturnCallback(function (string $app, string $key, int $value): bool {
			$this->config[$key] = $value;
			return true;
		});

		return new CopyAcknowledgementReceipts($mapper, $store, $config, $this->createMock(LoggerInterface::class));
	}//end step()

	/**
	 * Every row becomes a receipt with its four fields only, and the step is marked done.
	 *
	 * @return void
	 */
	public function testEveryRowBecomesAReceiptWithItsFourFields(): void {
		$this->step([self::row(1, 'user-1'), self::row(2, 'user-2')])->run($this->createMock(IOutput::class));

		$this->assertSame(
			[
				'announcementKey' => 'policy-2026',
				'contentVersion'  => 2,
				'userId'          => 'user-1',
				'acknowledgedAt'  => '2026-12-01T09:30:00+00:00',
			],
			$this->saved[0]
		);
		$this->assertSame(['user-1', 'user-2'], array_column($this->saved, 'userId'));
		$this->assertTrue($this->config[CopyAcknowledgementReceipts::DONE]);
	}//end testEveryRowBecomesAReceiptWithItsFourFields()

	/**
	 * A finished copy does not run again.
	 *
	 * @return void
	 */
	public function testAFinishedCopyDoesNotRunAgain(): void {
		$this->config[CopyAcknowledgementReceipts::DONE] = true;

		$this->step([self::row(1, 'user-1')])->run($this->createMock(IOutput::class));

		$this->assertSame([], $this->saved);
	}//end testAFinishedCopyDoesNotRunAgain()

	/**
	 * A copy that stops part-way continues after the last saved row and copies nothing twice.
	 *
	 * @return void
	 */
	public function testAStoppedCopyContinuesWithoutDuplicates(): void {
		$rows = [self::row(1, 'user-1'), self::row(2, 'user-2'), self::row(3, 'user-3')];

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning');
		$this->step($rows, failOn: 2)->run($output);

		$this->assertSame(['user-1'], array_column($this->saved, 'userId'));
		$this->assertSame(1, $this->config[CopyAcknowledgementReceipts::CURSOR]);
		$this->assertArrayNotHasKey(CopyAcknowledgementReceipts::DONE, $this->config);

		$this->step($rows)->run($this->createMock(IOutput::class));

		$this->assertSame(['user-1', 'user-2', 'user-3'], array_column($this->saved, 'userId'));
		$this->assertTrue($this->config[CopyAcknowledgementReceipts::DONE]);
	}//end testAStoppedCopyContinuesWithoutDuplicates()

	/**
	 * A confirmation recorded after the first read but before the done flag is copied by the pass after the flag.
	 *
	 * @return void
	 */
	public function testAConfirmationRecordedDuringTheCopyIsNotLost(): void {
		$first = [self::row(1, 'user-1')];
		$later = [self::row(1, 'user-1'), self::row(2, 'user-2')];

		$this->step($first, rowsAfterFlag: $later)->run($this->createMock(IOutput::class));

		$this->assertSame(['user-1', 'user-2'], array_column($this->saved, 'userId'));
		$this->assertSame(2, $this->config[CopyAcknowledgementReceipts::CURSOR]);
		$this->assertTrue($this->config[CopyAcknowledgementReceipts::DONE]);
	}//end testAConfirmationRecordedDuringTheCopyIsNotLost()
}//end class

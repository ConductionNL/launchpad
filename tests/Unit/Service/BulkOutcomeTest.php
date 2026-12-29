<?php

/**
 * BulkOutcomeTest
 *
 * Unit tests for BulkOutcome: the per-dashboard outcome shapes of a bulk
 * operation and the tally that sums them.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard-bulk-operations/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\BulkOperationService;
use OCA\LaunchPad\Service\BulkOutcome;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Pins the outcome shapes and the sums of a bulk operation.
 */
#[CoversClass(\OCA\LaunchPad\Service\BulkOutcome::class)]
class BulkOutcomeTest extends TestCase {

	/**
	 * A counted outcome carries the count under the operation's own key.
	 *
	 * @return void
	 */
	public function testCountedUsesTheOperationsCountKey(): void {
		$this->assertSame(
			['moved' => 1, 'skipped' => 0, 'error' => null],
			(new BulkOutcome('moved'))->counted(1)
		);
	}

	/**
	 * A skipped outcome counts nothing, skips one and carries the error.
	 *
	 * @return void
	 */
	public function testSkippedCountsNothingAndKeepsTheError(): void {
		$outcome = new BulkOutcome('deleted');
		$error = $outcome->uuidError('d-1', 'not_found');
		$this->assertSame(
			['deleted' => 0, 'skipped' => 1, 'error' => ['uuid' => 'd-1', 'reason' => 'not_found']],
			$outcome->skipped($error)
		);
	}

	/**
	 * A failed outcome neither counts nor skips, and carries the error.
	 *
	 * @return void
	 */
	public function testFailedNeitherCountsNorSkips(): void {
		$outcome = new BulkOutcome('updated');
		$error = $outcome->uuidError('d-2', 'forbidden');
		$this->assertSame(['updated' => 0, 'skipped' => 0, 'error' => $error], $outcome->failed($error));
	}

	/**
	 * A write failure is reported with the transaction reason and the message.
	 *
	 * @return void
	 */
	public function testTransactionErrorNamesTheReasonAndTheMessage(): void {
		$this->assertSame(
			[
				'uuid' => 'd-3',
				'reason' => BulkOperationService::REASON_TRANSACTION_FAILED,
				'detail' => 'deadlock',
			],
			(new BulkOutcome('moved'))->transactionError('d-3', new RuntimeException('deadlock'))
		);
	}

	/**
	 * The tally sums counts and skips and collects only the outcomes that have an error.
	 *
	 * @return void
	 */
	public function testTallySumsCountsAndSkipsAndCollectsErrors(): void {
		$outcome = new BulkOutcome('deleted');
		$error = $outcome->uuidError('d-9', 'not_found');
		[$count, $skipped, $errors] = $outcome->tally([
			$outcome->counted(1),
			$outcome->counted(1),
			$outcome->skipped($error),
			$outcome->failed($outcome->uuidError('d-8', 'forbidden')),
		]);
		$this->assertSame(2, $count);
		$this->assertSame(1, $skipped);
		$this->assertSame([$error, ['uuid' => 'd-8', 'reason' => 'forbidden']], $errors);
	}

	/**
	 * An empty batch tallies to zeros and no errors.
	 *
	 * @return void
	 */
	public function testTallyOfAnEmptyBatchIsZero(): void {
		$this->assertSame([0, 0, []], (new BulkOutcome('moved'))->tally([]));
	}
}//end class

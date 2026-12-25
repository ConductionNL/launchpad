<?php

/**
 * RetryAttempt and StorageReportRefusedException value test
 *
 * Pins what the two value objects carry: an attempt's outcome, moment,
 * policy, error and jitter source; a storage-report refusal's message and
 * HTTP status, 403 unless told otherwise.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use DateTimeImmutable;
use OCA\LaunchPad\Service\RetryAttempt;
use OCA\LaunchPad\Service\StorageReport\StorageReportRefusedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Service\RetryAttempt::class)]
#[CoversClass(\OCA\LaunchPad\Service\StorageReport\StorageReportRefusedException::class)]
class RetryAttemptAndRefusalTest extends TestCase {

	public function testAnAttemptCarriesWhatHappened(): void {
		$now    = new DateTimeImmutable('2026-11-16T09:00:00+01:00');
		$random = static fn (int $min, int $max): int => $min;

		$failed = new RetryAttempt(succeeded: false, now: $now, policy: ['maxAttempts' => 5], error: 'HTTP 503', random: $random);
		$ok     = new RetryAttempt(succeeded: true, now: $now, policy: []);

		$this->assertFalse($failed->succeeded);
		$this->assertSame(expected: $now, actual: $failed->now);
		$this->assertSame(expected: ['maxAttempts' => 5], actual: $failed->policy);
		$this->assertSame(expected: 'HTTP 503', actual: $failed->error);
		$this->assertSame(expected: $random, actual: $failed->random);
		$this->assertTrue($ok->succeeded);
		$this->assertNull($ok->error);
		$this->assertNull($ok->random);
	}//end testAnAttemptCarriesWhatHappened()

	public function testARefusalCarriesItsMessageAndStatus(): void {
		$forbidden = new StorageReportRefusedException(message: 'Only administrators see the storage report');
		$missing   = new StorageReportRefusedException(message: 'No such dashboard', statusCode: 404);

		$this->assertSame(expected: 'Only administrators see the storage report', actual: $forbidden->getMessage());
		$this->assertSame(expected: 403, actual: $forbidden->statusCode);
		$this->assertSame(expected: 404, actual: $missing->statusCode);
	}//end testARefusalCarriesItsMessageAndStatus()
}//end class

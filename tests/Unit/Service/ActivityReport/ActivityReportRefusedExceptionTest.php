<?php

/**
 * ActivityReportRefusedException Test
 *
 * REQ-DWMS-005: a refusal names its HTTP status, and only the disabled refusal says reporting is off.
 *
 * @category  Test
 * @package   Unit\Service\ActivityReport
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/specs/dashboards-and-who-may-see-them/spec.md
 */

declare(strict_types=1);

namespace Unit\Service\ActivityReport;

use OCA\LaunchPad\Service\ActivityReport\ActivityReportDisabledException;
use OCA\LaunchPad\Service\ActivityReport\ActivityReportRefusedException;
use PHPUnit\Framework\TestCase;

/**
 * The two refusals an activity report can answer with.
 */
class ActivityReportRefusedExceptionTest extends TestCase {

	/**
	 * A plain refusal carries its sentence, answers 403 by default and does not say reporting is off.
	 *
	 * @return void
	 */
	public function testAPlainRefusalIsNotTheDisabledOne(): void {
		$refused = new ActivityReportRefusedException(message: 'No.');

		$this->assertSame('No.', $refused->getMessage());
		$this->assertSame(403, $refused->statusCode);
		$this->assertFalse($refused->isDisabled());
	}//end testAPlainRefusalIsNotTheDisabledOne()

	/**
	 * A refusal can carry another status, such as 400 for a bad period.
	 *
	 * @return void
	 */
	public function testARefusalKeepsTheStatusItWasGiven(): void {
		$refused = new ActivityReportRefusedException(message: 'Bad period.', statusCode: 400);

		$this->assertSame(400, $refused->statusCode);
	}//end testARefusalKeepsTheStatusItWasGiven()

	/**
	 * The disabled refusal is still a refusal, and it says reporting is off.
	 *
	 * @return void
	 */
	public function testTheDisabledRefusalSaysReportingIsOff(): void {
		$refused = new ActivityReportDisabledException(message: 'Off.', statusCode: 403);

		$this->assertInstanceOf(ActivityReportRefusedException::class, $refused);
		$this->assertTrue($refused->isDisabled());
		$this->assertSame('Off.', $refused->getMessage());
	}//end testTheDisabledRefusalSaysReportingIsOff()
}//end class

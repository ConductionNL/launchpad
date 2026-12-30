<?php

/**
 * StatusReportSubjectTest
 *
 * How the input of a status report is normalised into the body of work it describes.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service\StatusReport
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service\StatusReport;

use OCA\LaunchPad\Service\StatusReport\StatusReportRefusedException;
use OCA\LaunchPad\Service\StatusReport\StatusReportService;
use OCA\LaunchPad\Service\StatusReport\StatusReportSubject;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The subject trait, reached through the service that uses it.
 */
#[CoversTrait(StatusReportSubject::class)]
#[UsesClass(StatusReportService::class)]
#[UsesClass(StatusReportRefusedException::class)]
final class StatusReportSubjectTest extends TestCase {

	/**
	 * Input missing the register or the schema, or holding only blanks for them.
	 *
	 * @return array<string, array{array<string, mixed>}>
	 */
	public static function incompleteInput(): array {
		return [
			'nothing at all' => [[]],
			'no schema' => [['register' => 'projects']],
			'no register' => [['schema' => 'task']],
			'blank register' => [['register' => '   ', 'schema' => 'task']],
			'blank schema' => [['register' => 'projects', 'schema' => "\t"]],
		];
	}//end incompleteInput()

	/**
	 * A body of work without a register and a schema is refused.
	 *
	 * @param array<string, mixed> $input The input.
	 *
	 * @return void
	 */
	#[DataProvider('incompleteInput')]
	public function testARegisterAndASchemaAreRequired(array $input): void {
		$this->expectException(exception: StatusReportRefusedException::class);
		$this->expectExceptionMessage(message: 'needs the register and the schema');

		StatusReportService::subject(input: $input);
	}//end testARegisterAndASchemaAreRequired()

	/**
	 * Only the register and the schema given: every other part takes its default.
	 *
	 * @return void
	 */
	public function testTheDefaultsFillEverythingElse(): void {
		$subject = StatusReportService::subject(input: ['register' => 'projects', 'schema' => 'task']);

		$this->assertSame(
			expected: [
				'register'       => 'projects',
				'schema'         => 'task',
				'title'          => '',
				'deadline'       => null,
				'filters'        => [],
				'statusProperty' => 'status',
				'closedValues'   => StatusReportService::CLOSED_VALUES,
				'dueProperty'    => 'deadline',
			],
			actual: $subject
		);
	}//end testTheDefaultsFillEverythingElse()

	/**
	 * Given values are trimmed and kept; blank closed values drop out, and a non-array filter set becomes empty.
	 *
	 * @return void
	 */
	public function testGivenValuesAreTrimmedAndKept(): void {
		$subject = StatusReportService::subject(
			input: [
				'register'       => ' projects ',
				'schema'         => ' task ',
				'title'          => '  Programme  ',
				'deadline'       => '2026-12-15',
				'filters'        => ['owner' => 'anna'],
				'statusProperty' => ' state ',
				'closedValues'   => ['shipped', '  ', '', 'cancelled'],
				'dueProperty'    => ' due ',
			]
		);

		$this->assertSame(expected: 'projects', actual: $subject['register']);
		$this->assertSame(expected: 'task', actual: $subject['schema']);
		$this->assertSame(expected: 'Programme', actual: $subject['title']);
		$this->assertSame(expected: '2026-12-15', actual: $subject['deadline']);
		$this->assertSame(expected: ['owner' => 'anna'], actual: $subject['filters']);
		$this->assertSame(expected: 'state', actual: $subject['statusProperty']);
		$this->assertSame(expected: ['shipped', 'cancelled'], actual: $subject['closedValues']);
		$this->assertSame(expected: 'due', actual: $subject['dueProperty']);

		$notAList = StatusReportService::subject(input: ['register' => 'r', 'schema' => 's', 'filters' => 'owner=anna']);
		$this->assertSame(expected: [], actual: $notAList['filters']);
	}//end testGivenValuesAreTrimmedAndKept()

	/**
	 * A closed-value list of only blanks falls back to the default list; a blank deadline means none.
	 *
	 * @return void
	 */
	public function testBlankClosedValuesAndABlankDeadlineFallBack(): void {
		$subject = StatusReportService::subject(
			input: ['register' => 'r', 'schema' => 's', 'closedValues' => [' ', ''], 'deadline' => '  ']
		);

		$this->assertSame(expected: StatusReportService::CLOSED_VALUES, actual: $subject['closedValues']);
		$this->assertNull(actual: $subject['deadline']);
	}//end testBlankClosedValuesAndABlankDeadlineFallBack()

	/**
	 * A deadline that is not a day is refused.
	 *
	 * @return void
	 */
	public function testADeadlineThatIsNotADayIsRefused(): void {
		$this->expectException(exception: StatusReportRefusedException::class);
		$this->expectExceptionMessage(message: 'The deadline must be a day');

		StatusReportService::subject(input: ['register' => 'r', 'schema' => 's', 'deadline' => 'next friday']);
	}//end testADeadlineThatIsNotADayIsRefused()
}//end class

<?php

/**
 * DashboardImportChecks unit tests (REQ-EXIM-004, REQ-EXIM-006).
 *
 * @category  Test
 * @package   Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard-export-import/spec.md
 */


declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\MetadataField;
use OCA\LaunchPad\Db\MetadataFieldMapper;
use OCA\LaunchPad\Db\MetadataValueMapper;
use OCA\LaunchPad\Service\DashboardImportChecks;
use OCA\LaunchPad\Service\ImportService;
use OCA\LaunchPad\Service\MetadataFieldImport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Which dashboards of an archive are skipped, and how the error reads.
 */
#[CoversClass(DashboardImportChecks::class)]
#[UsesClass(\OCA\LaunchPad\Db\MetadataField::class)]
#[UsesClass(\OCA\LaunchPad\Service\MetadataFieldImport::class)]
class DashboardImportChecksTest extends TestCase {

	/**
	 * The checks under test.
	 *
	 * @param MetadataFieldImport|null $fields   The field matcher.
	 * @param LoggerInterface|null     $logger   The logger.
	 *
	 * @return DashboardImportChecks
	 */
	private function checks(?MetadataFieldImport $fields=null, ?LoggerInterface $logger=null): DashboardImportChecks {
		return new DashboardImportChecks($fields, $logger ?? $this->createMock(LoggerInterface::class));
	}//end checks()

	/**
	 * A payload with a uuid, a name and widgets can be imported.
	 *
	 * @return void
	 */
	public function testACompletePayloadIsNotSkipped(): void {
		$this->assertNull($this->checks()->skipReason(['uuid' => 'u1', 'name' => 'Home', 'widgets' => []]));
	}//end testACompletePayloadIsNotSkipped()

	/**
	 * The first missing required field is named in the error.
	 *
	 * @return void
	 */
	public function testAMissingFieldIsNamed(): void {
		$error = $this->checks()->skipReason(['uuid' => 'u1', 'widgets' => []]);

		$this->assertSame(ImportService::ERR_INVALID_DASHBOARD, $error['type']);
		$this->assertSame('u1', $error['uuid']);
		$this->assertSame('Missing required field: name', $error['message']);
	}//end testAMissingFieldIsNamed()

	/**
	 * A corrupt entry is reported by its file name, which is its exported uuid.
	 *
	 * @return void
	 */
	public function testACorruptEntryIsReportedByItsFileName(): void {
		$error = $this->checks()->skipReason(['__corrupt__' => true, '__entry__' => 'dashboards/abc-123.json']);

		$this->assertSame('abc-123', $error['uuid']);
		$this->assertSame('dashboards/abc-123.json', $error['entry']);
		$this->assertSame('dashboards/abc-123.json is not valid JSON', $error['message']);
	}//end testACorruptEntryIsReportedByItsFileName()

	/**
	 * An error names the uuid the archive used, not the one a remap minted.
	 *
	 * @return void
	 */
	public function testTheSourceUuidIsReportedAfterARemap(): void {
		$checks = $this->checks();

		$this->assertSame('old', $checks->reportableUuid(['uuid' => 'new', DashboardImportChecks::KEY_SOURCE_UUID => 'old']));
		$this->assertSame('new', $checks->reportableUuid(['uuid' => 'new']));
		$this->assertSame('', $checks->reportableUuid([]));
	}//end testTheSourceUuidIsReportedAfterARemap()

	/**
	 * The metadata field assignments of a payload are a list, empty when malformed.
	 *
	 * @return void
	 */
	public function testAssignmentsAreAListOrEmpty(): void {
		$checks = $this->checks();

		$this->assertSame([['k' => 1]], $checks->assignmentsOf(['metadataFieldAssignments' => ['x' => ['k' => 1]]]));
		$this->assertSame([], $checks->assignmentsOf(['metadataFieldAssignments' => 'nope']));
		$this->assertSame([], $checks->assignmentsOf([]));
	}//end testAssignmentsAreAListOrEmpty()

	/**
	 * A field that exists here with another type skips the dashboard, naming both types.
	 *
	 * @return void
	 */
	public function testAFieldTypeMismatchSkipsTheDashboard(): void {
		$local = new MetadataField();
		$local->setType('text');
		$fieldMapper = $this->createMock(MetadataFieldMapper::class);
		$fieldMapper->method('findByKey')->willReturn($local);
		$fields = new MetadataFieldImport(fieldMapper: $fieldMapper, valueMapper: $this->createMock(MetadataValueMapper::class));

		$error = $this->checks($fields)->skipReason(['uuid' => 'u1', 'name' => 'Home', 'widgets' => [], 'metadataFieldAssignments' => [['fieldKey' => 'owner', 'type' => 'number']]]);

		$this->assertSame(ImportService::ERR_FIELD_TYPE_MISMATCH, $error['type']);
		$this->assertSame('owner', $error['fieldKey']);
		$this->assertSame('Metadata field "owner" exists here as type "text" but the archive requires type "number"', $error['message']);
	}//end testAFieldTypeMismatchSkipsTheDashboard()

	/**
	 * A failed insert is worded with the cause and logged as a skip.
	 *
	 * @return void
	 */
	public function testAFailedInsertIsWordedAndLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('Skipped dashboard during import');

		$error = $this->checks(null, $logger)->failedDashboardError(['uuid' => 'u1'], new \RuntimeException('duplicate key'));

		$this->assertSame(ImportService::ERR_INVALID_DASHBOARD, $error['type']);
		$this->assertSame('u1', $error['uuid']);
		$this->assertSame('Failed to import dashboard: duplicate key', $error['message']);
	}//end testAFailedInsertIsWordedAndLogged()
}//end class

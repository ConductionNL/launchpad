<?php

/**
 * ImportedDashboardWriter unit tests (REQ-EXIM-011).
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

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\DashboardImportChecks;
use OCA\LaunchPad\Service\DashboardImportRun;
use OCA\LaunchPad\Service\ImportedDashboardInserter;
use OCA\LaunchPad\Service\ImportedDashboardWriter;
use OCA\LaunchPad\Service\TitlePlacementService;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * One transaction per dashboard of an import batch.
 */
#[CoversClass(ImportedDashboardWriter::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardHierarchies::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardImportChecks::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardImportRun::class)]
#[UsesClass(\OCA\LaunchPad\Service\ImportOwnership::class)]
#[UsesClass(\OCA\LaunchPad\Service\ImportedDashboardBuilder::class)]
#[UsesClass(\OCA\LaunchPad\Service\ImportedDashboardInserter::class)]
class ImportedDashboardWriterTest extends TestCase {

	/**
	 * The transaction calls, in order.
	 *
	 * @var list<string>
	 */
	private array $calls = [];

	/**
	 * A writer whose dashboard insert fails for the dashboard named "bad".
	 *
	 * @return ImportedDashboardWriter
	 */
	private function writer(): ImportedDashboardWriter {
		$dashboards = $this->createMock(DashboardMapper::class);
		$nextId     = 1;
		$dashboards->method('insert')->willReturnCallback(
			static function (Dashboard $dashboard) use (&$nextId): Dashboard {
				if ($dashboard->getName() === 'bad') {
					throw new RuntimeException('insert failed');
				}

				$dashboard->setId($nextId++);
				return $dashboard;
			}
		);

		$db = $this->createMock(IDBConnection::class);
		foreach (['beginTransaction', 'commit', 'rollBack'] as $method) {
			$db->method($method)->willReturnCallback(
				function () use ($method): bool {
					$this->calls[] = $method;
					return true;
				}
			);
		}

		return new ImportedDashboardWriter(
			$dashboards,
			$this->createMock(WidgetPlacementMapper::class),
			$db,
			$this->createMock(LoggerInterface::class)
		);
	}//end writer()

	/**
	 * A failing dashboard is rolled back and skipped, and the next one still commits.
	 *
	 * @return void
	 */
	public function testAFailingDashboardIsRolledBackAndTheNextOneCommits(): void {
		$run = new DashboardImportRun(currentUserId: 'admin', preserveUuids: true);

		$summary = $this->writer()->importBatch([
			['uuid' => 'u-bad', 'name' => 'bad', 'widgets' => []],
			['uuid' => 'u-ok', 'name' => 'ok', 'widgets' => []],
		], $run);

		$this->assertSame(['beginTransaction', 'rollBack', 'beginTransaction', 'commit'], $this->calls);
		$this->assertSame(1, $summary['importedDashboardCount']);
		$this->assertSame(1, $summary['skippedDashboardCount']);
		$this->assertSame('u-bad', $summary['errors'][0]['uuid']);
		$this->assertSame('Failed to import dashboard: insert failed', $summary['errors'][0]['message']);
		$this->assertSame('u-ok', $summary['dashboards'][0]['sourceUuid']);
	}//end testAFailingDashboardIsRolledBackAndTheNextOneCommits()

	/**
	 * A payload that fails validation never opens a transaction.
	 *
	 * @return void
	 */
	public function testAnInvalidPayloadOpensNoTransaction(): void {
		$run = new DashboardImportRun(currentUserId: 'admin', preserveUuids: true);

		$summary = $this->writer()->importBatch([['uuid' => 'u1', 'widgets' => []]], $run);

		$this->assertSame([], $this->calls);
		$this->assertSame(0, $summary['importedDashboardCount']);
		$this->assertSame('Missing required field: name', $summary['errors'][0]['message']);
	}//end testAnInvalidPayloadOpensNoTransaction()

	/**
	 * skipReason answers the same refusal the batch records.
	 *
	 * @return void
	 */
	public function testSkipReasonNamesWhyADashboardIsRefused(): void {
		$writer = $this->writer();

		$this->assertNull($writer->skipReason(['uuid' => 'u1', 'name' => 'ok', 'widgets' => []]));
		$this->assertSame('Missing required field: widgets', $writer->skipReason(['uuid' => 'u1', 'name' => 'ok'])['message']);
	}//end testSkipReasonNamesWhyADashboardIsRefused()
}//end class

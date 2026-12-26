<?php

/**
 * TabularWriterTest
 *
 * CSV and XLSX of scheduled exports (REQ-SCH-003): headers and rows,
 * delimiter options, and a workbook with a cover sheet plus one sheet per
 * widget.
 *
 * @category  Test
 * @package   Unit\Service\ScheduledExport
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

namespace Unit\Service\ScheduledExport;

use OCA\LaunchPad\Service\ScheduledExport\RenderException;
use OCA\LaunchPad\Service\ScheduledExport\TabularWriter;
use OCA\LaunchPad\Tests\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 *
 * @spec openspec/changes/scheduled-exports/tasks.md#task-22
 */
#[CoversClass(\OCA\LaunchPad\Service\ScheduledExport\TabularWriter::class)]
class TabularWriterTest extends TestCase {

	private const CHART = ['title' => 'Bezwaren per maand', 'headers' => ['maand', 'aantal'], 'rows' => [['jan', 12], ['feb', 9]]];

	/**
	 * One table: headers then rows, no title line.
	 *
	 * @return void
	 */
	public function testCsvOfOneTableHasHeadersAndRows(): void {
		$this->assertSame("maand,aantal\njan,12\nfeb,9\n", (new TabularWriter())->csv(tables: [self::CHART]));
	}//end testCsvOfOneTableHasHeadersAndRows()

	/**
	 * Two tables: each block titled, a blank line between; the delimiter and quote options apply.
	 *
	 * @return void
	 */
	public function testCsvOfTwoTablesWithOptions(): void {
		$other = ['title' => 'Status', 'headers' => ['naam', 'open'], 'rows' => [['a;b', true]]];
		$csv   = (new TabularWriter())->csv(tables: [self::CHART, $other], options: ['delimiter' => ';', 'quoteChar' => "'"]);

		$this->assertSame("'Bezwaren per maand'\nmaand;aantal\njan;12\nfeb;9\n\nStatus\nnaam;open\n'a;b';true\n", $csv);
	}//end testCsvOfTwoTablesWithOptions()

	/**
	 * The workbook has a cover sheet and one sheet per widget, named after it, with the cells.
	 *
	 * @return void
	 */
	public function testXlsxHasCoverAndOneSheetPerWidget(): void {
		$widgets = [];
		for ($i = 1; $i <= 5; $i++) {
			$widgets[] = ['title' => 'Widget ' . $i, 'headers' => ['k'], 'rows' => [[$i]]];
		}

		$widgets[4]['title'] = 'Widget 1';
		$sheets = $this->sheets(bytes: (new TabularWriter())->xlsx(tables: $widgets, cover: ['name' => 'CBS & co', 'runAt' => '2026-12-01T08:00:00+01:00', 'sheetPerWidget' => true]));

		$this->assertSame(['Cover', 'Widget 1', 'Widget 2', 'Widget 3', 'Widget 4', 'Widget 1 2'], array_keys($sheets));
		$this->assertStringContainsString('<t xml:space="preserve">CBS &amp; co</t>', $sheets['Cover']);
		$this->assertStringContainsString('2026-12-01T08:00:00+01:00', $sheets['Cover']);
		$this->assertStringContainsString('<c r="A2"><v>3</v></c>', $sheets['Widget 3']);
	}//end testXlsxHasCoverAndOneSheetPerWidget()

	/**
	 * Without sheetPerWidget every table lands on one Data sheet.
	 *
	 * @return void
	 */
	public function testXlsxWithoutSheetPerWidgetHasOneDataSheet(): void {
		$sheets = $this->sheets(bytes: (new TabularWriter())->xlsx(tables: [self::CHART], cover: ['name' => 'x', 'runAt' => 't', 'sheetPerWidget' => false]));

		$this->assertSame(['Cover', 'Data'], array_keys($sheets));
		$this->assertStringContainsString('Bezwaren per maand', $sheets['Data']);
		$this->assertStringContainsString('<c r="B4"><v>9</v></c>', $sheets['Data']);
	}//end testXlsxWithoutSheetPerWidgetHasOneDataSheet()

	/**
	 * False is written as `false`, a list or object as its JSON.
	 *
	 * @return void
	 */
	public function testCsvWritesFalseAndStructuredCells(): void {
		$table = ['title' => 'Mix', 'headers' => ['a', 'b', 'c'], 'rows' => [[false, ['x', 1], null]]];

		$this->assertSame("a,b,c\nfalse,\"[\"\"x\"\",1]\",\n", (new TabularWriter())->csv(tables: [$table]));
	}//end testCsvWritesFalseAndStructuredCells()

	/**
	 * A title made only of characters a sheet name cannot hold becomes `Sheet`.
	 *
	 * @return void
	 */
	public function testAnUnusableTitleBecomesSheet(): void {
		$tables = [
			['title' => '[*:?]', 'headers' => ['k'], 'rows' => [[1]]],
			['title' => ' / ', 'headers' => ['k'], 'rows' => [[2]]],
		];
		$sheets = $this->sheets(bytes: (new TabularWriter())->xlsx(tables: $tables, cover: ['name' => 'x', 'runAt' => 't', 'sheetPerWidget' => true]));

		$this->assertSame(['Cover', 'Sheet', 'Sheet 2'], array_keys($sheets));
	}//end testAnUnusableTitleBecomesSheet()

	/**
	 * Every sheet gets its own content-type override, workbook entry and relationship.
	 *
	 * @return void
	 */
	public function testThePackageDeclaresEverySheet(): void {
		$tables = [
			['title' => 'A', 'headers' => ['k'], 'rows' => [[1]]],
			['title' => 'B', 'headers' => ['k'], 'rows' => [[2]]],
		];
		$bytes  = (new TabularWriter())->xlsx(tables: $tables, cover: ['name' => 'x', 'runAt' => 't', 'sheetPerWidget' => true]);
		$path   = tempnam(sys_get_temp_dir(), 'lpt');
		file_put_contents($path, $bytes);
		$zip = new ZipArchive();
		$this->assertTrue($zip->open($path));
		$types = (string)$zip->getFromName('[Content_Types].xml');
		$book  = (string)$zip->getFromName('xl/workbook.xml');
		$rels  = (string)$zip->getFromName('xl/_rels/workbook.xml.rels');
		$root  = (string)$zip->getFromName('_rels/.rels');
		$zip->close();
		unlink($path);

		foreach ([1, 2, 3] as $n) {
			$this->assertStringContainsString('<Override PartName="/xl/worksheets/sheet' . $n . '.xml"', $types);
			$this->assertStringContainsString('sheetId="' . $n . '" r:id="rId' . $n . '"/>', $book);
			$this->assertStringContainsString('<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>', $rels);
		}

		$this->assertStringNotContainsString('sheet4.xml', $types);
		$this->assertStringContainsString('Target="xl/workbook.xml"', $root);
		$this->assertStringStartsWith('<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types', $types);
	}//end testThePackageDeclaresEverySheet()

	/**
	 * The sheets of a workbook by name.
	 *
	 * @param string $bytes The workbook.
	 *
	 * @return array<string, string> Sheet name to its XML.
	 */
	private function sheets(string $bytes): array {
		$path = tempnam(sys_get_temp_dir(), 'lpt');
		file_put_contents($path, $bytes);
		$zip = new ZipArchive();
		$this->assertTrue($zip->open($path));
		preg_match_all('/<sheet name="([^"]+)" sheetId="(\d+)"/', (string)$zip->getFromName('xl/workbook.xml'), $m, PREG_SET_ORDER);
		$this->assertNotFalse($zip->getFromName('[Content_Types].xml'));

		$sheets = [];
		foreach ($m as [$all, $name, $id]) {
			$sheets[html_entity_decode($name)] = (string)$zip->getFromName('xl/worksheets/sheet' . $id . '.xml');
		}

		$zip->close();
		unlink($path);
		return $sheets;
	}//end sheets()

	/**
	 * A workbook whose temporary file cannot be allocated is refused with the reason.
	 *
	 * @return void
	 */
	public function testAWorkbookWithoutATemporaryFileIsRefused(): void {
		FunctionShadow::override(name: 'tempnam', override: static fn (): bool => false);
		$this->expectException(RenderException::class);
		$this->expectExceptionMessage('The workbook could not be written');

		try {
			(new TabularWriter())->xlsx(tables: [self::CHART], cover: ['name' => 'x', 'runAt' => 't', 'sheetPerWidget' => false]);
		} finally {
			FunctionShadow::reset();
		}
	}//end testAWorkbookWithoutATemporaryFileIsRefused()
}//end class

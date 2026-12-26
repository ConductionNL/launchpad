<?php

/**
 * SubjectTablesTest
 *
 * The tables behind a subject (REQ-SCH-003/004), read from LaunchPad's own
 * dashboards and widget placements: one per visible widget, from a text
 * widget's table or the rows its content carries; a widget subject by its
 * placement id; the creator must be able to see the subject; filter context
 * applied, and an unknown filter field refused.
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

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\PermissionService;
use OCA\LaunchPad\Service\ScheduledExport\InvalidFilterContextException;
use OCA\LaunchPad\Service\ScheduledExport\RenderException;
use OCA\LaunchPad\Service\ScheduledExport\SubjectTables;
use OCA\LaunchPad\Service\ScheduledExport\TabularWriter;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 *
 * @spec openspec/changes/scheduled-exports/tasks.md#task-22
 */
#[CoversClass(\OCA\LaunchPad\Service\ScheduledExport\SubjectTables::class)]
#[CoversClass(\OCA\LaunchPad\Service\ScheduledExport\ChartTable::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[UsesClass(\OCA\LaunchPad\Service\CalculatedFields\CalculatedFieldCycleDetector::class)]
#[UsesClass(\OCA\LaunchPad\Service\ScheduledExport\ExportCalculatedValues::class)]
#[UsesClass(\OCA\LaunchPad\Service\CalculatedFields\CalculatedFieldEvaluator::class)]
#[UsesClass(\OCA\LaunchPad\Service\CalculatedFields\CalculatedFieldValues::class)]
#[UsesClass(\OCA\LaunchPad\Service\ScheduledExport\TabularWriter::class)]
class SubjectTablesTest extends TestCase {

	private DashboardMapper&MockObject $dashboards;

	private WidgetPlacementMapper&MockObject $placements;

	private PermissionService&MockObject $permissions;

	/**
	 * Dashboard 7 (`d1`) holds placements 11 (a text widget's table), 12
	 * (rows of objects) and 13 (hidden); alice may see it, mallory may not.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$dashboard = new Dashboard();
		$dashboard->setId(7);
		$dashboard->setUuid('d1');

		$placements = [
			self::placement(id: 11, title: 'Bezwaren', content: ['tableMode' => true, 'tableData' => ['headerRow' => true, 'columnAlignments' => ['left', 'left'], 'rows' => [
				[['text' => 'gemeenteCode'], ['text' => 'aantal']],
				[['text' => 'GM0355'], ['text' => '4']],
				[['text' => 'GM0344'], ['text' => '7']],
			]]]),
			self::placement(id: 12, title: '', content: ['rows' => [['naam' => 'a'], ['naam' => 'b', 'extra' => 'x']]]),
			self::placement(id: 13, title: 'Hidden', content: ['rows' => [['geheim' => 'ja']]], visible: 0),
		];

		$this->dashboards = $this->createMock(DashboardMapper::class);
		$this->dashboards->method('findByUuid')->willReturnCallback(static function (string $uuid) use ($dashboard): Dashboard {
			if ($uuid !== 'd1') {
				throw new DoesNotExistException('gone');
			}

			return $dashboard;
		});

		$this->placements = $this->createMock(WidgetPlacementMapper::class);
		$this->placements->method('findByDashboardId')->with(7)->willReturn($placements);
		$this->placements->method('find')->willReturnCallback(static function (int $id) use ($placements): WidgetPlacement {
			foreach ($placements as $placement) {
				if ($placement->getId() === $id) {
					return $placement;
				}
			}

			throw new DoesNotExistException('gone');
		});

		$this->permissions = $this->createMock(PermissionService::class);
		$this->permissions->method('canViewDashboard')->willReturnCallback(static fn (string $userId, int $dashboardId): bool => $userId === 'alice' && $dashboardId === 7);
		$this->permissions->method('canViewPlacement')->willReturnCallback(static fn (string $userId, int $placementId): bool => $userId === 'alice');
	}//end setUp()

	/**
	 * A stored widget placement on dashboard 7.
	 *
	 * @param int                  $id      The placement id.
	 * @param string               $title   Its custom title.
	 * @param array<string, mixed> $content Its content.
	 * @param int                  $visible Whether it is shown.
	 *
	 * @return WidgetPlacement
	 */
	private static function placement(int $id, string $title, array $content, int $visible = 1): WidgetPlacement {
		// Entity setters forward positional arguments through __call.
		$placement = new WidgetPlacement();
		$placement->setId($id);
		$placement->setDashboardId(7);
		$placement->setWidgetId('text');
		$placement->setCustomTitle($title === '' ? null : $title);
		$placement->setContent((string)json_encode($content));
		$placement->setIsVisible($visible);

		return $placement;
	}//end placement()

	/**
	 * The tables of the given subject as the given creator.
	 *
	 * @param string               $type          dashboard or widget.
	 * @param string               $id            The subject id.
	 * @param string|null          $creator       The export's creator.
	 * @param array<string, mixed> $filterContext The filter context.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function tables(string $type, string $id, ?string $creator = 'alice', array $filterContext = []): array {
		$export = ['subjectType' => $type, 'subjectId' => $id];
		if ($creator !== null) {
			$export['createdBy'] = $creator;
		}

		return (new SubjectTables($this->dashboards, $this->placements, $this->permissions))->tables(export: $export, filterContext: $filterContext);
	}//end tables()

	/**
	 * A LaunchPad dashboard gives one table per visible widget: a text
	 * widget's table with its header row as headers, and rows of objects
	 * with the union of their keys; a placement without a title is named by
	 * its widget.
	 *
	 * @return void
	 */
	public function testDashboardGivesOneTablePerVisibleWidget(): void {
		$this->assertSame([
			['title' => 'Bezwaren', 'headers' => ['gemeenteCode', 'aantal'], 'rows' => [['GM0355', '4'], ['GM0344', '7']]],
			['title' => 'text', 'headers' => ['naam', 'extra'], 'rows' => [['a', null], ['b', 'x']]],
		], $this->tables(type: 'dashboard', id: 'd1'));
	}//end testDashboardGivesOneTablePerVisibleWidget()

	/**
	 * A text table without a header row is headed `Column 1` and on, and
	 * short rows are padded.
	 *
	 * @return void
	 */
	public function testATextTableWithoutHeaderRowGetsNumberedColumns(): void {
		$placement = self::placement(id: 21, title: 'Los', content: ['tableMode' => true, 'tableData' => ['headerRow' => false, 'rows' => [
			[['text' => 'a'], ['text' => 'b']],
			[['text' => 'c']],
		]]]);
		$this->placements = $this->createMock(WidgetPlacementMapper::class);
		$this->placements->method('find')->with(21)->willReturn($placement);

		$this->assertSame(
			[['title' => 'Los', 'headers' => ['Column 1', 'Column 2'], 'rows' => [['a', 'b'], ['c', '']]]],
			$this->tables(type: 'widget', id: '21')
		);
	}//end testATextTableWithoutHeaderRowGetsNumberedColumns()

	/**
	 * A chart widget's CSV carries its figures, not a picture: one row per
	 * category, a column per series, an `{x, y}` point read by its y.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/scheduled-exports/spec.md#scenario-csv-of-a-chart-widget-contains-tabular-data
	 */
	public function testAChartWidgetGivesItsSeriesAsATable(): void {
		$placement = self::placement(id: 41, title: 'Zaken per maand', content: ['chartKind' => 'bar', 'source' => 'manual', 'series' => [
			['name' => 'Open', 'data' => [3, 5]],
			['name' => 'Gesloten', 'data' => [['x' => 'jan', 'y' => 1], ['x' => 'feb', 'y' => 4]]],
		], 'categories' => ['jan', 'feb']]);
		$this->placements = $this->createMock(WidgetPlacementMapper::class);
		$this->placements->method('find')->with(41)->willReturn($placement);

		$this->assertSame(
			[['title' => 'Zaken per maand', 'headers' => ['Category', 'Open', 'Gesloten'], 'rows' => [['jan', 3, 1], ['feb', 5, 4]]]],
			$this->tables(type: 'widget', id: '41')
		);
	}//end testAChartWidgetGivesItsSeriesAsATable()

	/**
	 * Content that carries its own rows keeps the rows table even with a
	 * series beside it, and a category given as a `{text}` cell reads by its
	 * text.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/scheduled-exports/spec.md#scenario-csv-of-a-chart-widget-contains-tabular-data
	 */
	public function testRowsWinOverASeriesAndCategoryCellsReadByText(): void {
		$withRows = self::placement(id: 43, title: 'Rijen', content: ['series' => [['name' => 'Open', 'data' => [1]]], 'rows' => [['naam' => 'a']]]);
		$cells    = self::placement(id: 44, title: 'Cellen', content: ['series' => [['name' => 'Open', 'data' => [2]]], 'categories' => [['text' => ' jan ']]]);
		$this->placements = $this->createMock(WidgetPlacementMapper::class);
		$this->placements->method('find')->willReturnMap([[43, $withRows], [44, $cells]]);

		$this->assertSame([['title' => 'Rijen', 'headers' => ['naam'], 'rows' => [['a']]]], $this->tables(type: 'widget', id: '43'));
		$this->assertSame([['title' => 'Cellen', 'headers' => ['Category', 'Open'], 'rows' => [['jan', 2]]]], $this->tables(type: 'widget', id: '44'));
	}//end testRowsWinOverASeriesAndCategoryCellsReadByText()

	/**
	 * A donut's series is a flat list of numbers, one per label, read from
	 * the apexcharts overrides in `props`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/scheduled-exports/spec.md#scenario-csv-of-a-chart-widget-contains-tabular-data
	 */
	public function testADonutGivesOneValuePerLabel(): void {
		$placement = self::placement(id: 42, title: 'Status', content: ['chartKind' => 'donut', 'props' => ['series' => [7, 2], 'labels' => ['Open', 'Dicht']]]);
		$this->placements = $this->createMock(WidgetPlacementMapper::class);
		$this->placements->method('find')->with(42)->willReturn($placement);

		$this->assertSame(
			[['title' => 'Status', 'headers' => ['Category', 'Value'], 'rows' => [['Open', 7], ['Dicht', 2]]]],
			$this->tables(type: 'widget', id: '42')
		);
	}//end testADonutGivesOneValuePerLabel()

	/**
	 * An empty text table has no headers, and widget data that is not a
	 * list gives an empty table.
	 *
	 * @return void
	 */
	public function testEmptyAndMalformedWidgetDataGiveEmptyTables(): void {
		$empty = self::placement(id: 31, title: 'Leeg', content: ['tableMode' => true, 'tableData' => ['rows' => []]]);
		$broken = self::placement(id: 32, title: 'Kapot', content: ['rows' => 'not a list']);
		$this->placements = $this->createMock(WidgetPlacementMapper::class);
		$this->placements->method('find')->willReturnMap([[31, $empty], [32, $broken]]);

		$this->assertSame([['title' => 'Leeg', 'headers' => [], 'rows' => []]], $this->tables(type: 'widget', id: '31'));
		$this->assertSame([['title' => 'Kapot', 'headers' => [], 'rows' => []]], $this->tables(type: 'widget', id: '32'));
	}//end testEmptyAndMalformedWidgetDataGiveEmptyTables()

	/**
	 * A dashboard subject without a uuid and a widget subject that is not
	 * a numeric id are refused without a lookup.
	 *
	 * @return void
	 */
	public function testBlankOrNonNumericSubjectIsRefusedWithoutALookup(): void {
		$this->dashboards->expects($this->never())->method('findByUuid');
		$this->placements->expects($this->never())->method('find');

		try {
			$this->tables(type: 'dashboard', id: '');
			$this->fail('A blank dashboard subject must be refused');
		} catch (RenderException $e) {
			$this->assertSame('The dashboard of this export no longer exists', $e->getMessage());
		}

		$this->expectException(RenderException::class);
		$this->expectExceptionMessage('The widget of this export no longer exists');
		$this->tables(type: 'widget', id: '1a');
	}//end testBlankOrNonNumericSubjectIsRefusedWithoutALookup()

	/**
	 * A filter keeps the matching rows of the tables that have the field and leaves the others whole.
	 *
	 * @return void
	 */
	public function testFilterContextKeepsMatchingRows(): void {
		$tables = $this->tables(type: 'dashboard', id: 'd1', filterContext: ['gemeenteCode' => 'GM0355']);

		$this->assertSame([['GM0355', '4']], $tables[0]['rows']);
		$this->assertSame([['a', null], ['b', 'x']], $tables[1]['rows']);
	}//end testFilterContextKeepsMatchingRows()

	/**
	 * A filter on a field no table has is refused with the field's name.
	 *
	 * @return void
	 */
	public function testUnknownFilterFieldIsRefused(): void {
		$this->expectException(InvalidFilterContextException::class);
		$this->expectExceptionMessage('Unknown filter field: provincie');
		$this->tables(type: 'dashboard', id: 'd1', filterContext: ['provincie' => 'NH']);
	}//end testUnknownFilterFieldIsRefused()

	/**
	 * A widget subject is a placement id the creator may see; an unknown one is refused.
	 *
	 * @return void
	 */
	public function testWidgetSubjectIsAPlacementTheCreatorMaySee(): void {
		$this->assertSame('Bezwaren', $this->tables(type: 'widget', id: '11')[0]['title']);

		$this->expectException(RenderException::class);
		$this->expectExceptionMessage('The widget of this export no longer exists');
		$this->tables(type: 'widget', id: '99');
	}//end testWidgetSubjectIsAPlacementTheCreatorMaySee()

	/**
	 * A widget the creator may not see reads as gone.
	 *
	 * @return void
	 */
	public function testWidgetTheCreatorMayNotSeeIsRefused(): void {
		$this->expectException(RenderException::class);
		$this->expectExceptionMessage('The widget of this export no longer exists');
		$this->tables(type: 'widget', id: '11', creator: 'mallory');
	}//end testWidgetTheCreatorMayNotSeeIsRefused()

	/**
	 * A dashboard that is gone is refused.
	 *
	 * @return void
	 */
	public function testMissingDashboardIsRefused(): void {
		$this->expectExceptionMessage('The dashboard of this export no longer exists');
		$this->tables(type: 'dashboard', id: 'gone');
	}//end testMissingDashboardIsRefused()

	/**
	 * A dashboard the creator may not see is not read: the render runs under
	 * the creator's access (REQ-SCH-002).
	 *
	 * @return void
	 */
	public function testDashboardTheCreatorMayNotSeeIsRefused(): void {
		$this->expectException(RenderException::class);
		$this->expectExceptionMessage('The dashboard of this export no longer exists');
		$this->tables(type: 'dashboard', id: 'd1', creator: 'mallory');
	}//end testDashboardTheCreatorMayNotSeeIsRefused()

	/**
	 * An export without a creator reads no dashboard at all.
	 *
	 * @return void
	 */
	public function testDashboardWithoutCreatorIsRefused(): void {
		$this->expectException(RenderException::class);
		$this->tables(type: 'dashboard', id: 'd1', creator: null);
	}//end testDashboardWithoutCreatorIsRefused()

	/**
	 * A widget's calculated fields follow its table as one row of values,
	 * evaluated over the rows the recipient's filter left.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/widget-calculated-fields/tasks.md#task-20
	 */
	public function testCalculatedFieldsFollowTheirWidgetEvaluatedOverTheFilteredRows(): void {
		$total     = ['type' => 'fieldRef', 'source' => 'self', 'path' => 'total'];
		$placement = self::placement(id: 31, title: 'Bezwaren', content: ['rows' => [['gemeenteCode' => 'GM0355'], ['gemeenteCode' => 'GM0344']]]);
		$placement->setCalculatedFields((string)json_encode([['name' => 'cases', 'label' => 'Cases shown', 'compiledExpression' => $total]]));
		$this->placements = $this->createMock(WidgetPlacementMapper::class);
		$this->placements->method('find')->with(31)->willReturn($placement);

		$tables = $this->tables(type: 'widget', id: '31', filterContext: ['gemeenteCode' => 'GM0355']);

		$this->assertSame(expected: ['title' => 'Bezwaren: calculated fields', 'headers' => ['Cases shown'], 'rows' => [[1]]], actual: $tables[1]);
	}//end testCalculatedFieldsFollowTheirWidgetEvaluatedOverTheFilteredRows()

	/**
	 * A calculated field that never compiled has no value, so it gets no column, and a field without a label is headed by its name.
	 *
	 * @return void
	 */
	public function testAFieldWithoutAValueGetsNoColumnAndAnUnlabelledOneIsHeadedByItsName(): void {
		$total     = ['type' => 'fieldRef', 'source' => 'self', 'path' => 'total'];
		$placement = self::placement(id: 32, title: 'Bezwaren', content: ['rows' => [['gemeenteCode' => 'GM0355']]]);
		$placement->setCalculatedFields((string)json_encode([['name' => 'cases', 'compiledExpression' => $total], ['name' => 'draft', 'label' => 'Draft']]));
		$this->placements = $this->createMock(WidgetPlacementMapper::class);
		$this->placements->method('find')->with(32)->willReturn($placement);

		$tables = $this->tables(type: 'widget', id: '32');

		$this->assertSame(expected: ['title' => 'Bezwaren: calculated fields', 'headers' => ['cases'], 'rows' => [[1]]], actual: $tables[1]);
	}//end testAFieldWithoutAValueGetsNoColumnAndAnUnlabelledOneIsHeadedByItsName()

	/**
	 * A chart widget exported as CSV gives the chart's own data as a table,
	 * its series keys as headers and one row per point, never a picture.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/scheduled-exports/spec.md
	 */
	public function testACsvOfAChartWidgetHoldsItsTabularData(): void {
		$placement = self::placement(id: 41, title: 'Bezwaren per maand', content: ['chartType' => 'bar', 'data' => [['maand' => 'jan', 'aantal' => 12], ['maand' => 'feb', 'aantal' => 9]]]);
		$placement->setWidgetId('chart');
		$this->placements = $this->createMock(WidgetPlacementMapper::class);
		$this->placements->method('find')->with(41)->willReturn($placement);

		$tables = $this->tables(type: 'widget', id: '41');

		$this->assertSame(expected: [['title' => 'Bezwaren per maand', 'headers' => ['maand', 'aantal'], 'rows' => [['jan', 12], ['feb', 9]]]], actual: $tables);
		$this->assertSame(expected: "maand,aantal\njan,12\nfeb,9\n", actual: (new TabularWriter())->csv(tables: $tables));
	}//end testACsvOfAChartWidgetHoldsItsTabularData()
}//end class

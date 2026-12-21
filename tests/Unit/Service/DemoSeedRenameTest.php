<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-demo-rename-texts/specs/demo-data-showcases/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Command\DemoRenameCommand;
use OCA\LaunchPad\Service\DemoSeedRename;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class DemoSeedRenameTest extends TestCase {
	/**
	 * A database whose query builders record the statements they run.
	 *
	 * @param array<int, array<string, mixed>> $runs  Filled with one entry per statement.
	 * @param int                              $rows  The rows each statement reports.
	 */
	private function database(array &$runs, int $rows=1): IDBConnection {
		$db = $this->createMock(IDBConnection::class);
		$db->method('escapeLikeParameter')->willReturnCallback(static fn (string $p): string => addcslashes($p, '%_\\'));
		$db->method('getQueryBuilder')->willReturnCallback(function () use (&$runs, $rows): IQueryBuilder {
			$run    = ['params' => []];
			$qb     = $this->createMock(IQueryBuilder::class);
			$expr   = $this->createMock(IExpressionBuilder::class);
			$expr->method('like')->willReturnCallback(static function ($column, $param) use (&$run): string {
				$run['like'] = [$column, $param];
				return 'LIKE';
			});
			$qb->method('expr')->willReturn($expr);
			$qb->method('update')->willReturnCallback(static function (string $table) use (&$run, $qb): IQueryBuilder {
				$run['table'] = $table;
				return $qb;
			});
			$qb->method('set')->willReturnCallback(static function (string $column, $value) use (&$run, $qb): IQueryBuilder {
				$run['set'] = [$column, $value];
				return $qb;
			});
			$qb->method('where')->willReturn($qb);
			$qb->method('getColumnName')->willReturnCallback(static fn (string $c): string => '`'.$c.'`');
			$qb->method('createNamedParameter')->willReturnCallback(static function ($value) use (&$run): string {
				$run['params'][] = $value;
				return ':p'.count($run['params']);
			});
			$qb->method('createFunction')->willReturnCallback(static fn (string $call): string => $call);
			$qb->method('executeStatement')->willReturnCallback(static function () use (&$run, &$runs, $rows): int {
				$runs[] = $run;
				return $rows;
			});
			return $qb;
		});
		return $db;
	}

	public function testItReplacesTheNameInEveryTextColumnAndNowhereElse(): void {
		$runs    = [];
		$changed = (new DemoSeedRename($this->database($runs)))->rename(from: 'Zuiddrecht', to: 'Baarn');

		$expected = [];
		foreach (DemoSeedRename::COLUMNS as $table => $columns) {
			foreach ($columns as $column) {
				$expected[] = $table.'.'.$column;
			}
		}
		$this->assertSame($expected, array_keys($changed));
		$this->assertSame(count($expected), array_sum($changed));
		$this->assertCount(count($expected), $runs);

		$first = $runs[0];
		$this->assertSame('launchpad_dashboards', $first['table']);
		$this->assertSame(['name', 'REPLACE(`name`, :p1, :p2)'], $first['set']);
		$this->assertSame(['Zuiddrecht', 'Baarn', '%Zuiddrecht%'], $first['params']);
		$this->assertSame(['name', ':p3'], $first['like']);
	}

	public function testItNeverTouchesIdentifiersLinksUsersOrGroups(): void {
		$all = array_merge(...array_values(DemoSeedRename::COLUMNS));
		foreach (['uuid', 'slug', 'user_id', 'group_id', 'target_groups', 'widget_id', 'tile_link_value', 'author_id', 'icon'] as $column) {
			$this->assertNotContains($column, $all);
		}
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function refusedNames(): array {
		return [
			'empty'          => ['', 'Baarn'],
			'blank'          => ['  ', 'Baarn'],
			'same'           => ['Baarn', 'Baarn'],
			'quote'          => ['Zuiddrecht', 'Ba"arn'],
			'backslash'      => ['Zuiddrecht', 'Baarn\\'],
			'markup'         => ['Zuiddrecht', '<b>Baarn</b>'],
			'too long'       => ['Zuiddrecht', str_repeat('a', DemoSeedRename::MAX_LENGTH + 1)],
		];
	}

	#[DataProvider('refusedNames')]
	#[\PHPUnit\Framework\Attributes\DataProvider('refusedNames')]
	public function testItRefusesANameThatWouldBreakAStoredText(string $from, string $to): void {
		$runs = [];
		$this->expectException(InvalidArgumentException::class);
		try {
			(new DemoSeedRename($this->database($runs)))->rename(from: $from, to: $to);
		} finally {
			$this->assertSame([], $runs);
		}
	}

	public function testItAcceptsPlainNamesWithAccentsAndApostrophes(): void {
		$runs = [];
		$changed = (new DemoSeedRename($this->database($runs, 0)))->rename(from: 'Zuiddrecht', to: "Súdwest-Fryslân 's-Hertogenbosch");
		$this->assertSame(0, array_sum($changed));
	}

	public function testTheCommandReportsWhatItChanged(): void {
		$runs   = [];
		$tester = new CommandTester(new DemoRenameCommand(new DemoSeedRename($this->database($runs, 2))));
		$exit   = $tester->execute(['from' => 'Zuiddrecht', 'to' => 'Baarn']);

		$this->assertSame(0, $exit);
		$this->assertStringContainsString('launchpad_dashboards.name: 2', $tester->getDisplay());
		$this->assertStringContainsString('Renamed Zuiddrecht to Baarn in 24 stored texts.', $tester->getDisplay());
	}

	public function testTheCommandFailsOnARefusedName(): void {
		$runs   = [];
		$tester = new CommandTester(new DemoRenameCommand(new DemoSeedRename($this->database($runs))));
		$exit   = $tester->execute(['from' => 'Zuiddrecht', 'to' => '']);

		$this->assertSame(1, $exit);
		$this->assertStringContainsString('Rename failed', $tester->getDisplay());
		$this->assertSame([], $runs);
	}
}

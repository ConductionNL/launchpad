<?php

/**
 * ZuidwaardBoardsTest
 *
 * The start pages of the zuidwaard example set (the business setup): one page
 * per role, each the start of its people, reading the apps the set fills.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\DashboardCreateAction;
use OCA\LaunchPad\Service\DemoSeedAccounts;
use OCA\LaunchPad\Service\DemoSeedFolder;
use PHPUnit\Framework\TestCase;

/**
 * Reads data/demo-seed/zuidwaard-boards.json.
 */
class ZuidwaardBoardsTest extends TestCase {

	/**
	 * The seed.
	 *
	 * @return array<string, mixed>
	 */
	private static function seed(): array {
		$raw = (string) file_get_contents(filename: DemoSeedFolder::directory().'zuidwaard-boards.json');

		return json_decode(json: $raw, associative: true, flags: JSON_THROW_ON_ERROR);
	}//end seed()

	/**
	 * The seed runs on the set's accounts, in Dutch, with English beside it.
	 *
	 * @return void
	 */
	public function testTheSeedRunsOnTheSetsAccounts(): void {
		$seed = self::seed();

		$this->assertSame(expected: DemoSeedAccounts::ACCOUNTS_EXISTING, actual: $seed['accounts']);
		$this->assertSame(expected: 'nl', actual: $seed['language']);
		$this->assertFileExists(filename: DemoSeedFolder::directory().'zuidwaard-boards.en.json');
		foreach ($seed['users'] as $user) {
			$this->assertStringEndsWith(suffix: '@zuidwaard.example', string: $user['email'], message: $user['id']);
		}
	}//end testTheSeedRunsOnTheSetsAccounts()

	/**
	 * Every member of staff starts on exactly one page: owner, sales, planner, technician or finance.
	 *
	 * @return void
	 */
	public function testEveryoneStartsOnTheirRolePage(): void {
		$seed  = self::seed();
		$start = [];
		foreach ($seed['dashboards'] as $dashboard) {
			foreach ($dashboard['defaultFor'] ?? [] as $userId) {
				$start[$userId][] = $dashboard['key'];
			}
		}

		$this->assertSame(
			expected: ['eigenaar', 'verkoop', 'planning', 'monteur', 'financien'],
			actual: array_column(array: $seed['dashboards'], column_key: 'key')
		);
		foreach ($seed['users'] as $user) {
			$this->assertCount(expectedCount: 1, haystack: ($start[$user['id']] ?? []), message: $user['id']);
		}

		$this->assertSame(expected: ['monteur'], actual: $start['niek.vandoorn']);
		$this->assertSame(expected: ['verkoop'], actual: $start['lotte.bakkum']);
	}//end testEveryoneStartsOnTheirRolePage()

	/**
	 * The lists and counts read the registers the zuidwaard set fills.
	 *
	 * @return void
	 */
	public function testTheWidgetsReadTheSetsApps(): void {
		$read = [];
		foreach (self::seed()['dashboards'] as $dashboard) {
			foreach ($dashboard['widgets'] as $widget) {
				$content = $widget['content'] ?? [];
				if (isset($content['register']) === true) {
					$read[] = $content['register'];
				}

				if (isset($content['dataSource']['register']) === true) {
					$read[] = $content['dataSource']['register'];
				}

				foreach ($content['summary']['counts'] ?? [] as $count) {
					$read[] = $count['register'];
				}
			}
		}

		$read = array_values(array_unique($read));
		sort($read);
		$this->assertSame(expected: ['pipelinq', 'planninq', 'shillinq'], actual: $read);
	}//end testTheWidgetsReadTheSetsApps()

	/**
	 * Board zuidwaard/LpSales: the quotes waiting for an answer are one full-width table of the sent
	 * quotes, with the board's columns (client, what, amount, sent, valid until), each with an English label.
	 *
	 * @return void
	 */
	public function testTheSalesPageListsTheQuotesAsTheBoardsTable(): void {
		$sales = null;
		foreach (self::seed()['dashboards'] as $dashboard) {
			if (($dashboard['board'] ?? '') === 'zuidwaard/LpSales') {
				$sales = $dashboard;
			}
		}

		$this->assertNotNull(actual: $sales);
		$quotes = array_values(
			array_filter(
				$sales['widgets'],
				static fn (array $w): bool => ($w['content']['schema'] ?? '') === 'salesQuote'
			)
		);
		$this->assertCount(expectedCount: 1, haystack: $quotes);
		$this->assertSame(expected: 12, actual: $quotes[0]['gridWidth']);

		$content = $quotes[0]['content'];
		$this->assertSame(expected: ['status' => 'sent'], actual: $content['filter']);
		$this->assertSame(expected: 6, actual: $content['limit']);
		$this->assertSame(expected: ['client'], actual: $content['extend']);
		$this->assertSame(
			expected: ['client.name' => 'Klant', 'title' => 'Wat', 'total' => 'Bedrag', 'sentAt' => 'Verstuurd', 'expiresAt' => 'Geldig tot'],
			actual: array_column($content['columns'], 'label', 'key')
		);

		$english = json_decode(
			json: (string) file_get_contents(filename: DemoSeedFolder::directory().'zuidwaard-boards.en.json'),
			associative: true,
			flags: JSON_THROW_ON_ERROR
		);
		foreach ($content['columns'] as $column) {
			$this->assertArrayHasKey(key: $column['label'], array: $english['strings']);
		}

		$this->assertArrayHasKey(key: $content['columns'][4]['widgetProps']['due']['tomorrowLabel'], array: $english['strings']);
	}//end testTheSalesPageListsTheQuotesAsTheBoardsTable()

	/**
	 * Boards zuidwaard/LpTechnician and LpTechnicianPhone: the technician's quick links are the boards'
	 * six tiles in three columns, each with an English label, in the boards' order.
	 *
	 * @return void
	 */
	public function testTheTechnicianPageHasTheBoardsSixQuickLinks(): void {
		$links = null;
		foreach (self::seed()['dashboards'] as $dashboard) {
			if (($dashboard['board'] ?? '') !== 'zuidwaard/LpTechnician') {
				continue;
			}

			foreach ($dashboard['widgets'] as $widget) {
				if ($widget['widgetId'] === 'links') {
					$links = $widget['content'];
				}
			}
		}

		$this->assertNotNull(actual: $links);
		$this->assertSame(expected: 'tile', actual: $links['linkLayout']);
		$this->assertSame(expected: 3, actual: $links['columns']);
		$this->assertSame(
			expected: ['Werkinstructies', 'Voorraad bus 3', 'Mijn rooster', 'Verlof aanvragen', 'Klantenkaart', 'Schade of bijna-ongeval'],
			actual: array_column(array: $links['sections'][0]['links'], column_key: 'label')
		);

		$english = json_decode(
			json: (string) file_get_contents(filename: DemoSeedFolder::directory().'zuidwaard-boards.en.json'),
			associative: true,
			flags: JSON_THROW_ON_ERROR
		);
		foreach ($links['sections'][0]['links'] as $link) {
			$this->assertArrayHasKey(key: $link['label'], array: $english['strings']);
			$this->assertStringStartsWith(prefix: '/index.php/apps/', string: $link['url']);
		}
	}//end testTheTechnicianPageHasTheBoardsSixQuickLinks()

	/**
	 * Board zuidwaard/LpPlanner: 'Nog in te plannen' lists the signed jobs that have no technician yet
	 * (planninq's set seeds six, the board's KPI), in English too; 'Werk per monteur' counts only work
	 * that has one, so the unplanned jobs draw no nameless bar.
	 *
	 * @return void
	 */
	public function testThePlannerPageListsTheJobsStillToPlan(): void {
		$widgets = [];
		foreach (self::seed()['dashboards'] as $dashboard) {
			if (($dashboard['board'] ?? '') === 'zuidwaard/LpPlanner') {
				$widgets = $dashboard['widgets'];
			}
		}

		$queue = null;
		$chart = null;
		foreach ($widgets as $widget) {
			if (($widget['customTitle'] ?? '') === 'Nog in te plannen') {
				$queue = $widget['content'];
			}

			if ($widget['widgetId'] === 'chart') {
				$chart = $widget['content'];
			}
		}

		$this->assertNotNull(actual: $queue);
		$this->assertSame(expected: ['planninq', 'task'], actual: [$queue['register'], $queue['schema']]);
		$this->assertSame(expected: ['status' => 'open', 'assignedTo' => ['isnull' => true]], actual: $queue['filter']);
		$this->assertSame(expected: 6, actual: $queue['limit']);
		$this->assertSame(expected: ['isnull' => false], actual: $chart['dataSource']['filter']['assignedTo']);

		$english = json_decode(
			json: (string) file_get_contents(filename: DemoSeedFolder::directory().'zuidwaard-boards.en.json'),
			associative: true,
			flags: JSON_THROW_ON_ERROR
		);
		$this->assertSame(expected: 'Still to plan', actual: $english['strings']['Nog in te plannen']);
		$this->assertArrayHasKey(key: $queue['headerLink']['label'], array: $english['strings']);
	}//end testThePlannerPageListsTheJobsStillToPlan()

	/**
	 * Board zuidwaard/LpPlanner draws no quick links (LpSales, LpOwner and LpTechnician do), so the
	 * planner page carries no links widget, and no widget runs past the bottom of 'Nog in te plannen'.
	 *
	 * @return void
	 */
	public function testThePlannerPageHasNoQuickLinks(): void {
		$widgets = [];
		foreach (self::seed()['dashboards'] as $dashboard) {
			if (($dashboard['board'] ?? '') === 'zuidwaard/LpPlanner') {
				$widgets = $dashboard['widgets'];
			}
		}

		$this->assertNotSame(expected: [], actual: $widgets);
		$this->assertNotContains(needle: 'links', haystack: array_column(array: $widgets, column_key: 'widgetId'));

		$bottom = 0;
		foreach ($widgets as $widget) {
			$bottom = max($bottom, $widget['gridY'] + $widget['gridHeight']);
		}

		$this->assertSame(expected: 16, actual: $bottom);
	}//end testThePlannerPageHasNoQuickLinks()

	/**
	 * Boards zuidwaard/LpSales, LpPlanner and LpFinance write the top bar's button as the role's
	 * object (Nieuwe lead, Nieuwe klus, Nieuwe factuur); LpOwner and LpTechnician draw none. Each
	 * label has its English, each action is valid and opens the app that keeps the object.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/dashboard-create-action/specs/dashboard-create-action/spec.md#requirement-req-dca-002-a-demo-seed-names-each-start-pages-create-action
	 */
	public function testTheStartPagesNameTheBoardsCreateButton(): void {
		$english = json_decode(
			json: (string) file_get_contents(filename: DemoSeedFolder::directory().'zuidwaard-boards.en.json'),
			associative: true,
			flags: JSON_THROW_ON_ERROR
		);
		$expected = [
			'zuidwaard/LpOwner'      => null,
			'zuidwaard/LpSales'      => ['Nieuwe lead', 'New lead', '/index.php/apps/pipelinq/'],
			'zuidwaard/LpPlanner'    => ['Nieuwe klus', 'New job', '/index.php/apps/planninq/'],
			'zuidwaard/LpTechnician' => null,
			'zuidwaard/LpFinance'    => ['Nieuwe factuur', 'New invoice', '/index.php/apps/shillinq/'],
		];

		$seen = [];
		foreach (self::seed()['dashboards'] as $dashboard) {
			$board        = (string) $dashboard['board'];
			$seen[$board] = true;
			$this->assertArrayHasKey(key: $board, array: $expected);
			$action = DashboardCreateAction::validated(value: $dashboard['createAction'] ?? null);
			if ($expected[$board] === null) {
				$this->assertNull(actual: $action, message: $board);
				continue;
			}

			[$label, $translation, $app] = $expected[$board];
			$this->assertSame(expected: $label, actual: $action['label'], message: $board);
			$this->assertSame(expected: $translation, actual: $english['strings'][$label] ?? null, message: $board);
			$this->assertStringStartsWith(prefix: $app, string: $action['href'], message: $board);
		}

		$this->assertSame(expected: array_keys($expected), actual: array_keys($seen));
	}//end testTheStartPagesNameTheBoardsCreateButton()
}//end class

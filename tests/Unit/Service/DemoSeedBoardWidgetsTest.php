<?php

/**
 * DemoSeedBoardWidgetsTest
 *
 * The Zuiddrecht board seed places the new widgets in the shape their types
 * read: app tiles in one of the eight theme colours, and widget groups headed
 * by a full-width section heading (Tussenkop).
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
 * @spec openspec/changes/app-tile-widget/specs/app-tile-widget/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\DemoSeedTranslation;
use PHPUnit\Framework\TestCase;

/**
 * Checks the seed data against the widget types it places.
 */
class DemoSeedBoardWidgetsTest extends TestCase {
	/**
	 * The seed file.
	 *
	 * @var string
	 */
	private const SEED = __DIR__ . '/../../../data/demo-seed/zuiddrecht-boards.json';

	/**
	 * The app tile palette keys of nextcloud-vue's `APP_TILE_COLOURS`.
	 *
	 * @var array<int, string>
	 */
	private const TILE_COLOURS = ['primary', 'primary-deep', 'accent', 'accent-deep', 'work-ink', 'work-text', 'work-muted', 'work-field'];

	/**
	 * The seed in Dutch, the language the boards are drawn in.
	 *
	 * @return array<string, mixed>
	 */
	public static function seed(): array {
		$seed  = json_decode(json: (string)file_get_contents(self::SEED), associative: true);
		$dutch = json_decode(json: (string)file_get_contents(str_replace('.json', '.nl.json', self::SEED)), associative: true);
		return (new DemoSeedTranslation())->apply(seed: $seed, strings: $dutch['strings']);
	}//end seed()

	/**
	 * Every placement of a widget type, across the dashboards.
	 *
	 * @param string $type The widget type.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function placementsOf(string $type): array {
		$found = [];
		foreach (self::seed()['dashboards'] as $dashboard) {
			foreach ($dashboard['widgets'] as $widget) {
				if (($widget['widgetId'] ?? null) === $type) {
					$found[] = $widget;
				}
			}
		}

		return $found;
	}//end placementsOf()

	/**
	 * Every catalogue tile has an app tile colour; a brand tile wears its
	 * brand's own colour (SeedTileBrands).
	 *
	 * @return void
	 */
	public function testEveryTileHasAnAppTileColour(): void {
		foreach (self::seed()['tiles'] as $key => $tile) {
			if (isset($tile['brand']) === true) {
				$this->assertArrayHasKey(key: $tile['brand'], array: \OCA\LaunchPad\Support\SeedTileBrands::BRANDS, message: $key);
				continue;
			}

			$this->assertContains(needle: $tile['colour'], haystack: self::TILE_COLOURS, message: $key);
		}
	}//end testEveryTileHasAnAppTileColour()

	/**
	 * The section headings are the ones the boards draw, each full width with
	 * a title and one line of explanation, and no label heading is left.
	 *
	 * @return void
	 */
	public function testGroupsAreHeadedBySectionHeadings(): void {
		$expected = [
			'Vandaag'              => ['Vandaag aan het werk', 'Kennis en nieuws', "Collega's", 'Wegwijs'],
			'Intranet Zuiddrecht'  => ['Samenwerken', 'Nieuws en media', "Collega's", 'Wegwijs'],
			'Team Vergunningen'    => ['Apps van het team'],
			'Mijn werkplek'        => ['Mijn apps', 'Samenwerken'],
			'Start'                => ['Mijn werk', 'Alle apps'],
			// LpKiosk is the top of LpToday, down to its first group.
			'LpKiosk'              => ['Vandaag aan het werk'],
		];
		// LpStart heads its groups with a title only, no line under it.
		$titleOnly = ['Start'];
		// LpWorkspace heads its two groups of tiles in the first two thirds,
		// beside the clock. LpToday has no apps bar: the app menu lists the apps.
		$headingWidths = [
			'Mijn werkplek' => ['Mijn apps' => 4, 'Samenwerken' => 4],
		];
		foreach (self::seed()['dashboards'] as $dashboard) {
			$titles = [];
			foreach ($dashboard['widgets'] as $widget) {
				$this->assertNotSame(expected: 'label', actual: ($widget['widgetId'] ?? null), message: $dashboard['name']);
				if (($widget['widgetId'] ?? null) !== 'section-heading') {
					continue;
				}

				$titles[] = $widget['content']['title'];
				$width = ($headingWidths[$dashboard['name']][$widget['content']['title']] ?? $dashboard['gridColumns']);
				$this->assertSame(expected: $width, actual: $widget['gridWidth'], message: $widget['content']['title']);
				if (in_array(needle: $dashboard['name'], haystack: $titleOnly, strict: true) === true) {
					$this->assertArrayNotHasKey(key: 'description', array: $widget['content'], message: $widget['content']['title']);
					continue;
				}

				$this->assertNotSame(expected: '', actual: $widget['content']['description'], message: $widget['content']['title']);
			}

			// The kiosk screen is named Today like LpToday, so it is keyed by its board.
			$name = (($dashboard['board'] ?? '') === 'LpKiosk') ? 'LpKiosk' : $dashboard['name'];
			$this->assertSame(expected: ($expected[$name] ?? []), actual: $titles, message: $dashboard['name']);
		}
	}//end testGroupsAreHeadedBySectionHeadings()

	/**
	 * No two sized placements of a dashboard share a grid cell, so the
	 * headings sit on rows of their own.
	 *
	 * @return void
	 */
	public function testSizedPlacementsDoNotOverlap(): void {
		foreach (self::seed()['dashboards'] as $dashboard) {
			$cells = [];
			foreach ($dashboard['widgets'] as $index => $widget) {
				$fallback = 0;
				if (isset($widget['tile']) === true) {
					$fallback = 2;
				}

				$width  = ($widget['gridWidth'] ?? $fallback);
				$height = ($widget['gridHeight'] ?? $fallback);
				for ($x = $widget['gridX']; $x < $widget['gridX'] + $width; $x++) {
					for ($y = $widget['gridY']; $y < $widget['gridY'] + $height; $y++) {
						$key = $x.':'.$y;
						$this->assertArrayNotHasKey(key: $key, array: $cells, message: $dashboard['name'].' placement '.$index);
						$cells[$key] = $index;
					}
				}
			}
		}
	}//end testSizedPlacementsDoNotOverlap()

	/**
	 * The start page is the one page of the working day (board LpToday):
	 * the title, then the welcome banner with the Conduction, Sendent and
	 * Nextcloud tiles and the weather, then the work of today, then knowledge
	 * and the intranet; no apps bar closes it. It scrolls, so no
	 * placement asks it to fill the screen, and My workspace follows LpWorkspace.
	 *
	 * @return void
	 */
	public function testTheStartPageHoldsTheWholeWorkingDay(): void {
		$boards = array_column(array: self::seed()['dashboards'], column_key: null, index_key: 'key');
		$types  = array_map(callback: static fn (array $w): string => ($w['widgetId'] ?? 'tile'), array: $boards['vandaag']['widgets']);
		$expected = [
			'header', 'weather', 'attention', 'nc-widget', 'calendar', 'assigned-cases',
			'work-packages', 'wiki-pages', 'announcements', 'people', 'menu', 'links',
		];
		foreach ($expected as $type) {
			$this->assertContains(needle: $type, haystack: $types);
		}

		$tiles = array_values(array_filter(array: $boards['vandaag']['widgets'], callback: static fn (array $w): bool => isset($w['tile'])));
		$this->assertSame(expected: ['conduction', 'sendent', 'nextcloud'], actual: array_column(array: $tiles, column_key: 'tile'));
		$order = [];
		foreach (['header', 'tile', 'attention', 'nc-widget', 'wiki-pages'] as $type) {
			$rows = [];
			foreach ($boards['vandaag']['widgets'] as $widget) {
				if (($widget['widgetId'] ?? 'tile') === $type) {
					$rows[] = $widget['gridY'];
				}
			}

			$order[] = min($rows);
		}

		$sorted = $order;
		sort($sorted);
		$this->assertSame(expected: $sorted, actual: $order);

		foreach ($boards['vandaag']['widgets'] as $widget) {
			$this->assertArrayNotHasKey(key: 'fillHeight', array: ($widget['content'] ?? []));
		}

		// Mijn werkplek follows its own board (LpWorkspace), which draws some of
		// the same widgets as Vandaag: the cards in the board's reading order.
		$cards = [];
		foreach ($boards['werkplek']['widgets'] as $widget) {
			if (isset($widget['widgetId']) === true && in_array(needle: $widget['widgetId'], haystack: ['section-heading', 'title'], strict: true) === false) {
				$cards[] = $widget['customTitle'];
			}
		}

		$this->assertSame(
			expected: ['Klok', 'Zoeken op internet', 'Mail', 'Weer Zuiddrecht', 'Agenda', 'Bestanden', 'Bladwijzers', 'Wiki', 'Mijn werkpakketten', 'Mijn zaken', 'Assistent', 'Snelkoppelingen', 'Notities', 'Snel beginnen', 'Organisatiemenu'],
			actual: $cards
		);
		$this->assertCount(expectedCount: 11, haystack: array_keys(array: array_map(callback: static fn (array $w): string => ($w['widgetId'] ?? 'tile'), array: $boards['werkplek']['widgets']), filter_value: 'tile'));
		// LpWorkspace's title row: the kind chip and the last change, lifted to the board's place.
		$this->assertSame(expected: 'title', actual: $boards['werkplek']['widgets'][0]['widgetId']);
		$this->assertSame(expected: 'description', actual: $boards['werkplek']['widgets'][0]['content']['subline']);
	}//end testTheStartPageHoldsTheWholeWorkingDay()

	/**
	 * The wiki widgets carry the wiki-pages content: a space ('' reads every
	 * space, so the start dashboard lists the wiki's recent pages) and a list length.
	 *
	 * @return void
	 */
	public function testWikiWidgetsReadASpace(): void {
		$wikis = self::placementsOf(type: 'wiki-pages');
		$this->assertCount(expectedCount: 4, haystack: $wikis);
		foreach ($wikis as $wiki) {
			$this->assertSame(expected: ['space', 'limit'], actual: array_slice(array_keys($wiki['content']), 0, 2));
			$this->assertIsString(actual: $wiki['content']['space']);
		}

		$spaces = array_map(callback: static fn (array $wiki): string => $wiki['content']['space'], array: $wikis);
		$this->assertContains(needle: '', haystack: $spaces);

		$this->assertSame(expected: [], actual: self::placementsOf(type: 'wiki'));
	}//end testWikiWidgetsReadASpace()

	/**
	 * The work package widgets name their scope; a project list names its project:
	 * the demo's OpenProject project `zuiddrecht` (workspace-demo
	 * demos/zuiddrecht/snapshot/openproject/seed.rb), the only one it keeps. A
	 * project it lacks answers 404 and the card says it could not be loaded.
	 *
	 * @return void
	 */
	public function testWorkPackageWidgetsNameTheirScope(): void {
		$widgets = self::placementsOf(type: 'work-packages');
		// Five boards, and the kiosk screen repeats LpToday's.
		$this->assertCount(expectedCount: 6, haystack: $widgets);
		foreach ($widgets as $widget) {
			$this->assertSame(expected: ['scope', 'project', 'limit'], actual: array_slice(array_keys($widget['content']), 0, 3));
			$this->assertContains(needle: $widget['content']['scope'], haystack: ['mine', 'project']);
			if ($widget['content']['scope'] === 'project') {
				$this->assertSame(expected: 'zuiddrecht', actual: $widget['content']['project']);
			}
		}
	}//end testWorkPackageWidgetsNameTheirScope()

	/**
	 * The case widgets read dossiq's register and schema.
	 *
	 * @return void
	 */
	public function testCaseWidgetsReadTheDossiqRegister(): void {
		$widgets = self::placementsOf(type: 'assigned-cases');
		// Four boards, and the kiosk screen repeats LpToday's.
		$this->assertCount(expectedCount: 5, haystack: $widgets);
		foreach ($widgets as $widget) {
			$this->assertSame(expected: ['register' => 'dossiq', 'schema' => 'case', 'limit' => 4], actual: array_slice($widget['content'], 0, 3));
			$this->assertArrayNotHasKey(key: 'fallback', array: $widget);
		}

		$this->assertSame(expected: [], actual: self::placementsOf(type: 'my-cases'));
	}//end testCaseWidgetsReadTheDossiqRegister()

	/**
	 * The pie chart and the graph carry their entered values in the preset shape.
	 *
	 * @return void
	 */
	public function testChartsCarryTheirEnteredValues(): void {
		[$pie] = self::placementsOf(type: 'pie-chart');
		$this->assertSame(expected: 'manual', actual: $pie['content']['source']);
		$this->assertSame(expected: 312, actual: array_sum($pie['content']['series']));
		$this->assertCount(expectedCount: count($pie['content']['series']), haystack: $pie['content']['labels']);
		$this->assertTrue(condition: $pie['content']['showTotal']);

		[$graph] = self::placementsOf(type: 'graph');
		$this->assertSame(expected: 'manual', actual: $graph['content']['source']);
		$this->assertSame(expected: ['column', 'line'], actual: array_column($graph['content']['series'], 'type'));
		foreach ($graph['content']['series'] as $series) {
			$this->assertCount(expectedCount: count($graph['content']['categories']), haystack: $series['data']);
		}

		$this->assertArrayNotHasKey(key: 'fallback', array: $pie);
		$this->assertArrayNotHasKey(key: 'fallback', array: $graph);
	}//end testChartsCarryTheirEnteredValues()

	/**
	 * The management board's "Koppelingen van dit dashboard" card is the
	 * connections widget, with the old text card as its fallback.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-dashboard-connections-widget/specs/app-connections/spec.md#requirement-req-lp-conn-005-a-dashboard-shows-the-state-of-its-own-connections
	 */
	public function testTheManagementBoardShowsItsConnections(): void {
		[$card] = self::placementsOf(type: 'connections');
		$this->assertSame(expected: 'Koppelingen van dit dashboard', actual: $card['customTitle']);
		$this->assertSame(expected: 'text', actual: $card['fallback']['widgetId']);
	}//end testTheManagementBoardShowsItsConnections()

	/**
	 * "Uitgaven per afdeling" sums shillinq's supplier invoices per department
	 * in euros (the register keeps cents), and its reader may read them.
	 *
	 * @return void
	 */
	public function testTheManagementBoardChartsSpendFromShillinq(): void {
		$this->assertSame(expected: [], actual: self::placementsOf(type: 'spend-analytics'));

		$seed  = self::seed();
		$spend = null;
		foreach ($seed['dashboards'] as $dashboard) {
			foreach ($dashboard['widgets'] as $widget) {
				if (($widget['customTitle'] ?? '') === 'Uitgaven per afdeling') {
					$this->assertSame(expected: 'LpManagement', actual: $dashboard['board']);
					$spend = $widget;
				}
			}
		}

		$this->assertNotNull(actual: $spend);
		$this->assertSame(expected: 'chart', actual: $spend['widgetId']);
		$source = $spend['content']['dataSource'];
		$this->assertSame(expected: ['shillinq', 'SupplierInvoice'], actual: [$source['register'], $source['schema']]);
		$this->assertSame(expected: ['field' => 'costCenter', 'metric' => 'sum', 'metricField' => 'totalExclVat'], actual: array_intersect_key($source['groupBy'], array_flip(['field', 'metric', 'metricField'])));
		$this->assertSame(expected: 100, actual: $spend['content']['props']['valueFormat']['divisor']);
		$this->assertStringStartsWith(prefix: 'Inkoopfacturen', string: $spend['content']['footnote']);

		$hanneke = array_values(array_filter($seed['users'], static fn (array $user): bool => $user['id'] === 'hanneke'))[0];
		$this->assertContains(needle: 'shillinq_auditor', haystack: $hanneke['groups']);
		$this->assertContains(needle: 'shillinq_auditor', haystack: array_column($seed['groups'], 'id'));
	}//end testTheManagementBoardChartsSpendFromShillinq()

	/**
	 * The shared boards draw their widget cards without an Actions menu, as
	 * the personal ones do.
	 *
	 * @return void
	 */
	public function testSharedBoardWidgetsHaveNoActionsMenu(): void {
		foreach (self::seed()['dashboards'] as $dashboard) {
			if (in_array(needle: $dashboard['board'], haystack: ['LpDepartment', 'LpManagement'], strict: true) === false) {
				continue;
			}

			foreach ($dashboard['widgets'] as $widget) {
				// A section heading and the title widget are chromeless (WidgetWrapper isChromelessType): no card
				// header, so no Actions menu to hide; the title widget carries More (29 Nov decision).
				$chromeless = in_array(needle: $widget['widgetId'] ?? '', haystack: ['section-heading', 'title'], strict: true);
				if (isset($widget['widgetId']) === false || $chromeless === true) {
					continue;
				}

				$this->assertFalse(condition: $widget['content']['showActions'] ?? true, message: $dashboard['board'] . ' ' . $widget['widgetId']);
			}
		}
	}//end testSharedBoardWidgetsHaveNoActionsMenu()

	/**
	 * A container's children name their widget type under `type`, the key the
	 * container renders them by.
	 *
	 * @return void
	 */
	public function testContainerChildrenNameTheirType(): void {
		$containers = self::placementsOf(type: 'container');
		$this->assertNotSame(expected: [], actual: $containers);
		foreach ($containers as $container) {
			foreach ($container['content']['placements'] as $child) {
				$this->assertSame(expected: 'stat', actual: $child['type'] ?? null);
				// The container's inner grid has four columns (REQ-CONT-002).
				$this->assertSame(expected: 1, actual: $child['gridWidth']);
				$this->assertLessThan(maximum: 4, actual: $child['gridX']);
				// A dossiq case carries the role of its status (statusType.role), the same for every case type.
				$role = $child['content']['source']['filter']['statusRole'] ?? null;
				if ($role !== null) {
					$this->assertContains(
						needle: $role,
						haystack: ['intake', 'pending-info', 'in-progress', 'review', 'closed', 'stranded']
					);
				}
				$this->assertArrayNotHasKey(key: 'widgetId', array: $child);
			}
		}
	}//end testContainerChildrenNameTheirType()

	/**
	 * The management board's four permit tiles read the facts a dossiq case
	 * carries: every application, the decided ones, the ones decided within
	 * the term and the average turnaround in days.
	 *
	 * @return void
	 */
	public function testPermitTilesReadTheCaseFacts(): void {
		$tiles = [];
		foreach (self::placementsOf(type: 'container') as $container) {
			foreach ($container['content']['placements'] as $child) {
				$tiles[$child['content']['label']] = $child['content']['source'];
			}
		}

		$this->assertSame(expected: ['Aanvragen', 'Afgehandeld', 'Binnen de termijn', 'Doorlooptijd'], actual: array_keys($tiles));
		$this->assertSame(expected: 'count', actual: $tiles['Aanvragen']['metric']);
		$this->assertSame(expected: [], actual: $tiles['Aanvragen']['filter']);
		$this->assertSame(expected: 'startDate', actual: $tiles['Aanvragen']['periodField']);
		$this->assertSame(expected: ['statusRole' => 'closed'], actual: $tiles['Afgehandeld']['filter']);
		$this->assertSame(expected: ['decidedWithinTerm' => true], actual: $tiles['Binnen de termijn']['filter']);
		$this->assertSame(expected: 'avg', actual: $tiles['Doorlooptijd']['metric']);
		$this->assertSame(expected: 'turnaroundDays', actual: $tiles['Doorlooptijd']['field']);
		foreach (['Afgehandeld', 'Binnen de termijn', 'Doorlooptijd'] as $decided) {
			$this->assertSame(expected: 'endDate', actual: $tiles[$decided]['periodField'], message: $decided);
		}
	}//end testPermitTilesReadTheCaseFacts()

	/**
	 * The management board's 'Permits this month' counts follow the
	 * dashboard period, so its header offers the period choice LpManagement
	 * draws (REQ-DPD-002): every stat in a container names the case's date.
	 *
	 * @return void
	 */
	public function testContainerStatsFollowThePeriod(): void {
		foreach (self::placementsOf(type: 'container') as $container) {
			foreach ($container['content']['placements'] as $child) {
				$this->assertContains(needle: $child['content']['source']['periodField'] ?? null, haystack: ['startDate', 'endDate']);
			}
		}
	}//end testContainerStatsFollowThePeriod()

	/**
	 * The public start page and every kiosk entry are seeded dashboards, and
	 * Communications may write announcements (LpPublic, LpKiosk, LpAnnouncements).
	 *
	 * @return void
	 */
	public function testPublishingNamesSeededDashboards(): void {
		$seed  = self::seed();
		$uuids = array_column(array: $seed['dashboards'], column_key: 'uuid');
		$this->assertContains(needle: $seed['publishing']['startPage'], haystack: $uuids);
		// The seed never switches the start page on: it would take over the plain login address.
		$this->assertFalse(condition: $seed['publishing']['enableStartPage']);
		foreach ($seed['publishing']['kioskPlaylists'] as $playlist) {
			$this->assertCount(expectedCount: 4, haystack: $playlist['entries']);
			foreach ($playlist['entries'] as $entry) {
				$this->assertContains(needle: $entry['dashboardUuid'], haystack: $uuids);
			}
		}

		$this->assertContains(needle: 'communicatie', haystack: $seed['adminSettings']['announcement_editor_groups']);
	}//end testPublishingNamesSeededDashboards()

	/**
	 * Every "Nieuwe collega's" placement lists new colleagues by start date
	 * (`selectionMode: 'new'`, the spec's default windows), not by account age.
	 *
	 * @spec openspec/changes/archive/2026-11-25-people-new-colleagues/specs/people-widget/spec.md#requirement-the-people-widget-can-list-new-colleagues-req-ppl-014
	 *
	 * @return void
	 */
	public function testNewColleaguePlacementsListByStartDate(): void {
		$placements = array_values(
			array: array_filter(
				array: self::placementsOf(type: 'people'),
				callback: static fn (array $widget): bool => ($widget['customTitle'] ?? '') === "Nieuwe collega's"
			)
		);
		$this->assertNotEmpty(actual: $placements);
		foreach ($placements as $placement) {
			$this->assertSame(expected: 'new', actual: $placement['content']['selectionMode']);
			$this->assertSame(expected: 30, actual: $placement['content']['newSinceDays']);
			$this->assertSame(expected: 14, actual: $placement['content']['newUntilDays']);
		}
	}//end testNewColleaguePlacementsListByStartDate()

	/**
	 * "Nieuwe collega's", "Verjaardagen" and the department's "Collega's" are
	 * lists to read, drawn without a search box (boards LpToday, LpIntranet,
	 * LpDepartment); "Vind een collega op expertise" keeps its search.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-010-demo-seed-of-the-boards
	 *
	 * @return void
	 */
	public function testListPeoplePlacementsHaveNoSearchBox(): void {
		$seen = [];
		foreach (self::placementsOf(type: 'people') as $placement) {
			$title = (string)($placement['customTitle'] ?? '');
			$seen[$title] = true;
			$expected = in_array(needle: $title, haystack: ["Nieuwe collega's", 'Verjaardagen', "Collega's"], strict: true) === false;
			$this->assertSame(
				expected: $expected,
				actual: ($placement['content']['showSearch'] ?? true),
				message: $title
			);
		}

		$this->assertArrayHasKey(key: 'Verjaardagen', array: $seen);
		$this->assertArrayHasKey(key: 'Vind een collega op expertise', array: $seen);
	}//end testListPeoplePlacementsHaveNoSearchBox()
	/**
	 * A markdown table in a text widget a third of the board wide fits its
	 * widget: no cell is longer than a narrow column holds, in Dutch or in
	 * English, so the last column is not clipped (the opening hours on LpToday).
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-010-demo-seed-of-the-boards
	 *
	 * @return void
	 */
	public function testNarrowTextTablesFitTheirWidget(): void {
		$english = json_decode(json: (string)file_get_contents(self::SEED), associative: true);
		$tables  = 0;
		foreach ([self::seed(), $english] as $seed) {
			foreach ($seed['dashboards'] as $dashboard) {
				foreach ($dashboard['widgets'] as $widget) {
					if (($widget['widgetId'] ?? null) !== 'text' || (int)($widget['gridWidth'] ?? 12) > 4) {
						continue;
					}

					preg_match_all('/^\|(.+)\|$/m', (string)($widget['content']['text'] ?? ''), $rows);
					foreach ($rows[1] as $row) {
						$tables++;
						foreach (explode('|', $row) as $cell) {
							$this->assertLessThanOrEqual(
								maximum: 12,
								actual: mb_strlen(trim($cell)),
								message: ($widget['customTitle'] ?? '').': "'.trim($cell).'" is too wide for a narrow table'
							);
						}
					}
				}
			}
		}

		$this->assertGreaterThan(minimum: 0, actual: $tables);
	}//end testNarrowTextTablesFitTheirWidget()
}//end class

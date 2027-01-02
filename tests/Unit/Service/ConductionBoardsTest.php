<?php

/**
 * ConductionBoardsTest
 *
 * The Conduction start page (board conduction/LpToday with the today-first
 * hero) as shipped template and as demo seed, and the Common Ground
 * workspace template (board commonground/LpWorkspace).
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
 * @spec openspec/changes/conduction-dashboard-seed/specs/admin-templates/spec.md
 * @spec openspec/changes/conduction-dashboard-seed/specs/demo-seed/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\DemoSeedFolder;
use OCA\LaunchPad\Service\ShippedTemplateService;
use PHPUnit\Framework\TestCase;

/**
 * Reads data/templates/conduction.json, data/templates/commonground-werkplek.json
 * and data/demo-seed/conduction-boards.json.
 */
class ConductionBoardsTest extends TestCase {

	/**
	 * The keys a template placement carries that a seed placement leaves to the loader.
	 */
	private const TEMPLATE_ONLY_KEYS = ['isCompulsory', 'isVisible', 'customIcon', 'sortOrder'];

	/**
	 * A JSON file under data/.
	 *
	 * @param string $path The path below data/.
	 *
	 * @return array<string, mixed>
	 */
	private static function data(string $path): array {
		$raw = (string) file_get_contents(filename: dirname(__DIR__, 3).'/data/'.$path);

		return json_decode(json: $raw, associative: true, flags: JSON_THROW_ON_ERROR);
	}//end data()

	/**
	 * The widgets of a shipped template.
	 *
	 * @param string $templateId The template id.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function templateWidgets(string $templateId): array {
		return self::data(path: 'templates/'.$templateId.'.json')['dashboard']['widgets'];
	}//end templateWidgets()

	/**
	 * Field names per `register/schema`, from tests/fixtures/registers.
	 *
	 * @return array<string, list<string>>
	 */
	private static function schemas(): array {
		$schemas = [];
		foreach ((array) glob(dirname(__DIR__, 2).'/fixtures/registers/*.json') as $file) {
			$fixture = json_decode(json: (string) file_get_contents((string) $file), associative: true, flags: JSON_THROW_ON_ERROR);
			$schemas[$fixture['register'].'/'.$fixture['schema']] = $fixture['properties'];
		}

		return $schemas;
	}//end schemas()

	/**
	 * Both templates ship, in Dutch. The Conduction template opens with the hero (board
	 * conduction/LpToday has no page title row above it); the Common Ground one opens with
	 * the title and then the hero.
	 *
	 * @return void
	 */
	public function testBothTemplatesShipAndOpenWithTheHero(): void {
		$this->assertContains(needle: 'conduction', haystack: ShippedTemplateService::SHIPPED_IDS);
		$this->assertContains(needle: 'commonground-werkplek', haystack: ShippedTemplateService::SHIPPED_IDS);
		foreach (['conduction', 'commonground-werkplek'] as $id) {
			$definition = self::data(path: 'templates/'.$id.'.json');
			$this->assertSame(expected: 'nl', actual: $definition['language']);
			$widgets = $definition['dashboard']['widgets'];
			$hero = ($id === 'conduction') ? 0 : 1;
			$this->assertSame(expected: ($id === 'conduction') ? ['today-first'] : ['title', 'today-first'], actual: array_slice(array_column(array: $widgets, column_key: 'widgetId'), 0, $hero + 1), message: $id);
			$this->assertSame(expected: 1, actual: $widgets[$hero]['isCompulsory'], message: $id);
			$this->assertSame(expected: ($id === 'conduction') ? 8 : 12, actual: $widgets[$hero]['gridWidth'], message: $id);
		}
	}//end testBothTemplatesShipAndOpenWithTheHero()

	/**
	 * Board conduction/LpToday's top row (Ruben, 20 Dec 2026): the hero takes 8 of 12 columns and 4 rows, and the
	 * weather takes 2 columns next to it, and the hours card "Uren deze week" the last 2 (lane hours-kpi-1220).
	 * The template and the seed's Vandaag agree.
	 *
	 * @return void
	 */
	public function testTheConductionTopRowIsHeroAndWeather(): void {
		$seed = array_values(
			array_filter(self::data(path: 'demo-seed/conduction-boards.json')['dashboards'], static fn (array $d): bool => $d['name'] === 'Vandaag')
		);
		foreach (['template' => self::templateWidgets(templateId: 'conduction'), 'seed' => $seed[0]['widgets']] as $where => $widgets) {
			$top = array_values(array_filter($widgets, static fn (array $w): bool => $w['gridY'] === 0));
			$this->assertSame(
				expected: [['today-first', 0, 8, 4], ['weather', 8, 2, 4], ['stat', 10, 2, 4]],
				actual: array_map(static fn (array $w): array => [$w['widgetId'], $w['gridX'], $w['gridWidth'], $w['gridHeight']], $top),
				message: $where
			);
			$this->assertSame(expected: 4, actual: min(array_map(static fn (array $w): int => $w['gridY'], array_slice($widgets, 3))), message: $where.': the KPI row starts under the top row');
		}
	}//end testTheConductionTopRowIsHeroAndWeather()

	/**
	 * The hero is configuration: at most one primary and one secondary action, each a path
	 * here, at most five rows, and every field its counts and sources name exists in its schema.
	 *
	 * @return void
	 */
	public function testTheHeroReadsFieldsItsSchemasHave(): void {
		$schemas = self::schemas();
		foreach (['conduction', 'commonground-werkplek'] as $id) {
			$hero = self::templateWidgets(templateId: $id)[($id === 'conduction') ? 0 : 1]['content'];
			$this->assertSame(expected: ['primary', 'secondary'], actual: array_column(array: $hero['actions'], column_key: 'variant'), message: $id);
			foreach ($hero['actions'] as $action) {
				$this->assertMatchesRegularExpression(pattern: '#^/(?!/)#', string: $action['href']);
			}

			$this->assertLessThanOrEqual(maximum: 5, actual: $hero['limit']);
			$sources = [];
			foreach ($hero['summary']['counts'] as $count) {
				if (($count['type'] ?? 'register') === 'register') {
					$sources[] = $count;
				}
			}

			foreach ($hero['sources'] as $source) {
				if (($source['kind'] ?? '') !== 'calendar') {
					$sources[] = $source['source'];
				}
			}

			foreach ($sources as $source) {
				$key = $source['register'].'/'.$source['schema'];
				$this->assertArrayHasKey(key: $key, array: $schemas, message: 'no field list for '.$key);
				foreach (array_keys($source['filter'] ?? []) as $filterKey) {
					// `_order[deadline]` and `deadline[lt]` both name `deadline`.
					$named = preg_replace(pattern: '/^_order\[(.*)\]$/', replacement: '$1', subject: (string) $filterKey);
					$field = preg_replace(pattern: '/\[.*$/', replacement: '', subject: $named);
					$this->assertContains(needle: $field, haystack: $schemas[$key], message: $id.' filters '.$key.' on '.$field);
				}
			}
		}//end foreach
	}//end testTheHeroReadsFieldsItsSchemasHave()

	/**
	 * The banner's ticket count and the Klanttickets figure beside it count the same tickets
	 * (lane widget-subscriptions-1223: the banner said 0 waiting while the figure said 1 open).
	 *
	 * @return void
	 */
	public function testTheBannerAndTheTicketFigureCountTheSameTickets(): void {
		$seed = array_values(
			array_filter(self::data(path: 'demo-seed/conduction-boards.json')['dashboards'], static fn (array $d): bool => $d['name'] === 'Vandaag')
		);
		foreach (['template' => self::templateWidgets(templateId: 'conduction'), 'seed' => $seed[0]['widgets']] as $where => $widgets) {
			$tickets = array_values(array_filter($widgets[0]['content']['summary']['counts'], static fn (array $c): bool => $c['name'] === 'tickets'));
			$figure  = array_values(array_filter($widgets, static fn (array $w): bool => ($w['content']['label'] ?? '') === 'Klanttickets'));
			$this->assertCount(expectedCount: 1, haystack: $tickets, message: $where);
			$this->assertCount(expectedCount: 1, haystack: $figure, message: $where);
			$source = $figure[0]['content']['source'];
			$this->assertSame(
				expected: [$source['register'], $source['schema'], $source['filter']],
				actual: [$tickets[0]['register'], $tickets[0]['schema'], $tickets[0]['filter']],
				message: $where
			);
		}
	}//end testTheBannerAndTheTicketFigureCountTheSameTickets()

	/**
	 * Board conduction/LpToday's blocks without a data source are not placed with made-up numbers.
	 *
	 * @return void
	 */
	public function testTheConductionPageFakesNoFigures(): void {
		$titles = array_filter(array_column(array: self::templateWidgets(templateId: 'conduction'), column_key: 'customTitle'));
		foreach (['Upgrades gepland', 'Uptime klanten', 'Installaties deze week'] as $gap) {
			$this->assertNotContains(needle: $gap, haystack: $titles);
		}

		$this->assertSame(
			expected: ['Weer', 'Mijn taken', 'Vandaag', 'Mail'],
			actual: array_values($titles)
		);
	}//end testTheConductionPageFakesNoFigures()

	/**
	 * Conduction staff's cases are their customer tickets in pipelinq: the hero's primary
	 * action, the "Klanttickets" figure and every list of the page read pipelinq, none dossiq.
	 *
	 * @return void
	 */
	public function testTheConductionCasesAreThePipelinqTickets(): void {
		$widgets = self::templateWidgets(templateId: 'conduction');
		$primary = array_values(array_filter($widgets[0]['content']['actions'], static fn (array $action): bool => $action['variant'] === 'primary'));
		$this->assertSame(expected: ['Naar mijn zaken', '/apps/pipelinq/tickets'], actual: [$primary[0]['label'], $primary[0]['href']]);

		$cases = array_values(array_filter($widgets, static fn (array $w): bool => ($w['content']['label'] ?? '') === 'Klanttickets'));
		$this->assertCount(expectedCount: 1, haystack: $cases);
		$this->assertSame(expected: ['pipelinq', 'ticket'], actual: [$cases[0]['content']['source']['register'], $cases[0]['content']['source']['schema']]);
		$this->assertSame(expected: '/index.php/apps/pipelinq/tickets', actual: $cases[0]['content']['link']);

		// The Issues figure is the only reader of dossiq (Conduction's own work issues), never as "my cases".
		$dossiq = array_values(
			array_filter($widgets, static fn (array $w): bool => str_contains((string) json_encode($w), '"dossiq"'))
		);
		$this->assertSame(expected: ['Issues'], actual: array_column(array_column(array: $dossiq, column_key: 'content'), 'label'));
	}//end testTheConductionCasesAreThePipelinqTickets()

	/**
	 * Board conduction/LpToday (lean, 20 Dec 2026): under the KPI row, Mijn taken, Vandaag and Mail share
	 * one row of three columns. Mail is the Nextcloud Mail app's unread widget, read through Launchpad's own
	 * items route (the Dashboard app is off on cloud), with its view-all link in the footer.
	 *
	 * @return void
	 */
	public function testTasksAgendaAndMailShareOneRow(): void {
		$byTitle = array_column(array: self::templateWidgets(templateId: 'conduction'), column_key: null, index_key: 'customTitle');
		$cells   = [];
		foreach (['Mijn taken', 'Vandaag', 'Mail'] as $title) {
			$cells[] = [$byTitle[$title]['gridX'], $byTitle[$title]['gridY'], $byTitle[$title]['gridWidth'], $byTitle[$title]['gridHeight']];
		}

		$this->assertSame(expected: [[0, 6, 4, 6], [4, 6, 4, 6], [8, 6, 4, 6]], actual: $cells);
		$mail = $byTitle['Mail'];
		$this->assertSame(expected: ['nc-widget', 'mail-unread'], actual: [$mail['widgetId'], $mail['content']['widgetId']]);
		$this->assertTrue(condition: $mail['content']['hideWhenUnavailable']);
		$this->assertSame(expected: ['label' => 'Alle mail', 'href' => '/index.php/apps/mail/'], actual: $mail['content']['headerLink']);
		$this->assertSame(expected: 'All mail', actual: self::data(path: 'templates/conduction.en.json')['strings']['Alle mail']);
		// The board rules off the task list under its title (content.listHead).
		$this->assertTrue(condition: $byTitle['Mijn taken']['content']['listHead']);
	}//end testTasksAgendaAndMailShareOneRow()

	/**
	 * Vandaag fills the screen and its bottom row shares one height (Ruben, 20 Dec 2026): the hero asks
	 * the dashboard to fill the height (content.fillHeight) and, like the KPI row, keeps its own rows
	 * (fitRows), so the remaining height goes to Mijn taken, Vandaag and Mail. None of those three keeps
	 * the height of its content, so the row has one height and its lists scroll inside their card. No
	 * section heading sits between the hero and the KPI row. Template and seed alike.
	 *
	 * @return void
	 */
	public function testVandaagFillsTheScreenWithOneRowHeight(): void {
		$seed = array_values(
			array_filter(self::data(path: 'demo-seed/conduction-boards.json')['dashboards'], static fn (array $d): bool => $d['name'] === 'Vandaag')
		);
		$this->assertCount(expectedCount: 1, haystack: $seed);
		foreach (['template' => self::templateWidgets(templateId: 'conduction'), 'seed' => $seed[0]['widgets']] as $where => $widgets) {
			$this->assertSame(expected: 'today-first', actual: $widgets[0]['widgetId'], message: $where);
			$this->assertTrue(condition: $widgets[0]['content']['fillHeight'], message: $where);
			$this->assertTrue(condition: $widgets[0]['content']['fitRows'], message: $where);
			$this->assertNotContains(needle: 'section-heading', haystack: array_column(array: $widgets, column_key: 'widgetId'), message: $where);

			$filled = 0;
			foreach ($widgets as $widget) {
				if ($widget['widgetId'] === 'stat') {
					$this->assertTrue(condition: $widget['content']['fitRows'], message: $where);
				}

				if (in_array(needle: ($widget['customTitle'] ?? null), haystack: ['Mijn taken', 'Vandaag', 'Mail'], strict: true) === true) {
					$filled++;
					$this->assertArrayNotHasKey(key: 'sizeToContent', array: $widget['content'], message: $where.' '.$widget['customTitle']);
					$this->assertArrayNotHasKey(key: 'fitRows', array: $widget['content'], message: $where.' '.$widget['customTitle']);
				}
			}

			$this->assertSame(expected: 3, actual: $filled, message: $where);
		}//end foreach

		$template = self::templateWidgets(templateId: 'conduction');
		$this->assertSame(expected: range(0, count($template) - 1), actual: array_column(array: $template, column_key: 'sortOrder'));
	}//end testVandaagFillsTheScreenWithOneRowHeight()

	/**
	 * The widgets Ruben took off the main board (20 Dec 2026) live on their own dashboards: Sales (Leads,
	 * the pipeline, Mijn leads with its open and weighted footer), Service (Klanttickets and Omgevingen, the
	 * ticket list, Team Dienstverlening with its Werkbord link) and Development (Issues and the open issues).
	 * Each opens with "Van Conduction" as a narrow strip across the full width.
	 *
	 * @return void
	 */
	public function testEachTeamHasItsOwnDashboard(): void {
		$expected = [
			'conduction-sales'       => ['Sales', ['Van Conduction', 'Leads', 'Pijplijn per fase', 'Mijn leads']],
			'conduction-service'     => ['Service', ['Van Conduction', 'Klanttickets', 'Omgevingen', 'Klanttickets', 'Team Dienstverlening']],
			'conduction-development' => ['Development', ['Van Conduction', 'Issues', 'Open issues']],
		];
		foreach ($expected as $id => [$name, $titles]) {
			$this->assertContains(needle: $id, haystack: ShippedTemplateService::SHIPPED_IDS);
			$definition = self::data(path: 'templates/'.$id.'.json');
			$this->assertSame(expected: [$id, 'nl', $name], actual: [$definition['templateId'], $definition['language'], $definition['dashboard']['name']]);
			$widgets = $definition['dashboard']['widgets'];
			$this->assertSame(
				expected: $titles,
				actual: array_map(static fn (array $w): string => (string) ($w['customTitle'] ?? $w['content']['label']), $widgets),
				message: $id
			);
			$strip = $widgets[0];
			$this->assertSame(expected: ['announcements', 0, 0, 12, 2], actual: [$strip['widgetId'], $strip['gridX'], $strip['gridY'], $strip['gridWidth'], $strip['gridHeight']], message: $id);
			$this->assertSame(expected: 1, actual: $strip['content']['limit'], message: $id);
			$this->assertFileExists(filename: dirname(__DIR__, 3).'/data/templates/'.$id.'.en.json');
		}

		$sales = array_column(array: self::templateWidgets(templateId: 'conduction-sales'), column_key: null, index_key: 'customTitle');
		$this->assertSame(expected: 'Open: {sum} · gewogen {weighted}', actual: $sales['Mijn leads']['content']['footerSum']['text']);
		$this->assertSame(expected: [['label' => 'Alle leads', 'href' => '/index.php/apps/pipelinq/leads']], actual: $sales['Mijn leads']['content']['footerLinks']);
		$this->assertSame(expected: 'bar-list', actual: $sales['Pijplijn per fase']['content']['chartKind']);

		$service = self::templateWidgets(templateId: 'conduction-service');
		$team    = $service[4];
		$this->assertSame(expected: ['Werkbord', '/index.php/apps/deck/'], actual: [$team['content']['headerLink']['label'], $team['content']['headerLink']['href']]);
		$this->assertSame(expected: 'Board', actual: self::data(path: 'templates/conduction-service.en.json')['strings']['Werkbord']);

		$issues = array_column(array: self::templateWidgets(templateId: 'conduction-development'), column_key: null, index_key: 'customTitle')['Open issues'];
		$this->assertSame(
			expected: ['dossiq', 'case', ['caseTypeIdentifier' => 'conduction-issue', 'isFinalStatus' => false, 'isDraft' => false]],
			actual: [$issues['content']['register'], $issues['content']['schema'], $issues['content']['filter']]
		);
	}//end testEachTeamHasItsOwnDashboard()

	/**
	 * Mijn taken ticks a task off on OpenRegister's own task write (PATCH /api/tasks/{uid}): the nc-task
	 * projection is read-only, so the object PATCH would be refused. The undo and an uncheck reopen it.
	 *
	 * @return void
	 */
	public function testMijnTakenSavesItsTickOnTheUserTaskEndpoint(): void {
		$widgets = self::templateWidgets(templateId: 'conduction');
		$byTitle = array_column(array: $widgets, column_key: null, index_key: 'customTitle');
		$this->assertSame(
			expected: ['field' => 'status', 'doneValue' => 'completed', 'undoneValue' => 'needs-action', 'undo' => true, 'endpoint' => '/apps/openregister/api/tasks/{id}'],
			actual: $byTitle['Mijn taken']['content']['rowCheck']
		);
	}//end testMijnTakenSavesItsTickOnTheUserTaskEndpoint()

	/**
	 * Klanttickets acts on a ticket from its row (board conduction/WidgetChrome): a new ticket gets the
	 * filled "Oppakken" pill, which assigns it to the signed-in user and puts it in progress; a ticket in
	 * progress gets "Beantwoorden", which opens it in Pipelinq. On the Service dashboard, template and seed alike.
	 *
	 * @return void
	 */
	public function testKlantticketsPicksUpAndAnswersFromTheRow(): void {
		$expected = [
			[
				'label'       => 'Oppakken',
				'inline'      => true,
				'variant'     => 'primary',
				'visibleWhen' => ['field' => 'status', 'op' => 'eq', 'value' => 'new'],
				'type'        => 'patch',
				'set'         => ['status' => 'in_progress', 'assignee' => '@user'],
			],
			[
				'label'       => 'Beantwoorden',
				'inline'      => true,
				'visibleWhen' => ['field' => 'status', 'op' => 'eq', 'value' => 'in_progress'],
				'type'        => 'navigate',
				'target'      => '/index.php/apps/pipelinq/tickets/{id}',
			],
		];
		$this->assertSame(expected: $expected, actual: self::templateWidgets(templateId: 'conduction-service')[3]['content']['rowActions']);
		$seeded = [];
		foreach (self::data(path: 'demo-seed/conduction-boards.json')['dashboards'] as $dashboard) {
			foreach ($dashboard['widgets'] as $widget) {
				if (($widget['customTitle'] ?? '') === 'Klanttickets') {
					$seeded[] = $widget['content']['rowActions'] ?? null;
				}
			}
		}
		$this->assertSame(expected: [$expected], actual: $seeded);
	}//end testKlantticketsPicksUpAndAnswersFromTheRow()

	/**
	 * Vandaag draws "Deelnemen" for an event whose location is a call link (Nextcloud Talk writes the
	 * link there), and none once the call has ended (board conduction/WidgetChrome, content.joinAction).
	 *
	 * @return void
	 */
	public function testVandaagJoinsACallFromTheEventLocation(): void {
		$byTitle = array_column(array: self::templateWidgets(templateId: 'conduction'), column_key: null, index_key: 'customTitle');
		$this->assertSame(expected: ['field' => 'location', 'label' => 'Deelnemen'], actual: $byTitle['Vandaag']['content']['joinAction']);
	}//end testVandaagJoinsACallFromTheEventLocation()

	/**
	 * Every KPI card opens its own dashboard, and the main dashboard does not repeat that dashboard's
	 * widgets: no leads, tickets, issues or environments list, no team and no announcements (Sales, Service
	 * and Development carry those since 20 Dec 2026), in the template and in the seed alike.
	 *
	 * @return void
	 */
	public function testTheMainDashboardRepeatsNoKpiDashboard(): void {
		$seed = array_values(
			array_filter(self::data(path: 'demo-seed/conduction-boards.json')['dashboards'], static fn (array $d): bool => $d['name'] === 'Vandaag')
		);
		$this->assertCount(expectedCount: 1, haystack: $seed);
		foreach (['template' => self::templateWidgets(templateId: 'conduction'), 'seed' => $seed[0]['widgets']] as $where => $widgets) {
			foreach ($widgets as $widget) {
				if ($widget['widgetId'] === 'stat') {
					continue;
				}

				$source = ($widget['content']['register'] ?? '').'/'.($widget['content']['schema'] ?? '');
				$this->assertNotContains(needle: $source, haystack: ['pipelinq/lead', 'pipelinq/ticket', 'dossiq/case', 'stackiq/clientEnvironment', 'stackiq/environmentCheck'], message: $where);
				$this->assertNotContains(needle: $widget['widgetId'], haystack: ['people', 'announcements'], message: $where);
			}
		}

		$this->assertSame(expected: 25, actual: self::data(path: 'templates/conduction.json')['templateVersion']);
		$this->assertSame(expected: 23, actual: self::data(path: 'demo-seed/conduction-boards.json')['seedVersion']);
	}//end testTheMainDashboardRepeatsNoKpiDashboard()

	/**
	 * Each widget on the Vandaag board carries its own menu actions, with Dutch and English labels, in the
	 * template and in the seed alike (widget-menu-actions, launchpad#5117).
	 *
	 * @spec openspec/changes/widget-menu-actions/specs/widgets/spec.md#requirement-a-placement-adds-its-own-actions-to-its-reader-menu
	 *
	 * @return void
	 */
	public function testTheVandaagWidgetsCarryTheirOwnMenuActions(): void {
		$seed = array_values(
			array_filter(self::data(path: 'demo-seed/conduction-boards.json')['dashboards'], static fn (array $d): bool => $d['name'] === 'Vandaag')
		);
		$expected = [
			'Uren deze week'  => ['Uren boeken', 'Timer starten', 'Dag afsluiten'],
			'Klanttickets'    => ['Nieuw verzoek'],
			'Leads'           => ['Nieuwe lead'],
			'Omgevingen'      => ['Storingen bekijken'],
			'Issues'          => ['Issue melden'],
			'calendar'        => ['Vandaag', 'Nieuwe afspraak'],
			'Mail'            => ['Nieuwe mail'],
		];
		foreach (['template' => self::templateWidgets(templateId: 'conduction'), 'seed' => $seed[0]['widgets']] as $where => $widgets) {
			$found = [];
			foreach ($widgets as $widget) {
				$name = match ($widget['widgetId']) {
					'stat'     => ($widget['content']['label'] ?? ''),
					'calendar' => 'calendar',
					default    => ($widget['customTitle'] ?? ''),
				};
				foreach (($widget['content']['menuActions'] ?? []) as $action) {
					$this->assertNotSame(expected: '', actual: (string) ($action['label']['en'] ?? ''), message: "$where $name");
					$this->assertTrue(condition: isset($action['href']) || isset($action['event']), message: "$where $name");
					$found[$name][] = $action['label']['nl'];
				}
			}

			$this->assertSame(expected: $expected, actual: $found, message: $where);
		}

		$calendar = array_values(array_filter($seed[0]['widgets'], static fn (array $w): bool => $w['widgetId'] === 'calendar'));
		$this->assertSame(expected: 'cn-calendar-widget:today', actual: $calendar[0]['content']['menuActions'][0]['event']);
	}//end testTheVandaagWidgetsCarryTheirOwnMenuActions()

	/**
	 * Klanttickets, Leads and Issues carry a past-due sub-count ("12 / 3") read by the schema's own
	 * deadline field, on the same filter as the figure, and fall back to the plain caption at zero,
	 * in the templates and the seed alike.
	 *
	 * @return void
	 */
	public function testTheKpiCardsCountWhatIsPastDue(): void {
		$expected = [
			'Klanttickets' => ['slaDeadline', '@now'],
			'Leads'        => ['expectedCloseDate', '@today'],
			'Issues'       => ['deadline', '@today'],
		];
		$cards = [];
		foreach (['conduction', 'conduction-service', 'conduction-sales', 'conduction-development'] as $id) {
			$cards = array_merge($cards, self::templateWidgets(templateId: $id));
		}

		foreach (self::data(path: 'demo-seed/conduction-boards.json')['dashboards'] as $dashboard) {
			$cards = array_merge($cards, $dashboard['widgets']);
		}

		$seen = 0;
		foreach ($cards as $card) {
			$label = $card['content']['label'] ?? '';
			if ($card['widgetId'] !== 'stat' || isset($expected[$label]) === false) {
				continue;
			}

			$seen++;
			[$field, $token] = $expected[$label];
			$content = $card['content'];
			$this->assertTrue(condition: $content['captionFigure'], message: $label);
			$this->assertStringStartsWith(prefix: '{count} ', string: $content['caption'], message: $label);
			$this->assertSame(expected: ['lt' => $token], actual: $content['captionSource']['filter'][$field], message: $label);
			$this->assertSame(
				expected: $content['source']['filter'],
				actual: array_diff_key($content['captionSource']['filter'], [$field => true]),
				message: $label
			);
			$this->assertNotSame(expected: '', actual: $content['captionSource']['zeroText'], message: $label);
		}//end foreach

		$this->assertSame(expected: 12, actual: $seen);
	}//end testTheKpiCardsCountWhatIsPastDue()

	/**
	 * Vandaag marks itself while a meeting starts within half an hour, Mail while there is unread
	 * mail, in the template and the seed alike.
	 *
	 * @return void
	 */
	public function testAgendaAndMailSayWhenTheyNeedAction(): void {
		$seed = array_values(
			array_filter(self::data(path: 'demo-seed/conduction-boards.json')['dashboards'], static fn (array $d): bool => $d['name'] === 'Vandaag')
		);
		foreach (['template' => self::templateWidgets(templateId: 'conduction'), 'seed' => $seed[0]['widgets']] as $where => $widgets) {
			$byTitle = array_column(array: $widgets, column_key: null, index_key: 'customTitle');
			$this->assertSame(expected: 30, actual: $byTitle['Vandaag']['content']['attentionWithinMinutes'], message: $where);
			$this->assertTrue(condition: $byTitle['Mail']['content']['attentionWhen'], message: $where);
		}
	}//end testAgendaAndMailSayWhenTheyNeedAction()

	/**
	 * Board conduction/LpTodayAnimated: the Conduction hero draws the heartbeat hex grid,
	 * with the white emblem in its origin cell, in the template and the seed alike.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/today-first-widget/spec.md#requirement-the-welcome-banner-may-draw-the-heartbeat-hex-grid
	 */
	public function testTheConductionHeroDrawsTheHexWave(): void {
		$seed = array_values(
			array_filter(self::data(path: 'demo-seed/conduction-boards.json')['dashboards'], static fn (array $d): bool => $d['name'] === 'Vandaag')
		);
		foreach (['template' => self::templateWidgets(templateId: 'conduction')[0], 'seed' => $seed[0]['widgets'][0]] as $where => $hero) {
			$this->assertSame(expected: 'today-first', actual: $hero['widgetId'], message: $where);
			$this->assertTrue(condition: $hero['content']['hexWave'], message: $where);
			$this->assertSame(expected: '/apps/launchpad/img/conduction-logo-white.svg', actual: $hero['content']['hexWaveEmblem'], message: $where);
		}
	}//end testTheConductionHeroDrawsTheHexWave()

	/**
	 * Uren deze week (hours-kpi-1220, board conduction/LpToday top right): the viewer's humaniq hours booked
	 * this ISO week over what is left of their contract hours ("32 / 8"), 40 when no contract is on record.
	 * Configuration only: the week tokens and limitStyle "remaining" are generic stat options of
	 * nextcloud-vue. The template and the seed's Vandaag carry the same card.
	 *
	 * @return void
	 */
	public function testTheHoursCardSumsThisWeeksHumaniqHours(): void {
		$seed = array_values(
			array_filter(self::data(path: 'demo-seed/conduction-boards.json')['dashboards'], static fn (array $d): bool => $d['name'] === 'Vandaag')
		);
		foreach (['template' => self::templateWidgets(templateId: 'conduction'), 'seed' => $seed[0]['widgets']] as $where => $widgets) {
			$cards = array_values(array_filter($widgets, static fn (array $w): bool => ($w['content']['label'] ?? '') === 'Uren deze week'));
			$this->assertCount(expectedCount: 1, haystack: $cards, message: $where);
			$this->assertSame(expected: ['stat', 10, 0, 2, 4], actual: [$cards[0]['widgetId'], $cards[0]['gridX'], $cards[0]['gridY'], $cards[0]['gridWidth'], $cards[0]['gridHeight']], message: $where);
			$hours = $cards[0]['content'];
			$this->assertSame(
				expected: ['register' => 'humaniq', 'schema' => 'TimeEntry', 'metric' => 'sum', 'field' => 'hours', 'filter' => ['userId' => '@me', 'date[gte]' => '@weekStart', 'date[lt]' => '@nextWeekStart']],
				actual: $hours['source'],
				message: $where
			);
			$this->assertSame(expected: ['humaniq', 'EmploymentContract', 'max', 'hoursPerWeek', '@me'], actual: [$hours['limitSource']['register'], $hours['limitSource']['schema'], $hours['limitSource']['metric'], $hours['limitSource']['field'], $hours['limitSource']['filter']['userId']], message: $where);
			$this->assertSame(expected: [40, 'remaining', true], actual: [$hours['limit'], $hours['limitStyle'], $hours['hideWhenUnavailable']], message: $where);
			$this->assertArrayNotHasKey(key: 'icon', array: $hours, message: $where);
		}
	}//end testTheHoursCardSumsThisWeeksHumaniqHours()

	/**
	 * Board conduction/LpToday's one KPI row for Conduction staff, straight under the hero (20 Dec 2026):
	 * Klanttickets, Leads, Omgevingen and Issues, a quarter each. Every
	 * tile is counted, none has an icon, each is hidden where its app is not installed (REQ-TMPL-022).
	 * The hours card sits in the top row instead (testTheHoursCardSumsThisWeeksHumaniqHours). The board's
	 * Strategie and Kwaliteit en veiligheid have no data source yet, so they are not placed with made-up numbers.
	 *
	 * @return void
	 */
	public function testTheKpiRowsSitUnderTheirHeadings(): void {
		$widgets  = self::templateWidgets(templateId: 'conduction');
		// Ruben dropped the "Mijn werkplek" line (20 Dec 2026): the KPI row follows the hero directly.
		$headings = array_values(array_filter($widgets, static fn (array $w): bool => $w['widgetId'] === 'section-heading'));
		$this->assertSame(expected: [], actual: $headings);

		$tiles = array_values(array_filter($widgets, static fn (array $w): bool => $w['widgetId'] === 'stat' && $w['gridY'] === 4));
		$this->assertSame(
			expected: ['Klanttickets', 'Leads', 'Omgevingen', 'Issues'],
			actual: array_column(array_column(array: $tiles, column_key: 'content'), 'label')
		);
		$this->assertSame(
			expected: [[0, 4, 3], [3, 4, 3], [6, 4, 3], [9, 4, 3]],
			actual: array_map(static fn (array $t): array => [$t['gridX'], $t['gridY'], $t['gridWidth']], $tiles)
		);
		foreach ($tiles as $tile) {
			$this->assertTrue(condition: $tile['content']['hideWhenUnavailable']);
			$this->assertArrayNotHasKey(key: 'icon', array: $tile['content']);
			$this->assertArrayNotHasKey(key: 'staticValue', array: $tile['content']);
			$this->assertSame(expected: 'count', actual: $tile['content']['source']['metric']);
		}

		// One caption line under the number (stacked), never a second note line that clips. Omgevingen
		// is the exception: its red fault count stands AFTER the green number, beside it (round 6 (c)).
		foreach ($tiles as $index => $tile) {
			if ($index === 2) {
				$this->assertArrayNotHasKey(key: 'layout', array: $tile['content']);
			} else {
				$this->assertSame(expected: 'stacked', actual: $tile['content']['layout']);
			}

			$this->assertArrayNotHasKey(key: 'note', array: $tile['content']);
		}

		$sources = array_map(
			static fn (array $tile): array => [
				$tile['content']['source']['register'],
				$tile['content']['source']['schema'],
				$tile['content']['source']['filter'],
			],
			$tiles
		);
		$this->assertSame(
			expected: [
				['pipelinq', 'ticket', ['assignee' => '@me', 'status' => ['new', 'in_progress', 'awaiting_customer']]],
				['pipelinq', 'lead', ['status' => ['open']]],
				['stackiq', 'clientEnvironment', ['status' => ['active']]],
				['dossiq', 'case', ['caseTypeIdentifier' => 'conduction-issue', 'isFinalStatus' => false, 'isDraft' => false]],
			],
			actual: $sources
		);
		// Issues are Conduction's own work issues: open dossiq cases of case type "Issue"; the card
		// opens dossiq's case list with the same filter (its index page reads filters from the query).
		// With none past due the caption reads "open issues" (the sub-count's zeroText).
		$this->assertSame(expected: ['open issues', '/index.php/apps/dossiq/cases?caseTypeIdentifier=conduction-issue&isFinalStatus=false&isDraft=false'], actual: [$tiles[3]['content']['captionSource']['zeroText'], $tiles[3]['content']['link']]);

		// Omgevingen: the active environments (stackiq's schema clientEnvironment) as a green number,
		// then the environments whose workplace check has failed as a red figure after the count;
		// none, no figure. Stackiq keeps one current check per environment and service, so counting
		// the failed workplace checks counts environments, not checks.
		$omgevingen = $tiles[2]['content'];
		$this->assertSame(expected: 'success', actual: $omgevingen['variant']);
		$this->assertSame(expected: '{count} met een storing', actual: $omgevingen['caption']);
		// The fault count stands as a smaller red figure after the green one (nextcloud-vue captionFigure).
		$this->assertTrue(condition: $omgevingen['captionFigure']);
		$this->assertSame(
			expected: ['register' => 'stackiq', 'schema' => 'environmentCheck', 'metric' => 'count', 'filter' => ['service' => ['workplace'], 'state' => ['failed']]],
			actual: $omgevingen['captionSource']
		);
		$this->assertSame(expected: [['op' => 'gt', 'value' => 0, 'variant' => 'error']], actual: $omgevingen['captionVariantWhen']);
	}//end testTheKpiRowsSitUnderTheirHeadings()

	/**
	 * The Common Ground workspace names no operator or hosting partner.
	 *
	 * @return void
	 */
	public function testTheCommonGroundWorkspaceNamesNoOperator(): void {
		$raw = (string) file_get_contents(filename: dirname(__DIR__, 3).'/data/templates/commonground-werkplek.json');
		foreach (['Centric', 'Conduction', 'Zuiddrecht'] as $name) {
			$this->assertStringNotContainsStringIgnoringCase(needle: $name, haystack: $raw);
		}
	}//end testTheCommonGroundWorkspaceNamesNoOperator()

	/**
	 * Each seed page is its shipped template (Vandaag is `conduction`, the team dashboards are
	 * `conduction-sales`, `-service` and `-development`), so the two cannot drift apart.
	 *
	 * @return void
	 */
	public function testTheSeedPageIsTheTemplate(): void {
		$seed   = self::data(path: 'demo-seed/conduction-boards.json');
		$boards = [
			'conduction/LpToday'       => 'conduction',
			'conduction/LpSales'       => 'conduction-sales',
			'conduction/LpService'     => 'conduction-service',
			'conduction/LpDevelopment' => 'conduction-development',
		];
		$this->assertSame(expected: array_keys($boards), actual: array_column(array: $seed['dashboards'], column_key: 'board'));
		foreach ($seed['dashboards'] as $page) {
			$expected = array_map(
				static function (array $widget): array {
					$widget = array_diff_key($widget, array_flip(self::TEMPLATE_ONLY_KEYS));
					return array_filter($widget, static fn (mixed $value): bool => $value !== null && $value !== []);
				},
				self::templateWidgets(templateId: $boards[$page['board']])
			);
			$this->assertSame(expected: $expected, actual: $page['widgets'], message: $page['board']);
			$this->assertSame(expected: 'conduction-dienstverlening', actual: $page['group'], message: $page['board']);
		}
	}//end testTheSeedPageIsTheTemplate()

	/**
	 * The board's team starts on the page; the first-run user starts empty; every address is made up.
	 *
	 * @return void
	 */
	public function testTheTeamStartsOnTheBoardsPage(): void {
		$seed = self::data(path: 'demo-seed/conduction-boards.json');
		$page = $seed['dashboards'][0];
		$this->assertSame(expected: ['noor', 'jules', 'sam', 'fenna'], actual: $page['defaultFor']);
		$this->assertSame(expected: 'conduction-dienstverlening', actual: $page['group']);
		foreach ($seed['users'] as $user) {
			$this->assertStringEndsWith(suffix: '@conduction.example', string: $user['email'], message: $user['id']);
		}

		$this->assertFileExists(filename: DemoSeedFolder::directory().'conduction-boards.en.json');
	}//end testTheTeamStartsOnTheBoardsPage()
}//end class

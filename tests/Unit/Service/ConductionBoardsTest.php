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
			$this->assertSame(expected: 12, actual: $widgets[$hero]['gridWidth'], message: $id);
		}
	}//end testBothTemplatesShipAndOpenWithTheHero()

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

			$this->assertLessThanOrEqual(expected: 5, actual: $hero['limit']);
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
			expected: ['Mijn taken', 'Vandaag', 'Klanttickets', 'Team Dienstverlening', 'Van Conduction'],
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
	 * Board conduction/LpToday's last row: the team card takes one of three columns with its Werkbord link,
	 * and the "Van Conduction" card spans the other two beside it (grid-column: span 2 on the board).
	 *
	 * @return void
	 */
	public function testTheTeamAndTheNewsShareOneRow(): void {
		$widgets = self::templateWidgets(templateId: 'conduction');
		$byTitle = array_column(array: $widgets, column_key: null, index_key: 'customTitle');
		$team    = $byTitle['Team Dienstverlening'];
		$news    = $byTitle['Van Conduction'];
		$this->assertSame(expected: [0, 18, 4, 5], actual: [$team['gridX'], $team['gridY'], $team['gridWidth'], $team['gridHeight']]);
		$this->assertSame(expected: [4, 18, 8, 5], actual: [$news['gridX'], $news['gridY'], $news['gridWidth'], $news['gridHeight']]);
		$link    = $team['content']['headerLink'];
		$this->assertSame(expected: ['Werkbord', '/index.php/apps/deck/'], actual: [$link['label'], $link['href']]);
		$this->assertSame(expected: 'Board', actual: self::data(path: 'templates/conduction.en.json')['strings']['Werkbord']);
		// The board rules off the task list under its title (content.listHead).
		$this->assertTrue(condition: $byTitle['Mijn taken']['content']['listHead']);
	}//end testTheTeamAndTheNewsShareOneRow()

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
	 * progress gets "Beantwoorden", which opens it in Pipelinq. Template and seed alike.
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
		$byTitle = array_column(array: self::templateWidgets(templateId: 'conduction'), column_key: null, index_key: 'customTitle');
		$this->assertSame(expected: $expected, actual: $byTitle['Klanttickets']['content']['rowActions']);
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
	 * widgets: no leads list (the Commercial dashboard) and no environments list (the Omgevingen dashboard),
	 * in the template and in the seed alike.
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
				$this->assertNotContains(needle: $source, haystack: ['pipelinq/lead', 'stackiq/clientEnvironment', 'stackiq/environmentCheck'], message: $where);
			}
		}

		$this->assertSame(expected: 19, actual: self::data(path: 'templates/conduction.json')['templateVersion']);
		$this->assertSame(expected: 17, actual: self::data(path: 'demo-seed/conduction-boards.json')['seedVersion']);
	}//end testTheMainDashboardRepeatsNoKpiDashboard()

	/**
	 * Board conduction/LpTodayAnimated: the Conduction hero draws the heartbeat hex grid,
	 * with the white emblem in its origin cell, in the template and the seed alike.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/today-first-hex-wave/specs/today-first-widget/spec.md#requirement-the-welcome-banner-may-draw-the-heartbeat-hex-grid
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
	 * Board conduction/LpToday's KPI rows for Conduction staff under "Mijn werkplek", each under its
	 * eyebrow label as on the board: "Voor jou" (Klanttickets, Issues, Mijn taken) and "Voor Conduction" (Omgevingen, Leads). Every
	 * tile is counted, none has an icon, each is hidden where its app is not installed (REQ-TMPL-022).
	 * The board's Uren geboekt, Strategie and Kwaliteit en veiligheid have no data source yet, so they
	 * are not placed with made-up numbers.
	 *
	 * @return void
	 */
	public function testTheKpiRowsSitUnderTheirHeadings(): void {
		$widgets  = self::templateWidgets(templateId: 'conduction');
		$headings = array_values(array_filter($widgets, static fn (array $w): bool => $w['widgetId'] === 'section-heading'));
		$this->assertSame(
			expected: [['Mijn werkplek', null], ['Voor jou', 'eyebrow'], ['Voor Conduction', 'eyebrow']],
			actual: array_map(static fn (array $h): array => [$h['content']['title'], $h['content']['style'] ?? null], $headings)
		);
		$this->assertSame(expected: [5, 6, 9], actual: array_column(array: $headings, column_key: 'gridY'));

		$tiles = array_values(array_filter($widgets, static fn (array $w): bool => $w['widgetId'] === 'stat'));
		$this->assertSame(
			expected: ['Klanttickets', 'Issues', 'Mijn taken', 'Omgevingen', 'Leads'],
			actual: array_column(array_column(array: $tiles, column_key: 'content'), 'label')
		);
		$this->assertSame(
			expected: [[0, 7, 4], [4, 7, 4], [8, 7, 4], [0, 10, 6], [6, 10, 6]],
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
			if ($index === 3) {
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
				['dossiq', 'case', ['caseTypeIdentifier' => 'conduction-issue', 'isFinalStatus' => false, 'isDraft' => false]],
				['tasks', 'nc-task', ['status' => ['needs-action', 'in-process']]],
				['stackiq', 'clientEnvironment', ['status' => ['active']]],
				['pipelinq', 'lead', ['status' => ['open']]],
			],
			actual: $sources
		);
		// Issues are Conduction's own work issues: open dossiq cases of case type "Issue"; the card
		// opens dossiq's case list with the same filter (its index page reads filters from the query).
		$this->assertSame(expected: ['open issues', '/index.php/apps/dossiq/cases?caseTypeIdentifier=conduction-issue&isFinalStatus=false&isDraft=false'], actual: [$tiles[1]['content']['caption'], $tiles[1]['content']['link']]);

		// Omgevingen: the active environments (stackiq's schema clientEnvironment) as a green number,
		// then the environments whose workplace check has failed as a red figure after the count;
		// none, no figure. Stackiq keeps one current check per environment and service, so counting
		// the failed workplace checks counts environments, not checks.
		$omgevingen = $tiles[3]['content'];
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
	 * The seed's start page is the shipped template `conduction`, so the two cannot drift apart.
	 *
	 * @return void
	 */
	public function testTheSeedPageIsTheTemplate(): void {
		$seed = self::data(path: 'demo-seed/conduction-boards.json');
		$this->assertCount(expectedCount: 1, haystack: $seed['dashboards']);
		$page = $seed['dashboards'][0];
		$this->assertSame(expected: 'conduction/LpToday', actual: $page['board']);

		$expected = array_map(
			static function (array $widget): array {
				$widget = array_diff_key($widget, array_flip(self::TEMPLATE_ONLY_KEYS));
				return array_filter($widget, static fn (mixed $value): bool => $value !== null && $value !== []);
			},
			self::templateWidgets(templateId: 'conduction')
		);
		$this->assertSame(expected: $expected, actual: $page['widgets']);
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

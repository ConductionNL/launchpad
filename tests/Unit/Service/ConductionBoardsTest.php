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
			expected: ['Omgevingen met storing', 'Mijn taken', 'Vandaag', 'Klanttickets', 'Mijn leads', 'Team Dienstverlening', 'Van Conduction'],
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

		$raw = (string) file_get_contents(filename: dirname(__DIR__, 3).'/data/templates/conduction.json');
		$this->assertStringNotContainsString(needle: 'dossiq', haystack: $raw);
	}//end testTheConductionCasesAreThePipelinqTickets()

	/**
	 * Board conduction/LpToday's "Mijn leads": the reader's open pipelinq leads, largest value first,
	 * as amounts, each with its next step, opening in pipelinq, closing with the open and weighted value.
	 *
	 * @spec openspec/changes/object-list-totals-next-step-links/specs/admin-templates/spec.md#requirement-req-tmpl-026-mijn-leads-lists-the-readers-open-leads
	 *
	 * @return void
	 */
	public function testMyLeadsListsTheOpenPipelinqLeads(): void {
		$leads = array_values(
			array_filter(self::templateWidgets(templateId: 'conduction'), static fn (array $w): bool => ($w['customTitle'] ?? '') === 'Mijn leads')
		);
		$this->assertCount(expectedCount: 1, haystack: $leads);
		$content = $leads[0]['content'];
		$this->assertSame(expected: ['pipelinq', 'lead'], actual: [$content['register'], $content['schema']]);
		$this->assertSame(expected: ['assignee' => '@me', 'status' => ['open']], actual: $content['filter']);
		$this->assertSame(expected: ['field' => 'value', 'dir' => 'desc'], actual: $content['sort']);
		$this->assertSame(expected: ['title', 'stage', 'value', 'nextStep'], actual: array_column(array: $content['columns'], column_key: 'key'));
		$this->assertSame(expected: '{client.name}', actual: $content['columns'][0]['secondary']);
		$this->assertSame(expected: ['style' => 'currency', 'currency' => 'EUR', 'decimals' => 0], actual: $content['columns'][2]['format']);
		$this->assertSame(expected: ['client'], actual: $content['extend']);
		$this->assertArrayNotHasKey(key: 'summary', array: $content);
		$this->assertSame(expected: '/index.php/apps/pipelinq/leads', actual: $content['footerLinks'][0]['href']);

		$this->assertTrue(condition: self::templateWidgets(templateId: 'conduction')[0]['content']['mesh']);
		$this->assertSame(expected: 'light', actual: self::templateWidgets(templateId: 'conduction')[0]['content']['card']);
		$this->assertSame(expected: 10, actual: self::data(path: 'templates/conduction.json')['templateVersion']);
		$this->assertSame(expected: 9, actual: self::data(path: 'demo-seed/conduction-boards.json')['seedVersion']);
	}//end testMyLeadsListsTheOpenPipelinqLeads()

	/**
	 * Board conduction/LpToday's "Omgevingen met storing": the client environments whose current
	 * stackiq check is failed or warning, failed first, each with its client, host, service, state
	 * and since, right under the key figures, hidden where stackiq is not installed.
	 *
	 * @return void
	 */
	public function testEnvironmentsWithTroubleListTheFailingStackiqChecks(): void {
		$widgets = self::templateWidgets(templateId: 'conduction');
		$lists   = array_values(array_filter($widgets, static fn (array $w): bool => ($w['customTitle'] ?? '') === 'Omgevingen met storing'));
		$this->assertCount(expectedCount: 1, haystack: $lists);
		$widget  = $lists[0];
		$content = $widget['content'];

		$this->assertSame(expected: ['stackiq', 'environmentCheck'], actual: [$content['register'], $content['schema']]);
		$this->assertSame(expected: ['failed', 'warning'], actual: $content['filter']['state']);
		$this->assertSame(expected: ['field' => 'state', 'dir' => 'asc'], actual: $content['sort'], message: 'failed sorts before warning');
		$this->assertSame(expected: 'desc', actual: $content['filter']['_order[checkedAt]']);
		$this->assertSame(expected: ['environment'], actual: $content['extend']);
		$keys = array_column(array: $content['columns'], column_key: 'key');
		$this->assertSame(expected: ['environment', 'service', 'state', 'failingSince'], actual: $keys);
		$this->assertSame(expected: ['environment.clientName', 'environment.name'], actual: $content['columns'][0]['firstOf']);
		$this->assertSame(expected: '{environment.host}', actual: $content['columns'][0]['secondary']);
		$this->assertSame(expected: 'badge', actual: $content['columns'][2]['widget']);
		$this->assertSame(expected: ['failed' => 'error', 'warning' => 'warning'], actual: $content['columns'][2]['colorMap']);
		$this->assertSame(expected: 'Alle omgevingen werken', actual: $content['emptyText']);
		$this->assertTrue(condition: $content['hideWhenUnavailable']);
		$this->assertSame(expected: ['app' => 'stackiq', 'path' => '/omgevingen/{environment.id}'], actual: $content['rowLink']);
		$this->assertSame(expected: 'Alle omgevingen', actual: $content['headerLink']['label']);

		// Placed high: right under the four key figures, across the full width.
		$this->assertSame(expected: [0, 7, 12], actual: [$widget['gridX'], $widget['gridY'], $widget['gridWidth']]);
		$titles = array_column(array: $widgets, column_key: 'customTitle');
		$this->assertSame(expected: 'Omgevingen met storing', actual: $titles[5]);

		// Every field it names is a field of stackiq's schemas.
		$check = self::data(path: '../tests/fixtures/registers/stackiq-environmentCheck.json');
		$env   = self::data(path: '../tests/fixtures/registers/stackiq-environment.json');
		foreach (['environment', 'service', 'state', 'failingSince', 'checkedAt'] as $field) {
			$this->assertContains(needle: $field, haystack: $check['properties']);
		}

		foreach (['clientName', 'name', 'host'] as $field) {
			$this->assertContains(needle: $field, haystack: $env['properties']);
		}

		$this->assertSame(expected: $check['enums']['service'], actual: $content['columns'][1]['enum']);
	}//end testEnvironmentsWithTroubleListTheFailingStackiqChecks()

	/**
	 * Board conduction/LpToday's KPI row for Conduction staff: four counted tiles across the full
	 * width (Klanttickets, Leads, Omgevingen, Issues), none with an icon, each hidden where its
	 * app is not installed (REQ-TMPL-022).
	 *
	 * @return void
	 */
	public function testTheKpiRowIsFourTilesAcrossTheWidth(): void {
		$tiles = array_values(array_filter(self::templateWidgets(templateId: 'conduction'), static fn (array $w): bool => $w['widgetId'] === 'stat'));
		$this->assertSame(expected: ['Klanttickets', 'Leads', 'Omgevingen', 'Issues'], actual: array_column(array_column(array: $tiles, column_key: 'content'), 'label'));
		$this->assertSame(expected: [0, 3, 6, 9], actual: array_column(array: $tiles, column_key: 'gridX'));
		foreach ($tiles as $tile) {
			$this->assertSame(expected: 3, actual: $tile['gridWidth']);
			$this->assertTrue(condition: $tile['content']['hideWhenUnavailable']);
			$this->assertArrayNotHasKey(key: 'icon', array: $tile['content']);
			$this->assertArrayNotHasKey(key: 'staticValue', array: $tile['content']);
			$this->assertSame(expected: 'count', actual: $tile['content']['source']['metric']);
		}

		// One caption line under the number (stacked), never a second note line that clips.
		foreach ($tiles as $tile) {
			$this->assertSame(expected: 'stacked', actual: $tile['content']['layout']);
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
				['stackiq', 'environment', ['status' => ['active']]],
				['stackiq', 'environmentCheck', ['state' => ['failed', 'warning']]],
			],
			actual: $sources
		);
		$this->assertSame(expected: '/index.php/apps/stackiq/omgevingen', actual: $tiles[3]['content']['link']);
	}//end testTheKpiRowIsFourTilesAcrossTheWidth()

	/**
	 * "Mijn leads" closes with the figures computed from the data, not written in: the open value and the
	 * value weighted by the probability of each lead's stage in its pipeline, as euro, the weighted rounded.
	 *
	 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md#requirement-the-footer-sum-can-be-weighted-through-a-relation-req-wdg-079
	 *
	 * @return void
	 */
	public function testMyLeadsClosesWithTheOpenAndWeightedValue(): void {
		$content = self::myLeads();
		$this->assertSame(
			expected: [
				'text'    => 'Open: {sum} · gewogen {weighted}',
				'field'   => 'value',
				'format'  => ['style' => 'currency', 'currency' => 'EUR', 'decimals' => 0],
				'roundTo' => 100,
				'weight'  => ['relation' => 'pipeline', 'list' => 'stages', 'match' => ['name' => 'stage'], 'field' => 'probability', 'scale' => 100],
			],
			actual: $content['footerSum']
		);
		$this->assertStringNotContainsString(needle: '58', haystack: json_encode($content['footerSum']));

		// The weight reads fields pipelinq's pipeline and its stages have.
		$pipeline = self::data(path: '../tests/fixtures/registers/pipelinq-pipeline.json');
		$this->assertContains(needle: 'stages', haystack: $pipeline['properties']);
		$this->assertContains(needle: 'name', haystack: $pipeline['items']['stages']);
		$this->assertContains(needle: 'probability', haystack: $pipeline['items']['stages']);
	}//end testMyLeadsClosesWithTheOpenAndWeightedValue()

	/**
	 * "Mijn leads" shows each lead's next step (its earliest open task), opens a lead in pipelinq and links
	 * "Pijplijn Uitbreidingen" to that one pipeline.
	 *
	 * @spec openspec/changes/object-list-totals-next-step-links/specs/admin-templates/spec.md#requirement-req-tmpl-026-mijn-leads-lists-the-readers-open-leads
	 *
	 * @return void
	 */
	public function testMyLeadsShowsTheNextStepAndLinksToPipelinq(): void {
		$content = self::myLeads();
		$next    = $content['columns'][3];
		$this->assertSame(expected: ['next-step', 'Volgende stap'], actual: [$next['type'], $next['label']]);
		$this->assertSame(
			expected: [
				'register'     => 'pipelinq',
				'schema'       => 'crmTask',
				'relation'     => 'leadId',
				'title'        => 'subject',
				'date'         => 'deadline',
				'dateFallback' => 'preferredTimeSlot',
				'open'         => ['status' => ['open', 'in_progress']],
			],
			actual: $next['nextStep']
		);
		$this->assertSame(expected: ['app' => 'pipelinq', 'path' => '/leads/{id}'], actual: $content['rowLink']);
		$this->assertSame(
			expected: [
				'label'     => 'Pijplijn Uitbreidingen',
				'href'      => '/index.php/apps/pipelinq/pipeline',
				'query'     => ['pipeline' => 'uitbreidingen-bij-klanten'],
				'placement' => 'header',
			],
			actual: $content['headerLink']
		);

		$english = self::data(path: 'demo-seed/conduction-boards.en.json')['strings'];
		$this->assertSame(expected: 'Open: {sum} · weighted {weighted}', actual: $english['Open: {sum} · gewogen {weighted}']);
		$this->assertSame(expected: 'Next step', actual: $english['Volgende stap']);
	}//end testMyLeadsShowsTheNextStepAndLinksToPipelinq()

	/**
	 * The content of the template's "Mijn leads".
	 *
	 * @return array<string, mixed>
	 */
	private static function myLeads(): array {
		foreach (self::templateWidgets(templateId: 'conduction') as $widget) {
			if (($widget['customTitle'] ?? '') === 'Mijn leads') {
				return $widget['content'];
			}
		}

		return [];
	}//end myLeads()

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

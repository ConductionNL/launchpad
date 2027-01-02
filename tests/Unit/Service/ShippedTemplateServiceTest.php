<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Tests\Unit\Service;

use OCA\LaunchPad\Tests\Support\FunctionShadow;
use OCA\LaunchPad\Service\ShippedTemplateStore;
use OCA\LaunchPad\Service\ShippedTemplatePlatform;
use OCA\LaunchPad\Service\AdminTemplateStores;
use InvalidArgumentException;
use OCA\LaunchPad\Command\ExportCommand;
use OCA\LaunchPad\Command\ImportCommand;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\AdminSettingsService;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\ExportService;
use OCA\LaunchPad\Service\ImportService;
use OCA\LaunchPad\Service\ImportedDashboardWriter;
use OCA\LaunchPad\Service\ShippedTemplateService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Dashboard\IManager;
use OCP\Dashboard\IWidget;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The shipped templates: REQ-TMPL-018, and the round trip REQ-EXIM-012.
 *
 * Nothing between the definition file and the stored rows is mocked. The real
 * importer builds the entities and the real exporter serialises them; only the
 * two mappers are replaced, by an in-memory store, because there is no
 * database in a unit run.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Wires the real services.
 */
class ShippedTemplateServiceTest extends TestCase {
	/** @var array<string, string|int> App config, in memory. */
	private array $config = [];

	/** @var array<int, string> Groups that exist. */
	private array $groups = ['medewerkers'];

	/** @var array<int, string> Nextcloud widget ids registered "here". */
	private array $registeredWidgets = [];

	/**
	 * One instance: an in-memory store behind real services.
	 *
	 * @return array{dashboards: \ArrayObject, placements: \ArrayObject, dashboardMapper: DashboardMapper,
	 *               placementMapper: WidgetPlacementMapper, import: ImportService, export: ExportService}
	 */
	private function makeInstance(): array {
		$dashboards = new \ArrayObject();
		$placements = new \ArrayObject();

		$dashboardMapper = $this->createMock(DashboardMapper::class);
		$dashboardMapper->method('insert')->willReturnCallback(
			static function (Dashboard $dashboard) use ($dashboards): Dashboard {
				$dashboard->setId(count($dashboards) + 1);
				$dashboards[] = $dashboard;
				return $dashboard;
			}
		);
		$dashboardMapper->method('update')->willReturnArgument(0);
		$dashboardMapper->method('findByUuid')->willReturnCallback(
			static function (string $uuid) use ($dashboards): Dashboard {
				foreach ($dashboards as $dashboard) {
					if ($dashboard->getUuid() === $uuid) {
						return $dashboard;
					}
				}
				throw new DoesNotExistException('no dashboard ' . $uuid);
			}
		);
		$dashboardMapper->method('find')->willReturnCallback(
			static function (int $id) use ($dashboards): Dashboard {
				foreach ($dashboards as $dashboard) {
					if ($dashboard->getId() === $id) {
						return $dashboard;
					}
				}
				throw new DoesNotExistException('no dashboard ' . $id);
			}
		);
		$dashboardMapper->method('clearDefaultTemplates')->willReturnCallback(
			static function () use ($dashboards): void {
				foreach ($dashboards as $dashboard) {
					$dashboard->setIsDefault(0);
				}
			}
		);

		$placementMapper = $this->createMock(WidgetPlacementMapper::class);
		$placementMapper->method('insert')->willReturnCallback(
			static function (WidgetPlacement $placement) use ($placements): WidgetPlacement {
				$placement->setId(count($placements) + 1);
				$placements[] = $placement;
				return $placement;
			}
		);
		$placementMapper->method('findByDashboardId')->willReturnCallback(
			static fn (int $dashboardId): array => array_values(array_filter(
				$placements->getArrayCopy(),
				static fn (WidgetPlacement $p): bool => $p->getDashboardId() === $dashboardId
			))
		);

		return [
			'dashboards' => $dashboards,
			'placements' => $placements,
			'dashboardMapper' => $dashboardMapper,
			'placementMapper' => $placementMapper,
			'import' => new ImportService(dashboardMapper: $dashboardMapper, writer: new ImportedDashboardWriter(dashboardMapper: $dashboardMapper, placementMapper: $placementMapper, db: $this->createMock(IDBConnection::class), logger: new NullLogger())),
			'export' => new ExportService(
				dashboardMapper: $dashboardMapper,
				placementMapper: $placementMapper,
				groupManager: $this->createMock(IGroupManager::class),
				logger: new NullLogger(),
			),
		];
	}

	/**
	 * The service under test on one instance.
	 *
	 * @param array<string, mixed> $instance From makeInstance().
	 * @param string|null $dataDir Definitions directory override.
	 *
	 * @return ShippedTemplateService
	 */
	private function makeService(array $instance, ?string $dataDir = null): ShippedTemplateService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => (string)($this->config[$key] ?? $default)
		);
		$appConfig->method('getValueInt')->willReturnCallback(
			fn (string $app, string $key, int $default = 0): int => (int)($this->config[$key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->config[$key] = $value;
				return true;
			}
		);
		$appConfig->method('setValueInt')->willReturnCallback(
			function (string $app, string $key, int $value): bool {
				$this->config[$key] = $value;
				return true;
			}
		);

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('groupExists')->willReturnCallback(
			fn (string $gid): bool => in_array($gid, $this->groups, true)
		);

		$dashboardManager = $this->createMock(IManager::class);
		$dashboardManager->method('getWidgets')->willReturnCallback(
			function (): array {
				$widgets = [];
				foreach ($this->registeredWidgets as $id) {
					$widget = $this->createMock(IWidget::class);
					$widget->method('getId')->willReturn($id);
					$widgets[$id] = $widget;
				}
				return $widgets;
			}
		);

		$service = new ShippedTemplateService(
			importService: $instance['import'],
			templateService: new AdminTemplateService(
				stores: new AdminTemplateStores(
					dashboardMapper: $instance['dashboardMapper'],
					placementMapper: $instance['placementMapper']
				),
				settingsService: $this->createMock(AdminSettingsService::class),
				groupManager: $groupManager,
				userManager: $this->createMock(IUserManager::class)
			),
			store: new ShippedTemplateStore(
				dashboardMapper: $instance['dashboardMapper'],
				appConfig: $appConfig
			),
			platform: new ShippedTemplatePlatform(
				dashboardMgr: $dashboardManager,
				groupManager: $groupManager
			)
		);
		if ($dataDir !== null) {
			$service->setDataDirForTesting(path: $dataDir);
		}

		return $service;
	}

	/**
	 * What a template IS, as REQ-EXIM-012 lists it: the fields that must be
	 * equal on both sides of a round trip.
	 *
	 * @param array<string, mixed> $dashboard A dashboard payload.
	 *
	 * @return array<string, mixed>
	 */
	private static function definitionOf(array $dashboard): array {
		$widgets = [];
		foreach ($dashboard['widgets'] as $widget) {
			$widgets[] = [
				'widgetId' => $widget['widgetId'],
				'gridX' => $widget['gridX'],
				'gridY' => $widget['gridY'],
				'gridWidth' => $widget['gridWidth'],
				'gridHeight' => $widget['gridHeight'],
				'isCompulsory' => $widget['isCompulsory'],
				'isVisible' => $widget['isVisible'],
				'showTitle' => $widget['showTitle'],
				'sortOrder' => $widget['sortOrder'],
				'customTitle' => $widget['customTitle'],
				'customIcon' => $widget['customIcon'],
				// An empty blob is `{}` on one side and `[]` on the other.
				'styleConfig' => (array)$widget['styleConfig'],
				'content' => (array)$widget['content'],
			];
		}

		usort($widgets, static fn (array $a, array $b): int => $a['sortOrder'] <=> $b['sortOrder']);

		return [
			'name' => $dashboard['name'],
			'description' => $dashboard['description'],
			'icon' => $dashboard['icon'],
			'type' => $dashboard['type'],
			'userId' => $dashboard['userId'],
			'gridColumns' => $dashboard['gridColumns'],
			'permissionLevel' => $dashboard['permissionLevel'],
			'targetGroups' => $dashboard['targetGroups'],
			'publicationStatus' => $dashboard['publicationStatus'],
			'templateCategory' => $dashboard['templateCategory'],
			'templateDescription' => $dashboard['templateDescription'],
			'widgets' => $widgets,
		];
	}

	/**
	 * REQ-TMPL-018: the install lands the definition, compulsory flags
	 * included, as an ownerless admin template that targets nobody.
	 */
	public function testInstallAddsTheTemplateThroughTheImporter(): void {
		$instance = $this->makeInstance();
		$service = $this->makeService($instance);
		$shipped = $service->readDefinition(templateId: 'mijn-werkdag');

		$result = $service->install(templateId: 'mijn-werkdag');

		self::assertFalse($result['alreadyInstalled']);
		self::assertSame($shipped['templateVersion'], $result['version']);
		self::assertCount(1, $instance['dashboards']);

		$template = $instance['dashboards'][0];
		self::assertSame(Dashboard::TYPE_ADMIN_TEMPLATE, $template->getType());
		self::assertNull($template->getUserId());
		self::assertSame(0, $template->getIsDefault());
		self::assertSame([], $template->getTargetGroupsArray());
		// A fresh UUID: the shipped one is the file's, not the instance's.
		self::assertNotSame($shipped['dashboard']['uuid'], $template->getUuid());
		self::assertSame($template->getUuid(), $result['uuid']);
		self::assertSame($template->getUuid(), $this->config['shipped_template_mijn-werkdag']);
		self::assertSame($shipped['templateVersion'], $this->config['shipped_template_version_mijn-werkdag']);

		self::assertSame(
			self::definitionOf($shipped['dashboard']),
			self::definitionOf($instance['export']->serializeDashboard(dashboard: $template))
		);
		$compulsory = array_filter(
			$instance['placements']->getArrayCopy(),
			static fn (WidgetPlacement $p): bool => $p->getIsCompulsory() === 1
		);
		self::assertCount(2, $compulsory, 'the header and the First today list are compulsory');
	}

	/**
	 * REQ-EXIM-012: shipped definition -> instance A -> `launchpad:export`
	 * -> archive -> `launchpad:import` on instance B reproduces the template.
	 */
	public function testTheShippedTemplateSurvivesExportAndImport(): void {
		$a = $this->makeInstance();
		$service = $this->makeService($a);
		$installed = $service->install(templateId: 'mijn-werkdag', options: ['targetGroups' => ['medewerkers']]);
		$onA = $a['export']->serializeDashboard(dashboard: $a['dashboards'][0]);
		self::assertSame(['medewerkers'], $onA['targetGroups']);

		$archive = (string)tempnam(sys_get_temp_dir(), 'launchpad-roundtrip-') . '.zip';
		try {
			$export = new CommandTester(new ExportCommand($a['export'], $a['dashboardMapper']));
			$exit = $export->execute([
				'--scope' => 'dashboard',
				'--dashboard-uuid' => $installed['uuid'],
				'--output' => $archive,
			]);
			self::assertSame(0, $exit, $export->getDisplay());

			$b = $this->makeInstance();
			$import = new CommandTester(new ImportCommand($b['import']));
			$exit = $import->execute(['--file' => $archive]);
			self::assertSame(0, $exit, $import->getDisplay());
			self::assertStringContainsString('Imported 1 dashboards, skipped 0, errors: 0', $import->getDisplay());
		} finally {
			@unlink($archive);
			@unlink(substr($archive, 0, -4));
		}

		self::assertCount(1, $b['dashboards']);
		$onB = $b['export']->serializeDashboard(dashboard: $b['dashboards'][0]);

		self::assertSame(self::definitionOf($onA), self::definitionOf($onB));
		// A against B alone would pass if the install had already lost a field
		// on A, so B is also held against the shipped file.
		$shipped = $service->readDefinition(templateId: 'mijn-werkdag')['dashboard'];
		$shipped['targetGroups'] = ['medewerkers'];
		self::assertSame(self::definitionOf($shipped), self::definitionOf($onB));
		self::assertNotSame($onA['uuid'], $onB['uuid']);
		self::assertSame(0, $onB['isDefault']);
		self::assertNull($onB['userId'], 'a template has no owner, the importer included');
		// The control: the comparison would also pass if both sides were
		// empty, so pin that the compulsory flags really crossed.
		self::assertSame(
			[1, 1, 0, 0, 0, 0, 0, 0],
			array_column(self::definitionOf($onB)['widgets'], 'isCompulsory')
		);
	}

	/**
	 * REQ-TMPL-018: a second install adds nothing and still applies options.
	 */
	public function testASecondInstallAddsNothing(): void {
		$instance = $this->makeInstance();
		$service = $this->makeService($instance);
		$first = $service->install(templateId: 'mijn-werkdag');

		$second = $service->install(templateId: 'mijn-werkdag', options: ['targetGroups' => ['medewerkers'], 'makeDefault' => true]);

		self::assertTrue($second['alreadyInstalled']);
		self::assertSame($first['uuid'], $second['uuid']);
		self::assertCount(1, $instance['dashboards']);
		self::assertSame(['medewerkers'], $second['targetGroups']);
		self::assertTrue($second['isDefault']);
	}

	/**
	 * REQ-TMPL-018: forcing adds a fresh copy and keeps the earlier one.
	 */
	public function testForceAddsAFreshCopyAndKeepsTheEarlierOne(): void {
		$instance = $this->makeInstance();
		$service = $this->makeService($instance);
		$first = $service->install(templateId: 'mijn-werkdag');

		$second = $service->install(templateId: 'mijn-werkdag', options: ['force' => true]);

		self::assertFalse($second['alreadyInstalled']);
		self::assertNotSame($first['uuid'], $second['uuid']);
		self::assertCount(2, $instance['dashboards']);
		self::assertSame($second['uuid'], $this->config['shipped_template_mijn-werkdag']);
	}

	/**
	 * Run one install with named options.
	 *
	 * @param ShippedTemplateService $service The service.
	 * @param array<string, mixed>   $options The install options.
	 *
	 * @return array<string, mixed>
	 */
	private static function runInstall(ShippedTemplateService $service, array $options): array {
		return $service->install(templateId: 'mijn-werkdag', options: $options);
	}

	/**
	 * REQ-TMPL-018: a sequence of installs, each with its own options, pinned
	 * step by step (result, stored rows, recorded config) against a fixture.
	 */
	public function testInstallSequenceMatchesTheRecordedFixture(): void {
		$fixture = __DIR__ . '/fixtures/shipped-install.json';
		$steps = [
			'plain' => [],
			'again with groups and default' => ['targetGroups' => ['medewerkers'], 'makeDefault' => true],
			'again plain' => [],
			'forced by a named user' => ['force' => true, 'userId' => 'alice'],
			'forced with groups' => ['force' => true, 'targetGroups' => ['medewerkers']],
			'unknown group' => ['targetGroups' => ['medewerkers', 'nobody']],
			'default only' => ['makeDefault' => true],
		];

		$instance = $this->makeInstance();
		$service = $this->makeService($instance);
		// The fixture names the shipped version, so a template edit that bumps it needs no re-recording.
		$shippedVersion = $service->readDefinition(templateId: 'mijn-werkdag')['templateVersion'];
		$uuids = [];
		$actual = [];
		foreach ($steps as $name => $options) {
			try {
				$result = self::runInstall($service, $options);
				$uuids[$result['uuid']] ??= 'uuid-' . count($uuids);
				$result['uuid'] = $uuids[$result['uuid']];
				if ($result['version'] === $shippedVersion) {
					$result['version'] = 'shipped';
				}
			} catch (InvalidArgumentException $e) {
				$result = ['error' => $e->getMessage()];
			}

			$rows = [];
			foreach ($instance['dashboards'] as $dashboard) {
				$rows[] = [
					'id' => $dashboard->getId(),
					'name' => $dashboard->getName(),
					'userId' => $dashboard->getUserId(),
					'type' => $dashboard->getType(),
					'targetGroups' => $dashboard->getTargetGroupsArray(),
					'isDefault' => $dashboard->getIsDefault(),
				];
			}

			$config = $this->config;
			foreach ($config as $key => $value) {
				if (is_string($value) === true && isset($uuids[$value]) === true) {
					$config[$key] = $uuids[$value];
				}

				if ($key === 'shipped_template_version_mijn-werkdag' && $value === $shippedVersion) {
					$config[$key] = 'shipped';
				}
			}

			$actual[$name] = ['result' => $result, 'rows' => $rows, 'config' => $config];
		}

		if (getenv('LAUNCHPAD_RECORD_GOLDEN') === '1') {
			file_put_contents($fixture, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
			$this->markTestIncomplete('Fixture recorded.');
		}

		self::assertSame(json_decode((string)file_get_contents($fixture), true), $actual);
	}

	/**
	 * REQ-TMPL-018: a recorded install whose template is gone is no install.
	 */
	public function testADeletedTemplateCountsAsNotInstalled(): void {
		$instance = $this->makeInstance();
		$service = $this->makeService($instance);
		$this->config['shipped_template_mijn-werkdag'] = 'gone-uuid';

		self::assertFalse($service->listTemplates()[0]['isInstalled']);
		$result = $service->install(templateId: 'mijn-werkdag');

		self::assertFalse($result['alreadyInstalled']);
		self::assertCount(1, $instance['dashboards']);
	}

	/**
	 * REQ-CLI-012: a mistyped group fails before anything is written.
	 */
	public function testAnUnknownGroupStopsTheInstall(): void {
		$instance = $this->makeInstance();
		$service = $this->makeService($instance);

		try {
			$service->install(templateId: 'mijn-werkdag', options: ['targetGroups' => ['medewerkerz']]);
			self::fail('an unknown group must throw');
		} catch (InvalidArgumentException $e) {
			self::assertStringContainsString('medewerkerz', $e->getMessage());
		}

		self::assertCount(0, $instance['dashboards']);
		self::assertSame([], $this->config);
	}

	/**
	 * REQ-TMPL-018: an unknown id names the shipped ones.
	 */
	public function testAnUnknownTemplateNamesTheShippedOnes(): void {
		$service = $this->makeService($this->makeInstance());

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('mijn-werkdag');
		$service->install(templateId: 'does-not-exist');
	}

	/**
	 * REQ-TMPL-018: a definition with no widgets is an error, not an empty template.
	 */
	public function testAMalformedDefinitionFails(): void {
		$dir = sys_get_temp_dir() . '/launchpad-templates-' . bin2hex(random_bytes(4));
		mkdir($dir);
		file_put_contents(
			$dir . '/mijn-werkdag.json',
			json_encode(['templateVersion' => 1, 'dashboard' => ['uuid' => 'x', 'name' => 'x', 'widgets' => []]])
		);
		$instance = $this->makeInstance();
		$service = $this->makeService($instance, $dir);

		try {
			$service->install(templateId: 'mijn-werkdag');
			self::fail('a definition without widgets must throw');
		} catch (RuntimeException $e) {
			self::assertStringContainsString('mijn-werkdag.json', $e->getMessage());
		} finally {
			unlink($dir . '/mijn-werkdag.json');
			rmdir($dir);
		}

		self::assertCount(0, $instance['dashboards']);
	}

	/**
	 * REQ-TMPL-018: the listing names proxied widgets nothing registers.
	 */
	public function testTheListingNamesWidgetsNothingRegisters(): void {
		// Nothing registers `activity` here, the one Nextcloud widget the template proxies.
		$this->registeredWidgets = ['files-favorites'];
		$service = $this->makeService($this->makeInstance());

		$listing = $service->listTemplates();

		self::assertCount(8, $listing);
		self::assertSame('mijn-werkdag', $listing[0]['id']);
		self::assertSame('Mijn werkdag', $listing[0]['name']);
		self::assertSame('nl', $listing[0]['language']);
		self::assertSame(expected: 8, actual: $listing[0]['widgetCount']);
		self::assertSame(['dossiq', 'pipelinq', 'decidiq'], $listing[0]['registers']);
		self::assertFalse($listing[0]['isInstalled']);
		self::assertNull($listing[0]['installedVersion']);
		// REQ-TLS-004: the team lead start ships beside it.
		self::assertSame('teamleider', $listing[1]['id']);
		self::assertSame('Mijn team', $listing[1]['name']);
		self::assertSame(expected: 11, actual: $listing[1]['widgetCount']);
		self::assertSame(['dossiq'], $listing[1]['registers']);
		self::assertSame(['activity'], $listing[0]['missingWidgets']);
		// REQ-TMPL-024, REQ-TMPL-025: the Conduction start and the Common Ground workspace.
		self::assertSame(['conduction', 'Vandaag'], [$listing[2]['id'], $listing[2]['name']]);
		self::assertSame(['humaniq', 'pipelinq', 'stackiq', 'dossiq', 'tasks'], $listing[2]['registers']);
		// Vandaag's Mail card is the Mail app's widget; this instance has no Mail, so the listing names it.
		self::assertSame(['mail-unread'], $listing[2]['missingWidgets']);
		self::assertSame(['commonground-werkplek', 'Start'], [$listing[3]['id'], $listing[3]['name']]);
		self::assertSame(['dossiq'], $listing[3]['registers']);
		// Board conduction/LpCommercial: the commercial dashboard, from configuration only.
		self::assertSame(['commercieel', 'Commercieel'], [$listing[4]['id'], $listing[4]['name']]);
		self::assertSame(['shillinq', 'pipelinq'], $listing[4]['registers']);
		self::assertSame([], $listing[4]['missingWidgets']);
		// Board conduction/LpSales, LpService and LpDevelopment: the team dashboards beside Vandaag.
		self::assertSame(
			[['conduction-sales', 'Sales'], ['conduction-service', 'Service'], ['conduction-development', 'Development']],
			array_map(static fn (array $t): array => [$t['id'], $t['name']], array_slice($listing, 5))
		);
		self::assertSame(['pipelinq'], $listing[5]['registers']);
		self::assertSame(['pipelinq', 'stackiq'], $listing[6]['registers']);
		self::assertSame(['dossiq'], $listing[7]['registers']);
	}

	/**
	 * REQ-TMPL-020: the listing says when a newer version ships than the
	 * one installed, and only then.
	 */
	public function testTheListingSaysWhenAnUpdateIsAvailable(): void {
		$service = $this->makeService($this->makeInstance());
		self::assertFalse($service->listTemplates()[0]['updateAvailable'], 'not installed: nothing to update');

		$service->install(templateId: 'mijn-werkdag');
		self::assertFalse($service->listTemplates()[0]['updateAvailable']);

		$this->config['shipped_template_version_mijn-werkdag'] = 1;
		$listing = $service->listTemplates()[0];
		self::assertTrue($listing['updateAvailable']);
		self::assertSame(1, $listing['installedVersion']);
		self::assertNotNull($service->findInstalled(templateId: 'mijn-werkdag'));
	}

	/**
	 * REQ-TMPL-018: a shipped template renders as installed.
	 *
	 * Two live defects, both invisible to every other test here:
	 *  - four widgets proxied Nextcloud dashboard widgets that only paint
	 *    through their own script (`IWidget` without an items API). LaunchPad
	 *    loads those scripts only when the legacy widget bridge is switched
	 *    on, so as installed they showed one sentence and their raw id;
	 *  - a list sorted on `plannedEndDate` and showed it as a column, while a
	 *    dossiq case carries `deadline`. The column was empty for every case.
	 *
	 * So: a proxied Nextcloud widget must be on the short list of widgets
	 * known to answer the items API, and every field a list names on a known
	 * register must exist in that register's schema.
	 */
	public function testAShippedTemplateRendersAsInstalled(): void {
		$service = $this->makeService($this->makeInstance());
		// Nextcloud widgets whose provider implements IAPIWidget(V2), measured
		// on Nextcloud 35 via /ocs/v2.php/apps/dashboard/api/v1/widgets
		// (`item_api_versions` not empty). Add one only after measuring it.
		// mail-unread: measured 20 Dec 2026 on Nextcloud 35 with Mail 5 (item_api_versions [1, 2]),
		// for the Mail card of the conduction Vandaag board.
		$itemsApiWidgets = ['activity', 'recommendations', 'files-favorites', 'user_status', 'mail-unread'];
		$schemas = [];
		$enums = [];
		foreach (glob(dirname(__DIR__, 2) . '/fixtures/registers/*.json') ?: [] as $file) {
			$fixture = json_decode((string)file_get_contents($file), true);
			$schemas[$fixture['register'] . '/' . $fixture['schema']] = $fixture['properties'];
			$enums[$fixture['register'] . '/' . $fixture['schema']] = ($fixture['enums'] ?? []);
		}
		self::assertArrayHasKey('dossiq/case', $schemas);
		self::assertArrayHasKey('pipelinq/ticket', $schemas);
		self::assertArrayHasKey('decidiq/decision', $schemas);

		$listsChecked = 0;
		foreach (ShippedTemplateService::SHIPPED_IDS as $id) {
			foreach ($service->readDefinition(templateId: $id)['dashboard']['widgets'] as $widget) {
				$content = $widget['content'];
				if ($widget['widgetId'] === 'nc-widget') {
					self::assertContains($content['widgetId'], $itemsApiWidgets, 'this widget cannot paint without the legacy bridge');
				}
				if ($widget['widgetId'] !== 'object-list' && $widget['widgetId'] !== 'stat') {
					continue;
				}
				// A figure read from an app endpoint names no register.
				if ($widget['widgetId'] === 'stat' && isset($content['source']) === false) {
					continue;
				}

				// A list names its register at the top of its content and
				// shows columns; a number (the app tiles of Mijn werkdag 4)
				// names it under `source` and only filters.
				$title = (string)($widget['customTitle'] ?? $content['label'] ?? $widget['widgetId']);
				$named = [];
				if ($widget['widgetId'] === 'stat') {
					$content = array_merge($content, (array)$content['source']);
				} else {
					// A next-step column (REQ-WDG-076) names no field of the
					// list's schema: its fields are on the related schema.
					foreach ($content['columns'] as $column) {
						if (($column['type'] ?? '') === 'next-step') {
							self::assertNextStepFieldsExist(column: $column, schemas: $schemas, enums: $enums);
							continue;
						}

						$named[] = $column['key'];
					}

					$named[] = $content['sort']['field'];
					// REQ-WDG-075: the footer sum's field and the row fields
					// its weight matches on are fields of the list's schema.
					if (isset($content['footerSum']) === true) {
						$named[] = $content['footerSum']['field'];
						$weight  = (array)($content['footerSum']['weight'] ?? []);
						if (isset($weight['relation']) === true) {
							$named[] = $weight['relation'];
						}

						foreach ((array)($weight['match'] ?? []) as $rowField) {
							$named[] = $rowField;
						}
					}
				}

				$widget['customTitle'] = $title;
				$key = $content['register'] . '/' . $content['schema'];
				self::assertArrayHasKey($key, $schemas, 'no field list for ' . $key . ': add tests/fixtures/registers');
				foreach (array_keys($content['filter']) as $filterKey) {
					// `deadline[lt]` and `_order[deadline]` both name `deadline`.
					$ordered = preg_replace('/^_order\[(.*)\]$/', '$1', (string)$filterKey);
					$named[] = preg_replace('/\[.*$/', '', $ordered);
				}
				foreach ($named as $field) {
					self::assertContains($field, $schemas[$key], $widget['customTitle'] . ' names a field ' . $key . ' does not have');
				}
				foreach ($content['filter'] as $filterKey => $value) {
					// A list of values is "any of these" and travels as
					// `status[0]=..&status[1]=..`, which OpenRegister honours
					// (measured 5 October 2026). An operator goes in the key.
					if (is_array($value) === true) {
						self::assertTrue(array_is_list($value), 'an operator goes in the key, as in "deadline[lt]"');
					}
					$values = (is_array($value) === true ? $value : [$value]);
					$field = preg_replace('/\[.*$/', '', (string)$filterKey);
					if (isset($enums[$key][$field]) === true) {
						foreach ($values as $one) {
							self::assertContains($one, $enums[$key][$field], $widget['customTitle'] . ' filters ' . $field . ' on a value the schema does not know');
						}
					}
				}
				// REQ-TMPL-022: a list of another app is hidden where that app
				// is not installed, instead of showing an error line.
				self::assertTrue($content['hideWhenUnavailable'] ?? false, $widget['customTitle'] . ' must hide when its register is not here');
				$listsChecked++;
			}
		}

		self::assertSame(25, $listsChecked, 'the dossiq, pipelinq and decidiq tiles of Mijn werkdag; three dossiq figures and the deadlines list of Mijn team; the hours card (humaniq), the four figures and the tasks list of Vandaag; the cases list of the Common Ground workspace; the four figures of Commercieel (shillinq invoices, pipelinq leads); Leads and Mijn leads of Sales; Klanttickets, Omgevingen and the tickets list of Service; Issues and the open issues of Development');
	}

	/**
	 * Every field a next-step column names exists on its related schema, and
	 * every value its open filter names is one that schema knows.
	 *
	 * @param array<string, mixed>               $column  The column.
	 * @param array<string, list<string>>        $schemas Field names per `register/schema`.
	 * @param array<string, array<string, list>> $enums   Enum values per `register/schema`.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md#requirement-an-object-list-column-can-show-a-rows-next-step-req-wdg-076
	 */
	private static function assertNextStepFieldsExist(array $column, array $schemas, array $enums): void {
		$step = $column['nextStep'];
		$key  = $step['register'] . '/' . $step['schema'];
		self::assertArrayHasKey($key, $schemas, 'no field list for ' . $key . ': add tests/fixtures/registers');
		$open = (array)($step['open'] ?? []);
		$fields = array_filter([$step['relation'], $step['title'] ?? null, $step['date'] ?? null, $step['dateFallback'] ?? null, ...array_keys($open)]);
		foreach ($fields as $field) {
			self::assertContains($field, $schemas[$key], 'the next step names a field ' . $key . ' does not have');
		}
		foreach ($open as $field => $values) {
			foreach ((array)$values as $one) {
				self::assertContains($one, $enums[$key][$field] ?? [$one], 'the next step reads ' . $field . ' on a value ' . $key . ' does not know');
			}
		}
	}

	/**
	 * REQ-TMPL-018: the shipped data itself. Every widget is a type LaunchPad
	 * renders, sits inside the grid and overlaps no other widget.
	 */
	public function testTheShippedDefinitionIsWellFormed(): void {
		$service = $this->makeService($this->makeInstance());
		$types = json_decode(
			(string)file_get_contents(dirname(__DIR__, 3) . '/lib/widget-types.json'),
			true
		)['types'];

		foreach (ShippedTemplateService::SHIPPED_IDS as $id) {
			$definition = $service->readDefinition(templateId: $id);
			$dashboard = $definition['dashboard'];
			self::assertSame($id, $definition['templateId']);
			self::assertSame(Dashboard::TYPE_ADMIN_TEMPLATE, $dashboard['type']);
			self::assertSame([], $dashboard['targetGroups'], 'a shipped template targets nobody');
			self::assertArrayNotHasKey('isDefault', $dashboard);
			self::assertStringNotContainsString("\u{2014}", json_encode($dashboard, JSON_UNESCAPED_UNICODE));

			$cells = [];
			foreach ($dashboard['widgets'] as $widget) {
				self::assertContains($widget['widgetId'], $types);
				self::assertLessThanOrEqual($dashboard['gridColumns'], $widget['gridX'] + $widget['gridWidth']);
				if ($widget['widgetId'] === 'nc-widget') {
					self::assertNotSame('', $widget['content']['widgetId'] ?? '');
				}
				for ($x = $widget['gridX']; $x < $widget['gridX'] + $widget['gridWidth']; $x++) {
					for ($y = $widget['gridY']; $y < $widget['gridY'] + $widget['gridHeight']; $y++) {
						self::assertArrayNotHasKey($x . ':' . $y, $cells, 'two widgets share cell ' . $x . ':' . $y);
						$cells[$x . ':' . $y] = true;
					}
				}
			}
		}
	}

	/**
	 * REQ-TMPL-022: a widget entry that is not an object names no register;
	 * a definition the importer turns into nothing is refused with its reason.
	 */
	public function testAJunkWidgetNamesNoRegisterAndAnEmptyImportFails(): void {
		$dir = sys_get_temp_dir() . '/launchpad-templates-' . bin2hex(random_bytes(4));
		mkdir($dir);
		$widgets = ['not a widget', ['widgetId' => 'object-list', 'content' => ['register' => 'zaken']]];
		foreach (ShippedTemplateService::SHIPPED_IDS as $id) {
			file_put_contents(
				$dir . '/' . $id . '.json',
				json_encode(['templateVersion' => 1, 'dashboard' => ['uuid' => 'x-' . $id, 'name' => $id, 'widgets' => $widgets]])
			);
		}

		$instance = $this->makeInstance();
		$service = $this->makeService($instance, $dir);

		try {
			$listing = $service->listTemplates();
			self::assertSame(['zaken'], $listing[0]['registers']);
			self::assertSame(2, $listing[0]['widgetCount']);

			$instance['dashboardMapper']->method('insert')->willThrowException(new RuntimeException('db down'));
			$service->install(templateId: 'mijn-werkdag');
			self::fail('an import that creates nothing must throw');
		} catch (RuntimeException $e) {
			self::assertSame('Template not installed: Failed to import dashboard: db down', $e->getMessage());
		} finally {
			foreach (ShippedTemplateService::SHIPPED_IDS as $id) {
				unlink($dir . '/' . $id . '.json');
			}
			rmdir($dir);
		}
	}

	/**
	 * A shipped template whose archive cannot be written is not installed and nothing is recorded.
	 */
	public function testAnInstallWithoutATemporaryFileIsRefused(): void {
		$instance = $this->makeInstance();
		$service = $this->makeService($instance);
		FunctionShadow::override(name: 'tempnam', override: static fn (): bool => false);

		try {
			$service->install(templateId: 'mijn-werkdag');
			self::fail('the install must be refused');
		} catch (RuntimeException $e) {
			self::assertSame('Could not write the template archive.', $e->getMessage());
		} finally {
			FunctionShadow::reset();
		}

		self::assertCount(0, $instance['dashboards']);
		self::assertArrayNotHasKey('shipped_template_mijn-werkdag', $this->config);
	}

	/**
	 * A template written in Dutch installs its texts as language maps of the
	 * languages shipped beside it, so an English reader sees the hero and the
	 * widgets in English and a Dutch reader in Dutch.
	 */
	public function testTheConductionTemplateInstallsItsTextsInEveryShippedLanguage(): void {
		$service    = $this->makeService($this->makeInstance());
		$definition = $service->withLanguages(definition: $service->readDefinition(templateId: 'conduction'));
		$hero       = $definition['dashboard']['widgets'][0]['content'];

		self::assertSame(['nl' => 'Je hebt {tasks} en {tickets}.', 'en' => 'You have {tasks} and {tickets}.'], $hero['summary']['text']);
		self::assertSame('nl', array_key_first($hero['actions'][0]['label']));
		self::assertArrayHasKey('en', $hero['actions'][0]['label']);
		self::assertArrayHasKey('en', $hero['summary']['counts'][0]['other']);
		self::assertSame('/apps/pipelinq/tickets', $hero['actions'][0]['href'], 'a link stays as written');
		self::assertSame(['needs-action', 'in-process'], $hero['summary']['counts'][0]['filter']['status'], 'a filter stays as written');

		$titled = array_values(array_filter($definition['dashboard']['widgets'], static fn (array $w): bool => is_array($w['customTitle'] ?? null)));
		self::assertNotSame([], $titled, 'the column titles become maps too');
	}

	/**
	 * The commercial dashboard is installed for the Conduction staff group,
	 * not as a default page, hides every widget whose app is missing and installs its
	 * texts in Dutch and English (board conduction/LpCommercial).
	 */
	public function testTheCommercialTemplateIsConfigurationOverTheGenericWidgets(): void {
		$service    = $this->makeService($this->makeInstance());
		$definition = $service->readDefinition(templateId: 'commercieel');
		$dashboard  = $definition['dashboard'];

		// Like every shipped template it targets nobody: the group is given at install, never as default.
		self::assertStringContainsString('--group=conduction-medewerkers', $dashboard['templateDescription']);
		self::assertArrayNotHasKey('isDefault', $dashboard);
		$types = array_count_values(array_map(static fn (array $w): string => $w['widgetId'], $dashboard['widgets']));
		self::assertSame(['title' => 1, 'stat' => 4, 'gauge' => 1, 'chart' => 3, 'object-table' => 3], $types);
		foreach ($dashboard['widgets'] as $widget) {
			if ($widget['widgetId'] !== 'title') {
				self::assertTrue($widget['content']['hideWhenUnavailable'], $widget['widgetId'] . ' hides when its app is missing');
			}
		}

		$english = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/data/templates/commercieel.en.json'), true);
		$widgets = $service->withLanguages(definition: $definition)['dashboard']['widgets'];
		self::assertSame(['nl' => 'Je pijplijn telt {open} en {late}.', 'en' => 'Your pipeline holds {open} and {late}.'], $widgets[0]['content']['summary']['text']);
		self::assertSame(['nl' => 'Omzet per maand', 'en' => 'Revenue per month'], $widgets[6]['customTitle']);
		self::assertSame('Paid', $widgets[6]['content']['dataSource']['bucket']['sources'][0]['name']['en']);
		self::assertSame('Open pipeline', $widgets[5]['content']['segments'][1]['label']['en']);
		self::assertSame('Days overdue', $widgets[8]['content']['columns'][3]['label']['en']);
		self::assertSame('dueDate', $widgets[8]['content']['columns'][3]['daysSince'], 'a computed column stays as written');

		// Won and lost leads count by the day they closed, not by the day they entered their stage.
		self::assertSame('wonAt', $dashboard['widgets'][4]['content']['source']['periodField']);
		$closed = $dashboard['widgets'][10]['content'];
		self::assertSame('closedAt', $closed['source']['periodField']);
		self::assertSame(['closedAt' => 'desc'], $closed['source']['order']);
		self::assertSame('closedAt', $closed['columns'][4]['key']);
		self::assertStringNotContainsString('stageEnteredAt', json_encode($dashboard['widgets']));

		// Open invoices show the total and, beside it, the overdue amount (not a count) as money.
		$invoices = $dashboard['widgets'][2]['content'];
		self::assertSame('Openstaande facturen', $invoices['label']);
		self::assertTrue($invoices['captionFigure']);
		self::assertSame('sum', $invoices['captionSource']['metric']);
		self::assertSame('amountDue', $invoices['captionSource']['field']);
		self::assertSame(['style' => 'currency', 'currency' => 'EUR', 'decimals' => 0], $invoices['captionFormat']);
		self::assertSame($invoices['format'], $invoices['captionFormat']);

		// Every Dutch text of the English file is used, and none is left without English.
		$used = json_encode($definition, JSON_UNESCAPED_UNICODE);
		foreach (array_keys($english['strings']) as $dutch) {
			self::assertStringContainsString(json_encode($dutch, JSON_UNESCAPED_UNICODE), $used, $dutch);
		}
	}

	/**
	 * A template that ships no translation installs exactly as written.
	 */
	public function testATemplateWithoutTranslationsInstallsAsWritten(): void {
		$service    = $this->makeService($this->makeInstance());
		$definition = $service->readDefinition(templateId: 'mijn-werkdag');

		self::assertSame($definition, $service->withLanguages(definition: $definition));
	}
}

<?php

/**
 * DemoLoadCommand
 *
 * `occ launchpad:demo:load`: load the LaunchPad demo environment
 * (users, groups, app catalogue, announcements, team folder and the
 * dashboards of every LaunchPad board). Safe to run again: a second run
 * leaves the same state as the first.
 *
 * @category  Command
 * @package   OCA\LaunchPad\Command
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 * @spec      openspec/specs/demo-data-showcases/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Command;

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Kernel\Contracts\SetupWizardServiceInterface;
use OCA\LaunchPad\Service\DemoSeedFolder;
use OCA\LaunchPad\Service\DemoSeedService;
use OCA\LaunchPad\Service\SetupStatusDocument;
use OCP\IAppConfig;
use OCP\IConfig;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Load the LaunchPad demo seed.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) DemoSeedFolder lists the seed files.
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 */
class DemoLoadCommand extends Command {
	/**
	 * Constructor.
	 *
	 * @param DemoSeedService                  $seeds       The demo seed loader.
	 * @param IConfig                          $config      The user and system settings that pick the language.
	 * @param SetupWizardServiceInterface|null $setupWizard Marked complete after a load, so the wizard does not open over a demo.
	 * @param IAppConfig|null                  $appConfig   Records the setup's demo-data step as answered after a load.
	 */
	public function __construct(
		private readonly DemoSeedService $seeds,
		private readonly IConfig $config,
		private readonly ?SetupWizardServiceInterface $setupWizard=null,
		private readonly ?IAppConfig $appConfig=null,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Configure the command.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-launchpad-demo-seed/specs/demo-data-showcases/spec.md
	 */
	#[\Override]
	protected function configure(): void {
		$this->setName(name: 'launchpad:demo:load')
			->setDescription(description: 'Load the Launchpad demo users, groups and boards.')
			->setHelp(help: 'Load the Launchpad demo environment: demo users, groups and the dashboards of every board.')
			->addOption(
				name: 'seed',
				shortcut: null,
				mode: InputOption::VALUE_REQUIRED,
				description: 'Seed id: ' . implode(separator: ', ', array: DemoSeedFolder::seedIds()) . '.',
				default: DemoSeedFolder::DEFAULT_SEED_ID
			)
			->addOption(
				name: 'password',
				shortcut: null,
				mode: InputOption::VALUE_REQUIRED,
				description: 'Password for demo users this run creates. Without it, the seed\'s own demo password.'
					. ' Existing users keep theirs.'
			)
			->addOption(
				name: 'lang',
				shortcut: null,
				mode: InputOption::VALUE_REQUIRED,
				description: 'Load the seed in this one language, such as en. Without it, every language the seed'
					. ' ships: each user sees the dashboards and widgets in their own language, and texts with one value'
					. ' (catalogue, announcements) take the language of the seed\'s first user, then the server\'s'
					. ' default language. A language the seed has no translation for loads the seed as written.'
			)
			->addOption(
				name: 'retire-showcases',
				shortcut: null,
				mode: InputOption::VALUE_NONE,
				description: 'Uninstall the bundled showcases first. They are visible to everyone,'
					. ' so while one is installed no user sees the first-visit empty state.'
			);
	}//end configure()

	/**
	 * Execute the command.
	 *
	 * @param InputInterface  $input  The input.
	 * @param OutputInterface $output The output.
	 *
	 * @return integer The exit code.
	 *
	 * @spec openspec/changes/archive/2026-11-25-launchpad-demo-seed/specs/demo-data-showcases/spec.md
	 */
	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$seedId = (string)$input->getOption(name: 'seed');

		try {
			if ((bool)$input->getOption(name: 'retire-showcases') === true) {
				$retired = $this->seeds->retireShowcases();
				$output->writeln(messages: 'Showcases uninstalled: ' . self::listOrNone(items: $retired) . '.');
			}

			$report = $this->loadSeed(
				seedId: $seedId,
				password: (string)($input->getOption(name: 'password') ?? ''),
				requested: (string)($input->getOption(name: 'lang') ?? '')
			);
		} catch (Throwable $e) {
			$output->writeln(messages: '<error>Demo seed failed: ' . $e->getMessage() . '</error>');
			return self::FAILURE;
		}

		foreach (self::reportLines(seedId: $seedId, report: $report) as $line) {
			$output->writeln(messages: $line);
		}

		// A loaded demo is set up: the five-step setup wizard must not open over Admin settings > Launchpad.
		if ($this->setupWizard !== null) {
			$this->setupWizard->markWizardComplete();
			$output->writeln(messages: 'Setup wizard marked complete.');
		}

		// The app shell's setup (manifest.setup) opens over every page while its demo-data step is unanswered.
		if ($this->appConfig !== null
			&& $this->appConfig->getValueString(Application::APP_ID, SetupStatusDocument::DEMO_DECIDED_KEY, '') === ''
		) {
			$this->appConfig->setValueString(Application::APP_ID, SetupStatusDocument::DEMO_DECIDED_KEY, 'installed');
			$output->writeln(messages: 'Setup demo-data step marked answered.');
		}

		return self::SUCCESS;
	}//end execute()

	/**
	 * Load the seed in the one language asked for, or in every language it
	 * ships when none was (REQ-DEMO-013).
	 *
	 * @param string $seedId    The seed id.
	 * @param string $password  The --password option, '' when not given.
	 * @param string $requested The --lang option, '' when not given.
	 *
	 * @return array<string, mixed> The run report.
	 */
	private function loadSeed(string $seedId, string $password, string $requested): array {
		$language = $this->language(seedId: $seedId, requested: $requested);
		if ($requested !== '') {
			return $this->seeds->load(seedId: $seedId, password: $password, language: $language);
		}

		return $this->seeds->loadEveryLanguage(seedId: $seedId, password: $password, language: $language);
	}//end loadSeed()

	/**
	 * The language to load the seed in: the one asked for, else the language
	 * of the seed's first user, else the server's default language.
	 *
	 * @param string $seedId    The seed id.
	 * @param string $requested The --lang option, '' when not given.
	 *
	 * @return string The language, '' for the seed as written.
	 */
	private function language(string $seedId, string $requested): string {
		if ($requested !== '') {
			return $requested;
		}

		$firstUser = (string)($this->seeds->definition(seedId: $seedId)['users'][0]['id'] ?? '');
		if ($firstUser !== '') {
			$userLanguage = $this->config->getUserValue(userId: $firstUser, appName: 'core', key: 'lang', default: '');
			if ($userLanguage !== '') {
				return $userLanguage;
			}
		}

		return (string)$this->config->getSystemValueString(key: 'default_language', default: '');
	}//end language()

	/**
	 * The lines that summarise a run.
	 *
	 * @param string               $seedId The seed id.
	 * @param array<string, mixed> $report The run report.
	 *
	 * @return array<int, string> The lines.
	 */
	private static function reportLines(string $seedId, array $report): array {
		$lines = [
			'Loaded demo seed ' . $seedId . ' (' . self::languageName(language: (string)($report['language'] ?? '')) . ').',
			'Languages: ' . self::listOrNone(items: (array)($report['languages'] ?? [])) . '.',
			'Users created: ' . self::listOrNone(items: $report['createdUsers']) . '.',
			'Groups created: ' . self::listOrNone(items: $report['createdGroups']) . '.',
			'Catalogue: ' . $report['catalogue']['created'] . ' added, ' . $report['catalogue']['updated'] . ' updated.',
			'Announcements: ' . $report['announcements'] . '.',
		];

		foreach ($report['dashboards'] as $dashboard) {
			array_push($lines, ...self::dashboardLines(dashboard: $dashboard));
		}

		foreach ($report['firstRun'] as $userId => $removed) {
			$lines[] = 'First visit reset for ' . $userId . ' (' . $removed . ' dashboards removed).';
		}

		if (isset($report['files']['error']) === true) {
			$lines[] = '<comment>Team folder not created: ' . $report['files']['error'] . '</comment>';
		}

		return $lines;
	}//end reportLines()

	/**
	 * The lines that describe one seeded dashboard.
	 *
	 * @param array<string, mixed> $dashboard The dashboard's report row.
	 *
	 * @return array<int, string> The lines.
	 */
	private static function dashboardLines(array $dashboard): array {
		$verb = 'updated';
		if ($dashboard['created'] === true) {
			$verb = 'created';
		}

		$lines = [sprintf('%s (%s) %s: %d widgets, uuid %s', $dashboard['name'], $dashboard['board'], $verb, $dashboard['placed'], $dashboard['uuid'])];
		if ($dashboard['fallbacks'] !== []) {
			$lines[] = '  <comment>Placed as fallback: ' . implode(separator: ', ', array: $dashboard['fallbacks']) . '</comment>';
		}

		if ($dashboard['skipped'] !== []) {
			$lines[] = '  <comment>Not registered yet, skipped: ' . implode(separator: ', ', array: $dashboard['skipped']) . '</comment>';
		}

		return $lines;
	}//end dashboardLines()

	/**
	 * How the report names the language applied.
	 *
	 * @param string $language The language applied, '' for none.
	 *
	 * @return string The name.
	 */
	private static function languageName(string $language): string {
		if ($language === '') {
			return 'as written';
		}

		return 'language ' . $language;
	}//end languageName()

	/**
	 * A comma-separated list, or "none".
	 *
	 * @param array<int, string> $items The items.
	 *
	 * @return string The list.
	 */
	private static function listOrNone(array $items): string {
		if ($items === []) {
			return 'none';
		}

		return implode(separator: ', ', array: $items);
	}//end listOrNone()
}//end class

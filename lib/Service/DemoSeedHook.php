<?php

/**
 * DemoSeedHook
 *
 * The one route that loads a LaunchPad demo seed: `occ launchpad:demo:load`
 * calls it, and so does an OpenRegister example set whose launchpad fragment
 * names it as its seed hook (apply() and revert(), duck-typed so LaunchPad
 * does not depend on OpenRegister's classes). A load also marks the setup
 * wizard complete and the setup's demo-data step answered.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 * @spec      openspec/changes/demo-seed-hook/specs/demo-data-showcases/spec.md#requirement-an-example-set-loads-a-demo-seed-through-the-seed-hook
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Kernel\Contracts\SetupWizardServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use OCP\IConfig;

/**
 * Loads a demo seed and reverts the dashboards a load created.
 *
 * @spec openspec/changes/demo-seed-hook/specs/demo-data-showcases/spec.md#requirement-an-example-set-loads-a-demo-seed-through-the-seed-hook
 */
class DemoSeedHook {
	/**
	 * Constructor.
	 *
	 * @param DemoSeedService                  $seeds       Loads the seed.
	 * @param IConfig                          $config      Reads the first user's and the server's language.
	 * @param SetupWizardServiceInterface|null $setupWizard Marked complete after a load.
	 * @param IAppConfig|null                  $appConfig   The setup's demo-data answer.
	 * @param DashboardMapper|null             $dashboards  Finds a created dashboard on revert.
	 * @param DashboardTreeService|null        $tree        Deletes it with its children and placements.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DemoSeedService $seeds,
		private readonly IConfig $config,
		private readonly ?SetupWizardServiceInterface $setupWizard=null,
		private readonly ?IAppConfig $appConfig=null,
		private readonly ?DashboardMapper $dashboards=null,
		private readonly ?DashboardTreeService $tree=null,
	) {
	}//end __construct()

	/**
	 * Load a seed for an example set. Idempotent: a second call writes the same state.
	 *
	 * @param string                $seed     The seed id.
	 * @param array<string, mixed>  $options  `lang` (one language, else every language the seed ships),
	 *                                        `retireShowcases`, `password` for the users the seed creates, and
	 *                                        `preferences`: LaunchPad preferences (`user`, `key`, `value`) written
	 *                                        once the seed's users exist.
	 * @param array<string, string> $accounts The set's people (unused: the seed names its own users).
	 *
	 * @return array<string, mixed> `dashboards`: the UUIDs this call created, or [] when it created none.
	 *
	 * @spec openspec/changes/demo-seed-hook/specs/demo-data-showcases/spec.md#requirement-an-example-set-loads-a-demo-seed-through-the-seed-hook
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The hook's shape is fixed by the example-set runner.
	 */
	public function apply(string $seed, array $options, array $accounts): array {
		if (($options['retireShowcases'] ?? false) === true) {
			$this->seeds->retireShowcases();
		}

		$report = $this->load(seedId: $seed, password: (string)($options['password'] ?? ''), requested: (string)($options['lang'] ?? ''));
		$this->markSetUp();
		foreach ((array)($options['preferences'] ?? []) as $preference) {
			$this->config->setUserValue(
				userId: (string)$preference['user'],
				appName: Application::APP_ID,
				key: (string)$preference['key'],
				value: (string)$preference['value']
			);
		}

		$created = [];
		foreach ((array)($report['dashboards'] ?? []) as $dashboard) {
			if (($dashboard['created'] ?? false) === true) {
				$created[] = (string)$dashboard['uuid'];
			}
		}

		if ($created === []) {
			return [];
		}

		return ['dashboards' => $created];
	}//end apply()

	/**
	 * Delete the dashboards one apply() created, each with its children and placements.
	 *
	 * @param string               $seed   The seed id.
	 * @param array<string, mixed> $record What apply() returned.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/demo-seed-hook/specs/demo-data-showcases/spec.md#requirement-an-example-set-loads-a-demo-seed-through-the-seed-hook
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The hook's shape is fixed by the example-set runner.
	 */
	public function revert(string $seed, array $record): void {
		if ($this->dashboards === null || $this->tree === null) {
			return;
		}

		foreach ((array)($record['dashboards'] ?? []) as $uuid) {
			try {
				$this->tree->deleteSubtree(dashboard: $this->dashboards->findByUuid(uuid: (string)$uuid));
			} catch (DoesNotExistException) {
				continue;
			}
		}
	}//end revert()

	/**
	 * Load a seed: in one language when asked, else in every language it ships.
	 *
	 * @param string $seedId    The seed id.
	 * @param string $password  The password for users this run creates, '' for the seed's default.
	 * @param string $requested The language asked for, '' for every language.
	 *
	 * @return array<string, mixed> What the load did, as DemoSeedService reports it.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-013-the-demo-seed-installs-every-language-it-ships
	 */
	public function load(string $seedId, string $password, string $requested): array {
		$language = $this->language(seedId: $seedId, requested: $requested);
		if ($requested !== '') {
			return $this->seeds->load(seedId: $seedId, password: $password, language: $language);
		}

		return $this->seeds->loadEveryLanguage(seedId: $seedId, password: $password, language: $language);
	}//end load()

	/**
	 * Mark a loaded demo as set up: the wizard complete, the setup's demo-data step answered.
	 *
	 * @return list<string> What was marked: `wizard`, `demoDecided`.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	public function markSetUp(): array {
		$marked = [];
		// A loaded demo is set up: the five-step setup wizard must not open over Admin settings > Launchpad.
		if ($this->setupWizard !== null) {
			$this->setupWizard->markWizardComplete();
			$marked[] = 'wizard';
		}

		// The app shell's setup (manifest.setup) opens over every page while its demo-data step is unanswered.
		if ($this->appConfig !== null
			&& $this->appConfig->getValueString(Application::APP_ID, SetupStatusDocument::DEMO_DECIDED_KEY, '') === ''
		) {
			$this->appConfig->setValueString(Application::APP_ID, SetupStatusDocument::DEMO_DECIDED_KEY, 'installed');
			$marked[] = 'demoDecided';
		}

		return $marked;
	}//end markSetUp()

	/**
	 * The language of a load: the one asked for, else the seed's first user's, else the server default.
	 *
	 * @param string $seedId    The seed id.
	 * @param string $requested The language asked for.
	 *
	 * @return string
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
}//end class

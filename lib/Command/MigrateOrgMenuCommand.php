<?php

/**
 * MigrateOrgMenuCommand
 *
 * `occ launchpad:migrate-org-menu`: turn the organisation menu into a Menu
 * widget, or report the dashboard it is on (REQ-MENU-013).
 *
 * @category  Command
 * @package   OCA\LaunchPad\Command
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

namespace OCA\LaunchPad\Command;

use OCA\LaunchPad\Service\OrgMenuMigration;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Runs {@see OrgMenuMigration} from the command line.
 *
 * @spec openspec/specs/menu-widget/spec.md#requirement-req-menu-013-the-organisation-menu-becomes-a-menu-widget
 */
class MigrateOrgMenuCommand extends Command {
	/**
	 * Constructor
	 *
	 * @param OrgMenuMigration $migration The migration.
	 */
	public function __construct(
		private readonly OrgMenuMigration $migration,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Name and help.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-5
	 */
	#[\Override]
	protected function configure(): void {
		$this->setName(name: 'launchpad:migrate-org-menu')
			->setDescription(description: 'Turn the organisation menu into a Menu widget.')
			->setHelp(help: 'Runs once on upgrade too. A second run creates nothing and names the dashboard the menu is on.');
	}//end configure()

	/**
	 * Run the migration and say where the menu is.
	 *
	 * @param InputInterface  $input  The input.
	 * @param OutputInterface $output The output.
	 *
	 * @return int The exit code.
	 *
	 * @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-5
	 */
	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		unset($input);
		$result = $this->migration->run();
		if ($result['migrated'] === true) {
			$output->writeln(
				messages: sprintf('The organisation menu is now %d Menu widget(s) on dashboard %s.', count($result['placementIds']), $result['dashboardUuid'])
			);
			return self::SUCCESS;
		}

		if ($result['dashboardUuid'] !== '') {
			$output->writeln(messages: sprintf('Nothing to migrate: the organisation menu is on dashboard %s.', $result['dashboardUuid']));
			return self::SUCCESS;
		}

		$output->writeln(messages: 'Nothing to migrate: there is no organisation menu.');
		return self::SUCCESS;
	}//end execute()
}//end class

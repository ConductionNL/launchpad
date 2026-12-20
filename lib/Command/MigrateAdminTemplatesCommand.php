<?php

/**
 * MigrateAdminTemplatesCommand
 *
 * `occ launchpad:migrate-admin-templates [--dry-run]`: turn every live admin
 * template into a normal group-shared dashboard (REQ-TMPL-024).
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

use OCA\LaunchPad\Service\AdminTemplateMigration;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Runs {@see AdminTemplateMigration} from the command line.
 *
 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/specs/admin-templates/spec.md#requirement-req-tmpl-024-live-admin-templates-migrate-to-normal-shared-dashboards
 */
class MigrateAdminTemplatesCommand extends Command {
	/**
	 * Constructor
	 *
	 * @param AdminTemplateMigration $migration The migration.
	 */
	public function __construct(
		private readonly AdminTemplateMigration $migration,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Name, option and help.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/tasks.md#task-2
	 */
	#[\Override]
	protected function configure(): void {
		$this->setName(name: 'launchpad:migrate-admin-templates')
			->setDescription(description: 'Turn admin templates into group or organisation defaults.')
			->addOption(name: 'dry-run', mode: InputOption::VALUE_NONE, description: 'Report what would change; write nothing.')
			->setHelp(
				help: 'A template that targets groups becomes their group dashboard and default (the oldest wins a shared group); '
				.'an untargeted default becomes the organisation default; an untargeted non-default stays a gallery template. '
				.'A second run changes nothing.'
			);
	}//end configure()

	/**
	 * Run the migration and report one line per template.
	 *
	 * @param InputInterface  $input  The input.
	 * @param OutputInterface $output The output.
	 *
	 * @return int The exit code.
	 *
	 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/tasks.md#task-2
	 */
	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$dryRun = (bool)$input->getOption(name: 'dry-run');
		$report = $this->report(dryRun: $dryRun);
		if ($report === []) {
			$output->writeln(messages: 'Nothing to migrate: there are no admin templates.');
			return self::SUCCESS;
		}

		$prefix = '';
		if ($dryRun === true) {
			$prefix = '[dry run] ';
		}
		foreach ($report as $line) {
			$output->writeln(messages: $prefix.$this->describe(line: $line));
		}

		return self::SUCCESS;
	}//end execute()

	/**
	 * The plan on a dry run, else the migration's own report.
	 *
	 * @param bool $dryRun Whether this is a dry run.
	 *
	 * @return list<array{uuid: string, name: string, action: string, groups: list<string>, defaultFor: list<string>}>
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag is the --dry-run option itself.
	 */
	private function report(bool $dryRun): array {
		if ($dryRun === true) {
			return $this->migration->dryRun();
		}

		return $this->migration->run();
	}//end report()

	/**
	 * One report line in words.
	 *
	 * @param array{uuid: string, name: string, action: string, groups: list<string>, defaultFor: list<string>} $line The line.
	 *
	 * @return string
	 */
	private function describe(array $line): string {
		$what = sprintf('"%s" (%s)', $line['name'], $line['uuid']);
		if ($line['action'] === 'gallery') {
			return $what.': stays a gallery template.';
		}

		if ($line['action'] === 'organisation') {
			return $what.': becomes the organisation default.';
		}

		$text = sprintf('%s: becomes a group dashboard of %s', $what, implode(', ', $line['groups']));
		if ($line['defaultFor'] !== []) {
			$text .= sprintf(', and the default of %s', implode(', ', $line['defaultFor']));
		}

		return $text.'.';
	}//end describe()
}//end class

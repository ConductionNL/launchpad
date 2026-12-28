<?php

/**
 * CleanupScanCommand
 *
 * `occ launchpad:cleanup:scan` — REQ-CLN-001. Reports the per-category
 * orphan counts as a table on stdout. Exits 0 when no orphans exist
 * and 1 when at least one row is found, so CI scripts can use the
 * exit code as a fail signal.
 *
 * Read-only: this command never deletes data; the destructive
 * counterpart is {@see CleanupPurgeCommand}.
 *
 * @category  Command
 * @package   OCA\LaunchPad\Command
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Command;

use OCA\LaunchPad\Db\CleanupResult;
use OCA\LaunchPad\Kernel\Contracts\CommandServiceInterface;
use OCA\LaunchPad\Kernel\Contracts\OrphanedDataCleanupServiceInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `launchpad:cleanup:scan` CLI command.
 */
class CleanupScanCommand extends Command {
	/**
	 * Constructor.
	 *
	 * @param OrphanedDataCleanupServiceInterface $cleanupService The orchestrator.
	 * @param CommandServiceInterface             $commandService Writes the audit line.
	 */
	public function __construct(
		private readonly OrphanedDataCleanupServiceInterface $cleanupService,
		private readonly CommandServiceInterface $commandService,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Configure the command name + description.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/orphaned-data-cleanup/spec.md
	 */
	#[\Override]
	protected function configure(): void {
		$this->setName(name: 'launchpad:cleanup:scan')
			->setDescription(description: 'Scan Launchpad storage for orphans by category.')
			->setHelp(help: 'Scan Launchpad storage for orphans by category. Exits non-zero when any are found.');
	}//end configure()

	/**
	 * Execute the scan.
	 *
	 * @param InputInterface $input The console input.
	 * @param OutputInterface $output The console output.
	 *
	 * @return int 0 when no orphans, 1 otherwise.
	 *
	 * @spec openspec/specs/cli-commands/spec.md
	 *
	 * @spec openspec/specs/orphaned-data-cleanup/spec.md
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) Symfony's Command::execute fixes the signature; the scan takes no options.
	 */
	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$started  = (int)round(num: (microtime(as_float: true) * 1000.0));
		$exitCode = 1;
		try {
			$result = $this->cleanupService->scan();

			self::renderCounts(result: $result, output: $output);
			self::writeNotes(result: $result, output: $output);

			$exitCode = 0;
			if ($result->getTotalRows() > 0) {
				$exitCode = 1;
			}
		} finally {
			// The scan takes no arguments and runs without a session, so it
			// is audited as byUser=cli (REQ-CLI-010).
			$this->commandService->audit(
				run: [
					'command'    => 'cleanup:scan',
					'args'       => '',
					'exitCode'   => $exitCode,
					'durationMs' => ((int)round(num: (microtime(as_float: true) * 1000.0)) - $started),
					'byUser'     => null,
				]
			);
		}

		return $exitCode;
	}//end execute()

	/**
	 * Render the per-category counts and their total as a table.
	 *
	 * @param CleanupResult   $result The scan result.
	 * @param OutputInterface $output CLI output.
	 *
	 * @return void
	 */
	private static function renderCounts(CleanupResult $result, OutputInterface $output): void {
		$table = new Table(output: $output);
		$table->setHeaders(headers: ['Category', 'Count']);

		foreach ($result->getByCategory() as $name => $count) {
			$table->addRow(row: [$name, (string)$count]);
		}

		$table->addRow(row: ['<info>TOTAL</info>', (string)$result->getTotalRows()]);
		$table->render();
	}//end renderCounts()

	/**
	 * Print the skipped categories, if any, and the scan time.
	 *
	 * @param CleanupResult   $result The scan result.
	 * @param OutputInterface $output CLI output.
	 *
	 * @return void
	 */
	private static function writeNotes(CleanupResult $result, OutputInterface $output): void {
		$skipped = $result->getSkipped();
		if (count(value: $skipped) > 0) {
			$output->writeln(
				messages: sprintf(
					'<comment>Skipped categories (feature unavailable): %s</comment>',
					implode(separator: ', ', array: $skipped)
				)
			);
		}

		$output->writeln(
			messages: sprintf(
				'<info>Scan completed in %dms.</info>',
				$result->getDurationMs()
			)
		);
	}//end writeNotes()
}//end class

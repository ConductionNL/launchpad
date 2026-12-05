<?php

/**
 * DemoRenameCommand
 *
 * `occ launchpad:demo:rename <from> <to>`: a demo that wears another
 * organisation's house style speaks of that organisation in its dashboards,
 * widgets and announcements.
 *
 * @category  Command
 * @package   OCA\LaunchPad\Command
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 * @spec      openspec/changes/archive/2026-12-05-demo-rename-texts/specs/demo-data-showcases/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Command;

use OCA\LaunchPad\Service\DemoSeedRename;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Rename the organisation in the stored demo texts.
 *
 * @spec openspec/changes/archive/2026-12-05-demo-rename-texts/specs/demo-data-showcases/spec.md
 */
class DemoRenameCommand extends Command {
	/**
	 * Constructor.
	 *
	 * @param DemoSeedRename $rename The renamer.
	 */
	public function __construct(
		private readonly DemoSeedRename $rename,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Configure the command.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-demo-rename-texts/specs/demo-data-showcases/spec.md
	 */
	#[\Override]
	protected function configure(): void {
		$this->setName(name: 'launchpad:demo:rename')
			->setDescription(description: 'Replace a name in the stored demo texts.')
			->setHelp(
				help: 'Replace every occurrence of <from> with <to> in the names and descriptions of dashboards and'
					. ' their translations, the titles, texts and contents of widgets, and the titles and texts of'
					. ' announcements. Identifiers, links, users and groups stay as they are. The match is case'
					. ' sensitive. Run it after launchpad:demo:load, for a demo in another organisation\'s house style.'
			)
			->addArgument(name: 'from', mode: InputArgument::REQUIRED, description: 'The name the seed wrote, such as Zuiddrecht.')
			->addArgument(name: 'to', mode: InputArgument::REQUIRED, description: 'The name to write instead, such as Baarn.');
	}//end configure()

	/**
	 * Execute the command.
	 *
	 * @param InputInterface  $input  The input.
	 * @param OutputInterface $output The output.
	 *
	 * @return integer The exit code.
	 *
	 * @spec openspec/changes/archive/2026-12-05-demo-rename-texts/specs/demo-data-showcases/spec.md
	 */
	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$from = (string)$input->getArgument(name: 'from');
		$to   = (string)$input->getArgument(name: 'to');

		try {
			$changed = $this->rename->rename(from: $from, to: $to);
		} catch (Throwable $e) {
			$output->writeln(messages: '<error>Rename failed: ' . $e->getMessage() . '</error>');
			return self::FAILURE;
		}

		$total = array_sum(array: $changed);
		foreach ($changed as $column => $rows) {
			if ($rows > 0) {
				$output->writeln(messages: $column . ': ' . $rows);
			}
		}

		$output->writeln(messages: 'Renamed ' . $from . ' to ' . $to . ' in ' . $total . ' stored texts.');
		return self::SUCCESS;
	}//end execute()
}//end class

<?php

/**
 * LanguagesFoldCommand: `occ launchpad:languages:fold [--dry-run]`.
 *
 * Folds the per-language widget tree copies into the one tree, as the
 * upgrade's repair step does, and prints one line per dashboard
 * (REQ-WTL-004).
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

use OCA\LaunchPad\Service\LanguageFold;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Runs the language fold from the command line.
 *
 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-per-language-tree-copies-are-folded-into-the-one-tree-req-wtl-004
 *
 * @SuppressWarnings(PHPMD.StaticAccess) LanguageFold::reportLine() is a pure formatter of one report entry.
 */
class LanguagesFoldCommand extends Command {
	/**
	 * Constructor.
	 *
	 * @param LanguageFold $fold The fold.
	 */
	public function __construct(
		private readonly LanguageFold $fold,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Name, description and the dry-run option.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-per-language-tree-copies-are-folded-into-the-one-tree-req-wtl-004
	 */
	#[\Override]
	protected function configure(): void {
		$this->setName(name: 'launchpad:languages:fold')
			->setDescription(description: 'Fold the language widget tree copies into the one tree.')
			->addOption(
				name: 'dry-run',
				shortcut: null,
				mode: InputOption::VALUE_NONE,
				description: 'Report what would be folded, change nothing.'
			);
	}//end configure()

	/**
	 * Fold and print one line per dashboard.
	 *
	 * @param InputInterface  $input  The input.
	 * @param OutputInterface $output The output.
	 *
	 * @return int 0.
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-per-language-tree-copies-are-folded-into-the-one-tree-req-wtl-004
	 */
	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$dryRun = (bool)$input->getOption(name: 'dry-run');
		$report = $this->fold->foldAll(dryRun: $dryRun);
		if ($report === []) {
			$output->writeln(messages: 'No dashboard has a widget tree copy to fold.');
			return 0;
		}

		foreach ($report as $line) {
			$output->writeln(messages: LanguageFold::reportLine(line: $line, dryRun: $dryRun));
		}

		return 0;
	}//end execute()
}//end class

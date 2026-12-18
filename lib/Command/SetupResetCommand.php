<?php

/**
 * SetupResetCommand
 *
 * `php occ launchpad:setup:reset` clears the setup wizard's finished flag,
 * so the setup banner and the wizard show again (#3476, decided 8 Dec 2026:
 * finishing stays final in the UI, an admin resets it from the command
 * line for testing or hand-over). The group order, the loaded samples and
 * the roles stay as they are.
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

use OCA\LaunchPad\Kernel\Contracts\SetupWizardServiceInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `launchpad:setup:reset` console command.
 *
 * @spec openspec/specs/setup-wizard/spec.md
 */
class SetupResetCommand extends Command {
	/**
	 * Constructor.
	 *
	 * @param SetupWizardServiceInterface $wizardService Wizard orchestrator.
	 */
	public function __construct(
		private readonly SetupWizardServiceInterface $wizardService,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Configure the command.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/setup-wizard/spec.md
	 */
	#[\Override]
	protected function configure(): void {
		$this->setName(name: 'launchpad:setup:reset')
			->setDescription(description: 'Mark the Launchpad setup as unfinished, so its wizard shows.')
			->setHelp(help: 'Clears the setup finished flag. The group order, samples and roles stay as they are.');
	}//end configure()

	/**
	 * Clear the finished flag.
	 *
	 * @param InputInterface  $input  CLI input.
	 * @param OutputInterface $output CLI output.
	 *
	 * @return int Exit code (always 0).
	 *
	 * @spec openspec/specs/setup-wizard/spec.md
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $input is required by the Command signature; the command takes no input.
	 */
	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$state = $this->wizardService->resetWizard();
		$output->writeln(messages: 'The setup is marked as not finished. The setup wizard shows again for admins.');
		$output->writeln(messages: 'Recommended step: '.(string)$state['currentRecommendedStep']);
		return self::SUCCESS;
	}//end execute()
}//end class

<?php

/**
 * Command help test
 *
 * Pins that `occ <command> --help` shows the detailed help of a command: its purpose, its options and examples.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Command
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Command;

use OCA\LaunchPad\Command\DashboardListCommand;
use OCA\LaunchPad\Command\I18nExportStringsCommand;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Service\CommandService;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The detailed help of the commands an operator finds in `occ list launchpad`.
 */
#[CoversNothing]
class CommandHelpTest extends TestCase {

	/**
	 * The help of dashboard:list has a purpose, its options and at least two examples.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/cli-commands/spec.md#scenario-detailed-help-via---help
	 */
	public function testDashboardListHelpHasPurposeOptionsAndTwoExamples(): void {
		$command = new DashboardListCommand(
			new CommandService(new NullLogger()),
			$this->createMock(IUserSession::class),
			$this->createMock(DashboardMapper::class),
			$this->createMock(IUserManager::class)
		);

		$help = $command->getHelp();

		$this->assertStringContainsString(needle: 'List Launchpad dashboards', haystack: $help);
		$this->assertStringContainsString(needle: '--status=<val>', haystack: $help);
		$this->assertSame(
			expected: 2,
			actual: preg_match_all(pattern: '/^\s+php occ launchpad:dashboard:list/m', subject: $help)
		);
		$this->assertStringContainsString(
			needle: 'php occ launchpad:dashboard:list --user=alice --status=published --json',
			haystack: $help
		);
	}//end testDashboardListHelpHasPurposeOptionsAndTwoExamples()

	/**
	 * A command found in `occ list` has the help text its --help shows, not an empty one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/cli-commands/spec.md#scenario-occ-list-links-to---help-for-each-command
	 */
	public function testAListedCommandHasADetailedHelpText(): void {
		$command = new I18nExportStringsCommand(
			commandService: new CommandService(new NullLogger()),
			userSession: $this->createMock(IUserSession::class)
		);

		$this->assertSame(expected: 'launchpad:i18n:export-strings', actual: $command->getName());
		$this->assertStringContainsString(needle: 'Scan lib/ and src/ for translatable strings', haystack: $command->getHelp());
		$this->assertNotSame(expected: $command->getDescription(), actual: $command->getHelp());
	}//end testAListedCommandHasADetailedHelpText()
}//end class

<?php

/**
 * MigrateOrgMenuCommandTest
 *
 * `occ launchpad:migrate-org-menu` runs the organisation menu migration and
 * says where the menu now is, or that there was nothing to migrate.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Command
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Command;

use OCA\LaunchPad\Command\MigrateOrgMenuCommand;
use OCA\LaunchPad\Service\OrgMenuMigration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Tests for MigrateOrgMenuCommand.
 */
#[CoversClass(\OCA\LaunchPad\Command\MigrateOrgMenuCommand::class)]
class MigrateOrgMenuCommandTest extends TestCase {

	/**
	 * A tester for the command over a migration that answers the given result.
	 *
	 * @param array<string, mixed> $result The migration result.
	 *
	 * @return CommandTester The tester.
	 */
	private function tester(array $result): CommandTester {
		$migration = $this->createMock(OrgMenuMigration::class);
		$migration->expects($this->once())->method('run')->willReturn($result);

		return new CommandTester(new MigrateOrgMenuCommand(migration: $migration));
	}//end tester()

	/**
	 * The command is registered under its name with a description.
	 *
	 * @return void
	 */
	public function testNameAndDescription(): void {
		$command = new MigrateOrgMenuCommand(migration: $this->createMock(OrgMenuMigration::class));

		$this->assertSame(expected: 'launchpad:migrate-org-menu', actual: $command->getName());
		$this->assertSame(expected: 'Turn the organisation menu into a Menu widget.', actual: $command->getDescription());
		$this->assertStringContainsString(needle: 'A second run creates nothing', haystack: $command->getHelp());
	}//end testNameAndDescription()

	/**
	 * A migration names how many widgets were made and on which dashboard.
	 *
	 * @return void
	 */
	public function testAMigrationNamesTheWidgetsAndTheDashboard(): void {
		$tester = $this->tester(result: ['migrated' => true, 'placementIds' => [4, 5], 'dashboardUuid' => 'd-1']);

		$this->assertSame(expected: 0, actual: $tester->execute([]));
		$this->assertSame(
			expected: "The organisation menu is now 2 Menu widget(s) on dashboard d-1.\n",
			actual: $tester->getDisplay()
		);
	}//end testAMigrationNamesTheWidgetsAndTheDashboard()

	/**
	 * A second run names the dashboard the menu is already on.
	 *
	 * @return void
	 */
	public function testASecondRunNamesTheDashboard(): void {
		$tester = $this->tester(result: ['migrated' => false, 'placementIds' => [], 'dashboardUuid' => 'd-1']);

		$this->assertSame(expected: 0, actual: $tester->execute([]));
		$this->assertSame(
			expected: "Nothing to migrate: the organisation menu is on dashboard d-1.\n",
			actual: $tester->getDisplay()
		);
	}//end testASecondRunNamesTheDashboard()

	/**
	 * Without an organisation menu there is nothing to migrate.
	 *
	 * @return void
	 */
	public function testWithoutAMenuThereIsNothingToMigrate(): void {
		$tester = $this->tester(result: ['migrated' => false, 'placementIds' => [], 'dashboardUuid' => '']);

		$this->assertSame(expected: 0, actual: $tester->execute([]));
		$this->assertSame(expected: "Nothing to migrate: there is no organisation menu.\n", actual: $tester->getDisplay());
	}//end testWithoutAMenuThereIsNothingToMigrate()
}//end class

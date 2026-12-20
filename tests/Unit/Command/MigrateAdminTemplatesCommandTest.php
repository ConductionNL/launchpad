<?php

/**
 * Unit tests for MigrateAdminTemplatesCommand and the repair step that runs
 * the same migration on upgrade (REQ-TMPL-024).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Command;

use OCA\LaunchPad\Command\MigrateAdminTemplatesCommand;
use OCA\LaunchPad\Repair\MigrateAdminTemplatesToSharedDashboards;
use OCA\LaunchPad\Service\AdminTemplateMigration;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The command reports one line per template; the dry run writes nothing.
 *
 * @covers \OCA\LaunchPad\Command\MigrateAdminTemplatesCommand
 * @covers \OCA\LaunchPad\Repair\MigrateAdminTemplatesToSharedDashboards
 *
 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/specs/admin-templates/spec.md#requirement-req-tmpl-024-live-admin-templates-migrate-to-normal-shared-dashboards
 */
class MigrateAdminTemplatesCommandTest extends TestCase {

	/**
	 * A report with one line of every kind.
	 *
	 * @return list<array{uuid: string, name: string, action: string, groups: list<string>, defaultFor: list<string>}>
	 */
	private function report(): array {
		return [
			['uuid' => 'u1', 'name' => 'Vandaag', 'action' => 'group', 'groups' => ['staff'], 'defaultFor' => ['staff']],
			['uuid' => 'u2', 'name' => 'Sales', 'action' => 'group', 'groups' => ['sales', 'support'], 'defaultFor' => ['sales']],
			['uuid' => 'u3', 'name' => 'Start', 'action' => 'organisation', 'groups' => ['default'], 'defaultFor' => ['default']],
			['uuid' => 'u4', 'name' => 'Idee', 'action' => 'gallery', 'groups' => [], 'defaultFor' => []],
		];
	}//end report()

	/**
	 * The migration reports what each template became.
	 *
	 * @return void
	 */
	public function testRunReportsEachTemplate(): void {
		$migration = $this->createMock(AdminTemplateMigration::class);
		$migration->expects($this->once())->method('run')->willReturn($this->report());
		$migration->expects($this->never())->method('dryRun');
		$tester = new CommandTester(new MigrateAdminTemplatesCommand(migration: $migration));

		$this->assertSame(0, $tester->execute([]));
		$out = $tester->getDisplay();
		$this->assertStringContainsString('"Vandaag" (u1): becomes a group dashboard of staff, and the default of staff.', $out);
		$this->assertStringContainsString('"Sales" (u2): becomes a group dashboard of sales, support, and the default of sales.', $out);
		$this->assertStringContainsString('"Start" (u3): becomes the organisation default.', $out);
		$this->assertStringContainsString('"Idee" (u4): stays a gallery template.', $out);
		$this->assertStringNotContainsString('[dry run]', $out);
	}//end testRunReportsEachTemplate()

	/**
	 * A dry run only plans.
	 *
	 * @return void
	 */
	public function testDryRunOnlyPlans(): void {
		$migration = $this->createMock(AdminTemplateMigration::class);
		$migration->expects($this->never())->method('run');
		$migration->expects($this->once())->method('dryRun')->willReturn($this->report());
		$tester = new CommandTester(new MigrateAdminTemplatesCommand(migration: $migration));

		$this->assertSame(0, $tester->execute(['--dry-run' => true]));
		$this->assertStringContainsString('[dry run] "Vandaag"', $tester->getDisplay());
	}//end testDryRunOnlyPlans()

	/**
	 * With no admin templates it says so.
	 *
	 * @return void
	 */
	public function testNothingToMigrate(): void {
		$migration = $this->createMock(AdminTemplateMigration::class);
		$migration->method('run')->willReturn([]);
		$tester = new CommandTester(new MigrateAdminTemplatesCommand(migration: $migration));

		$tester->execute([]);
		$this->assertStringContainsString('Nothing to migrate', $tester->getDisplay());
	}//end testNothingToMigrate()

	/**
	 * The repair step reports converted templates and not gallery ones.
	 *
	 * @return void
	 */
	public function testRepairStepReportsConvertedTemplates(): void {
		$migration = $this->createMock(AdminTemplateMigration::class);
		$migration->method('run')->willReturn($this->report());
		$output = $this->createMock(IOutput::class);
		$output->expects($this->exactly(3))->method('info');
		$step = new MigrateAdminTemplatesToSharedDashboards(migration: $migration, logger: $this->createMock(LoggerInterface::class));

		$this->assertNotSame('', $step->getName());
		$step->run($output);
	}//end testRepairStepReportsConvertedTemplates()

	/**
	 * A failing migration is a warning, not a failed upgrade.
	 *
	 * @return void
	 */
	public function testRepairStepWarnsOnFailure(): void {
		$migration = $this->createMock(AdminTemplateMigration::class);
		$migration->method('run')->willThrowException(new RuntimeException('db gone'));
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with($this->stringContains('db gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		(new MigrateAdminTemplatesToSharedDashboards(migration: $migration, logger: $logger))->run($output);
	}//end testRepairStepWarnsOnFailure()
}//end class

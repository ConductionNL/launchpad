<?php

/**
 * MigrateOrgNavigationToMenuWidget test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Repair
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Repair;

use OCA\LaunchPad\Repair\MigrateOrgNavigationToMenuWidget;
use OCA\LaunchPad\Service\OrgMenuMigration;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The organisation menu repair step reports what the migration did, and a
 * failing migration is a warning, never an aborted upgrade (REQ-MENU-013).
 *
 * @spec openspec/specs/menu-widget/spec.md#requirement-req-menu-013-the-organisation-menu-becomes-a-menu-widget
 */
#[CoversClass(\OCA\LaunchPad\Repair\MigrateOrgNavigationToMenuWidget::class)]
class MigrateOrgNavigationToMenuWidgetTest extends TestCase {

	/**
	 * The step names what it does.
	 *
	 * @return void
	 */
	public function testTheStepIsNamed(): void {
		$step = new MigrateOrgNavigationToMenuWidget(
			migration: $this->createMock(OrgMenuMigration::class),
			logger: $this->createMock(LoggerInterface::class)
		);

		$this->assertSame(expected: 'Turn the organisation menu into a Menu widget', actual: $step->getName());
	}//end testTheStepIsNamed()

	/**
	 * A migration that moved the menu reports its widgets and dashboard.
	 *
	 * @return void
	 */
	public function testAMigratedMenuIsReported(): void {
		$migration = $this->createMock(OrgMenuMigration::class);
		$migration->method('run')->willReturn(['migrated' => true, 'dashboardUuid' => 'dash-1', 'placementIds' => [4, 5]]);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')
			->with('The organisation menu is now 2 Menu widget(s) on dashboard dash-1.');
		$output->expects($this->never())->method('warning');

		(new MigrateOrgNavigationToMenuWidget(migration: $migration, logger: $this->createMock(LoggerInterface::class)))->run($output);
	}//end testAMigratedMenuIsReported()

	/**
	 * Nothing to migrate prints nothing.
	 *
	 * @return void
	 */
	public function testNothingToMigrateIsSilent(): void {
		$migration = $this->createMock(OrgMenuMigration::class);
		$migration->method('run')->willReturn(['migrated' => false, 'dashboardUuid' => '', 'placementIds' => []]);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');
		$output->expects($this->never())->method('warning');

		(new MigrateOrgNavigationToMenuWidget(migration: $migration, logger: $this->createMock(LoggerInterface::class)))->run($output);
	}//end testNothingToMigrateIsSilent()

	/**
	 * A failing migration is logged and reported as a warning.
	 *
	 * @return void
	 */
	public function testAFailingMigrationIsAWarning(): void {
		$migration = $this->createMock(OrgMenuMigration::class);
		$migration->method('run')->willThrowException(new RuntimeException('no files'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('[MigrateOrgNavigationToMenuWidget] the organisation menu was not migrated: no files');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with('The organisation menu was not migrated: no files');
		$output->expects($this->never())->method('info');

		(new MigrateOrgNavigationToMenuWidget(migration: $migration, logger: $logger))->run($output);
	}//end testAFailingMigrationIsAWarning()
}//end class

<?php

/**
 * MigrateOrgNavigationToMenuWidget
 *
 * Repair step: the organisation menu becomes a Menu widget on upgrade
 * (REQ-MENU-013). Idempotent: with no tree left it does nothing.
 *
 * @category  Repair
 * @package   OCA\LaunchPad\Repair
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

namespace OCA\LaunchPad\Repair;

use OCA\LaunchPad\Service\OrgMenuMigration;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs {@see OrgMenuMigration} after a migration.
 *
 * @spec openspec/specs/menu-widget/spec.md#requirement-req-menu-013-the-organisation-menu-becomes-a-menu-widget
 */
class MigrateOrgNavigationToMenuWidget implements IRepairStep {
	/**
	 * Constructor
	 *
	 * @param OrgMenuMigration $migration The migration.
	 * @param LoggerInterface  $logger    Logs a failure.
	 */
	public function __construct(
		private readonly OrgMenuMigration $migration,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-5
	 */
	#[\Override]
	public function getName(): string {
		return 'Turn the organisation menu into a Menu widget';
	}//end getName()

	/**
	 * Run the migration; a failure is reported and leaves the menu files in place.
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-5
	 */
	#[\Override]
	public function run(IOutput $output): void {
		try {
			$result = $this->migration->run();
		} catch (Throwable $e) {
			$this->logger->warning(message: '[MigrateOrgNavigationToMenuWidget] the organisation menu was not migrated: ' . $e->getMessage());
			$output->warning(message: 'The organisation menu was not migrated: ' . $e->getMessage());
			return;
		}

		if ($result['migrated'] === true) {
			$output->info(
				message: sprintf('The organisation menu is now %d Menu widget(s) on dashboard %s.', count($result['placementIds']), $result['dashboardUuid'])
			);
		}
	}//end run()
}//end class

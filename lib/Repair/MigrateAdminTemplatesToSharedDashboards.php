<?php

/**
 * MigrateAdminTemplatesToSharedDashboards
 *
 * Repair step: every live admin template becomes a normal group-shared
 * dashboard on upgrade (REQ-TMPL-024). Idempotent: a converted row is no
 * longer an admin template, so a second run does nothing.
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

use OCA\LaunchPad\Service\AdminTemplateMigration;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs {@see AdminTemplateMigration} after a migration.
 *
 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/specs/admin-templates/spec.md#requirement-req-tmpl-024-live-admin-templates-migrate-to-normal-shared-dashboards
 */
class MigrateAdminTemplatesToSharedDashboards implements IRepairStep {
	/**
	 * Constructor
	 *
	 * @param AdminTemplateMigration $migration The migration.
	 * @param LoggerInterface        $logger    Logs a failure.
	 */
	public function __construct(
		private readonly AdminTemplateMigration $migration,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/tasks.md#task-2b
	 */
	#[\Override]
	public function getName(): string {
		return 'Turn live admin templates into group or organisation default dashboards';
	}//end getName()

	/**
	 * Run the migration; a failure is reported and leaves the templates as they are.
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/tasks.md#task-2b
	 */
	#[\Override]
	public function run(IOutput $output): void {
		try {
			$report = $this->migration->run();
		} catch (Throwable $e) {
			$this->logger->warning(message: '[MigrateAdminTemplatesToSharedDashboards] admin templates were not migrated: ' . $e->getMessage());
			$output->warning(message: 'Admin templates were not migrated: ' . $e->getMessage());
			return;
		}

		foreach ($report as $line) {
			if ($line['action'] !== 'gallery') {
				$output->info(message: sprintf('Admin template "%s" is now a %s dashboard.', $line['name'], $line['action']));
			}
		}
	}//end run()
}//end class

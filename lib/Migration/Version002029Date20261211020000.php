<?php

/**
 * Version002029Date20261211020000
 *
 * Adds `create_action` to `launchpad_dashboards`: the JSON of the one thing a
 * start page lets its reader create, `{label, href}` (REQ-DCA-001). The column
 * is nullable; existing dashboards keep NULL, which reads as "no create
 * action", so no row is rewritten and reverting leaves no data behind.
 *
 * @category Migration
 * @package  OCA\LaunchPad\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/dashboard-create-action/tasks.md#task-1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Adds the create action column to the dashboards.
 *
 * @spec openspec/changes/dashboard-create-action/tasks.md#task-1
 */
class Version002029Date20261211020000 extends SimpleMigrationStep {

	/**
	 * Add the nullable `create_action` text column, once.
	 *
	 * @param IOutput $output        The output.
	 * @param Closure $schemaClosure Returns the schema.
	 * @param array   $options       The options.
	 *
	 * @return ISchemaWrapper|null The changed schema, or null when there is nothing to change.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $output and $options are required by SimpleMigrationStep.
	 *
	 * @spec openspec/changes/dashboard-create-action/tasks.md#task-1
	 */
	#[\Override]
	public function changeSchema(
		IOutput $output,
		Closure $schemaClosure,
		array $options,
	): ?ISchemaWrapper {
		// @var ISchemaWrapper $schema.
		$schema = $schemaClosure();

		if ($schema->hasTable('launchpad_dashboards') === false) {
			return null;
		}

		$table = $schema->getTable('launchpad_dashboards');
		if ($table->hasColumn('create_action') === true) {
			return null;
		}

		$table->addColumn(
			'create_action',
			Types::TEXT,
			[
				'notnull' => false,
				'default' => null,
				'comment' => 'JSON {label, href} of what the start page lets its reader create; NULL means none.',
			]
		);

		return $schema;
	}//end changeSchema()
}//end class

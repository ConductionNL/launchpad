<?php
/**
 * Version002026Date20261129160000
 *
 * Migration: publication is a version. The dashboard points at its
 * published and its scheduled version; a version carries when it goes live,
 * when it went live, who published it and when it comes down.
 *
 * @category Migration
 * @package  OCA\LaunchPad\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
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
 * Add the publication pointers to `launchpad_dashboards` and the publication
 * moments to `launchpad_dash_versions`. Only adds nullable columns: the old
 * `publication_status`, `publish_at`, `published_at` and `unpublish_at` on the
 * dashboard stay for one release (REQ-PUB-006). The mapping of the old state
 * onto the pointers is the repair step MapPublicationOntoVersions.
 *
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-exactly-one-version-of-a-dashboard-is-published-req-pub-001
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-upgrade-keeps-every-dashboard-as-readers-saw-it-req-pub-006
 */
class Version002026Date20261129160000 extends SimpleMigrationStep {

	public const DASHBOARDS = 'launchpad_dashboards';

	public const VERSIONS = 'launchpad_dash_versions';

	/**
	 * The new dashboard columns: the version readers get, and the version that
	 * goes live at its publish_at.
	 *
	 * @var array<string, string>
	 */
	public const DASHBOARD_COLUMNS = [
		'published_version_id' => 'The version readers get; NULL when nothing is published.',
		'scheduled_version_id' => 'The version that goes live at its publish_at; NULL when nothing is scheduled.',
	];

	/**
	 * The new version columns.
	 *
	 * @var array<string, string>
	 */
	public const VERSION_DATETIMES = [
		'publish_at'   => 'When this version goes live, while it is the scheduled version.',
		'published_at' => 'When this version became the published version.',
		'unpublish_at' => 'When the dashboard comes down while this version is live.',
	];

	/**
	 * Add the columns that are not there yet.
	 *
	 * @param IOutput $output        Migration output.
	 * @param Closure $schemaClosure Returns the current schema.
	 * @param array   $options       Migration options.
	 *
	 * @return ISchemaWrapper|null The changed schema, or null when nothing changed.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $output and $options are required by SimpleMigrationStep.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-exactly-one-version-of-a-dashboard-is-published-req-pub-001
	 */
	#[\Override]
	public function changeSchema(
		IOutput $output,
		Closure $schemaClosure,
		array $options,
	): ?ISchemaWrapper {
		// @var ISchemaWrapper $schema.
		$schema  = $schemaClosure();
		$changed = false;

		if ($schema->hasTable(self::DASHBOARDS) === true) {
			$table = $schema->getTable(self::DASHBOARDS);
			foreach (self::DASHBOARD_COLUMNS as $column => $comment) {
				if ($table->hasColumn($column) === false) {
					$table->addColumn($column, Types::BIGINT, ['notnull' => false, 'default' => null, 'comment' => $comment]);
					$changed = true;
				}
			}
		}

		if ($schema->hasTable(self::VERSIONS) === true) {
			$table = $schema->getTable(self::VERSIONS);
			foreach (self::VERSION_DATETIMES as $column => $comment) {
				if ($table->hasColumn($column) === false) {
					$table->addColumn($column, Types::DATETIME, ['notnull' => false, 'default' => null, 'comment' => $comment]);
					$changed = true;
				}
			}

			if ($table->hasColumn('published_by') === false) {
				$table->addColumn(
					'published_by',
					Types::STRING,
					['notnull' => false, 'length' => 64, 'default' => null, 'comment' => 'Who made this version the published version.']
				);
				$changed = true;
			}
		}

		if ($changed === false) {
			return null;
		}

		return $schema;
	}//end changeSchema()
}//end class

<?php

/**
 * Version002025Date20261129130000
 *
 * Adds `transition` to `launchpad_kiosk_playlists`: how the screen passes
 * from one dashboard to the next, one of instant, fade, scroll or build
 * (REQ-KIOSK-002, REQ-KIOSK-010). Existing playlists get the default, fade.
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
 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-1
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
 * Stores the transition of a kiosk playlist.
 *
 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-1
 */
class Version002025Date20261129130000 extends SimpleMigrationStep {

	/**
	 * The kiosk playlists table.
	 *
	 * @var string
	 */
	public const TABLE = 'launchpad_kiosk_playlists';

	/**
	 * The new column.
	 *
	 * @var string
	 */
	public const COLUMN = 'transition';

	/**
	 * Add the column once, defaulting to fade.
	 *
	 * @param IOutput $output        The output.
	 * @param Closure $schemaClosure Returns the schema.
	 * @param array   $options       The options.
	 *
	 * @return ISchemaWrapper|null The changed schema, or null when there is nothing to change.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $output and $options are required by SimpleMigrationStep.
	 *
	 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-1
	 */
	#[\Override]
	public function changeSchema(
		IOutput $output,
		Closure $schemaClosure,
		array $options,
	): ?ISchemaWrapper {
		// @var ISchemaWrapper $schema.
		$schema = $schemaClosure();

		if ($schema->hasTable(self::TABLE) === false) {
			return null;
		}

		$table = $schema->getTable(self::TABLE);
		if ($table->hasColumn(self::COLUMN) === true) {
			return null;
		}

		$table->addColumn(
			self::COLUMN,
			Types::STRING,
			[
				'notnull' => true,
				'length'  => 16,
				'default' => 'fade',
				'comment' => 'How the screen passes to the next dashboard: instant, fade, scroll or build.',
			]
		);

		return $schema;
	}//end changeSchema()
}//end class

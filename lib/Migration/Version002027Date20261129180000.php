<?php

/**
 * Version002027Date20261129180000
 *
 * Adds `text_translations` to `launchpad_widget_placements`: the language maps
 * of the column texts `custom_title`, `tile_title` and `acknowledgement_prompt`,
 * as JSON keyed by field then language. The columns keep the primary
 * language's value (REQ-WTL-001).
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
 * @spec openspec/changes/widget-texts-per-language/tasks.md#task-1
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
 * Stores the other languages of a placement's column texts.
 *
 * @spec openspec/changes/widget-texts-per-language/tasks.md#task-1
 */
class Version002027Date20261129180000 extends SimpleMigrationStep {

	/**
	 * The placements table.
	 *
	 * @var string
	 */
	public const TABLE = 'launchpad_widget_placements';

	/**
	 * The new column.
	 *
	 * @var string
	 */
	public const COLUMN = 'text_translations';

	/**
	 * Add the nullable column once.
	 *
	 * @param IOutput $output        The output.
	 * @param Closure $schemaClosure Returns the schema.
	 * @param array   $options       The options.
	 *
	 * @return ISchemaWrapper|null The changed schema, or null when there is nothing to change.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $output and $options are required by SimpleMigrationStep.
	 *
	 * @spec openspec/changes/widget-texts-per-language/tasks.md#task-1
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
			Types::TEXT,
			[
				'notnull' => false,
				'default' => null,
				'comment' => 'Language maps of custom_title, tile_title and acknowledgement_prompt, keyed by field then language.',
			]
		);

		return $schema;
	}//end changeSchema()
}//end class

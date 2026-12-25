<?php

/**
 * Version002030Date20261219190000
 *
 * Adds `categories` to `launchpad_announcements`: the JSON list of every
 * category an announcement has, the first equal to `category` (REQ-ANN-020).
 * Every row with a category gets that one category as its list, so the
 * single string converts without loss; `category` stays as the primary.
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
 * @spec openspec/changes/archive/2026-12-24-announcement-multiple-categories/tasks.md#task-1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Stores an announcement's categories as a list.
 *
 * @spec openspec/changes/archive/2026-12-24-announcement-multiple-categories/tasks.md#task-1
 */
class Version002030Date20261219190000 extends SimpleMigrationStep {
	/**
	 * The announcements table.
	 *
	 * @var string
	 */
	public const TABLE = 'launchpad_announcements';

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The database.
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * Add the nullable `categories` text column, once.
	 *
	 * @param IOutput $output        The output.
	 * @param Closure $schemaClosure Returns the schema.
	 * @param array   $options       The options.
	 *
	 * @return ISchemaWrapper|null The changed schema, or null when there is nothing to change.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $output and $options are required by SimpleMigrationStep.
	 *
	 * @spec openspec/changes/archive/2026-12-24-announcement-multiple-categories/tasks.md#task-1
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		// @var ISchemaWrapper $schema.
		$schema = $schemaClosure();
		if ($schema->hasTable(self::TABLE) === false) {
			return null;
		}

		$table = $schema->getTable(self::TABLE);
		if ($table->hasColumn('categories') === true) {
			return null;
		}

		$table->addColumn(
			'categories',
			Types::TEXT,
			[
				'notnull' => false,
				'default' => null,
				'comment' => 'JSON list of category names, the first equal to category; NULL means none.',
			]
		);

		return $schema;
	}//end changeSchema()

	/**
	 * Give every announcement with a category that category as its list.
	 *
	 * @param IOutput $output        The output.
	 * @param Closure $schemaClosure Returns the schema.
	 * @param array   $options       The options.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $output, $schemaClosure and $options are required by SimpleMigrationStep.
	 *
	 * @spec openspec/changes/archive/2026-12-24-announcement-multiple-categories/tasks.md#task-1
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$select = $this->db->getQueryBuilder();
		$select->selectDistinct('category')
			->from(self::TABLE)
			->where($select->expr()->isNotNull('category'))
			->andWhere($select->expr()->isNull('categories'));
		$result = $select->executeQuery();
		$names  = [];
		while (($row = $result->fetch()) !== false) {
			$names[] = (string) $row['category'];
		}

		$result->closeCursor();

		foreach ($names as $name) {
			if ($name === '') {
				continue;
			}

			$update = $this->db->getQueryBuilder();
			$update->update(self::TABLE)
				->set('categories', $update->createNamedParameter((string) json_encode([$name]), IQueryBuilder::PARAM_STR))
				->where($update->expr()->eq('category', $update->createNamedParameter($name, IQueryBuilder::PARAM_STR)))
				->andWhere($update->expr()->isNull('categories'))
				->executeStatement();
		}
	}//end postSchemaChange()
}//end class

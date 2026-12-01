<?php

/**
 * Version002028Date20261201080000
 *
 * Adds `text_translations` and `language` to `launchpad_announcements`: the
 * language maps of `title` and `body` beside the columns, which keep the
 * primary language's value, and the primary language itself
 * (REQ-ATL-002, REQ-ATL-003). Every existing announcement is pinned once to
 * the instance's default language, so a later change of that default
 * changes no announcement.
 *
 * @category  Migration
 * @package   OCA\LaunchPad\Migration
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

namespace OCA\LaunchPad\Migration;

use Closure;
use OCA\LaunchPad\Support\WidgetTexts;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\Types;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Stores an announcement's other languages and its primary language.
 *
 * @spec openspec/changes/archive/2026-12-01-announcement-texts-per-language/tasks.md#task-1
 * @SuppressWarnings(PHPMD.StaticAccess) AnnouncementTexts and WidgetTexts are stateless helpers of pure functions over the text value shape.
 */
class Version002028Date20261201080000 extends SimpleMigrationStep {
	/**
	 * The announcements table.
	 *
	 * @var string
	 */
	public const TABLE = 'launchpad_announcements';

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db     The database.
	 * @param IConfig       $config Names the instance's default language.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly IConfig $config,
	) {
	}//end __construct()

	/**
	 * Add both nullable columns once.
	 *
	 * @param IOutput $output        The output.
	 * @param Closure $schemaClosure Returns the schema.
	 * @param array   $options       The options.
	 *
	 * @return ISchemaWrapper|null The changed schema, or null when there is nothing to change.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $output and $options are required by SimpleMigrationStep.
	 *
	 * @spec openspec/changes/archive/2026-12-01-announcement-texts-per-language/tasks.md#task-1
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

		$table   = $schema->getTable(self::TABLE);
		$changed = false;
		if ($table->hasColumn('text_translations') === false) {
			$table->addColumn(
				'text_translations',
				Types::TEXT,
				['notnull' => false, 'default' => null, 'comment' => 'Language maps of title and body, keyed by field then language.']
			);
			$changed = true;
		}

		if ($table->hasColumn('language') === false) {
			$table->addColumn(
				'language',
				Types::STRING,
				['notnull' => false, 'default' => null, 'length' => 10, 'comment' => 'The primary language: the language of the title and body columns.']
			);
			$changed = true;
		}

		if ($changed === false) {
			return null;
		}

		return $schema;
	}//end changeSchema()

	/**
	 * Pin every announcement without a language to the instance default.
	 *
	 * @param IOutput $output        The output.
	 * @param Closure $schemaClosure Returns the schema.
	 * @param array   $options       The options.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $output, $schemaClosure and $options are required by SimpleMigrationStep.
	 *
	 * @spec openspec/changes/archive/2026-12-01-announcement-texts-per-language/tasks.md#task-1
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$update = $this->db->getQueryBuilder();
		$update->update(self::TABLE)
			->set('language', $update->createNamedParameter(self::instanceLanguage(config: $this->config), IQueryBuilder::PARAM_STR))
			->where($update->expr()->isNull('language'))
			->executeStatement();
	}//end postSchemaChange()

	/**
	 * The instance's default language as a base code, `en` without one.
	 *
	 * @param IConfig $config The system configuration.
	 *
	 * @return string The base code.
	 *
	 * @spec openspec/changes/archive/2026-12-01-announcement-texts-per-language/tasks.md#task-1
	 */
	public static function instanceLanguage(IConfig $config): string {
		$code = WidgetTexts::baseLanguage(code: $config->getSystemValueString('default_language', ''));
		if ($code === '') {
			return 'en';
		}

		return $code;
	}//end instanceLanguage()
}//end class

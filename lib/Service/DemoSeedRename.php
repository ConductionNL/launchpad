<?php

/**
 * DemoSeedRename
 *
 * Rewrites one name in the texts a demo seed stored: a demo that wears
 * another organisation's house style speaks of that organisation, not of the
 * fictional one the seed was written for.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 * @spec      openspec/changes/archive/2026-12-05-demo-rename-texts/specs/demo-data-showcases/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use InvalidArgumentException;
use OCP\IDBConnection;

/**
 * Replace a name in the stored dashboard, widget and announcement texts.
 *
 * @spec openspec/changes/archive/2026-12-05-demo-rename-texts/specs/demo-data-showcases/spec.md
 */
final class DemoSeedRename {
	/**
	 * The text columns a seed writes, per table. Identifiers, links, groups
	 * and users are not among them, so nothing other apps match on changes.
	 *
	 * @var array<string, array<int, string>>
	 */
	public const COLUMNS = [
		'launchpad_dashboards'        => ['name', 'description'],
		'launchpad_dash_translations' => ['name', 'description', 'widget_tree_json'],
		'launchpad_widget_placements' => ['custom_title', 'tile_title', 'text_translations', 'content'],
		'launchpad_announcements'     => ['title', 'body', 'text_translations'],
	];

	/**
	 * The longest name accepted.
	 */
	public const MAX_LENGTH = 64;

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
	 * Replace every occurrence of a name in the stored texts.
	 *
	 * @param string $from The name as the seed wrote it, such as `Zuiddrecht`.
	 * @param string $to   The name to write instead, such as `Baarn`.
	 *
	 * @return array<string, int> Rows changed per `table.column`.
	 *
	 * @throws InvalidArgumentException When a name is empty, too long, equal to the other or would break a stored text.
	 *
	 * @spec openspec/changes/archive/2026-12-05-demo-rename-texts/specs/demo-data-showcases/spec.md
	 */
	public function rename(string $from, string $to): array {
		self::assertName(name: $from, which: 'from');
		self::assertName(name: $to, which: 'to');
		if ($from === $to) {
			throw new InvalidArgumentException(message: 'The two names are the same.');
		}

		$changed = [];
		foreach (self::COLUMNS as $table => $columns) {
			foreach ($columns as $column) {
				$changed[$table . '.' . $column] = $this->renameColumn(table: $table, column: $column, from: $from, to: $to);
			}
		}

		return $changed;
	}//end rename()

	/**
	 * Check a name: a plain word or phrase that stays valid inside JSON and
	 * HTML (no quotes, backslashes, angle brackets or control characters).
	 *
	 * @param string $name  The name.
	 * @param string $which Which argument, for the message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the name is not accepted.
	 */
	public static function assertName(string $name, string $which): void {
		if (trim(string: $name) === '' || mb_strlen(string: $name) > self::MAX_LENGTH) {
			throw new InvalidArgumentException(
				message: 'The ' . $which . ' name must be 1 to ' . self::MAX_LENGTH . ' characters.'
			);
		}

		if (preg_match(pattern: '/^[\p{L}\p{N}\p{Zs}.,\'’()\-]+$/u', subject: $name) !== 1) {
			throw new InvalidArgumentException(
				message: 'The ' . $which . ' name may hold letters, digits, spaces and . , \' ( ) - only.'
			);
		}
	}//end assertName()

	/**
	 * Replace the name in one column of one table.
	 *
	 * @param string $table  The table, without prefix.
	 * @param string $column The column.
	 * @param string $from   The name to replace.
	 * @param string $to     Its replacement.
	 *
	 * @return integer The rows changed.
	 */
	private function renameColumn(string $table, string $column, string $from, string $to): int {
		$qb = $this->db->getQueryBuilder();
		$qb->update($table)
			->set(
				$column,
				$qb->createFunction(
					call: 'REPLACE(' . $qb->getColumnName(column: $column) . ', '
					. (string) $qb->createNamedParameter(value: $from) . ', '
					. (string) $qb->createNamedParameter(value: $to) . ')'
				)
			)
			->where(
				$qb->expr()->like(
					$column,
					$qb->createNamedParameter(value: '%' . $this->db->escapeLikeParameter(param: $from) . '%')
				)
			);

		return $qb->executeStatement();
	}//end renameColumn()
}//end class

<?php

/**
 * SettingDelegations
 *
 * Reads Nextcloud's admin delegation rows (`authorized_groups`: a group, and
 * the class name of an admin setting it was given) for a few named setting
 * classes, the rows Nextcloud's own delegation check reads. Answering from
 * the rows spares Nextcloud's `IManager::getAllowedAdminSettings()`, which
 * builds every app's admin settings class to find the ones of one section,
 * on every request that asks.
 *
 * @category  Db
 * @package   OCA\LaunchPad\Db
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Whether any of a user's groups was given one of the named admin settings.
 *
 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
 */
class SettingDelegations {
	/**
	 * Nextcloud's table of delegated admin settings.
	 *
	 * @var string
	 */
	public const TABLE = 'authorized_groups';

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The database connection.
	 *
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * The answers given in this request, by groups and classes. The
	 * Workspace render asks the same question from more than one place.
	 *
	 * @var array<string, bool>
	 */
	private array $answers = [];

	/**
	 * Whether one of the groups was given one of the setting classes.
	 *
	 * @param list<string> $groupIds The user's group ids.
	 * @param list<string> $classes  The admin setting classes.
	 *
	 * @return bool True when a delegation row names one of the groups and one of the classes.
	 *
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
	 */
	public function anyGiven(array $groupIds, array $classes): bool {
		$groupIds = array_values(array_filter($groupIds, static fn ($id): bool => is_string($id) === true && $id !== ''));
		if ($groupIds === [] || $classes === []) {
			return false;
		}

		$key = implode("\n", $groupIds)."\t".implode("\n", $classes);
		if (isset($this->answers[$key]) === true) {
			return $this->answers[$key];
		}

		$this->answers[$key] = $this->rowExists(groupIds: $groupIds, classes: $classes);

		return $this->answers[$key];
	}//end anyGiven()

	/**
	 * Ask the table whether a row names one of the groups and one of the classes.
	 *
	 * @param list<string> $groupIds The cleaned group ids.
	 * @param list<string> $classes  The admin setting classes.
	 *
	 * @return bool True when such a row exists.
	 */
	private function rowExists(array $groupIds, array $classes): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from(self::TABLE)
			->where($qb->expr()->in('group_id', $qb->createNamedParameter($groupIds, IQueryBuilder::PARAM_STR_ARRAY)))
			->andWhere($qb->expr()->in('class', $qb->createNamedParameter(array_values($classes), IQueryBuilder::PARAM_STR_ARRAY)))
			->setMaxResults(1);

		$result = $qb->executeQuery();
		try {
			return $result->fetch() !== false;
		} finally {
			$result->closeCursor();
		}
	}//end rowExists()
}//end class

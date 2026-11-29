<?php

/**
 * ProfileValueMapper
 *
 * Reads and writes `launchpad_profile_values` (REQ-PEX-001..004).
 *
 * @category  Database
 * @package   OCA\LaunchPad\Db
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

namespace OCA\LaunchPad\Db;

use DateTime;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Mapper for profile values.
 *
 * @extends QBMapper<ProfileValue>
 *
 * @spec openspec/specs/people-widget/spec.md
 */
class ProfileValueMapper extends QBMapper {
	use ColumnMatchQueries;

	/**
	 * Most rows one search returns before the caller filters them.
	 *
	 * @var int
	 */
	public const SEARCH_ROW_CAP = 1000;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db Database connection.
	 *
	 * @spec openspec/specs/people-widget/spec.md
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct(
			db: $db,
			tableName: 'launchpad_profile_values',
			entityClass: ProfileValue::class
		);
	}//end __construct()

	/**
	 * Every value of the given people.
	 *
	 * @param string[] $userIds User ids.
	 *
	 * @return ProfileValue[]
	 *
	 * @spec openspec/specs/people-widget/spec.md
	 */
	public function findByUsers(array $userIds): array {
		if ($userIds === []) {
			return [];
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(from: $this->getTableName())
			->where(
				$qb->expr()->in(
					x: 'user_id',
					y: $qb->createNamedParameter(
						value: array_values(array: $userIds),
						type: IQueryBuilder::PARAM_STR_ARRAY
					)
				)
			)
			->orderBy(sort: 'id');

		return $this->findEntities(query: $qb);
	}//end findByUsers()

	/**
	 * The values of one field between two dates, inclusive (REQ-PPL-014). A
	 * date field stores `YYYY-MM-DD`, so the text order is the date order.
	 *
	 * @param string $fieldKey The date field.
	 * @param array{from: string, to: string} $range The first and the last date.
	 *
	 * @return ProfileValue[]
	 *
	 * @spec openspec/changes/archive/2026-11-25-people-new-colleagues/specs/people-widget/spec.md#requirement-the-people-widget-can-list-new-colleagues-req-ppl-014
	 */
	public function findDatesBetween(string $fieldKey, array $range): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(from: $this->getTableName())
			->where($qb->expr()->eq(x: 'field_key', y: $qb->createNamedParameter(value: $fieldKey)))
			->andWhere($qb->expr()->gte(x: 'value', y: $qb->createNamedParameter(value: (string)($range['from'] ?? ''))))
			->andWhere($qb->expr()->lte(x: 'value', y: $qb->createNamedParameter(value: (string)($range['to'] ?? ''))))
			->orderBy(sort: 'value', order: 'DESC');

		return $this->findEntities(query: $qb);
	}//end findDatesBetween()

	/**
	 * Values whose lower-cased text contains the needle.
	 *
	 * @param string $needle Lower-cased search text.
	 *
	 * @return ProfileValue[] At most SEARCH_ROW_CAP rows.
	 *
	 * @spec openspec/specs/people-widget/spec.md
	 */
	public function search(string $needle): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(from: $this->getTableName())
			->where(
				$qb->expr()->like(
					x: 'value_search',
					y: $qb->createNamedParameter(
						value: '%' . $this->db->escapeLikeParameter(param: $needle) . '%'
					)
				)
			)
			->setMaxResults(maxResults: self::SEARCH_ROW_CAP);

		return $this->findEntities(query: $qb);
	}//end search()

	/**
	 * Replace one person's values of one field with a new list.
	 *
	 * @param string             $userId Owner.
	 * @param ProfileFieldValues $field  The field, its new values and their source.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/people-widget/spec.md
	 */
	public function replaceValues(string $userId, ProfileFieldValues $field): void {
		$this->deleteField(userId: $userId, fieldKey: $field->fieldKey);

		$now = (new DateTime())->format(format: 'Y-m-d H:i:s');
		foreach ($field->values as $value) {
			$row = new ProfileValue();
			// Entity setters take their argument positionally.
			// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$row->setUserId($userId);
			$row->setFieldKey($field->fieldKey);
			$row->setValue($value);
			$row->setValueSearch(mb_strtolower(string: $value));
			$row->setSource($field->source);
			$row->setScope($field->scope);
			$row->setUpdatedAt($now);
			// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$this->insert(entity: $row);
		}
	}//end replaceValues()

	/**
	 * One person's stored values, grouped by field key, in insertion order.
	 *
	 * @param string $userId Owner.
	 *
	 * @return array<string, ProfileValue[]> The rows per field key.
	 *
	 * @spec openspec/specs/people-widget/spec.md
	 */
	public function findGroupedByField(string $userId): array {
		$grouped = [];
		foreach ($this->findByUsers(userIds: [$userId]) as $row) {
			$grouped[$row->getFieldKey()][] = $row;
		}

		return $grouped;
	}//end findGroupedByField()

	/**
	 * Replace one person's values of one field, unless the stored rows already hold exactly them.
	 *
	 * The sync paths (the mirrored account fields on every login, which for a
	 * client signing in with an app password is every request, and the LDAP
	 * fields) rewrote the same rows each time: a DELETE plus an INSERT per
	 * value per field. A field whose stored values, source and scope already
	 * match is left as it is, its `updatedAt` included.
	 *
	 * @param string             $userId Owner.
	 * @param ProfileFieldValues $field  The field and the values it should hold.
	 * @param ProfileValue[]     $stored The field's stored rows (findGroupedByField()).
	 *
	 * @return bool True when the rows were rewritten.
	 *
	 * @spec openspec/specs/people-widget/spec.md
	 */
	public function syncValues(string $userId, ProfileFieldValues $field, array $stored): bool {
		if (self::holds(stored: $stored, field: $field) === true) {
			return false;
		}

		$this->replaceValues(userId: $userId, field: $field);
		return true;
	}//end syncValues()

	/**
	 * Whether stored rows hold exactly a field's values, in order, with its source and scope.
	 *
	 * @param ProfileValue[]     $stored The stored rows.
	 * @param ProfileFieldValues $field  The field.
	 *
	 * @return bool True when nothing would change.
	 */
	private static function holds(array $stored, ProfileFieldValues $field): bool {
		if (count($stored) !== count($field->values)) {
			return false;
		}

		foreach (array_values(array: $stored) as $index => $row) {
			if ($row->getValue() !== (string)$field->values[$index]
				|| $row->getSource() !== $field->source
				|| $row->getScope() !== $field->scope
			) {
				return false;
			}
		}

		return true;
	}//end holds()

	/**
	 * Delete one person's values of one field.
	 *
	 * @param string $userId Owner.
	 * @param string $fieldKey Field key.
	 *
	 * @return int Rows deleted.
	 *
	 * @spec openspec/specs/people-widget/spec.md
	 */
	public function deleteField(string $userId, string $fieldKey): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete(delete: $this->getTableName())
			->where(
				$qb->expr()->eq(x: 'user_id', y: $qb->createNamedParameter(value: $userId)),
				$qb->expr()->eq(x: 'field_key', y: $qb->createNamedParameter(value: $fieldKey))
			);

		return $qb->executeStatement();
	}//end deleteField()

	/**
	 * Delete every value of a person (user deletion).
	 *
	 * @param string $userId Owner.
	 *
	 * @return int Rows deleted.
	 *
	 * @spec openspec/specs/people-widget/spec.md
	 */
	public function deleteByUser(string $userId): int {
		$qb = $this->deleteWhere(match: ['user_id' => $userId]);

		return $qb->executeStatement();
	}//end deleteByUser()
}//end class

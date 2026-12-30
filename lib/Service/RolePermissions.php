<?php

/**
 * RolePermissions
 *
 * Upserts a RoleFeaturePermission row from a submitted payload, keyed by
 * `groupId`. Split out of RoleFeaturePermissionService.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use DateTime;
use InvalidArgumentException;
use OCA\LaunchPad\Db\RoleFeaturePermission;
use OCA\LaunchPad\Db\RoleFeaturePermissionMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Writes RoleFeaturePermission rows and reads the `default` row.
 *
 * @spec openspec/specs/admin-roles/spec.md
 */
class RolePermissions {
	use RequiresRowName;

	/**
	 * Constructor.
	 *
	 * @param RoleFeaturePermissionMapper $permissionMapper Permission mapper.
	 */
	public function __construct(
		private readonly RoleFeaturePermissionMapper $permissionMapper,
	) {
	}//end __construct()

	/**
	 * Upsert a RoleFeaturePermission row keyed by `groupId`.
	 *
	 * @param array $data The submitted permission data.
	 *
	 * @return RoleFeaturePermission The persisted row.
	 *
	 * @spec openspec/specs/admin-roles/spec.md
	 */
	public function save(array $data): RoleFeaturePermission {
		$groupId = (string)($data['groupId'] ?? '');
		if ($groupId === '') {
			throw new InvalidArgumentException(message: 'groupId is required');
		}

		$entity = $this->resolvePermissionEntity(groupId: $groupId);
		$this->requireNameForNewRow(isNew: ($entity->getId() === null), data: $data);

		$this->applyPermissionCopy(entity: $entity, data: $data);
		$this->applyPermissionWidgetLists(entity: $entity, data: $data);

		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$entity->setUpdatedAt((new DateTime())->format(format: 'c'));

		// Entity::getId() can return null when the row hasn't been
		// persisted yet (REQ-RFP-007 — upsert semantics). PHPStan's
		// PHPDoc says `int` but the runtime allows null until insert.
		// @phpstan-ignore-next-line identical.alwaysFalse — null on insert, ok.
		if ($entity->getId() === null) {
			return $this->permissionMapper->insert(entity: $entity);
		}

		return $this->permissionMapper->update(entity: $entity);
	}//end save()

	/**
	 * Load the existing permission row for a group, or mint a fresh one.
	 *
	 * A miss is the insert half of the upsert (REQ-RFP-007): the new
	 * entity is stamped with `createdAt` and the group key so the caller
	 * only has to apply the submitted fields.
	 *
	 * @param string $groupId The group key.
	 *
	 * @return RoleFeaturePermission The existing or freshly minted row.
	 */
	private function resolvePermissionEntity(string $groupId): RoleFeaturePermission {
		try {
			return $this->permissionMapper->findByGroupId(groupId: $groupId);
		} catch (DoesNotExistException $e) {
			$entity = new RoleFeaturePermission();
			$now = (new DateTime())->format(format: 'c');
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$entity->setCreatedAt($now);
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$entity->setGroupId($groupId);
			return $entity;
		}
	}//end resolvePermissionEntity()

	/**
	 * Apply the human-facing name/description fields when submitted.
	 *
	 * Both use `array_key_exists` so an omitted key leaves the stored
	 * value alone while an explicit null clears the description.
	 *
	 * @param RoleFeaturePermission $entity The row being upserted.
	 * @param array $data The submitted permission data.
	 *
	 * @return void
	 */
	private function applyPermissionCopy(
		RoleFeaturePermission $entity,
		array $data,
	): void {
		if (array_key_exists(key: 'name', array: $data) === true) {
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$entity->setName((string)$data['name']);
		}

		if (array_key_exists(key: 'description', array: $data) === true) {
			$description = null;
			if ($data['description'] !== null) {
				$description = (string)$data['description'];
			}

			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$entity->setDescription($description);
		}
	}//end applyPermissionCopy()

	/**
	 * Apply the JSON-encoded widget allow/deny lists and priority weights.
	 *
	 * The two widget lists are re-indexed with `array_values()` so they
	 * always encode as a JSON array; `priorityWeights` is a keyed map and
	 * is encoded as-is.
	 *
	 * @param RoleFeaturePermission $entity The row being upserted.
	 * @param array $data The submitted permission data.
	 *
	 * @return void
	 */
	private function applyPermissionWidgetLists(
		RoleFeaturePermission $entity,
		array $data,
	): void {
		if (array_key_exists(key: 'allowedWidgets', array: $data) === true) {
			$allowed = self::normaliseArrayPayload(data: $data, key: 'allowedWidgets');
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$entity->setAllowedWidgets(json_encode(value: array_values(array: $allowed)));
		}

		if (array_key_exists(key: 'deniedWidgets', array: $data) === true) {
			$denied = self::normaliseArrayPayload(data: $data, key: 'deniedWidgets');
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$entity->setDeniedWidgets(json_encode(value: array_values(array: $denied)));
		}

		if (array_key_exists(key: 'priorityWeights', array: $data) === true) {
			$weights = self::normaliseArrayPayload(data: $data, key: 'priorityWeights');
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$entity->setPriorityWeights(json_encode(value: $weights));
		}
	}//end applyPermissionWidgetLists()

	/**
	 * Read an array-typed payload key, defaulting a non-array to `[]`.
	 *
	 * Clients occasionally submit a scalar or null for a list field; the
	 * empty array keeps the JSON column well-formed instead of storing
	 * `"null"` or a coerced scalar.
	 *
	 * @param array $data The submitted data.
	 * @param string $key The key to read.
	 *
	 * @return array The array value, or [] when the value is not an array.
	 */
	private static function normaliseArrayPayload(array $data, string $key): array {
		if (is_array(value: $data[$key]) === true) {
			return $data[$key];
		}

		return [];
	}//end normaliseArrayPayload()

	/**
	 * Look up `default` RoleFeaturePermission row when no user-group match
	 * occurred. Returns null when there is no `default` row.
	 *
	 * @return array|null The allowed widget list from the default row.
	 *
	 * @spec openspec/specs/role-feature-permissions/spec.md
	 */
	public function fallbackAllowedWidgets(): ?array {
		try {
			$row = $this->permissionMapper->findByGroupId(
				groupId: RoleFeaturePermission::GROUP_DEFAULT
			);
		} catch (DoesNotExistException $e) {
			return null;
		}

		$allowed = $row->getAllowedWidgetsDecoded();
		$denied = $row->getDeniedWidgetsDecoded();
		$eff = array_values(array: array_diff($allowed, $denied));
		sort(array: $eff);
		return $eff;
	}//end fallbackAllowedWidgets()

	/**
	 * Delete a RoleFeaturePermission row by id.
	 *
	 * @param int $id The row id.
	 *
	 * @return void
	 *
	 * @throws DoesNotExistException When the row does not exist.
	 *
	 * @spec openspec/specs/admin-roles/spec.md
	 */
	public function delete(int $id): void {
		$entity = $this->permissionMapper->find(id: $id);
		$this->permissionMapper->delete(entity: $entity);
	}//end delete()

	/**
	 * The allowed widget ids plus the widgets no role hides (REQ-TTL-003).
	 *
	 * @param array $allowed The widget ids the role allows.
	 *
	 * @return array The allowed ids and the exempt ids.
	 *
	 * @spec openspec/specs/admin-roles/spec.md
	 */
	public function withExemptWidgets(array $allowed): array {
		return [...$allowed, ...WidgetPlacement::ROLE_EXEMPT_WIDGET_IDS];
	}//end withExemptWidgets()
}//end class

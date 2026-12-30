<?php

/**
 * RequiresRowName
 *
 * Refuses a new role row that carries no name.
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

use InvalidArgumentException;
use OCA\LaunchPad\Db\RoleFeaturePermission;
use OCA\LaunchPad\Db\RoleLayoutDefault;

/**
 * Shared name guard of the role row savers.
 */
trait RequiresRowName {
	/**
	 * Refuse a new row that carries no `name`.
	 *
	 * `name` is NOT NULL with no default in both tables, and the spec lists it
	 * as required. The copy helpers set it only when the payload carries it, so
	 * a new row without it used to reach the database with the column missing
	 * and fail there with SQLSTATE 23502, which the API reported as a bare
	 * "Operation failed". An existing row keeps its stored name, and an empty
	 * string is still accepted, as the admin editors send one.
	 *
	 * @param bool                 $isNew Whether the save will INSERT.
	 * @param array<string, mixed> $data  The request payload.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a new row carries no name.
	 *
	 * @spec openspec/specs/role-feature-permissions/spec.md
	 */
	private function requireNameForNewRow(bool $isNew, array $data): void {
		if ($isNew === true && array_key_exists(key: 'name', array: $data) === false) {
			throw new InvalidArgumentException(message: 'name is required');
		}
	}//end requireNameForNewRow()

	/**
	 * Apply the human-facing name/description fields when submitted.
	 *
	 * Both use `array_key_exists` so an omitted key leaves the stored
	 * value alone while an explicit null clears the description.
	 *
	 * @param RoleFeaturePermission|RoleLayoutDefault $entity The row being upserted.
	 * @param array<string, mixed>                    $data   The request payload.
	 *
	 * @return void
	 */
	private function applyRowCopy(RoleFeaturePermission|RoleLayoutDefault $entity, array $data): void {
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
	}//end applyRowCopy()
}//end trait

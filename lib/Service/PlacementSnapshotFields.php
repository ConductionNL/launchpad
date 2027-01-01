<?php

/**
 * PlacementSnapshotFields
 *
 * Sets the fields a dashboard snapshot carries on a fresh WidgetPlacement:
 * blobs and per-language texts decoded, any other field through its plain
 * setter when the entity has that property, unknown fields ignored.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-readers-always-get-the-published-version-req-pub-003
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Db\WidgetPlacement;

/**
 * The snapshot fields of one placement, set on its entity.
 *
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-readers-always-get-the-published-version-req-pub-003
 */
final class PlacementSnapshotFields {

	/**
	 * Constructor.
	 *
	 * @param WidgetPlacement $entity The placement being hydrated.
	 */
	public function __construct(
		private readonly WidgetPlacement $entity,
	) {
	}//end __construct()

	/**
	 * Set every field of a snapshot entry on the entity.
	 *
	 * @param array<string, mixed> $fields The entry, without `id` and `dashboardId`.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-readers-always-get-the-published-version-req-pub-003
	 */
	public function apply(array $fields): void {
		foreach ($fields as $field => $value) {
			$this->set(field: (string) $field, value: $value);
		}
	}//end apply()

	/**
	 * Set one field.
	 *
	 * Uses property_exists(), not method_exists(): almost every setter of the
	 * entity is magic (declared as `@method`, dispatched through
	 * Entity::__call), and method_exists() is false for those. A
	 * method_exists() guard once skipped every field, so restore inserted
	 * placements with nothing but their dashboard id.
	 *
	 * @param string $field The field.
	 * @param mixed  $value Its value from the snapshot.
	 *
	 * @return void
	 */
	private function set(string $field, mixed $value): void {
		if ($this->entity->setDecodedField(field: $field, value: $value) === true || property_exists($this->entity, $field) === false) {
			return;
		}

		// Entity setters resolve via __call, which reads $args[0].
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$this->entity->{'set' . ucfirst($field)}($value);
	}//end set()
}//end class

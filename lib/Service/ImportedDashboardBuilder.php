<?php
/**
 * ImportedDashboardBuilder
 *
 * Builds the Dashboard entity of one payload from an imported archive:
 * identity, ownership, layout, hierarchy and placement fields.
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
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use DateTime;
use InvalidArgumentException;
use OCA\LaunchPad\Db\Dashboard;
use Psr\Log\LoggerInterface;

/**
 * Hydrates a new, not yet persisted Dashboard from an import payload, for
 * {@see ImportService}.
 *
 * @spec openspec/specs/dashboard-export-import/spec.md
 */
class ImportedDashboardBuilder {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger PSR-3 logger.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Hydrate a Dashboard entity from a payload.
	 *
	 * @param array<string, mixed> $payload   The dashboard payload.
	 * @param ImportOwnership      $ownership The importing user and whether the source identity is kept.
	 *
	 * @return Dashboard The new entity (not yet persisted).
	 *
	 * @spec openspec/specs/dashboard-export-import/spec.md
	 */
	public function build(array $payload, ImportOwnership $ownership): Dashboard {
		$dashboard = new Dashboard();

		$this->applyEntityIdentity(dashboard: $dashboard, payload: $payload);
		$this->applyEntityOwnership(dashboard: $dashboard, payload: $payload, ownership: $ownership);
		$this->applyEntityLayout(dashboard: $dashboard, payload: $payload);
		$this->applyEntityPlacement(dashboard: $dashboard, payload: $payload);
		$this->applyImportState(dashboard: $dashboard);

		return $dashboard;
	}//end build()

	/**
	 * Mark a freshly imported dashboard inactive and not default, created and updated now.
	 *
	 * @param Dashboard $dashboard The dashboard being built.
	 *
	 * @return void
	 */
	private function applyImportState(Dashboard $dashboard): void {
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setIsActive(0);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setIsDefault(0);

		// `created_at` and `updated_at` are NOT NULL with no default
		// (DashboardTableBuilder). Nothing here set them, so on every database
		// that enforces NOT NULL the insert failed, the dashboard was reported
		// as skipped, and no import had landed a dashboard at all: measured on
		// PostgreSQL as SQLSTATE 23502 on created_at. The unit tests mock the
		// mapper, so none of them could see it. An import creates a new row,
		// so it gets the time of the import rather than the exported one.
		$now = (new DateTime())->format(format: 'Y-m-d H:i:s');
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setCreatedAt($now);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setUpdatedAt($now);
	}//end applyImportState()

	/**
	 * Hydrate the dashboard's identity fields — uuid, name, description, icon.
	 *
	 * `uuid` and `name` are mandatory (already checked by
	 * {@see self::validateDashboardPayload()}); the other two are
	 * optional and accept an explicit null.
	 *
	 * @param Dashboard $dashboard The entity being hydrated.
	 * @param array<string, mixed> $payload The dashboard payload.
	 *
	 * @return void
	 */
	private function applyEntityIdentity(
		Dashboard $dashboard,
		array $payload,
	): void {
		$uuid = (string)$payload['uuid'];
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setUuid($uuid);

		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setName((string)$payload['name']);

		if (array_key_exists(key: 'description', array: $payload) === true) {
			$description = null;
			if ($payload['description'] !== null) {
				$description = (string)$payload['description'];
			}

			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$dashboard->setDescription($description);
		}

		if (array_key_exists(key: 'icon', array: $payload) === true) {
			$icon = null;
			if ($payload['icon'] !== null) {
				$icon = (string)$payload['icon'];
			}

			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$dashboard->setIcon($icon);
		}
	}//end applyEntityIdentity()

	/**
	 * Hydrate the dashboard's type and owning user.
	 *
	 * Imported personal dashboards are owned by the current user unless
	 * we are preserving identity for a same-instance restore.
	 *
	 * @param Dashboard $dashboard The entity being hydrated.
	 * @param array<string, mixed> $payload The dashboard payload.
	 * @param ImportOwnership $ownership The importing user and whether the source identity is kept.
	 *
	 * @return void
	 */
	private function applyEntityOwnership(Dashboard $dashboard, array $payload, ImportOwnership $ownership): void {
		$type = (string)($payload['type'] ?? Dashboard::TYPE_USER);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setType($type);

		// Imported personal dashboards are owned by the current user
		// unless we are preserving identity for a same-instance restore.
		$userId = (string)($payload['userId'] ?? $ownership->currentUserId);
		if ($ownership->preserveUuids === false && $type === Dashboard::TYPE_USER) {
			$userId = $ownership->currentUserId;
		}

		// An admin template belongs to nobody (admin-templates data model:
		// `userId` is null). The fallback above would hand an imported
		// template to whoever ran the import.
		if ($type === Dashboard::TYPE_ADMIN_TEMPLATE) {
			$userId = null;
		}

		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setUserId($userId);
	}//end applyEntityOwnership()

	/**
	 * Hydrate the grid and access-control fields.
	 *
	 * `targetGroups` is only applied when it really is an array — a
	 * malformed export must not blow up the whole import.
	 *
	 * @param Dashboard $dashboard The entity being hydrated.
	 * @param array<string, mixed> $payload The dashboard payload.
	 *
	 * @return void
	 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/specs/cross-widget-filter/spec.md#requirement-req-cwf-011-a-dashboard-stores-its-hierarchies
	 */
	private function applyEntityLayout(
		Dashboard $dashboard,
		array $payload,
	): void {
		if (array_key_exists(key: 'gridColumns', array: $payload) === true) {
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$dashboard->setGridColumns((int)$payload['gridColumns']);
		}

		if (array_key_exists(key: 'permissionLevel', array: $payload) === true) {
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$dashboard->setPermissionLevel((string)$payload['permissionLevel']);
		}

		if (array_key_exists(key: 'targetGroups', array: $payload) === true
			&& is_array($payload['targetGroups']) === true
		) {
			$dashboard->setTargetGroupsArray(groups: $payload['targetGroups']);
		}

		$this->applyEntityHierarchies(dashboard: $dashboard, payload: $payload);

		// What a template is filed under and how it is described in the
		// gallery is part of the template, so it travels with it (REQ-EXIM-012).
		foreach (['templateCategory', 'templateDescription'] as $field) {
			if (isset($payload[$field]) === true) {
				// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
				$dashboard->{'set' . ucfirst($field)}((string)$payload[$field]);
			}
		}
	}//end applyEntityLayout()

	/**
	 * Hydrate the hierarchy descriptors of the filter bus (REQ-CWF-011).
	 *
	 * Validated like an API update. A malformed list is left out with a
	 * warning, so one bad field does not cost the whole dashboard.
	 *
	 * @param Dashboard            $dashboard The entity being hydrated.
	 * @param array<string, mixed> $payload   The dashboard payload.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DashboardHierarchies is a stateless validator.
	 *
	 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/specs/cross-widget-filter/spec.md#requirement-req-cwf-011-a-dashboard-stores-its-hierarchies
	 */
	private function applyEntityHierarchies(Dashboard $dashboard, array $payload): void {
		if (array_key_exists(key: 'hierarchies', array: $payload) === false) {
			return;
		}

		try {
			$dashboard->setHierarchiesArray((new DashboardHierarchies())->validated(value: $payload['hierarchies']));
		} catch (InvalidArgumentException $e) {
			$this->logger->warning(
				message: 'LaunchPad import: hierarchies left out of dashboard {name}: {reason}',
				context: ['name' => (string)$dashboard->getName(), 'reason' => $e->getMessage()]
			);
		}
	}//end applyEntityHierarchies()

	/**
	 * Hydrate the tree-placement and publication fields.
	 *
	 * @param Dashboard $dashboard The entity being hydrated.
	 * @param array<string, mixed> $payload The dashboard payload.
	 *
	 * @return void
	 */
	private function applyEntityPlacement(
		Dashboard $dashboard,
		array $payload,
	): void {
		if (array_key_exists(key: 'parentUuid', array: $payload) === true) {
			$parent = null;
			if ($payload['parentUuid'] !== null) {
				$parent = (string)$payload['parentUuid'];
			}

			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$dashboard->setParentUuid($parent);
		}

		if (array_key_exists(key: 'slug', array: $payload) === true) {
			$slug = null;
			if ($payload['slug'] !== null) {
				$slug = (string)$payload['slug'];
			}

			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$dashboard->setSlug($slug);
		}

		if (array_key_exists(key: 'sortOrder', array: $payload) === true) {
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$dashboard->setSortOrder((int)$payload['sortOrder']);
		}

		if (array_key_exists(key: 'publicationStatus', array: $payload) === true) {
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$dashboard->setPublicationStatus((string)$payload['publicationStatus']);
		}
	}//end applyEntityPlacement()
}//end class

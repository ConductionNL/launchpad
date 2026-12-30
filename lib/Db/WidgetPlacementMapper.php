<?php

/**
 * WidgetPlacementMapper
 *
 * Database mapper for widget placements.
 *
 * @category  Database
 * @package   OCA\LaunchPad\Db
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCA\LaunchPad\Service\UuidV4;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\QBMapper;
use OCP\IDBConnection;

/**
 * WidgetPlacementMapper
 *
 * Mapper for widget placement entities.
 *
 * @extends QBMapper<WidgetPlacement>
 * @spec    openspec/changes/launchpad-legacy-quality-cleanup/tasks.md#task-1
 */
class WidgetPlacementMapper extends QBMapper {
	use WidgetPlacementBulkQueries;
	use DashboardUuidDeletes;
	use AcknowledgeablePlacementQueries;
	use ColumnMatchQueries;
	use PlacementFieldCopy;

	/**
	 * findAcknowledged(): the placements that carry an announcement key.
	 */
	public const KEYED = 'keyed';

	/**
	 * findAcknowledged(): the placements without an announcement key yet.
	 */
	public const UNKEYED = 'unkeyed';
	use OrphanRowQueries;

	/**
	 * Parent link for the orphan queries: alias, parent table, parent alias, foreign key.
	 */
	private const ORPHAN_LINK = ['p', 'launchpad_dashboards', 'd', 'dashboard_id'];

	/**
	 * Constructor
	 *
	 * @param IDBConnection $db The database connection.
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct(
			db: $db,
			tableName: 'launchpad_widget_placements',
			entityClass: WidgetPlacement::class
		);
	}//end __construct()

	/**
	 * Insert a placement; one that asks for confirmation gets its
	 * announcement key first (REQ-ACK-009).
	 *
	 * @param WidgetPlacement $entity The placement.
	 *
	 * @return WidgetPlacement The stored placement.
	 *
	 * @spec openspec/changes/archive/2026-11-24-read-receipts-dialog/specs/dashboard-acknowledgements/spec.md#requirement-a-placement-that-asks-for-confirmation-has-a-key-req-ack-009
	 */
	#[\Override]
	public function insert(Entity $entity): Entity {
		self::ensureAnnouncementKey(placement: $entity);
		return parent::insert(entity: $entity);
	}//end insert()

	/**
	 * Update a placement; one that asks for confirmation and has no
	 * announcement key yet gets one, and a key it has is kept (REQ-ACK-009).
	 *
	 * @param WidgetPlacement $entity The placement.
	 *
	 * @return WidgetPlacement The stored placement.
	 *
	 * @spec openspec/changes/archive/2026-11-24-read-receipts-dialog/specs/dashboard-acknowledgements/spec.md#requirement-a-placement-that-asks-for-confirmation-has-a-key-req-ack-009
	 */
	#[\Override]
	public function update(Entity $entity): Entity {
		self::ensureAnnouncementKey(placement: $entity);
		return parent::update(entity: $entity);
	}//end update()

	/**
	 * Give a placement that asks for confirmation a stable announcement key
	 * when it has none. A key once given is never replaced, so content edits
	 * keep the readers' confirmations and the editor's report together.
	 *
	 * @param Entity $placement The placement.
	 *
	 * @return bool True when a key was given.
	 *
	 * @spec openspec/changes/archive/2026-11-24-read-receipts-dialog/specs/dashboard-acknowledgements/spec.md#requirement-a-placement-that-asks-for-confirmation-has-a-key-req-ack-009
	 */
	public static function ensureAnnouncementKey(Entity $placement): bool {
		if (($placement instanceof WidgetPlacement) === false
			|| $placement->getRequiresAcknowledgement() !== 1
			|| (string)$placement->getAnnouncementKey() !== ''
		) {
			return false;
		}

		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$placement->setAnnouncementKey((new UuidV4())->generate());
		return true;
	}//end ensureAnnouncementKey()

	/**
	 * Every placement that asks for confirmation: KEYED, oldest first, those
	 * with an announcement key, the "Widgets that ask for confirmation" list
	 * of the Announcements tab (REQ-ACK-008); UNKEYED those without one yet,
	 * rows written before keys were given on every save (REQ-ACK-009).
	 *
	 * @param string $which self::KEYED or self::UNKEYED.
	 *
	 * @return WidgetPlacement[]
	 *
	 * @spec openspec/changes/archive/2026-11-24-read-receipts-dialog/specs/dashboard-acknowledgements/spec.md#requirement-a-placement-that-asks-for-confirmation-has-a-key-req-ack-009
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/dashboard-acknowledgements/spec.md#requirement-an-editor-can-see-who-has-confirmed-req-ack-008
	 */
	public function findAcknowledged(string $which): array {
		$qb = $this->selectWhere(match: ['requires_acknowledgement' => 1]);
		if ($which === self::KEYED) {
			$qb->andWhere($qb->expr()->isNotNull(x: 'announcement_key'))
				->andWhere($qb->expr()->neq(x: 'announcement_key', y: $qb->createNamedParameter(value: '')))
				->orderBy(sort: 'id', order: 'ASC');

			return $this->findEntities(query: $qb);
		}

		$qb->andWhere(
			$qb->expr()->orX(
				$qb->expr()->isNull(x: 'announcement_key'),
				$qb->expr()->eq(x: 'announcement_key', y: $qb->createNamedParameter(value: ''))
			)
		);

		return $this->findEntities(query: $qb);
	}//end findAcknowledged()

	/**
	 * Find placement by ID.
	 *
	 * @param int $id The placement ID.
	 *
	 * @return WidgetPlacement The found placement.
	 *
	 * @throws DoesNotExistException If not found.
	 * @spec   openspec/changes/launchpad-legacy-quality-cleanup/tasks.md#task-1
	 */
	public function find(int $id): WidgetPlacement {
		$qb = $this->selectWhere(match: ['id' => $id]);

		return $this->findEntity(query: $qb);
	}//end find()

	/**
	 * Find all placements for a dashboard.
	 *
	 * @param int $dashboardId The dashboard ID.
	 *
	 * @return WidgetPlacement[] The list of placements.
	 * @spec   openspec/changes/launchpad-legacy-quality-cleanup/tasks.md#task-1
	 */
	public function findByDashboardId(int $dashboardId): array {
		$qb = $this->selectWhere(match: ['dashboard_id' => $dashboardId]);
		$qb->orderBy(sort: 'sort_order', order: 'ASC')
			->addOrderBy(sort: 'grid_y', order: 'ASC')
			->addOrderBy(sort: 'grid_x', order: 'ASC');

		return $this->findEntities(query: $qb);
	}//end findByDashboardId()

	/**
	 * Find all placements that reference a given widget id across the
	 * entire instance — used by {@see \OCA\LaunchPad\Service\FeedRefreshService::discoverFeedUrls()}
	 * to pull every news-widget placement before each refresh tick
	 * (REQ-FRJ-003).
	 *
	 * @param string $widgetId The widget id (e.g. `'launchpad_news'`).
	 *
	 * @return WidgetPlacement[] The matching placements.
	 * @spec   openspec/changes/launchpad-legacy-quality-cleanup/tasks.md#task-1
	 */
	public function findByWidgetId(string $widgetId): array {
		$qb = $this->selectWhere(match: ['widget_id' => $widgetId]);

		return $this->findEntities(query: $qb);
	}//end findByWidgetId()

	/**
	 * Find the placements of one widget type on the dashboards a user owns,
	 * in one query: the user's own sources for the Nextcloud dashboard
	 * widgets.
	 *
	 * @param string $userId   The dashboard owner.
	 * @param string $widgetId The widget type (e.g. `'news'`, `'links'`).
	 *
	 * @return WidgetPlacement[] The matching placements, active dashboard first.
	 * @spec   openspec/specs/news-widget/spec.md#requirement-req-news-001-widget-registration
	 * @spec   openspec/specs/links-widget/spec.md#requirement-req-lnks-001-widget-registration
	 */
	public function findOwnedByUserAndWidgetId(string $userId, string $widgetId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('p.*')
			->from(from: $this->getTableName(), alias: 'p')
			->innerJoin(
				fromAlias: 'p',
				join: 'launchpad_dashboards',
				alias: 'd',
				condition: 'd.id = p.dashboard_id'
			)
			->where($qb->expr()->eq(x: 'd.user_id', y: $qb->createNamedParameter(value: $userId)))
			->andWhere($qb->expr()->eq(x: 'd.type', y: $qb->createNamedParameter(value: Dashboard::TYPE_USER)))
			->andWhere($qb->expr()->eq(x: 'p.widget_id', y: $qb->createNamedParameter(value: $widgetId)))
			->orderBy(sort: 'd.is_active', order: 'DESC')
			->addOrderBy(sort: 'p.sort_order', order: 'ASC')
			->addOrderBy(sort: 'p.id', order: 'ASC');

		return $this->findEntities(query: $qb);
	}//end findOwnedByUserAndWidgetId()
}//end class

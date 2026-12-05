<?php

/**
 * OrgMenuPlacer
 *
 * Finds the dashboard the former organisation menu goes on and places the
 * Menu widget there, making room the way the grid does in edit mode
 * (REQ-MENU-013).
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
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;

/**
 * Places a migrated organisation menu on a dashboard.
 *
 * The target is the default group's default dashboard. When the rail was
 * hidden, or no such dashboard exists, the widget goes on a new unpublished
 * group dashboard "Organisation menu" of the admin group, so nothing becomes
 * visible to readers and nothing is lost.
 *
 * @spec openspec/specs/menu-widget/spec.md#requirement-req-menu-013-the-organisation-menu-becomes-a-menu-widget
 */
class OrgMenuPlacer {
	/**
	 * Group of the fallback dashboard.
	 *
	 * @var string
	 */
	public const FALLBACK_GROUP = 'admin';

	/**
	 * The widget type of the placed menu.
	 *
	 * @var string
	 */
	public const WIDGET_ID = 'menu';

	/**
	 * Name of the fallback dashboard.
	 *
	 * @var string
	 */
	public const FALLBACK_NAME = 'Organisation menu';

	/**
	 * Width in grid columns of a menu in a side column.
	 *
	 * @var integer
	 */
	public const SIDE_WIDTH = 3;

	/**
	 * Height in grid rows of a menu in a side column.
	 *
	 * @var integer
	 */
	public const SIDE_HEIGHT = 8;

	/**
	 * Height in grid rows of a menu bar across the top.
	 *
	 * @var integer
	 */
	public const TOP_HEIGHT = 2;

	/**
	 * Constructor
	 *
	 * @param DashboardMapper       $dashboards Reads and stores dashboards.
	 * @param DashboardFactory      $factory    Builds the fallback dashboard.
	 * @param WidgetPlacementMapper $placements Reads and stores placements.
	 */
	public function __construct(
		private readonly DashboardMapper $dashboards,
		private readonly DashboardFactory $factory,
		private readonly WidgetPlacementMapper $placements,
	) {
	}//end __construct()

	/**
	 * The dashboard the menu goes on for a rail position.
	 *
	 * @param string $position The former rail position: left, right, top or hidden.
	 *
	 * @return Dashboard The target dashboard, created when it is the fallback.
	 *
	 * @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-5
	 */
	public function target(string $position): Dashboard {
		if ($position !== 'hidden') {
			foreach ($this->dashboards->findByGroup(groupId: Dashboard::DEFAULT_GROUP_ID) as $dashboard) {
				if ((int) $dashboard->getIsDefault() === 1) {
					return $dashboard;
				}
			}
		}

		$fallback = $this->factory->create(
			userId: null,
			name: self::FALLBACK_NAME,
			options: ['type' => Dashboard::TYPE_GROUP_SHARED, 'groupId' => self::FALLBACK_GROUP]
		);
		$fallback->setPermissionLevel(Dashboard::PERMISSION_VIEW_ONLY);
		$fallback->setIsDefault(0);
		$fallback->setPublicationStatus(Dashboard::STATUS_DRAFT);

		return $this->dashboards->insert(entity: $fallback);
	}//end target()

	/**
	 * Place a Menu widget on a dashboard and move the widgets in its way down.
	 *
	 * @param Dashboard            $dashboard The target dashboard.
	 * @param array<string, mixed> $content   The Menu widget content.
	 * @param string               $position  The former rail position.
	 *
	 * @return WidgetPlacement The stored placement.
	 *
	 * @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-5
	 */
	public function place(Dashboard $dashboard, array $content, string $position): WidgetPlacement {
		$rect     = self::rectFor(position: $position, columns: max(1, (int) $dashboard->getGridColumns()));
		$existing = $this->placements->findByDashboardId(dashboardId: (int) $dashboard->getId());
		$now      = (new DateTime())->format(format: 'Y-m-d H:i:s');

		foreach (self::makeRoom(rect: $rect, placements: $existing) as $moved) {
			$moved->setUpdatedAt($now);
			$this->placements->update(entity: $moved);
		}

		$placement = new WidgetPlacement();
		$placement->setDashboardId((int) $dashboard->getId());
		$placement->setWidgetId(self::WIDGET_ID);
		$placement->setGridX($rect['x']);
		$placement->setGridY($rect['y']);
		$placement->setGridWidth($rect['w']);
		$placement->setGridHeight($rect['h']);
		$placement->setSortOrder(0);
		$placement->setIsVisible(1);
		$placement->setShowTitle(1);
		$placement->setContentArray(content: $content);
		$placement->setCreatedAt($now);
		$placement->setUpdatedAt($now);

		return $this->placements->insert(entity: $placement);
	}//end place()

	/**
	 * The grid rectangle of the menu for a rail position: the first column
	 * from the top for left (and hidden), the last column for right, the
	 * first row full width for top.
	 *
	 * @param string $position The former rail position.
	 * @param int    $columns  The dashboard's grid columns.
	 *
	 * @return array{x: int, y: int, w: int, h: int} The rectangle.
	 *
	 * @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-5
	 */
	public static function rectFor(string $position, int $columns): array {
		$side = min(self::SIDE_WIDTH, $columns);
		return match ($position) {
			'top'   => ['x' => 0, 'y' => 0, 'w' => $columns, 'h' => self::TOP_HEIGHT],
			'right' => ['x' => ($columns - $side), 'y' => 0, 'w' => $side, 'h' => self::SIDE_HEIGHT],
			default => ['x' => 0, 'y' => 0, 'w' => $side, 'h' => self::SIDE_HEIGHT],
		};
	}//end rectFor()

	/**
	 * Move the placements that overlap the new rectangle down, top to
	 * bottom, each just below what it collides with, so columns keep their
	 * order as the grid does in edit mode.
	 *
	 * @param array{x: int, y: int, w: int, h: int} $rect       The new widget's rectangle.
	 * @param WidgetPlacement[]                     $placements The dashboard's placements.
	 *
	 * @return WidgetPlacement[] The placements that moved, with their new row.
	 *
	 * @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-5
	 */
	public static function makeRoom(array $rect, array $placements): array {
		usort(
			array: $placements,
			callback: static fn (WidgetPlacement $a, WidgetPlacement $b): int => [(int) $a->getGridY(), (int) $a->getGridX()]
				<=> [(int) $b->getGridY(), (int) $b->getGridX()]
		);

		$taken = [$rect];
		$moved = [];
		foreach ($placements as $placement) {
			$box    = self::rectOf(placement: $placement);
			$startY = $box['y'];
			$hit    = self::firstHit(box: $box, taken: $taken);
			while ($hit !== null) {
				$box['y'] = ($hit['y'] + $hit['h']);
				$hit      = self::firstHit(box: $box, taken: $taken);
			}

			if ($box['y'] !== $startY) {
				$placement->setGridY($box['y']);
				$moved[] = $placement;
			}

			$taken[] = $box;
		}

		return $moved;
	}//end makeRoom()

	/**
	 * The rectangle of a stored placement.
	 *
	 * @param WidgetPlacement $placement The placement.
	 *
	 * @return array{x: int, y: int, w: int, h: int} The rectangle.
	 */
	private static function rectOf(WidgetPlacement $placement): array {
		return [
			'x' => (int) $placement->getGridX(),
			'y' => (int) $placement->getGridY(),
			'w' => max(1, (int) $placement->getGridWidth()),
			'h' => max(1, (int) $placement->getGridHeight()),
		];
	}//end rectOf()

	/**
	 * The first taken rectangle a box overlaps.
	 *
	 * @param array{x: int, y: int, w: int, h: int}            $box   The box.
	 * @param array<int, array{x: int, y: int, w: int, h: int}> $taken The taken rectangles.
	 *
	 * @return array{x: int, y: int, w: int, h: int}|null The overlapped rectangle, or null.
	 */
	private static function firstHit(array $box, array $taken): ?array {
		foreach ($taken as $other) {
			if ($box['x'] < ($other['x'] + $other['w']) && $other['x'] < ($box['x'] + $box['w'])
				&& $box['y'] < ($other['y'] + $other['h']) && $other['y'] < ($box['y'] + $box['h'])
			) {
				return $other;
			}
		}

		return null;
	}//end firstHit()
}//end class

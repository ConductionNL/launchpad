<?php
/**
 * ArrangeStartPageTop
 *
 * Repair step: the top of a start page is the title widget over one row of
 * equal height: the welcome banner, the brand tiles and the weather
 * (REQ-DWB-008, dashboard-title-widget REQ-TTL-008).
 *
 * @category Repair
 * @package  OCA\LaunchPad\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Repair;

use DateTime;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\StartPageWidgetSeeds;
use OCA\LaunchPad\Service\TitlePlacementService;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Lay out the top of every start page as board LpVandaag draws it: the title
 * widget across the grid, then the welcome banner, the Conduction, Sendent
 * and Nextcloud tiles and the weather in one row of TOP_HEIGHT rows, so the
 * banner shows its kicker and nothing is pushed onto a second row.
 *
 * Only what is still where a seed or an earlier repair step put it moves:
 *  - the banner at the left of the row under the title, seven wide, two high;
 *  - a brand tile beside it on that row, or still under "Working together"
 *    (right of "My apps", on its rows or lower);
 *  - the weather at the right of that row, two wide, two high.
 * Everything below the row moves down by one, so the taller row covers
 * nothing. A placement someone moved or resized is kept as it is, and a
 * tile whose new cell is taken stays where it is. Idempotent: a banner of
 * TOP_HEIGHT rows no longer matches.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) TitlePlacementService names the title widget.
 *
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 * @spec openspec/changes/title-widget-holds-more/specs/dashboard-title-widget/spec.md#requirement-existing-dashboards-get-the-title-widget-on-upgrade-req-ttl-008
 */
class ArrangeStartPageTop implements IRepairStep {

	/**
	 * The brand tiles in the order the row shows them.
	 */
	private const BRAND_ORDER = ['Conduction', 'Sendent', 'Nextcloud'];

	/**
	 * The banner's seeded size before the row grew.
	 */
	private const OLD_HEIGHT = 2;

	/**
	 * Where the weather stands on the row.
	 */
	private const WEATHER_COLUMN = 10;

	/**
	 * Constructor.
	 *
	 * @param WidgetPlacementMapper $placements The widget placements.
	 * @param DashboardMapper       $dashboards The dashboards, for the slug.
	 * @param LoggerInterface       $logger     PSR-3 logger.
	 */
	public function __construct(
		private readonly WidgetPlacementMapper $placements,
		private readonly DashboardMapper $dashboards,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The step's name in the upgrade output.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
	 */
	#[\Override]
	public function getName(): string {
		return 'Lay out the top of the start page';
	}//end getName()

	/**
	 * Arrange the top of every start page that still has its seeded banner.
	 *
	 * @param IOutput $output The upgrade output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
	 */
	#[\Override]
	public function run(IOutput $output): void {
		$changed = 0;
		try {
			foreach ($this->placements->findByWidgetId(widgetId: 'header') as $header) {
				$changed += $this->arrange(banner: $header);
			}
		} catch (Throwable $e) {
			$this->logger->warning(message: '[ArrangeStartPageTop] could not lay out the start page: ' . $e->getMessage());
			$output->warning(message: 'The start page top was not laid out: ' . $e->getMessage());
			return;
		}

		$output->info(message: sprintf('%d start page(s) laid out.', $changed));
	}//end run()

	/**
	 * Arrange one start page around its banner.
	 *
	 * @param WidgetPlacement $banner A header placement.
	 *
	 * @return int 1 when the page changed, else 0.
	 */
	private function arrange(WidgetPlacement $banner): int {
		if (($banner->getContentArray()['banner'] ?? false) !== true) {
			return 0;
		}

		$placements = $this->placements->findByDashboardId(dashboardId: (int) $banner->getDashboardId());
		$row        = $this->titleBottom(placements: $placements);
		if ($row === null
			|| $this->grid(placement: $banner) !== [0, $row, StartPageWidgetSeeds::BANNER_WIDTH, self::OLD_HEIGHT]
			|| $this->dashboards->find(id: (int) $banner->getDashboardId())->getSlug() !== StartPageWidgetSeeds::SLUG
		) {
			return 0;
		}

		$appsRow = $this->myAppsRow(placements: $placements);
		$members    = [$banner];
		$tiles   = [];
		foreach ($placements as $placement) {
			if ($placement->getWidgetId() === 'weather'
				&& $this->grid(placement: $placement) === [self::WEATHER_COLUMN, $row, 2, self::OLD_HEIGHT]
			) {
				$members[] = $placement;
				continue;
			}

			$order = $this->brandOrder(placement: $placement);
			if ($order !== null && isset($tiles[$order]) === false
				&& $this->isSeededBrandPlace(placement: $placement, row: $row, appsRow: $appsRow) === true
			) {
				$tiles[$order] = $placement;
			}
		}

		ksort($tiles);
		$now   = (new DateTime())->format(format: 'Y-m-d H:i:s');
		$moved = $this->placeTiles(tiles: $tiles, placements: $placements, row: $row, members: $members);
		$members  = array_merge($members, $moved);
		$this->lowerTheRest(placements: $placements, row: $row, members: $members, now: $now);

		foreach ($members as $placement) {
			$placement->setGridY($row);
			$placement->setGridHeight(StartPageWidgetSeeds::TOP_HEIGHT);
			$placement->setUpdatedAt($now);
			$this->placements->update(entity: $placement);
		}

		$this->removeEmptyWorkingTogether(placements: $placements, appsRow: $appsRow, moved: $moved);

		return 1;
	}//end arrange()

	/**
	 * The row under a title widget at the top left, or null when the title
	 * stands elsewhere (someone moved it: the page is theirs).
	 *
	 * @param array<int, WidgetPlacement> $placements The page.
	 *
	 * @return int|null
	 */
	private function titleBottom(array $placements): ?int {
		foreach ($placements as $placement) {
			if ($placement->getWidgetId() === TitlePlacementService::WIDGET_ID) {
				if ((int) $placement->getGridX() !== 0 || (int) $placement->getGridY() !== 0) {
					return null;
				}

				return (int) $placement->getGridHeight();
			}
		}

		return null;
	}//end titleBottom()

	/**
	 * The row of the "My apps" heading (the left section heading lowest on
	 * the page), or null when there is none.
	 *
	 * @param array<int, WidgetPlacement> $placements The page.
	 *
	 * @return int|null
	 */
	private function myAppsRow(array $placements): ?int {
		$row = null;
		foreach ($placements as $placement) {
			if ($placement->getWidgetId() === 'section-heading' && (int) $placement->getGridX() === 0) {
				$row = max($row ?? 0, (int) $placement->getGridY());
			}
		}

		return $row;
	}//end myAppsRow()

	/**
	 * The place of a brand tile in BRAND_ORDER, or null for any other widget.
	 *
	 * @param WidgetPlacement $placement The placement.
	 *
	 * @return int|null
	 */
	private function brandOrder(WidgetPlacement $placement): ?int {
		if ($placement->getWidgetId() !== 'tile') {
			return null;
		}

		$order = array_search($placement->getTileTitle(), self::BRAND_ORDER, true);
		if ($order === false) {
			return null;
		}

		return $order;
	}//end brandOrder()

	/**
	 * Whether a brand tile is still where a seed or a repair step put it:
	 * beside the banner on its row, or under "Working together".
	 *
	 * @param WidgetPlacement $placement The tile.
	 * @param int             $row       The row under the title.
	 * @param int|null        $appsRow   The row of the "My apps" heading.
	 *
	 * @return bool
	 */
	private function isSeededBrandPlace(WidgetPlacement $placement, int $row, ?int $appsRow): bool {
		$x = (int) $placement->getGridX();
		$y = (int) $placement->getGridY();
		if ($y === $row && $x >= StartPageWidgetSeeds::BANNER_WIDTH && $x < self::WEATHER_COLUMN) {
			return true;
		}

		return $appsRow !== null && $y >= $appsRow && $x >= 6;
	}//end isSeededBrandPlace()

	/**
	 * Put the brand tiles in the columns between the banner and the weather,
	 * one column each and icon only, skipping a column someone else's widget
	 * takes on the row.
	 *
	 * @param array<int, WidgetPlacement> $tiles      The brand tiles, in order.
	 * @param array<int, WidgetPlacement> $placements The page.
	 * @param int                         $row        The row under the title.
	 * @param array<int, WidgetPlacement> $members       The banner and weather.
	 *
	 * @return array<int, WidgetPlacement> The tiles that moved.
	 */
	private function placeTiles(array $tiles, array $placements, int $row, array $members): array {
		$free = [];
		for ($column = StartPageWidgetSeeds::BANNER_WIDTH; $column < self::WEATHER_COLUMN; $column++) {
			if ($this->isTaken(placements: $placements, column: $column, row: $row, except: array_merge($members, array_values($tiles))) === false) {
				$free[] = $column;
			}
		}

		$moved = [];
		foreach ($tiles as $tile) {
			$column = array_shift($free);
			if ($column === null) {
				break;
			}

			$tile->setGridX($column);
			$tile->setGridWidth(1);
			$tile->setContentArray(content: array_merge($tile->getContentArray(), ['iconOnly' => true]));
			$moved[] = $tile;
		}

		return $moved;
	}//end placeTiles()

	/**
	 * Whether another widget covers a cell of the row (what stands lower
	 * moves down with the rest).
	 *
	 * @param array<int, WidgetPlacement> $placements The page.
	 * @param int                         $column     The column.
	 * @param int                         $row        The row under the title.
	 * @param array<int, WidgetPlacement> $except     The widgets that move into the row.
	 *
	 * @return bool
	 */
	private function isTaken(array $placements, int $column, int $row, array $except): bool {
		foreach ($placements as $placement) {
			if (in_array($placement, $except, true) === true) {
				continue;
			}

			$x = (int) $placement->getGridX();
			$y = (int) $placement->getGridY();
			if ($column >= $x && $column < $x + (int) $placement->getGridWidth()
				&& $y < $row + self::OLD_HEIGHT && $row < $y + (int) $placement->getGridHeight()
			) {
				return true;
			}
		}

		return false;
	}//end isTaken()

	/**
	 * Move every widget below the row down by the rows the row grows.
	 *
	 * @param array<int, WidgetPlacement> $placements The page.
	 * @param int                         $row        The row under the title.
	 * @param array<int, WidgetPlacement> $members       The widgets of the row.
	 * @param string                      $now        The time stamp.
	 *
	 * @return void
	 */
	private function lowerTheRest(array $placements, int $row, array $members, string $now): void {
		$grow = StartPageWidgetSeeds::TOP_HEIGHT - self::OLD_HEIGHT;
		foreach ($placements as $placement) {
			if (in_array($placement, $members, true) === true || (int) $placement->getGridY() < $row + self::OLD_HEIGHT) {
				continue;
			}

			$placement->setGridY((int) $placement->getGridY() + $grow);
			$placement->setUpdatedAt($now);
			$this->placements->update(entity: $placement);
		}
	}//end lowerTheRest()

	/**
	 * Remove the "Working together" heading (right of "My apps" on its row)
	 * when a tile moved out from under it and nothing is left there.
	 *
	 * @param array<int, WidgetPlacement> $placements The page.
	 * @param int|null                    $appsRow    The row of "My apps" before lowering.
	 * @param array<int, WidgetPlacement> $moved      The tiles that moved.
	 *
	 * @return void
	 */
	private function removeEmptyWorkingTogether(array $placements, ?int $appsRow, array $moved): void {
		if ($appsRow === null || $moved === []) {
			return;
		}

		$heading = null;
		$left    = 0;
		foreach ($placements as $placement) {
			if (in_array($placement, $moved, true) === true) {
				continue;
			}

			$x = (int) $placement->getGridX();
			if ($placement->getWidgetId() === 'section-heading' && $x === 6 && (int) $placement->getGridWidth() === 6) {
				$heading = $placement;
				continue;
			}

			if ($x >= 6 && (int) $placement->getGridY() > $appsRow) {
				$left++;
			}
		}

		if ($heading !== null && $left === 0) {
			$this->placements->delete(entity: $heading);
		}
	}//end removeEmptyWorkingTogether()

	/**
	 * A placement's grid as [x, y, w, h].
	 *
	 * @param WidgetPlacement $placement The placement.
	 *
	 * @return array{0: int, 1: int, 2: int, 3: int}
	 */
	private function grid(WidgetPlacement $placement): array {
		return [
			(int) $placement->getGridX(),
			(int) $placement->getGridY(),
			(int) $placement->getGridWidth(),
			(int) $placement->getGridHeight(),
		];
	}//end grid()
}//end class

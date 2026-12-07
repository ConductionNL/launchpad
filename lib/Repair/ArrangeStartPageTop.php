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
use OCA\LaunchPad\Service\StartPageTopLayout as Layout;
use OCA\LaunchPad\Service\StartPageWidgetSeeds;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Lay out the top of every start page as board LpToday draws it: the title
 * widget across the grid, then the welcome banner (four columns), the
 * Conduction, Sendent and Nextcloud tiles (two columns each) and the weather
 * in one row of TOP_HEIGHT rows.
 *
 * Only what is still where a seed or an earlier repair step put it moves:
 *  - the banner at the left of the row under the title, seven wide, two or
 *    three high;
 *  - a brand tile one column wide beside it on that row, or still under
 *    "Working together" (right of "My apps", on its rows or lower);
 *  - the weather at the right of that row, two wide, as high as the banner.
 * When the row grows, everything below it moves down by the rows it grows,
 * so the taller row covers nothing. A placement someone moved or resized is
 * kept as it is, and a tile whose new cells are taken stays where it is.
 * Idempotent: a banner of four columns no longer matches.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) StartPageTopLayout answers the grid questions.
 *
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 * @spec openspec/changes/archive/2026-11-29-title-widget-holds-more/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 * @spec openspec/changes/archive/2026-12-01-start-page-wide-brand-tiles/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 */
class ArrangeStartPageTop implements IRepairStep {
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
	 *
	 * @spec openspec/changes/archive/2026-12-01-start-page-wide-brand-tiles/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
	 */
	private function arrange(WidgetPlacement $banner): int {
		if (($banner->getContentArray()['banner'] ?? false) !== true) {
			return 0;
		}

		$placements = $this->placements->findByDashboardId(dashboardId: (int) $banner->getDashboardId());
		$banner     = $this->onPage(placements: $placements, banner: $banner);
		$row        = Layout::titleBottom(placements: $placements);
		$height     = (int) $banner->getGridHeight();
		if ($row === null
			|| in_array($height, [Layout::OLD_HEIGHT, StartPageWidgetSeeds::TOP_HEIGHT], true) === false
			|| Layout::grid(placement: $banner) !== [0, $row, Layout::LEGACY_BANNER_WIDTH, $height]
			|| $this->dashboards->find(id: (int) $banner->getDashboardId())->getSlug() !== StartPageWidgetSeeds::SLUG
		) {
			return 0;
		}

		$appsRow = Layout::myAppsRow(placements: $placements);
		$members = array_merge([$banner], $this->seededWeather(placements: $placements, row: $row, height: $height));
		$tiles   = $this->seededBrandTiles(placements: $placements, row: $row, appsRow: $appsRow);
		$moved   = $this->placeTiles(tiles: $tiles, placements: $placements, row: $row, members: $members, height: $height);
		$members = array_merge($members, $moved);
		$now     = (new DateTime())->format(format: 'Y-m-d H:i:s');
		$this->lowerTheRest(placements: $placements, row: $row, members: $members, height: $height, now: $now);

		$banner->setGridWidth(StartPageWidgetSeeds::BANNER_WIDTH);
		foreach ($members as $placement) {
			$placement->setGridY($row);
			$placement->setGridHeight(StartPageWidgetSeeds::TOP_HEIGHT);
			$placement->setUpdatedAt($now);
			$this->placements->update(entity: $placement);
		}

		if ($appsRow !== null && $moved !== []) {
			$this->removeEmptyWorkingTogether(placements: $placements, appsRow: $appsRow, moved: $moved);
		}

		return 1;
	}//end arrange()

	/**
	 * The banner as the page's own placement. The header query and the page
	 * query return separate objects for the same row, and the layout checks
	 * compare placements by identity: with the query's copy the page's banner
	 * still covered seven columns and blocked the brand tiles' slots.
	 *
	 * @param array<int, WidgetPlacement> $placements The page.
	 * @param WidgetPlacement             $banner     The banner from the header query.
	 *
	 * @return WidgetPlacement The page's banner, or the given one when the page lacks it.
	 *
	 * @spec openspec/changes/archive/2026-12-01-start-page-wide-brand-tiles/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
	 */
	private function onPage(array $placements, WidgetPlacement $banner): WidgetPlacement {
		foreach ($placements as $placement) {
			if ($placement->getId() === $banner->getId()) {
				return $placement;
			}
		}

		return $banner;
	}//end onPage()

	/**
	 * The weather when it still stands at its seeded place on the row.
	 *
	 * @param array<int, WidgetPlacement> $placements The page.
	 * @param int                         $row        The row under the title.
	 * @param int                         $height     The row's height before it grows.
	 *
	 * @return array<int, WidgetPlacement> The weather, or nothing.
	 */
	private function seededWeather(array $placements, int $row, int $height): array {
		$seeded = [Layout::WEATHER_COLUMN, $row, 2, $height];

		return array_values(
			array_filter(
				$placements,
				static fn (WidgetPlacement $placement): bool => $placement->getWidgetId() === 'weather'
					&& Layout::grid(placement: $placement) === $seeded
			)
		);
	}//end seededWeather()

	/**
	 * The brand tiles still where a seed or repair step put them, one per
	 * brand, in the row's order.
	 *
	 * @param array<int, WidgetPlacement> $placements The page.
	 * @param int                         $row        The row under the title.
	 * @param int|null                    $appsRow    The row of the "My apps" heading.
	 *
	 * @return array<int, WidgetPlacement>
	 */
	private function seededBrandTiles(array $placements, int $row, ?int $appsRow): array {
		$tiles = [];
		foreach ($placements as $placement) {
			$order = Layout::brandOrder(placement: $placement);
			if ($order !== null && isset($tiles[$order]) === false
				&& Layout::isSeededBrandPlace(placement: $placement, row: $row, appsRow: $appsRow) === true
			) {
				$tiles[$order] = $placement;
			}
		}

		ksort($tiles);

		return array_values($tiles);
	}//end seededBrandTiles()

	/**
	 * Put the brand tiles in the columns between the banner and the weather,
	 * two columns each and icon only, skipping a slot of which someone else's
	 * widget takes a column on the row.
	 *
	 * @param array<int, WidgetPlacement> $tiles      The brand tiles, in order.
	 * @param array<int, WidgetPlacement> $placements The page.
	 * @param int                         $row        The row under the title.
	 * @param array<int, WidgetPlacement> $members    The banner and weather.
	 * @param int                         $height     The row's height before it grows.
	 *
	 * @return array<int, WidgetPlacement> The tiles that moved.
	 */
	private function placeTiles(array $tiles, array $placements, int $row, array $members, int $height): array {
		$except = array_merge($members, $tiles);
		$width  = StartPageWidgetSeeds::BRAND_TILE_WIDTH;
		$free   = array_values(
			array_filter(
				range(StartPageWidgetSeeds::BANNER_WIDTH, Layout::WEATHER_COLUMN - $width, $width),
				static fn (int $slot): bool => array_filter(
					range($slot, $slot + $width - 1),
					static fn (int $column): bool => Layout::isTaken(
						placements: $placements,
						column: $column,
						row: $row,
						except: $except,
						height: $height
					)
				) === []
			)
		);

		$moved = [];
		foreach ($tiles as $index => $tile) {
			if (isset($free[$index]) === false) {
				break;
			}

			$tile->setGridX($free[$index]);
			$tile->setGridWidth($width);
			$tile->setContentArray(content: array_merge($tile->getContentArray(), ['iconOnly' => true]));
			$moved[] = $tile;
		}

		return $moved;
	}//end placeTiles()

	/**
	 * Move every widget below the row down by the rows the row grows.
	 *
	 * @param array<int, WidgetPlacement> $placements The page.
	 * @param int                         $row        The row under the title.
	 * @param array<int, WidgetPlacement> $members    The widgets of the row.
	 * @param int                         $height     The row's height before it grows.
	 * @param string                      $now        The time stamp.
	 *
	 * @return void
	 */
	private function lowerTheRest(array $placements, int $row, array $members, int $height, string $now): void {
		$grow = StartPageWidgetSeeds::TOP_HEIGHT - $height;
		foreach ($placements as $placement) {
			if ($grow === 0 || in_array($placement, $members, true) === true || (int) $placement->getGridY() < $row + $height) {
				continue;
			}

			$placement->setGridY((int) $placement->getGridY() + $grow);
			$placement->setUpdatedAt($now);
			$this->placements->update(entity: $placement);
		}
	}//end lowerTheRest()

	/**
	 * Remove the "Working together" heading (a section heading over the right
	 * half) when nothing is left under it after the tiles moved out.
	 *
	 * @param array<int, WidgetPlacement> $placements The page.
	 * @param int                         $appsRow    The row of "My apps" before lowering.
	 * @param array<int, WidgetPlacement> $moved      The tiles that moved.
	 *
	 * @return void
	 */
	private function removeEmptyWorkingTogether(array $placements, int $appsRow, array $moved): void {
		$headings = [];
		$under    = 0;
		$rest     = array_filter($placements, static fn (WidgetPlacement $placement): bool => in_array($placement, $moved, true) === false);
		foreach ($rest as $placement) {
			$heading = $placement->getWidgetId() === 'section-heading'
				&& Layout::grid(placement: $placement)[0] === Layout::RIGHT_HALF
				&& Layout::grid(placement: $placement)[2] === Layout::RIGHT_HALF;
			if ($heading === true) {
				$headings[] = $placement;
				continue;
			}

			[$column, $top] = Layout::grid(placement: $placement);
			$under         += (int) ($column >= Layout::RIGHT_HALF && $top > $appsRow);
		}

		if ($under === 0) {
			array_map(fn (WidgetPlacement $heading) => $this->placements->delete(entity: $heading), $headings);
		}
	}//end removeEmptyWorkingTogether()
}//end class

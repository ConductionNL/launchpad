<?php
/**
 * ShowWelcomeBannerOnStartPage
 *
 * Repair step: a start page that still carries the seeded greeting header
 * gets the welcome banner, with the brand tiles beside it in the same row
 * (REQ-DWB-008).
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
use OCA\LaunchPad\Service\MyAppsTiles;
use OCA\LaunchPad\Service\StartPageTopLayout;
use OCA\LaunchPad\Service\StartPageWidgetSeeds;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Turn the seeded greeting header of every start page into the welcome
 * banner. Only what is still exactly as seeded moves: a header, tile or
 * heading someone changed or moved is kept as it is. Idempotent: a banner
 * header no longer matches the old seed.
 *
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 */
class ShowWelcomeBannerOnStartPage implements IRepairStep {
	/**
	 * The content keys of the greeting header the start page was seeded with.
	 *
	 * @var array<int, string>
	 */
	private const OLD_HEADER_KEYS = ['greeting', 'greetingLine', 'showDate', 'showWeek', 'title'];

	/**
	 * The brand tiles of the default bundle, as their titles.
	 *
	 * @var array<int, string>
	 */
	private const BRAND_TITLES = ['Conduction', 'Sendent', 'Nextcloud'];

	/**
	 * The row the brand tiles were seeded on, under "Working together".
	 *
	 * @var int
	 */
	private const OLD_TILE_ROW = 20;

	/**
	 * The first column of the "Working together" heading and its tiles.
	 *
	 * @var int
	 */
	private const OLD_TILE_COLUMN = 6;

	/**
	 * Constructor.
	 *
	 * @param WidgetPlacementMapper $placements The widget placements.
	 * @param DashboardMapper       $dashboards The dashboards.
	 * @param LoggerInterface       $logger     PSR-3 logger.
	 */
	public function __construct(
		private readonly WidgetPlacementMapper $placements,
		private readonly DashboardMapper $dashboards,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Return the human-readable name of this repair step.
	 *
	 * @return string The step name.
	 *
	 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
	 */
	#[\Override]
	public function getName(): string {
		return 'Show the welcome banner on the start page';
	}//end getName()

	/**
	 * Run the step. A failure is a warning, never a failed upgrade.
	 *
	 * @param IOutput $output Migration output stream.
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
				$changed += $this->repair(header: $header);
			}
		} catch (Throwable $e) {
			$this->logger->warning(message: '[ShowWelcomeBannerOnStartPage] could not show the welcome banner: ' . $e->getMessage());
			$output->warning(message: 'The start page did not get the welcome banner: ' . $e->getMessage());
			return;
		}

		$output->info(message: sprintf('%d start page(s) got the welcome banner.', $changed));
	}//end run()

	/**
	 * Give one start page the banner when its header is the seeded greeting;
	 * 1 when it did, else 0.
	 *
	 * @param WidgetPlacement $header A header placement.
	 *
	 * @return int
	 */
	private function repair(WidgetPlacement $header): int {
		if ($this->isSeededGreeting(header: $header) === false
			|| $this->dashboards->find(id: (int) $header->getDashboardId())->getSlug() !== StartPageWidgetSeeds::SLUG
		) {
			return 0;
		}

		$now     = (new DateTime())->format(format: 'Y-m-d H:i:s');
		$content = $header->getContentArray();
		unset($content['greetingLine']);
		$content['banner'] = true;
		$header->setContentArray(content: $content);
		$header->setGridWidth(StartPageTopLayout::LEGACY_BANNER_WIDTH);
		$header->setUpdatedAt($now);
		$this->placements->update(entity: $header);

		$this->moveBrandTiles(dashboardId: (int) $header->getDashboardId(), now: $now);

		return 1;
	}//end repair()

	/**
	 * Whether a header is the greeting the start page was seeded with: on the
	 * first row, ten columns wide, with exactly the seeded switches.
	 *
	 * @param WidgetPlacement $header The header.
	 *
	 * @return bool
	 */
	private function isSeededGreeting(WidgetPlacement $header): bool {
		$content = $header->getContentArray();
		$keys    = array_keys($content);
		sort($keys);

		return [$header->getGridX(), $header->getGridY(), $header->getGridWidth(), $header->getGridHeight()] === [0, 0, 10, 2]
			&& $keys === self::OLD_HEADER_KEYS
			&& $content['greeting'] === true
			&& $content['greetingLine'] === true
			&& $content['showDate'] === true
			&& $content['showWeek'] === true;
	}//end isSeededGreeting()

	/**
	 * Move the brand tiles still on their seeded row beside the banner, and
	 * remove the "Working together" heading once nothing stands under it.
	 *
	 * @param int    $dashboardId The start page.
	 * @param string $now         The time stamp.
	 *
	 * @return void
	 */
	private function moveBrandTiles(int $dashboardId, string $now): void {
		$placements = $this->placements->findByDashboardId(dashboardId: $dashboardId);
		$column     = StartPageTopLayout::LEGACY_BANNER_WIDTH;
		$left       = 0;
		foreach ($placements as $placement) {
			if ($this->isUnderWorkingTogether(placement: $placement) === false) {
				continue;
			}

			if ($this->isBrandTile(placement: $placement) === false
				|| $column >= StartPageTopLayout::LEGACY_BANNER_WIDTH + StartPageWidgetSeeds::BRAND_TILE_COUNT
			) {
				$left++;
				continue;
			}

			$placement->setGridX($column);
			$placement->setGridY(0);
			$placement->setUpdatedAt($now);
			$this->placements->update(entity: $placement);
			$column++;
		}

		if ($left === 0) {
			$this->removeWorkingTogetherHeading(placements: $placements);
		}
	}//end moveBrandTiles()

	/**
	 * Remove the seeded "Working together" heading, which has nothing under it.
	 *
	 * @param array<int, WidgetPlacement> $placements The start page's placements.
	 *
	 * @return void
	 */
	private function removeWorkingTogetherHeading(array $placements): void {
		foreach ($placements as $placement) {
			if ($placement->getWidgetId() === 'section-heading'
				&& [$placement->getGridX(), $placement->getGridY(), $placement->getGridWidth()] === [self::OLD_TILE_COLUMN, self::OLD_TILE_ROW - 1, 6]
			) {
				$this->placements->delete(entity: $placement);
			}
		}
	}//end removeWorkingTogetherHeading()

	/**
	 * Whether a placement is one of the default bundle's brand tiles at the
	 * square single-cell size: an older two-wide tile moved one column over
	 * would cover its neighbour, so ArrangeStartPageTop places it instead.
	 *
	 * @param WidgetPlacement $placement The placement.
	 *
	 * @return bool
	 */
	private function isBrandTile(WidgetPlacement $placement): bool {
		return $placement->getWidgetId() === 'tile'
			&& in_array($placement->getTileTitle(), self::BRAND_TITLES, true) === true
			&& [(int) $placement->getGridWidth(), (int) $placement->getGridHeight()] === [MyAppsTiles::TILE_WIDTH, MyAppsTiles::TILE_HEIGHT];
	}//end isBrandTile()

	/**
	 * Whether a placement stands on the seeded tile row under "Working together".
	 *
	 * @param WidgetPlacement $placement The placement.
	 *
	 * @return bool
	 */
	private function isUnderWorkingTogether(WidgetPlacement $placement): bool {
		return $placement->getGridY() === self::OLD_TILE_ROW && $placement->getGridX() >= self::OLD_TILE_COLUMN;
	}//end isUnderWorkingTogether()
}//end class

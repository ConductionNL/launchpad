<?php
/**
 * HideCalendarTitleOnStartPage
 *
 * Repair step: the start page's seeded "Calendar today" card stops showing
 * the widget's own Calendar title under its card header (#3441).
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
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Set `showTitle: false` on every start page calendar that never chose it.
 * A calendar whose author set `showTitle` either way is kept. Idempotent:
 * once set, the key is there.
 *
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 */
class HideCalendarTitleOnStartPage implements IRepairStep {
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
		return 'Show one Calendar title on the start page';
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
			foreach ($this->placements->findByWidgetId(widgetId: 'calendar') as $calendar) {
				$changed += $this->repair(calendar: $calendar);
			}
		} catch (Throwable $e) {
			$this->logger->warning(message: '[HideCalendarTitleOnStartPage] could not hide the calendar title: ' . $e->getMessage());
			$output->warning(message: 'The start page calendar keeps its second title: ' . $e->getMessage());
			return;
		}

		$output->info(message: sprintf('%d start page calendar(s) show one title.', $changed));
	}//end run()

	/**
	 * Hide the widget's own title of one start page calendar; 1 when it did, else 0.
	 *
	 * @param WidgetPlacement $calendar A calendar placement.
	 *
	 * @return int
	 */
	private function repair(WidgetPlacement $calendar): int {
		$content = $calendar->getContentArray();
		if (array_key_exists('showTitle', $content) === true
			|| $this->dashboards->find(id: (int) $calendar->getDashboardId())->getSlug() !== StartPageWidgetSeeds::SLUG
		) {
			return 0;
		}

		$content['showTitle'] = false;
		$calendar->setContentArray(content: $content);
		$calendar->setUpdatedAt((new DateTime())->format(format: 'Y-m-d H:i:s'));
		$this->placements->update(entity: $calendar);

		return 1;
	}//end repair()
}//end class

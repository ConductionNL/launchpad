<?php

/**
 * UnpackMyAppsWell Repair Step
 *
 * The start page and the starter set seeded "My apps" as a well that lists
 * each viewer's apps. Board LpVandaag draws it as one row of square App or
 * link tiles, each its own widget. This step turns every seeded "My apps" well
 * into those tiles at the well's place: the well's own row becomes the first
 * tile, so its id stays, and every widget a person added to the well becomes
 * a widget of its own after the app tiles. Nothing is deleted.
 *
 * @category Repair
 * @package  OCA\LaunchPad\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Repair;

use DateTime;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\MyAppsTiles;
use OCP\App\IAppManager;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Unpack seeded "My apps" wells into single App or link tile widgets.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) MyAppsTiles is a stateless helper of pure functions.
 *
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 */
class UnpackMyAppsWell implements IRepairStep {
	/**
	 * Constructor.
	 *
	 * @param WidgetPlacementMapper $placements The widget placements.
	 * @param IAppManager           $apps       Whether an app is enabled.
	 * @param LoggerInterface       $logger     PSR-3 logger.
	 */
	public function __construct(
		private readonly WidgetPlacementMapper $placements,
		private readonly IAppManager $apps,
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
		return 'Show the seeded My apps well as single app tiles';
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
		$unpacked = 0;
		try {
			foreach ($this->placements->findByWidgetId(widgetId: 'container') as $well) {
				$unpacked += $this->unpack(well: $well);
			}
		} catch (Throwable $e) {
			$this->logger->warning(message: '[UnpackMyAppsWell] could not unpack the My apps wells: ' . $e->getMessage());
			$output->warning(message: 'The My apps wells were not unpacked: ' . $e->getMessage());
			return;
		}

		$output->info(message: sprintf('%d My apps well(s) became single app tiles.', $unpacked));
	}//end run()

	/**
	 * Unpack one well when it is a seeded "My apps" well; 1 when it was, else 0.
	 *
	 * @param WidgetPlacement $well The well.
	 *
	 * @return int
	 */
	private function unpack(WidgetPlacement $well): int {
		if (MyAppsTiles::isSeededWell(widgetId: $well->getWidgetId(), content: $well->getContentArray()) === false) {
			return 0;
		}

		$widgets = MyAppsTiles::unpack(
			content: $well->getContentArray(),
			grid: [$well->getGridX(), $well->getGridY(), $well->getGridWidth()],
			isEnabled: fn (string $appId): bool => $this->apps->isEnabledForAnyone(appId: $appId)
		);

		$now   = (new DateTime())->format(format: 'Y-m-d H:i:s');
		$first = array_shift($widgets);
		if ($first === null) {
			// A well with nothing to show stays an empty well rather than vanish.
			return 0;
		}

		$this->placements->update(entity: $this->apply(placement: $well, widget: $first, now: $now));
		foreach ($widgets as $widget) {
			$placement = new WidgetPlacement();
			$placement->setDashboardId($well->getDashboardId());
			$placement->setSortOrder($well->getSortOrder());
			$placement->setIsVisible($well->getIsVisible());
			$placement->setCreatedAt($now);
			$this->placements->insert(entity: $this->apply(placement: $placement, widget: $widget, now: $now));
		}

		return 1;
	}//end unpack()

	/**
	 * Give a placement one unpacked widget's type, place, size and content.
	 *
	 * @param WidgetPlacement      $placement The placement.
	 * @param array<string, mixed> $widget    The widget.
	 * @param string               $now       The time stamp.
	 *
	 * @return WidgetPlacement The placement.
	 */
	private function apply(WidgetPlacement $placement, array $widget, string $now): WidgetPlacement {
		$placement->setWidgetId($widget['widgetId']);
		$placement->setGridX($widget['gridX']);
		$placement->setGridY($widget['gridY']);
		$placement->setGridWidth($widget['gridWidth']);
		$placement->setGridHeight($widget['gridHeight']);
		$placement->setShowTitle((int) ($widget['widgetId'] !== 'tile'));
		$placement->setContentArray(content: $widget['content']);
		$placement->setUpdatedAt($now);

		return $placement;
	}//end apply()
}//end class

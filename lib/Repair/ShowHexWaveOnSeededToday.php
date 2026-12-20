<?php
/**
 * ShowHexWaveOnSeededToday
 *
 * Repair step: the today-first banner of a board seeded from the
 * conduction-boards seed (board conduction/LpToday) before the seed set
 * `hexWave` gets the heartbeat hex wave with the seed's emblem.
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
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Switch the hex wave on for the seeded Vandaag banner. Only a placement
 * without a `hexWave` key changes: an explicit `hexWave: false` stays false.
 * Idempotent, since the second run finds the key.
 *
 * @spec openspec/changes/today-first-hex-wave/specs/today-first-widget/spec.md#requirement-the-welcome-banner-may-draw-the-heartbeat-hex-grid
 */
class ShowHexWaveOnSeededToday implements IRepairStep {
	/**
	 * The slug the conduction-boards seed gives board conduction/LpToday.
	 *
	 * @var string
	 */
	public const SEED_SLUG = 'demo-vandaag';

	/**
	 * The emblem the seed draws in the origin cell.
	 *
	 * @var string
	 */
	public const SEED_EMBLEM = '/apps/launchpad/img/conduction-logo-white.svg';

	/**
	 * The seed's summary sentence: marks a banner seeded from it when the
	 * board was installed from the template, whose slug is empty.
	 *
	 * @var string
	 */
	private const SEED_SUMMARY = 'Je hebt {tasks} en {tickets}.';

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
	 * @spec openspec/changes/today-first-hex-wave/specs/today-first-widget/spec.md#requirement-the-welcome-banner-may-draw-the-heartbeat-hex-grid
	 */
	#[\Override]
	public function getName(): string {
		return 'Show the hex wave on the seeded Today banner';
	}//end getName()

	/**
	 * Run the step. A failure is a warning, never a failed upgrade.
	 *
	 * @param IOutput $output Migration output stream.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/today-first-hex-wave/specs/today-first-widget/spec.md#requirement-the-welcome-banner-may-draw-the-heartbeat-hex-grid
	 */
	#[\Override]
	public function run(IOutput $output): void {
		$changed = 0;
		try {
			foreach ($this->placements->findByWidgetId(widgetId: 'today-first') as $placement) {
				$changed += $this->repair(placement: $placement);
			}
		} catch (Throwable $e) {
			$this->logger->warning(message: '[ShowHexWaveOnSeededToday] could not set the hex wave: ' . $e->getMessage());
			$output->warning(message: 'The Today banner did not get the hex wave: ' . $e->getMessage());
			return;
		}

		$this->logger->info(message: '[ShowHexWaveOnSeededToday] hex wave set on ' . $changed . ' banner(s)');
		$output->info(message: sprintf('%d Today banner(s) got the hex wave.', $changed));
	}//end run()

	/**
	 * Set the hex wave on one banner seeded without it; 1 when it did, else 0.
	 *
	 * @param WidgetPlacement $placement A today-first placement.
	 *
	 * @return int
	 */
	private function repair(WidgetPlacement $placement): int {
		$content = $placement->getContentArray();
		if (array_key_exists('hexWave', $content) === true || $this->isSeeded(placement: $placement, content: $content) === false) {
			return 0;
		}

		$content['hexWave'] = true;
		if (array_key_exists('hexWaveEmblem', $content) === false) {
			$content['hexWaveEmblem'] = self::SEED_EMBLEM;
		}

		$placement->setContentArray(content: $content);
		$placement->setUpdatedAt((new DateTime())->format(format: 'Y-m-d H:i:s'));
		$this->placements->update(entity: $placement);

		return 1;
	}//end repair()

	/**
	 * Whether the banner belongs to a board seeded from conduction-boards:
	 * its dashboard has the seed's slug, or its content is the seed's.
	 *
	 * @param WidgetPlacement      $placement The placement.
	 * @param array<string, mixed> $content   Its content.
	 *
	 * @return bool
	 */
	private function isSeeded(WidgetPlacement $placement, array $content): bool {
		if (($content['summary']['text'] ?? null) === self::SEED_SUMMARY && ($content['dateLineWeek'] ?? null) === true) {
			return true;
		}

		return $this->dashboards->find(id: (int) $placement->getDashboardId())->getSlug() === self::SEED_SLUG;
	}//end isSeeded()
}//end class

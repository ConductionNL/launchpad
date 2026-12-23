<?php
/**
 * CountOpenTicketsInSeededTodaySummary
 *
 * Repair step: the today-first banner of a board seeded from the conduction
 * template or seed (board conduction/LpToday) counted tickets with another
 * filter than the Klanttickets figure next to it, so the banner said 0 while
 * the figure said 1. The banner's ticket count now reads the figure's
 * statuses and says so.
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
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Give the seeded banner's ticket count the statuses of the Klanttickets
 * figure. Only the shipped shape changes: a pipelinq ticket count on `@me`
 * whose statuses are exactly `new` and `in_progress`. Its words change only
 * when they are the shipped ones (Dutch or English). Idempotent, since the
 * second run no longer finds the old statuses.
 *
 * @spec openspec/changes/widget-subscriptions/specs/widget-subscriptions/spec.md#requirement-the-banner-and-a-figure-beside-it-count-the-same-tickets
 */
class CountOpenTicketsInSeededTodaySummary implements IRepairStep {
	/**
	 * The statuses the shipped count read.
	 *
	 * @var list<string>
	 */
	private const OLD_STATUSES = ['new', 'in_progress'];

	/**
	 * The statuses of the Klanttickets figure.
	 *
	 * @var list<string>
	 */
	public const OPEN_STATUSES = ['new', 'in_progress', 'awaiting_customer'];

	/**
	 * The shipped words of the count and what they become.
	 *
	 * @var array<string, string>
	 */
	public const WORDS = [
		'{n} klantticket dat op jou wacht'      => '{n} open klantticket op jouw naam',
		'{n} klanttickets die op jou wachten'   => '{n} open klanttickets op jouw naam',
		'{n} customer ticket waiting on you'    => '{n} open customer ticket assigned to you',
		'{n} customer tickets waiting on you'   => '{n} open customer tickets assigned to you',
	];

	/**
	 * Constructor.
	 *
	 * @param WidgetPlacementMapper $placements The widget placements.
	 * @param LoggerInterface       $logger     PSR-3 logger.
	 */
	public function __construct(
		private readonly WidgetPlacementMapper $placements,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Return the human-readable name of this repair step.
	 *
	 * @return string The step name.
	 *
	 * @spec openspec/changes/widget-subscriptions/specs/widget-subscriptions/spec.md#requirement-the-banner-and-a-figure-beside-it-count-the-same-tickets
	 */
	#[\Override]
	public function getName(): string {
		return 'Count the open tickets in the seeded Today banner';
	}//end getName()

	/**
	 * Run the step. A failure is a warning, never a failed upgrade.
	 *
	 * @param IOutput $output Migration output stream.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/widget-subscriptions/specs/widget-subscriptions/spec.md#requirement-the-banner-and-a-figure-beside-it-count-the-same-tickets
	 */
	#[\Override]
	public function run(IOutput $output): void {
		$changed = 0;
		try {
			foreach ($this->placements->findByWidgetId(widgetId: 'today-first') as $placement) {
				$changed += $this->repair(placement: $placement);
			}
		} catch (Throwable $e) {
			$this->logger->warning(message: '[CountOpenTicketsInSeededTodaySummary] could not repair: '.$e->getMessage());
			$output->warning(message: 'The Today banner ticket count was not repaired: '.$e->getMessage());
			return;
		}

		$this->logger->info(message: '[CountOpenTicketsInSeededTodaySummary] repaired '.$changed.' banner(s)');
		$output->info(message: sprintf('%d Today banner(s) count the open tickets.', $changed));
	}//end run()

	/**
	 * Repair one banner; 1 when it changed, else 0.
	 *
	 * @param WidgetPlacement $placement A today-first placement.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/widget-subscriptions/specs/widget-subscriptions/spec.md#requirement-the-banner-and-a-figure-beside-it-count-the-same-tickets
	 */
	private function repair(WidgetPlacement $placement): int {
		$content = $placement->getContentArray();
		$counts  = $content['summary']['counts'] ?? null;
		if (is_array($counts) === false) {
			return 0;
		}

		$repaired = array_map(fn ($count) => $this->repairCount(count: $count), $counts);
		if ($repaired === $counts) {
			return 0;
		}

		$content['summary']['counts'] = $repaired;
		$this->save(placement: $placement, content: $content);

		return 1;
	}//end repair()

	/**
	 * Store a banner's repaired content.
	 *
	 * @param WidgetPlacement $placement The placement.
	 * @param array           $content   Its repaired content.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/widget-subscriptions/specs/widget-subscriptions/spec.md#requirement-the-banner-and-a-figure-beside-it-count-the-same-tickets
	 */
	private function save(WidgetPlacement $placement, array $content): void {
		$placement->setContentArray(content: $content);
		$placement->setUpdatedAt((new DateTime())->format(format: 'Y-m-d H:i:s'));
		$this->placements->update(entity: $placement);
	}//end save()

	/**
	 * One summary count with the open statuses and their words, when it is the
	 * shipped ticket count; any other count unchanged.
	 *
	 * @param mixed $count A summary count.
	 *
	 * @return mixed
	 *
	 * @spec openspec/changes/widget-subscriptions/specs/widget-subscriptions/spec.md#requirement-the-banner-and-a-figure-beside-it-count-the-same-tickets
	 */
	private function repairCount(mixed $count): mixed {
		if ($this->isShippedTicketCount(count: $count) === false) {
			return $count;
		}

		$count['filter']['status'] = self::OPEN_STATUSES;
		foreach (['one', 'other'] as $form) {
			$words = $count[$form] ?? null;
			if (is_string($words) === true && isset(self::WORDS[$words]) === true) {
				$count[$form] = self::WORDS[$words];
			}
		}

		return $count;
	}//end repairCount()

	/**
	 * Whether a summary count is the shipped ticket count: pipelinq tickets on
	 * `@me` with exactly the old statuses.
	 *
	 * @param mixed $count A summary count.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/widget-subscriptions/specs/widget-subscriptions/spec.md#requirement-the-banner-and-a-figure-beside-it-count-the-same-tickets
	 */
	private function isShippedTicketCount(mixed $count): bool {
		return is_array($count) === true
			&& ($count['register'] ?? null) === 'pipelinq'
			&& ($count['schema'] ?? null) === 'ticket'
			&& ($count['filter']['assignee'] ?? null) === '@me'
			&& ($count['filter']['status'] ?? null) === self::OLD_STATUSES;
	}//end isShippedTicketCount()
}//end class

<?php
/**
 * RepairSeededEnvironmentsKpi
 *
 * Repair step: on a board seeded from the conduction-boards seed (or
 * installed from the conduction template), the Omgevingen KPI card reads
 * Stackiq's `clientEnvironment` schema and counts failed workplace checks,
 * the old "Omgevingen met storing" table goes, and an Issues card still
 * counting environment checks counts open issues again.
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
 * Only a placement that still holds what an earlier seed or template shipped
 * changes: a card or table a user edited is left alone. Idempotent, since a
 * repaired placement no longer matches the shipped earlier shape.
 *
 * @spec openspec/changes/conduction-dashboard-seed/specs/demo-seed/spec.md#requirement-the-omgevingen-card-counts-stackiq-environments-and-their-outages
 */
class RepairSeededEnvironmentsKpi implements IRepairStep {
	/**
	 * The slug the conduction-boards seed gives board conduction/LpToday.
	 *
	 * @var string
	 */
	public const SEED_SLUG = 'demo-vandaag';

	/**
	 * The seed's summary sentence: marks a board installed from the template,
	 * whose slug is empty.
	 *
	 * @var string
	 */
	private const SEED_SUMMARY = 'Je hebt {tasks} en {tickets}.';

	/**
	 * The fault count earlier seeds shipped: every warning or failed check.
	 *
	 * @var array<string, mixed>
	 */
	public const OLD_CAPTION_SOURCE = [
		'register' => 'stackiq',
		'schema'   => 'environmentCheck',
		'metric'   => 'count',
		'filter'   => ['state' => ['failed', 'warning']],
	];

	/**
	 * The fault count now: environments whose workplace check failed
	 * (Stackiq keeps one current check per environment and service).
	 *
	 * @var array<string, mixed>
	 */
	public const CAPTION_SOURCE = [
		'register' => 'stackiq',
		'schema'   => 'environmentCheck',
		'metric'   => 'count',
		'filter'   => [
			'service' => ['workplace'],
			'state'   => ['failed'],
		],
	];

	/**
	 * The filter of the "Omgevingen met storing" table seeds 6 to 9 shipped.
	 *
	 * @var array<string, mixed>
	 */
	public const OLD_TABLE_FILTER = ['state' => ['failed', 'warning'], '_order[checkedAt]' => 'desc'];

	/**
	 * The caption seeds 9 and earlier shipped on the Issues card, which then
	 * counted environment checks.
	 *
	 * @var string
	 */
	public const OLD_ISSUES_CAPTION = 'checks met een storing';

	/**
	 * The Issues card as the seed ships it now.
	 *
	 * @var array<string, mixed>
	 */
	public const ISSUES_SOURCE = [
		'register' => 'dossiq',
		'schema'   => 'case',
		'metric'   => 'count',
		'filter'   => ['caseTypeIdentifier' => 'conduction-issue', 'isFinalStatus' => false, 'isDraft' => false],
	];

	/**
	 * Where the Issues card links to now.
	 *
	 * @var string
	 */
	public const ISSUES_LINK = '/index.php/apps/dossiq/cases?caseTypeIdentifier=conduction-issue&isFinalStatus=false&isDraft=false';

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
	 * @spec openspec/changes/conduction-dashboard-seed/specs/demo-seed/spec.md#requirement-the-omgevingen-card-counts-stackiq-environments-and-their-outages
	 */
	#[\Override]
	public function getName(): string {
		return 'Point the seeded Omgevingen card at Stackiq environments';
	}//end getName()

	/**
	 * Run the step. A failure is a warning, never a failed upgrade.
	 *
	 * @param IOutput $output Migration output stream.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/conduction-dashboard-seed/specs/demo-seed/spec.md#requirement-the-omgevingen-card-counts-stackiq-environments-and-their-outages
	 */
	#[\Override]
	public function run(IOutput $output): void {
		$changed = 0;
		try {
			foreach ($this->seededDashboardIds() as $dashboardId) {
				foreach ($this->placements->findByDashboardId(dashboardId: $dashboardId) as $placement) {
					$changed += $this->repair(placement: $placement);
				}
			}
		} catch (Throwable $e) {
			$this->logger->warning(message: '[RepairSeededEnvironmentsKpi] could not repair: ' . $e->getMessage());
			$output->warning(message: 'The seeded Omgevingen card was not repaired: ' . $e->getMessage());
			return;
		}

		$this->logger->info(message: '[RepairSeededEnvironmentsKpi] repaired ' . $changed . ' placement(s)');
		$output->info(message: sprintf('%d seeded Today placement(s) repaired.', $changed));
	}//end run()

	/**
	 * The dashboards seeded from conduction-boards: those whose today-first
	 * banner carries the seed's summary, or whose slug is the seed's.
	 *
	 * @return list<int>
	 */
	private function seededDashboardIds(): array {
		$ids = [];
		foreach ($this->placements->findByWidgetId(widgetId: 'today-first') as $banner) {
			$dashboardId = (int) $banner->getDashboardId();
			if (isset($ids[$dashboardId]) === true) {
				continue;
			}

			$summary = self::text(value: ($banner->getContentArray()['summary']['text'] ?? null));
			if ($summary === self::SEED_SUMMARY || $this->dashboards->find(id: $dashboardId)->getSlug() === self::SEED_SLUG) {
				$ids[$dashboardId] = true;
			}
		}

		return array_keys($ids);
	}//end seededDashboardIds()

	/**
	 * Repair one placement; 1 when it changed, else 0.
	 *
	 * @param WidgetPlacement $placement A placement on a seeded board.
	 *
	 * @return int
	 */
	private function repair(WidgetPlacement $placement): int {
		$content = $placement->getContentArray();
		if ($placement->getWidgetId() === 'object-list') {
			if (($content['register'] ?? null) === 'stackiq'
				&& ($content['schema'] ?? null) === 'environmentCheck'
				&& self::same(left: ($content['filter'] ?? null), right: self::OLD_TABLE_FILTER) === true
			) {
				$this->placements->delete(entity: $placement);
				return 1;
			}

			return 0;
		}

		if ($placement->getWidgetId() !== 'stat') {
			return 0;
		}

		$repaired = self::repairStat(content: $content);
		if ($repaired === $content) {
			return 0;
		}

		$placement->setContentArray(content: $repaired);
		$placement->setUpdatedAt((new DateTime())->format(format: 'Y-m-d H:i:s'));
		$this->placements->update(entity: $placement);

		return 1;
	}//end repair()

	/**
	 * The stat content with a stale shipped source replaced.
	 *
	 * @param array<string, mixed> $content The stat's content.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/conduction-dashboard-seed/specs/demo-seed/spec.md#requirement-the-omgevingen-card-counts-stackiq-environments-and-their-outages
	 */
	public static function repairStat(array $content): array {
		$source = ($content['source'] ?? null);
		if (is_array($source) === false || ($source['register'] ?? null) !== 'stackiq') {
			return $content;
		}

		// Stackiq has no schema `environment`: its environments are `clientEnvironment`.
		if (($source['schema'] ?? null) === 'environment') {
			$content['source']['schema'] = 'clientEnvironment';
			if (self::same(left: ($content['captionSource'] ?? null), right: self::OLD_CAPTION_SOURCE) === true) {
				$content['captionSource'] = self::CAPTION_SOURCE;
			}

			return $content;
		}

		// Seed 9's Issues card counted environment checks; it counts open issues since seed 10.
		if (($source['schema'] ?? null) === 'environmentCheck'
			&& self::text(value: ($content['label'] ?? null)) === 'Issues'
			&& self::text(value: ($content['caption'] ?? null)) === self::OLD_ISSUES_CAPTION
		) {
			$content['source']  = self::ISSUES_SOURCE;
			$content['link']    = self::ISSUES_LINK;
			$content['caption'] = self::withText(value: $content['caption'], text: 'open issues');
		}

		return $content;
	}//end repairStat()

	/**
	 * Whether a value is the given array, key order aside.
	 *
	 * @param mixed                $left  The stored value.
	 * @param array<string, mixed> $right The shipped value.
	 *
	 * @return bool
	 */
	private static function same(mixed $left, array $right): bool {
		return is_array($left) === true && self::sorted(value: $left) === self::sorted(value: $right);
	}//end same()

	/**
	 * An array with its string keys sorted, at every level.
	 *
	 * @param array<mixed> $value The array.
	 *
	 * @return array<mixed>
	 */
	private static function sorted(array $value): array {
		foreach ($value as $key => $item) {
			if (is_array($item) === true) {
				$value[$key] = self::sorted(value: $item);
			}
		}

		ksort($value);
		return $value;
	}//end sorted()

	/**
	 * The Dutch text of a text value: the string, or the `nl` entry of a language map.
	 *
	 * @param mixed $value A text or a language map.
	 *
	 * @return string|null
	 */
	private static function text(mixed $value): ?string {
		if (is_string($value) === true) {
			return $value;
		}

		if (is_array($value) === true && is_string($value['nl'] ?? null) === true) {
			return $value['nl'];
		}

		return null;
	}//end text()

	/**
	 * A text value set to one text, in the shape it had: a string stays a
	 * string, every language of a language map gets the text.
	 *
	 * @param mixed  $value The old text or language map.
	 * @param string $text  The new text.
	 *
	 * @return string|array<string, string>
	 */
	private static function withText(mixed $value, string $text): string|array {
		if (is_array($value) === false) {
			return $text;
		}

		return array_map(static fn (mixed $old): string => $text, $value);
	}//end withText()
}//end class

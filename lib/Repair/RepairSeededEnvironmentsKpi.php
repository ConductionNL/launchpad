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
	 * Constructor. The step reports through the migration output only.
	 *
	 * @param DashboardMapper       $dashboards The dashboards, for the seed's slug.
	 * @param WidgetPlacementMapper $placements The widget placements it repairs.
	 */
	public function __construct(
		private readonly DashboardMapper $dashboards,
		private readonly WidgetPlacementMapper $placements,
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
		try {
			$changed = $this->repairAll();
		} catch (Throwable $e) {
			$output->warning(message: 'The seeded Omgevingen card was not repaired: ' . $e->getMessage());
			return;
		}

		$output->info(message: sprintf('%d seeded Today placement(s) repaired.', $changed));
	}//end run()

	/**
	 * Repair every placement on the seeded boards.
	 *
	 * @return int How many placements changed.
	 */
	private function repairAll(): int {
		$changed = 0;
		foreach ($this->seededDashboardIds() as $dashboardId) {
			foreach ($this->placements->findByDashboardId(dashboardId: $dashboardId) as $placement) {
				$changed += match ($placement->getWidgetId()) {
					'object-list' => $this->dropStoringTable(placement: $placement),
					'stat' => $this->repairCard(placement: $placement),
					default => 0,
				};
			}
		}

		return $changed;
	}//end repairAll()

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
	 * Delete the "Omgevingen met storing" table seeds 6 to 9 shipped; 1 when it did, else 0.
	 *
	 * @param WidgetPlacement $placement An object-list on a seeded board.
	 *
	 * @return int
	 */
	private function dropStoringTable(WidgetPlacement $placement): int {
		$content = $placement->getContentArray();
		$shipped = ($content['register'] ?? null) === 'stackiq' && ($content['schema'] ?? null) === 'environmentCheck';
		if ($shipped === false || self::same(left: ($content['filter'] ?? null), right: self::OLD_TABLE_FILTER) === false) {
			return 0;
		}

		$this->placements->delete(entity: $placement);
		return 1;
	}//end dropStoringTable()

	/**
	 * Repair one stat card; 1 when it changed, else 0.
	 *
	 * @param WidgetPlacement $placement A stat on a seeded board.
	 *
	 * @return int
	 */
	private function repairCard(WidgetPlacement $placement): int {
		$content  = $placement->getContentArray();
		$repaired = self::repairStat(content: $content);
		if ($repaired === $content) {
			return 0;
		}

		$placement->setContentArray(content: $repaired);
		$placement->setUpdatedAt((new DateTime())->format(format: 'Y-m-d H:i:s'));
		$this->placements->update(entity: $placement);

		return 1;
	}//end repairCard()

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
		if (($content['source']['register'] ?? null) !== 'stackiq') {
			return $content;
		}

		return match ($content['source']['schema'] ?? null) {
			'environment' => self::environmentsCard(content: $content),
			'environmentCheck' => self::issuesCard(content: $content),
			default => $content,
		};
	}//end repairStat()

	/**
	 * Stackiq has no schema `environment`: its environments are `clientEnvironment`,
	 * and the shipped fault count becomes the failed workplace checks.
	 *
	 * @param array<string, mixed> $content A card on stackiq/environment.
	 *
	 * @return array<string, mixed>
	 */
	private static function environmentsCard(array $content): array {
		$content['source']['schema'] = 'clientEnvironment';
		if (self::same(left: ($content['captionSource'] ?? null), right: self::OLD_CAPTION_SOURCE) === true) {
			$content['captionSource'] = self::CAPTION_SOURCE;
		}

		return $content;
	}//end environmentsCard()

	/**
	 * Seed 9's Issues card counted environment checks; it counts open issues since seed 10.
	 *
	 * @param array<string, mixed> $content A card on stackiq/environmentCheck.
	 *
	 * @return array<string, mixed>
	 */
	private static function issuesCard(array $content): array {
		$stale = self::text(value: ($content['label'] ?? null)) === 'Issues'
			&& self::text(value: ($content['caption'] ?? null)) === self::OLD_ISSUES_CAPTION;
		if ($stale === false) {
			return $content;
		}

		$content['source']  = self::ISSUES_SOURCE;
		$content['link']    = self::ISSUES_LINK;
		$content['caption'] = self::withText(value: $content['caption'], text: 'open issues');

		return $content;
	}//end issuesCard()

	/**
	 * Whether a stored value is the shipped array: the same keys, key order aside, each
	 * with the identical value. Every map nested in a shipped value has one key, so one level is enough.
	 *
	 * @param mixed                $left  The stored value.
	 * @param array<string, mixed> $right The shipped value.
	 *
	 * @return bool
	 */
	private static function same(mixed $left, array $right): bool {
		// The function array_replace keeps the shipped key order, so a stored value with the same keys
		// and identical values replaces it into exactly the shipped array.
		return is_array($left) === true && count($left) === count($right) && array_replace($right, $left) === $right;
	}//end same()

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

		return array_fill_keys(keys: array_keys($value), value: $text);
	}//end withText()
}//end class

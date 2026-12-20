<?php
/**
 * MoveSeededViewAllLinksToFooter
 *
 * Repair step: boards seeded from the conduction-boards seed (or installed
 * from the conduction template) before the widget chrome stored their
 * view-all links ("Alle taken", "Agenda", "Alle tickets", "Alle berichten")
 * with an explicit `placement: header`, so on an upgraded instance the link
 * draws at the top of the card and covers its actions menu. The step drops
 * that placement, so the link sits centred in the card's footer as the
 * template ships it now.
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
use Throwable;

/**
 * Only a header link that still holds what an earlier seed or template shipped
 * moves: the same widget type, link and label (Dutch or English) with
 * `placement: header`. A header link a user set on purpose, with another link
 * or label, stays where it is. Idempotent, since a moved link no longer
 * carries `placement: header`.
 *
 * @spec openspec/changes/conduction-dashboard-seed/specs/demo-seed/spec.md#requirement-a-seeded-cards-view-all-link-sits-in-its-footer
 */
class MoveSeededViewAllLinksToFooter implements IRepairStep {
	/**
	 * The view-all links earlier seeds shipped with `placement: header`, per
	 * widget type: href and the Dutch and English label.
	 *
	 * @var array<string, list<array{href: string, labels: list<string>}>>
	 */
	public const SHIPPED_LINKS = [
		'object-list'   => [
			['href' => '/index.php/apps/tasks/', 'labels' => ['Alle taken', 'All tasks']],
			['href' => '/index.php/apps/pipelinq/tickets', 'labels' => ['Alle tickets', 'All tickets']],
		],
		'calendar'      => [
			['href' => '/index.php/apps/calendar/', 'labels' => ['Agenda', 'Calendar']],
		],
		'announcements' => [
			['href' => '/index.php/apps/launchpad/', 'labels' => ['Alle berichten', 'All messages']],
		],
	];

	/**
	 * Constructor. The step reports through the migration output only.
	 *
	 * @param WidgetPlacementMapper $placements The widget placements it repairs.
	 */
	public function __construct(
		private readonly WidgetPlacementMapper $placements,
	) {
	}//end __construct()

	/**
	 * Return the human-readable name of this repair step.
	 *
	 * @return string The step name.
	 *
	 * @spec openspec/changes/conduction-dashboard-seed/specs/demo-seed/spec.md#requirement-a-seeded-cards-view-all-link-sits-in-its-footer
	 */
	#[\Override]
	public function getName(): string {
		return 'Move the seeded view-all links into the card footer';
	}//end getName()

	/**
	 * Run the step. A failure is a warning, never a failed upgrade.
	 *
	 * @param IOutput $output Migration output stream.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/conduction-dashboard-seed/specs/demo-seed/spec.md#requirement-a-seeded-cards-view-all-link-sits-in-its-footer
	 */
	#[\Override]
	public function run(IOutput $output): void {
		try {
			$changed = $this->repairAll();
		} catch (Throwable $e) {
			$output->warning(message: 'The seeded view-all links were not moved: ' . $e->getMessage());
			return;
		}

		$output->info(message: sprintf('%d seeded view-all link(s) moved into the footer.', $changed));
	}//end run()

	/**
	 * Repair every placement of the widget types that shipped a header link.
	 *
	 * @return int How many placements changed.
	 */
	private function repairAll(): int {
		$changed = 0;
		foreach (array_keys(self::SHIPPED_LINKS) as $widgetId) {
			foreach ($this->placements->findByWidgetId(widgetId: $widgetId) as $placement) {
				$changed += $this->repairPlacement(placement: $placement);
			}
		}

		return $changed;
	}//end repairAll()

	/**
	 * Repair one placement; 1 when it changed, else 0.
	 *
	 * @param WidgetPlacement $placement A placement of a widget type that shipped a header link.
	 *
	 * @return int
	 */
	private function repairPlacement(WidgetPlacement $placement): int {
		$content  = $placement->getContentArray();
		$repaired = self::repairContent(widgetId: (string) $placement->getWidgetId(), content: $content);
		if ($repaired === $content) {
			return 0;
		}

		$placement->setContentArray(content: $repaired);
		$placement->setUpdatedAt((new DateTime())->format(format: 'Y-m-d H:i:s'));
		$this->placements->update(entity: $placement);

		return 1;
	}//end repairPlacement()

	/**
	 * The content with a shipped view-all header link moved to the footer
	 * (its `placement` key dropped, so the footer default applies).
	 *
	 * @param string               $widgetId The placement's widget type.
	 * @param array<string, mixed> $content  The placement's content.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/conduction-dashboard-seed/specs/demo-seed/spec.md#requirement-a-seeded-cards-view-all-link-sits-in-its-footer
	 */
	public static function repairContent(string $widgetId, array $content): array {
		$link = ($content['headerLink'] ?? null);
		if (is_array($link) === false || ($link['placement'] ?? null) !== 'header') {
			return $content;
		}

		if (self::isShipped(widgetId: $widgetId, link: $link) === false) {
			return $content;
		}

		unset($link['placement']);
		$content['headerLink'] = $link;

		return $content;
	}//end repairContent()

	/**
	 * Whether a header link is one an earlier seed shipped for this widget type.
	 *
	 * @param string               $widgetId The placement's widget type.
	 * @param array<string, mixed> $link     The stored header link.
	 *
	 * @return bool
	 */
	private static function isShipped(string $widgetId, array $link): bool {
		$label = self::text(value: ($link['label'] ?? null));
		foreach ((self::SHIPPED_LINKS[$widgetId] ?? []) as $shipped) {
			if (($link['href'] ?? null) === $shipped['href'] && in_array($label, $shipped['labels'], true) === true) {
				return true;
			}
		}

		return false;
	}//end isShipped()

	/**
	 * The text a label is matched on: the string, else the `nl` entry of a
	 * language map, else its `en` entry.
	 *
	 * @param mixed $value A text or a language map.
	 *
	 * @return string|null
	 */
	private static function text(mixed $value): ?string {
		if (is_string($value) === true) {
			return $value;
		}

		if (is_array($value) === false) {
			return null;
		}

		foreach (['nl', 'en'] as $language) {
			if (is_string($value[$language] ?? null) === true) {
				return $value[$language];
			}
		}

		return null;
	}//end text()
}//end class

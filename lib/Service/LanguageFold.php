<?php

/**
 * LanguageFold: folds the per-language widget tree copies into the one tree.
 *
 * Before widget-texts-per-language a dashboard language row could carry a
 * whole copy of the widget tree (`widgetTreeJson`). The copies were never
 * rendered. The fold keeps every text of them: a text that differs from the
 * live primary value becomes that language's value on the live placement,
 * and a copied widget with no live match is appended hidden with its texts
 * under that language, named in the report (REQ-WTL-004).
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use DateTime;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardTranslation;
use OCA\LaunchPad\Db\DashboardTranslationMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Support\FoldTexts;
use OCA\LaunchPad\Support\WidgetTexts;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Folds the language tree copies of every dashboard, idempotently.
 *
 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-per-language-tree-copies-are-folded-into-the-one-tree-req-wtl-004
 *
 * @SuppressWarnings(PHPMD.StaticAccess) WidgetTexts is a stateless helper of pure functions over the text value shape.
 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) A dry run is the same fold without the writes; `occ --dry-run` maps onto it.
 */
class LanguageFold {
	/**
	 * The content key that marks a placement appended by the fold, so a
	 * second run finds it instead of appending it again.
	 *
	 * @var string
	 */
	public const FOLDED_FROM = 'foldedFrom';

	/**
	 * Constructor.
	 *
	 * @param DashboardTranslationMapper $translations The language rows.
	 * @param DashboardMapper            $dashboards   The dashboards.
	 * @param WidgetPlacementMapper      $placements   The live placements.
	 * @param WidgetTexts                $texts        The translatable paths per type.
	 */
	public function __construct(
		private readonly DashboardTranslationMapper $translations,
		private readonly DashboardMapper $dashboards,
		private readonly WidgetPlacementMapper $placements,
		private readonly WidgetTexts $texts=new WidgetTexts(),
	) {
	}//end __construct()

	/**
	 * Fold every dashboard; one report line per dashboard that has a copy.
	 *
	 * @param bool $dryRun Count only, write nothing.
	 *
	 * @return list<array{dashboard: string, folded: int, appended: int, widgets: list<string>}> The report.
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-per-language-tree-copies-are-folded-into-the-one-tree-req-wtl-004
	 */
	public function foldAll(bool $dryRun=false): array {
		$byDashboard = [];
		foreach ($this->translations->findWithWidgetTree() as $row) {
			$byDashboard[(string)$row->getDashboardUuid()][] = $row;
		}

		$report = [];
		foreach ($byDashboard as $uuid => $rows) {
			$line = $this->foldDashboard(uuid: (string)$uuid, rows: $rows, dryRun: $dryRun);
			if ($line !== null) {
				$report[] = $line;
			}
		}

		return $report;
	}//end foldAll()

	/**
	 * Fold the copies of one dashboard.
	 *
	 * @param string                     $uuid   The dashboard uuid.
	 * @param list<DashboardTranslation> $rows   Its rows that carry a tree.
	 * @param bool                       $dryRun Count only.
	 *
	 * @return array{dashboard: string, folded: int, appended: int, widgets: list<string>}|null Null when the dashboard is gone.
	 */
	private function foldDashboard(string $uuid, array $rows, bool $dryRun): ?array {
		try {
			$dashboardId = (int)$this->dashboards->findByUuid(uuid: $uuid)->getId();
		} catch (DoesNotExistException) {
			return null;
		}

		$primary = WidgetTexts::baseLanguage(code: $this->translations->findPrimaryByDashboardUuid(dashboardUuid: $uuid)?->getLanguageCode());
		$state   = [
			'dashboardId' => $dashboardId,
			'primary'     => $primary,
			'dryRun'      => $dryRun,
			'live'        => $this->placements->findByDashboardId(dashboardId: $dashboardId),
			'line'        => ['dashboard' => $uuid, 'folded' => 0, 'appended' => 0, 'widgets' => []],
			'changed'     => [],
		];
		foreach ($rows as $row) {
			$language = WidgetTexts::baseLanguage(code: $row->getLanguageCode());
			if ((int)$row->getIsPrimary() === 1 || $language === '' || $language === $primary) {
				continue;
			}

			foreach (FoldTexts::copies(json: (string)$row->getWidgetTreeJson()) as $copy) {
				$this->foldCopy(copy: $copy, language: $language, state: $state);
			}
		}

		if ($dryRun === false) {
			foreach ($state['changed'] as $placement) {
				$this->placements->update(entity: $placement);
			}
		}

		return $state['line'];
	}//end foldDashboard()

	/**
	 * Fold one copied placement: its texts onto the live match, or the copy
	 * appended hidden when nothing matches.
	 *
	 * @param array<string, mixed> $copy     The copied placement.
	 * @param string               $language The copy's language.
	 * @param array<string, mixed> $state    The dashboard's fold state, updated in place.
	 *
	 * @return void
	 */
	private function foldCopy(array $copy, string $language, array &$state): void {
		$match = $this->match(copy: $copy, live: $state['live'], language: $language);
		if ($match !== null) {
			$folded = $this->foldTexts(live: $match, copy: $copy, language: $language, primary: $state['primary']);
			if ($folded > 0) {
				$state['line']['folded'] += $folded;
				$state['changed'][spl_object_id($match)] = $match;
			}

			return;
		}

		$appended = $this->appended(copy: $copy, dashboardId: $state['dashboardId'], language: $language, live: $state['live']);
		$title    = WidgetTexts::resolve(value: $appended->columnText(field: 'customTitle'), language: $language, primary: $state['primary']);
		$state['line']['appended']++;
		$state['line']['widgets'][] = $language . ' ' . $appended->getWidgetId() . ' ' . $title;
		if ($state['dryRun'] === false) {
			$state['live'][] = $this->placements->insert(entity: $appended);
		}
	}//end foldCopy()

	/**
	 * The live placement a copied one belongs to: by id, then by uuid, then
	 * one appended by an earlier fold of the same copy.
	 *
	 * @param array<string, mixed> $copy     The copied placement.
	 * @param list<WidgetPlacement> $live    The live placements.
	 * @param string               $language The copy's language.
	 *
	 * @return WidgetPlacement|null
	 */
	private function match(array $copy, array $live, string $language): ?WidgetPlacement {
		$keys = ['id' => ($copy['id'] ?? null), 'uuid' => ($copy['uuid'] ?? null), 'language' => $language];
		foreach ($live as $placement) {
			if ($this->sameRecord(placement: $placement, keys: $keys) === true || $this->foldedFrom(placement: $placement, keys: $keys) === true) {
				return $placement;
			}
		}

		return null;
	}//end match()

	/**
	 * Whether a live placement is the copied one: the same id, or the same uuid.
	 *
	 * @param WidgetPlacement                                    $placement The live placement.
	 * @param array{id: mixed, uuid: mixed, language: string} $keys      The copy's id, uuid and language.
	 *
	 * @return bool
	 */
	private function sameRecord(WidgetPlacement $placement, array $keys): bool {
		if ($keys['id'] !== null && (string)$placement->getId() === (string)$keys['id']) {
			return true;
		}

		$content = $placement->getContentArray();
		return $keys['uuid'] !== null && (string)($content['uuid'] ?? '') === (string)$keys['uuid'];
	}//end sameRecord()

	/**
	 * Whether a live placement was appended by an earlier fold of the same copy.
	 *
	 * @param WidgetPlacement                                    $placement The live placement.
	 * @param array{id: mixed, uuid: mixed, language: string} $keys      The copy's id, uuid and language.
	 *
	 * @return bool
	 */
	private function foldedFrom(WidgetPlacement $placement, array $keys): bool {
		$marker = ($placement->getContentArray()[self::FOLDED_FROM] ?? null);
		if (is_array($marker) === false) {
			return false;
		}

		return ($marker['language'] ?? null) === $keys['language'] && (string)($marker['id'] ?? '') === (string)$keys['id'];
	}//end foldedFrom()

	/**
	 * Set every copied text that differs from the live primary value as the
	 * language's value on the live placement.
	 *
	 * @param WidgetPlacement      $live     The live placement.
	 * @param array<string, mixed> $copy     The copied placement.
	 * @param string               $language The copy's language.
	 * @param string               $primary  The primary language.
	 *
	 * @return int The texts folded.
	 */
	private function foldTexts(WidgetPlacement $live, array $copy, string $language, string $primary): int {
		$folded = 0;
		foreach (WidgetTexts::COLUMN_FIELDS as $field) {
			$text = FoldTexts::copiedText(value: $copy[$field] ?? null, language: $language);
			$now  = $live->columnText(field: $field);
			if ($text === '' || FoldTexts::alreadyThere(value: $now, text: $text, language: $language, primary: $primary) === true) {
				continue;
			}

			$map = FoldTexts::withLanguage(value: $now, language: $language, primary: $primary, text: $text);
			$live->setColumnText(field: $field, value: $map, primary: $primary);
			$folded++;
		}

		$copyContent = FoldTexts::contentOf(copy: $copy);
		$content     = $live->getContentArray();
		$paths       = $this->texts->paths(type: (string)$live->getWidgetId());
		foreach (WidgetTexts::concreteLeaves(content: $copyContent, paths: $paths) as $path => $value) {
			$text = FoldTexts::copiedText(value: $value, language: $language);
			if ($text === '' || WidgetTexts::hasPath(content: $content, path: $path) === false) {
				continue;
			}

			$now = WidgetTexts::valueAt(content: $content, path: $path);
			if (FoldTexts::alreadyThere(value: $now, text: $text, language: $language, primary: $primary) === true) {
				continue;
			}

			$map     = FoldTexts::withLanguage(value: $now, language: $language, primary: $primary, text: $text);
			$content = WidgetTexts::setAt(content: $content, path: $path, value: $map);
			$folded++;
		}

		if ($content !== $live->getContentArray()) {
			$live->setContentArray(content: $content);
		}

		return $folded;
	}//end foldTexts()

	/**
	 * A copied widget with no live match, as a new hidden placement at the
	 * end of the tree with its texts under the copy's language.
	 *
	 * @param array<string, mixed>  $copy        The copied placement.
	 * @param int                   $dashboardId The dashboard id.
	 * @param string                $language    The copy's language.
	 * @param list<WidgetPlacement> $live        The live placements.
	 *
	 * @return WidgetPlacement The placement to insert.
	 */
	private function appended(array $copy, int $dashboardId, string $language, array $live): WidgetPlacement {
		$bottom    = self::bottomOf(live: $live);
		$placement = new WidgetPlacement();
		$now       = (new DateTime())->format(format: 'Y-m-d H:i:s');
		$widgetId  = (string)($copy['widgetId'] ?? 'text');
		// Entity setters resolve via __call, which reads $args[0].
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$placement->setDashboardId($dashboardId);
		$placement->setWidgetId($widgetId);
		$placement->setGridX(0);
		$placement->setGridY($bottom);
		$placement->setGridWidth((int)($copy['gridWidth'] ?? 4));
		$placement->setGridHeight((int)($copy['gridHeight'] ?? 4));
		$placement->setIsCompulsory(0);
		$placement->setIsVisible(0);
		$placement->setShowTitle((int)($copy['showTitle'] ?? 1));
		$placement->setSortOrder(0);
		$placement->setCreatedAt($now);
		$placement->setUpdatedAt($now);
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		foreach (WidgetTexts::COLUMN_FIELDS as $field) {
			$text = FoldTexts::copiedText(value: $copy[$field] ?? null, language: $language);
			if ($text !== '') {
				$placement->setColumnText(field: $field, value: [$language => $text]);
			}
		}

		$placement->setContentArray(content: $this->appendedContent(copy: $copy, widgetId: $widgetId, language: $language));
		return $placement;
	}//end appended()

	/**
	 * The grid row just below the lowest live placement, where an appended widget goes.
	 *
	 * @param list<WidgetPlacement> $live The live placements.
	 *
	 * @return int The first free row, 0 for an empty dashboard.
	 */
	private static function bottomOf(array $live): int {
		$bottom = 0;
		foreach ($live as $placement) {
			$bottom = max($bottom, (int)$placement->getGridY() + (int)$placement->getGridHeight());
		}

		return $bottom;
	}//end bottomOf()

	/**
	 * A copied widget's content with its texts under the copy's language,
	 * marked with where it was folded from.
	 *
	 * @param array<string, mixed> $copy     The copied placement.
	 * @param string               $widgetId The widget type.
	 * @param string               $language The copy's language.
	 *
	 * @return array<string, mixed> The content to store.
	 */
	private function appendedContent(array $copy, string $widgetId, string $language): array {
		$content = WidgetTexts::mapLeaves(
			content: FoldTexts::contentOf(copy: $copy),
			paths: $this->texts->paths(type: $widgetId),
			transform: static function (mixed $leaf) use ($language): mixed {
				if (is_string($leaf) === true && $leaf !== '') {
					return [$language => $leaf];
				}

				return $leaf;
			}
		);
		$content[self::FOLDED_FROM] = ['language' => $language, 'id' => (string)($copy['id'] ?? '')];
		return $content;
	}//end appendedContent()

	/**
	 * One report line: the dashboard, the texts folded, the widgets appended
	 * hidden and which ones, so the owner can show or delete them.
	 *
	 * @param array{dashboard: string, folded: int, appended: int, widgets: list<string>} $line   The report entry.
	 * @param bool                                                                     $dryRun Whether nothing was written.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-per-language-tree-copies-are-folded-into-the-one-tree-req-wtl-004
	 */
	public static function reportLine(array $line, bool $dryRun=false): string {
		$text = sprintf('%s: %d texts folded, %d widgets appended hidden', $line['dashboard'], $line['folded'], $line['appended']);
		if ($line['widgets'] !== []) {
			$text .= ' (' . implode(', ', $line['widgets']) . ')';
		}

		if ($dryRun === true) {
			$text .= ' [dry run]';
		}

		return $text;
	}//end reportLine()

}//end class

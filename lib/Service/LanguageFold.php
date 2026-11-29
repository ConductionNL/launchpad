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
use OCA\LaunchPad\Support\WidgetTexts;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Folds the language tree copies of every dashboard, idempotently.
 *
 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-per-language-tree-copies-are-folded-into-the-one-tree-req-wtl-004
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
		$live    = $this->placements->findByDashboardId(dashboardId: $dashboardId);
		$line    = ['dashboard' => $uuid, 'folded' => 0, 'appended' => 0, 'widgets' => []];
		$changed = [];
		foreach ($rows as $row) {
			$language = WidgetTexts::baseLanguage(code: $row->getLanguageCode());
			if ((int)$row->getIsPrimary() === 1 || $language === '' || $language === $primary) {
				continue;
			}

			foreach (self::copies(json: (string)$row->getWidgetTreeJson()) as $copy) {
				$match = $this->match(copy: $copy, live: $live, language: $language);
				if ($match === null) {
					$appended = $this->appended(copy: $copy, dashboardId: $dashboardId, language: $language, live: $live);
					$line['appended']++;
					$title = WidgetTexts::resolve(value: $appended->columnText(field: 'customTitle'), language: $language, primary: $primary);
					$line['widgets'][] = $language . ' ' . $appended->getWidgetId() . ' ' . $title;
					if ($dryRun === false) {
						$live[] = $this->placements->insert(entity: $appended);
					}

					continue;
				}

				$folded = $this->foldTexts(live: $match, copy: $copy, language: $language, primary: $primary);
				if ($folded > 0) {
					$line['folded'] += $folded;
					$changed[spl_object_id($match)] = $match;
				}
			}
		}

		if ($dryRun === false) {
			foreach ($changed as $placement) {
				$this->placements->update(entity: $placement);
			}
		}

		return $line;
	}//end foldDashboard()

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
		$id   = $copy['id'] ?? null;
		$uuid = $copy['uuid'] ?? null;
		foreach ($live as $placement) {
			if ($id !== null && (string)$placement->getId() === (string)$id) {
				return $placement;
			}

			$content = $placement->getContentArray();
			if ($uuid !== null && (string)($content['uuid'] ?? '') === (string)$uuid) {
				return $placement;
			}

			$marker = $content[self::FOLDED_FROM] ?? null;
			if (is_array($marker) === true && ($marker['language'] ?? null) === $language && (string)($marker['id'] ?? '') === (string)$id) {
				return $placement;
			}
		}

		return null;
	}//end match()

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
			$text = self::copiedText(value: $copy[$field] ?? null, language: $language);
			$now  = $live->columnText(field: $field);
			if ($text === '' || self::alreadyThere(value: $now, text: $text, language: $language, primary: $primary) === true) {
				continue;
			}

			$map = self::withLanguage(value: $now, language: $language, primary: $primary, text: $text);
			$live->setColumnText(field: $field, value: $map, primary: $primary);
			$folded++;
		}

		$copyContent = self::contentOf(copy: $copy);
		$content     = $live->getContentArray();
		$paths       = $this->texts->paths(type: (string)$live->getWidgetId());
		foreach (WidgetTexts::concreteLeaves(content: $copyContent, paths: $paths) as $path => $value) {
			$text = self::copiedText(value: $value, language: $language);
			if ($text === '' || WidgetTexts::hasPath(content: $content, path: $path) === false) {
				continue;
			}

			$now = WidgetTexts::at(content: $content, path: $path);
			if (self::alreadyThere(value: $now, text: $text, language: $language, primary: $primary) === true) {
				continue;
			}

			$map     = self::withLanguage(value: $now, language: $language, primary: $primary, text: $text);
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
		$bottom = 0;
		foreach ($live as $placement) {
			$bottom = max($bottom, (int)$placement->getGridY() + (int)$placement->getGridHeight());
		}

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
			$text = self::copiedText(value: $copy[$field] ?? null, language: $language);
			if ($text !== '') {
				$placement->setColumnText(field: $field, value: [$language => $text]);
			}
		}

		$content = WidgetTexts::mapLeaves(
			content: self::contentOf(copy: $copy),
			paths: $this->texts->paths(type: $widgetId),
			fn: static function (mixed $leaf) use ($language): mixed {
				if (is_string($leaf) === true && $leaf !== '') {
					return [$language => $leaf];
				}

				return $leaf;
			}
		);
		$content[self::FOLDED_FROM] = ['language' => $language, 'id' => (string)($copy['id'] ?? '')];
		$placement->setContentArray(content: $content);
		return $placement;
	}//end appended()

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

	/**
	 * The content blob of a copied placement, [] when it has none.
	 *
	 * @param array<string, mixed> $copy The copied placement.
	 *
	 * @return array<string, mixed>
	 */
	private static function contentOf(array $copy): array {
		if (is_array($copy['content'] ?? null) === true) {
			return $copy['content'];
		}

		return [];
	}//end contentOf()

	/**
	 * The placements of a tree copy: a list, or `{placements: [...]}`.
	 *
	 * @param string $json The stored tree.
	 *
	 * @return list<array<string, mixed>> The copied placements.
	 */
	public static function copies(string $json): array {
		$decoded = json_decode(json: $json, associative: true);
		if (is_array($decoded) === true && array_is_list($decoded) === false) {
			$decoded = $decoded['placements'] ?? $decoded['widgets'] ?? [];
		}

		if (is_array($decoded) === false) {
			return [];
		}

		return array_values(array_filter($decoded, static fn (mixed $item): bool => is_array($item) === true));
	}//end copies()

	/**
	 * The text a copy holds for its language: a plain string, or that
	 * language's entry of a map.
	 *
	 * @param mixed  $value    The copied value.
	 * @param string $language The copy's language.
	 *
	 * @return string The text, '' for none.
	 */
	private static function copiedText(mixed $value, string $language): string {
		if (is_string($value) === true) {
			return trim($value);
		}

		return trim(WidgetTexts::textIn(value: $value, language: $language, primary: ''));
	}//end copiedText()

	/**
	 * Whether the live value already reads the copied text: as the primary
	 * value (identical texts add nothing) or as the language's value.
	 *
	 * @param mixed  $value    The live value.
	 * @param string $text     The copied text.
	 * @param string $language The copy's language.
	 * @param string $primary  The primary language.
	 *
	 * @return bool
	 */
	private static function alreadyThere(mixed $value, string $text, string $language, string $primary): bool {
		return trim(WidgetTexts::textIn(value: $value, language: $primary, primary: $primary)) === $text
			|| trim(WidgetTexts::textIn(value: $value, language: $language, primary: $primary)) === $text;
	}//end alreadyThere()

	/**
	 * The live value with the language's text added.
	 *
	 * @param mixed  $value    The live value.
	 * @param string $language The language.
	 * @param string $primary  The primary language.
	 * @param string $text     The text.
	 *
	 * @return array<string, string> The map.
	 */
	private static function withLanguage(mixed $value, string $language, string $primary, string $text): array {
		$map = [];
		if (is_string($value) === true && $value !== '' && $primary !== '') {
			$map[$primary] = $value;
		} else if (WidgetTexts::isMap(value: $value) === true) {
			$map = WidgetTexts::normaliseMap(map: $value);
		}

		$map[$language] = $text;
		return $map;
	}//end withLanguage()
}//end class

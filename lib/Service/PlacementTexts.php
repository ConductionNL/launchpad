<?php

/**
 * PlacementTexts: dashboard-wide operations on the widget texts per language.
 *
 * Every widget text of a dashboard lives in its placements: the translatable
 * content paths (`lib/widget-text-paths.json`) and the column texts. This
 * service rewrites them all at once: pinning plain strings to the old primary
 * before a promotion (REQ-WTL-002), removing a language (REQ-WTL-006) and
 * counting how complete a language is (REQ-WTL-006).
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

use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Support\WidgetTexts;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Rewrites and counts the widget texts of a dashboard.
 *
 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md
 *
 * @SuppressWarnings(PHPMD.StaticAccess) WidgetTexts is a stateless helper of pure functions over the text value shape.
 */
class PlacementTexts {
	/**
	 * Constructor.
	 *
	 * @param WidgetPlacementMapper $placementMapper The placements.
	 * @param WidgetTexts           $texts           The translatable paths per type.
	 * @param DashboardMapper|null  $dashboardMapper Reads the dashboard id of a uuid.
	 */
	public function __construct(
		private readonly WidgetPlacementMapper $placementMapper,
		private readonly WidgetTexts $texts=new WidgetTexts(),
		private readonly ?DashboardMapper $dashboardMapper=null,
	) {
	}//end __construct()

	/**
	 * Turn every plain string text of the dashboard into a one-entry map of
	 * the old primary, so a promotion changes no text's language.
	 *
	 * @param int    $dashboardId The dashboard id.
	 * @param string $oldPrimary  The primary language before the promotion.
	 * @param string $newPrimary  The primary language after it.
	 *
	 * @return int The placements changed.
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-primary-language-is-the-primary-variant-req-wtl-002
	 */
	public function pinPlainTexts(int $dashboardId, string $oldPrimary, string $newPrimary): int {
		$old = WidgetTexts::baseLanguage(code: $oldPrimary);
		if ($old === '') {
			return 0;
		}

		$pin = static function (mixed $leaf) use ($old): mixed {
			if (is_string($leaf) === true && $leaf !== '') {
				return [$old => $leaf];
			}

			return $leaf;
		};

		return $this->rewrite(
			dashboardId: $dashboardId,
			leaf: $pin,
			primary: WidgetTexts::baseLanguage(code: $newPrimary)
		);
	}//end pinPlainTexts()

	/**
	 * Remove one language's values from every widget text of the dashboard.
	 *
	 * @param int    $dashboardId The dashboard id.
	 * @param string $language    The language removed.
	 * @param string $primary     The primary language.
	 *
	 * @return int The placements changed.
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-languages-tab-shows-how-complete-each-language-is-req-wtl-006
	 */
	public function removeLanguage(int $dashboardId, string $language, string $primary): int {
		$lang = WidgetTexts::baseLanguage(code: $language);
		$base = WidgetTexts::baseLanguage(code: $primary);
		$drop = static function (mixed $leaf) use ($lang, $base): mixed {
			if (WidgetTexts::isMap(value: $leaf) === false) {
				return $leaf;
			}

			$map = WidgetTexts::normaliseMap(map: $leaf);
			unset($map[$lang]);
			if (count($map) === 1 && isset($map[$base]) === true) {
				return $map[$base];
			}

			if ($map === []) {
				return '';
			}

			return $map;
		};

		return $this->rewrite(dashboardId: $dashboardId, leaf: $drop, primary: $base);
	}//end removeLanguage()

	/**
	 * How many of the dashboard's widget texts are filled in a language, out
	 * of the texts with a non-empty primary value.
	 *
	 * @param int    $dashboardId The dashboard id.
	 * @param string $language    The language counted.
	 * @param string $primary     The primary language.
	 *
	 * @return array{filled: int, total: int}
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-languages-tab-shows-how-complete-each-language-is-req-wtl-006
	 */
	public function count(int $dashboardId, string $language, string $primary): array {
		$filled = 0;
		$total  = 0;
		foreach ($this->placementMapper->findByDashboardId(dashboardId: $dashboardId) as $placement) {
			foreach ($this->textsOf(placement: $placement) as $text) {
				if (WidgetTexts::textIn(value: $text, language: $primary, primary: $primary) === '') {
					continue;
				}

				$total++;
				if (WidgetTexts::textIn(value: $text, language: $language, primary: $primary) !== '') {
					$filled++;
				}
			}
		}

		return ['filled' => $filled, 'total' => $total];
	}//end count()

	/**
	 * {@see pinPlainTexts()} for a dashboard named by its uuid; nothing when
	 * the dashboard is not found.
	 *
	 * @param string $dashboardUuid The dashboard uuid.
	 * @param string $oldPrimary    The primary language before the promotion.
	 * @param string $newPrimary    The primary language after it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-primary-language-is-the-primary-variant-req-wtl-002
	 */
	public function pinForDashboard(string $dashboardUuid, string $oldPrimary, string $newPrimary): void {
		$dashboardId = $this->dashboardIdOf(dashboardUuid: $dashboardUuid);
		if ($dashboardId !== null) {
			$this->pinPlainTexts(dashboardId: $dashboardId, oldPrimary: $oldPrimary, newPrimary: $newPrimary);
		}
	}//end pinForDashboard()

	/**
	 * {@see removeLanguage()} for a dashboard named by its uuid.
	 *
	 * @param string $dashboardUuid The dashboard uuid.
	 * @param string $language      The language removed.
	 * @param string $primary       The primary language.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-languages-tab-shows-how-complete-each-language-is-req-wtl-006
	 */
	public function removeForDashboard(string $dashboardUuid, string $language, string $primary): void {
		$dashboardId = $this->dashboardIdOf(dashboardUuid: $dashboardUuid);
		if ($dashboardId !== null) {
			$this->removeLanguage(dashboardId: $dashboardId, language: $language, primary: $primary);
		}
	}//end removeForDashboard()

	/**
	 * {@see count()} for a dashboard named by its uuid; zero when it is not found.
	 *
	 * @param string $dashboardUuid The dashboard uuid.
	 * @param string $language      The language counted.
	 * @param string $primary       The primary language.
	 *
	 * @return array{filled: int, total: int}
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-languages-tab-shows-how-complete-each-language-is-req-wtl-006
	 */
	public function countForDashboard(string $dashboardUuid, string $language, string $primary): array {
		$dashboardId = $this->dashboardIdOf(dashboardUuid: $dashboardUuid);
		if ($dashboardId === null) {
			return ['filled' => 0, 'total' => 0];
		}

		return $this->count(dashboardId: $dashboardId, language: $language, primary: $primary);
	}//end countForDashboard()

	/**
	 * The id of a dashboard, null without a dashboard mapper or a dashboard.
	 *
	 * @param string $dashboardUuid The dashboard uuid.
	 *
	 * @return int|null
	 */
	private function dashboardIdOf(string $dashboardUuid): ?int {
		if ($this->dashboardMapper === null) {
			return null;
		}

		try {
			return (int)$this->dashboardMapper->findByUuid(uuid: $dashboardUuid)->getId();
		} catch (DoesNotExistException) {
			return null;
		}
	}//end dashboardIdOf()

	/**
	 * Every text of one placement: its content texts and its column texts.
	 *
	 * @param WidgetPlacement $placement The placement.
	 *
	 * @return list<mixed> The texts.
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-languages-tab-shows-how-complete-each-language-is-req-wtl-006
	 */
	public function textsOf(WidgetPlacement $placement): array {
		$texts = WidgetTexts::leaves(
			content: $placement->getContentArray(),
			paths: $this->texts->paths(type: (string)$placement->getWidgetId())
		);
		foreach (WidgetTexts::COLUMN_FIELDS as $field) {
			$value = $placement->columnText(field: $field);
			if ($value !== null) {
				$texts[] = $value;
			}
		}

		return $texts;
	}//end textsOf()

	/**
	 * Apply a leaf transform to every text of every placement of a dashboard
	 * and store the placements that changed.
	 *
	 * @param int                    $dashboardId The dashboard id.
	 * @param callable(mixed): mixed $leaf        The transform.
	 * @param string                 $primary     The primary language the column texts are stored for.
	 *
	 * @return int The placements changed.
	 */
	private function rewrite(int $dashboardId, callable $leaf, string $primary): int {
		$changed = 0;
		foreach ($this->placementMapper->findByDashboardId(dashboardId: $dashboardId) as $placement) {
			if ($this->rewritePlacement(placement: $placement, leaf: $leaf, primary: $primary) === true) {
				$this->placementMapper->update(entity: $placement);
				$changed++;
			}
		}

		return $changed;
	}//end rewrite()

	/**
	 * Apply a leaf transform to one placement's texts.
	 *
	 * @param WidgetPlacement        $placement The placement.
	 * @param callable(mixed): mixed $leaf      The transform.
	 * @param string                 $primary   The primary language.
	 *
	 * @return bool Whether anything changed.
	 */
	private function rewritePlacement(WidgetPlacement $placement, callable $leaf, string $primary): bool {
		$changed = false;
		$content = $placement->getContentArray();
		$next    = WidgetTexts::mapLeaves(
			content: $content,
			paths: $this->texts->paths(type: (string)$placement->getWidgetId()),
			transform: $leaf
		);
		if ($next !== $content) {
			$placement->setContentArray(content: $next);
			$changed = true;
		}

		foreach (WidgetTexts::COLUMN_FIELDS as $field) {
			$value = $placement->columnText(field: $field);
			if ($value === null) {
				continue;
			}

			$rewritten = $leaf($value);
			$restored  = is_array($rewritten) === true
				&& $placement->{'get' . ucfirst($field)}() !== WidgetTexts::resolve(value: $rewritten, language: $primary, primary: $primary);
			if ($rewritten !== $value || $restored === true) {
				$placement->setColumnText(field: $field, value: $rewritten, primary: $primary);
				$changed = true;
			}
		}

		return $changed;
	}//end rewritePlacement()
}//end class

<?php

/**
 * TitlePlacementService
 *
 * The dashboard's title widget: exactly one per dashboard, at the top at the
 * dashboard's full width when it is added (dashboard-title-widget REQ-TTL-002).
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
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use Throwable;

/**
 * Adds the title widget to a dashboard that has none.
 *
 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-every-dashboard-has-exactly-one-title-widget-req-ttl-002
 */
class TitlePlacementService {
	/**
	 * The widget type of the title.
	 *
	 * @var string
	 */
	public const WIDGET_ID = WidgetPlacement::TITLE_WIDGET_ID;

	/**
	 * The widget type of the today-first hero, which is a page's title row itself.
	 *
	 * @var string
	 */
	public const HERO_WIDGET_ID = 'today-first';

	/**
	 * The rows a new title takes, and the rows every other widget moves down.
	 *
	 * @var int
	 */
	public const HEIGHT = 2;

	/**
	 * Subline: greeting, date and week.
	 *
	 * @var string
	 */
	public const SUBLINE_GREETING = 'greeting';

	/**
	 * Subline: the description, kind of dashboard and last change.
	 *
	 * @var string
	 */
	public const SUBLINE_DESCRIPTION = 'description';

	/**
	 * Subline: none.
	 *
	 * @var string
	 */
	public const SUBLINE_NONE = 'none';

	/**
	 * The title layout keys a ground header carries into the title widget.
	 *
	 * @var array<int, string>
	 */
	public const CARRIED_LAYOUT_KEYS = ['inlineInset', 'blockOffset', 'textGap'];

	/**
	 * Constructor
	 *
	 * @param WidgetPlacementMapper $placementMapper The placements.
	 * @param DashboardMapper       $dashboardMapper Reads the dashboard's column count.
	 */
	public function __construct(
		private readonly WidgetPlacementMapper $placementMapper,
		private readonly DashboardMapper $dashboardMapper,
	) {
	}//end __construct()

	/**
	 * The title widget's content: the subline mode and the three switches
	 * of greeting mode (`greeting`, `showDate`, `showWeek`), each on unless
	 * the switches say false.
	 *
	 * @param string              $subline  `greeting`, `description` or `none`.
	 * @param array<string, mixed> $switches The greeting switches to take over.
	 *
	 * @return array{subline: string, greeting: bool, showDate: bool, showWeek: bool}
	 *
	 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-subline-is-a-choice-per-dashboard-req-ttl-005
	 */
	public static function content(string $subline=self::SUBLINE_GREETING, array $switches=[]): array {
		if (in_array(needle: $subline, haystack: [self::SUBLINE_GREETING, self::SUBLINE_DESCRIPTION, self::SUBLINE_NONE], strict: true) === false) {
			$subline = self::SUBLINE_GREETING;
		}

		return [
			'subline'  => $subline,
			'greeting' => ($switches['greeting'] ?? true) !== false,
			'showDate' => ($switches['showDate'] ?? true) !== false,
			'showWeek' => ($switches['showWeek'] ?? true) !== false,
		];
	}//end content()

	/**
	 * Whether a list of placements holds a title widget.
	 *
	 * @param iterable<WidgetPlacement> $placements The placements.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-every-dashboard-has-exactly-one-title-widget-req-ttl-002
	 */
	private static function holdsTitle(iterable $placements): bool {
		foreach ($placements as $placement) {
			if ($placement->isTitleWidget() === true) {
				return true;
			}
		}

		return false;
	}//end holdsTitle()

	/**
	 * Whether the dashboard opens with the today-first hero (board LpToday):
	 * the hero greets the reader with the date, so it is the page's title row
	 * and no title widget goes above it.
	 *
	 * @param iterable<WidgetPlacement> $placements The dashboard's placements.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/today-first-widget/spec.md#requirement-req-tfw-010-nothing-stands-above-the-today-first-hero
	 */
	public static function opensWithHero(iterable $placements): bool {
		foreach ($placements as $placement) {
			if ($placement->getWidgetId() === self::HERO_WIDGET_ID) {
				return true;
			}
		}

		return false;
	}//end opensWithHero()

	/**
	 * Give a dashboard its title widget when it has none: at the top, the
	 * dashboard's column count wide and two rows high, with every other
	 * widget moved down by two rows so none overlaps it. Callers run it after
	 * their own placements are written.
	 *
	 * @param int    $dashboardId The dashboard.
	 * @param string $subline     The subline mode of a new title.
	 *
	 * @return WidgetPlacement|null The new title, or null when it had one.
	 *
	 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-every-dashboard-has-exactly-one-title-widget-req-ttl-002
	 */
	public function ensure(int $dashboardId, string $subline=self::SUBLINE_GREETING): ?WidgetPlacement {
		$placements = $this->placementMapper->findByDashboardId(dashboardId: $dashboardId);
		if (self::holdsTitle(placements: $placements) === true || self::opensWithHero(placements: $placements) === true) {
			return null;
		}

		$now    = (new DateTime())->format(format: 'Y-m-d H:i:s');
		$ground = array_values(array_filter($placements, static fn (WidgetPlacement $placement): bool => self::isGroundHeader(placement: $placement)));
		if ($ground !== []) {
			// A greeting on the page ground already is the page's title row.
			self::convertGroundHeader(header: $ground[0], now: $now);
			return $this->placementMapper->update(entity: $ground[0]);
		}

		foreach ($placements as $placement) {
			$placement->setGridY((int) $placement->getGridY() + self::HEIGHT);
			$placement->setUpdatedAt($now);
			$this->placementMapper->update(entity: $placement);
		}

		return $this->placementMapper->insert(
			entity: self::newTitle(
				dashboardId: $dashboardId,
				columns: $this->columnsOf(dashboardId: $dashboardId),
				content: self::content(subline: $subline),
				now: $now
			)
		);
	}//end ensure()

	/**
	 * Whether a placement is a greeting header on the page ground
	 * (`content.ground`), the title row of dashboards before the title widget.
	 *
	 * @param WidgetPlacement $placement The placement.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-existing-dashboards-get-the-title-widget-on-upgrade-req-ttl-008
	 */
	public static function isGroundHeader(WidgetPlacement $placement): bool {
		return $placement->getWidgetId() === 'header' && ($placement->getContentArray()['ground'] ?? false) === true;
	}//end isGroundHeader()

	/**
	 * Turn a ground greeting header into the title in greeting mode, at its
	 * place and size, with its greeting, date and week switches. The caller
	 * stores it.
	 *
	 * @param WidgetPlacement $header The header.
	 * @param string          $now    The time stamp.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-existing-dashboards-get-the-title-widget-on-upgrade-req-ttl-008
	 */
	public static function convertGroundHeader(WidgetPlacement $header, string $now): void {
		$content = $header->getContentArray();
		$header->setWidgetId(self::WIDGET_ID);
		$header->setIsCompulsory(1);
		$header->setIsVisible(1);
		$header->setShowTitle(0);
		$title = self::content(
			subline: self::SUBLINE_GREETING,
			switches: [
				'greeting' => ($content['greeting'] ?? true) !== false,
				'showDate' => ($content['showDate'] ?? false) === true,
				'showWeek' => ($content['showWeek'] ?? false) === true,
			]
		);
		// The header's emblem beside the title (board LpToday): `true` for
		// the house style's emblem, or an image address.
		$emblem = $content['emblem'] ?? null;
		if ($emblem === true || (is_string($emblem) === true && trim($emblem) !== '')) {
			$title['emblem'] = $emblem;
		}

		// The title layout a seed or theme gave the header (inline inset,
		// block offset, text gap): numbers the title widget reads the same
		// way, carried over so the page keeps the row it was given.
		foreach (self::CARRIED_LAYOUT_KEYS as $key) {
			$value = $content[$key] ?? null;
			if ((is_int($value) === true || is_float($value) === true) && is_finite((float) $value) === true) {
				$title[$key] = $value;
			}
		}

		$header->setContentArray(content: $title);
		$header->setUpdatedAt($now);
	}//end convertGroundHeader()

	/**
	 * A new, unsaved title placement at the top of the grid.
	 *
	 * @param int                  $dashboardId The dashboard.
	 * @param int                  $columns     Its column count, the title's width.
	 * @param array<string, mixed> $content     The title's content.
	 * @param string               $now         The time stamp.
	 *
	 * @return WidgetPlacement
	 *
	 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-every-dashboard-has-exactly-one-title-widget-req-ttl-002
	 */
	public static function newTitle(int $dashboardId, int $columns, array $content, string $now): WidgetPlacement {
		$title = new WidgetPlacement();
		$title->setDashboardId($dashboardId);
		$title->setWidgetId(self::WIDGET_ID);
		$title->setGridX(0);
		$title->setGridY(0);
		$title->setGridWidth(max(1, $columns));
		$title->setGridHeight(self::HEIGHT);
		$title->setIsCompulsory(1);
		$title->setIsVisible(1);
		$title->setShowTitle(0);
		$title->setContentArray(content: $content);
		$title->setCreatedAt($now);
		$title->setUpdatedAt($now);

		return $title;
	}//end newTitle()

	/**
	 * The dashboard's grid column count; 12 when it cannot be read.
	 *
	 * @param int $dashboardId The dashboard.
	 *
	 * @return int
	 */
	private function columnsOf(int $dashboardId): int {
		try {
			return max(1, (int) $this->dashboardMapper->find(id: $dashboardId)->getGridColumns());
		} catch (Throwable) {
			return 12;
		}
	}//end columnsOf()
}//end class

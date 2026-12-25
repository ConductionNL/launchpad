<?php

/**
 * PlacementFieldCopy
 *
 * The field-by-field copy of a widget placement, for forking a dashboard
 * ({@see WidgetPlacementMapper::cloneToDashboard()}).
 *
 * @category  Db
 * @package   OCA\LaunchPad\Db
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

namespace OCA\LaunchPad\Db;

/**
 * For {@see WidgetPlacementMapper}: copy the fields of one placement onto a clone.
 */
trait PlacementFieldCopy {
	/**
	 * Copy the widget, grid, style and content fields of a placement.
	 *
	 * REQ-DASH-020: `content` carries the widget configuration — for
	 * `nc-widget` rows the `{"widgetId": ...}` JSON that tells the renderer
	 * what to load. Dropping it forks widgets into a sourceless "No items
	 * available" state.
	 *
	 * @param WidgetPlacement $row   The source placement.
	 * @param WidgetPlacement $clone The clone being built.
	 *
	 * @return void
	 * @spec openspec/changes/archive/2026-11-24-visibility-dialog-board-sync/specs/conditional-visibility/spec.md#requirement-all-or-one-rule-must-match-req-vis-014
	 */
	private function copyLayout(WidgetPlacement $row, WidgetPlacement $clone): void {
		$clone->setWidgetId($row->getWidgetId());
		$clone->setGridX($row->getGridX());
		$clone->setGridY($row->getGridY());
		$clone->setGridWidth($row->getGridWidth());
		$clone->setGridHeight($row->getGridHeight());
		$clone->setIsCompulsory($row->getIsCompulsory());
		$clone->setIsVisible($row->getIsVisible());
		$clone->setStyleConfig($row->getStyleConfig());
		$clone->setCustomTitle($row->getCustomTitle());
		$clone->setCustomIcon($row->getCustomIcon());
		$clone->setShowTitle($row->getShowTitle());
		$clone->setSortOrder($row->getSortOrder());
		// How the visibility rules combine (REQ-VIS-014) travels with the layout.
		$clone->setRuleMatch($row->getRuleMatch());
	}//end copyLayout()

	/**
	 * Copy the tile fields and the widget content of a placement.
	 *
	 * REQ-DASH-022: the tile icon keeps the same `/apps/launchpad/resource/...`
	 * URL — no file is duplicated in app data, both dashboards reference the
	 * shared resource record.
	 *
	 * @param WidgetPlacement $row   The source placement.
	 * @param WidgetPlacement $clone The clone being built.
	 *
	 * @return void
	 */
	private function copyTile(WidgetPlacement $row, WidgetPlacement $clone): void {
		$clone->setTileType($row->getTileType());
		$clone->setTileTitle($row->getTileTitle());
		$clone->setTileIcon($row->getTileIcon());
		$clone->setTileIconType($row->getTileIconType());
		$clone->setTileBackgroundColor($row->getTileBackgroundColor());
		$clone->setTileTextColor($row->getTileTextColor());
		$clone->setTileLinkType($row->getTileLinkType());
		$clone->setTileLinkValue($row->getTileLinkValue());
		$clone->setContent($row->getContent());
	}//end copyTile()

	/**
	 * Copy the acknowledgement requirement of a placement.
	 *
	 * REQ-ACK-001: the shared `announcementKey` is preserved on fork so a
	 * forked dashboard keeps the same announcement identity.
	 *
	 * @param WidgetPlacement $row   The source placement.
	 * @param WidgetPlacement $clone The clone being built.
	 *
	 * @return void
	 */
	private function copyAcknowledgement(WidgetPlacement $row, WidgetPlacement $clone): void {
		$clone->setRequiresAcknowledgement($row->getRequiresAcknowledgement());
		$clone->setAcknowledgementPrompt($row->getAcknowledgementPrompt());
		$clone->setAcknowledgementDeadline($row->getAcknowledgementDeadline());
		$clone->setReacknowledgeOnChange($row->getReacknowledgeOnChange());
		$clone->setAcknowledgementContentVersion($row->getAcknowledgementContentVersion());
		$clone->setAnnouncementKey($row->getAnnouncementKey());
	}//end copyAcknowledgement()
}//end trait

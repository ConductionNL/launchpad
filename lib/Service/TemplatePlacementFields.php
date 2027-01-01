<?php

/**
 * TemplatePlacementFields
 *
 * Copies a template placement's fields onto the placements of the
 * dashboards made from it, for a template re-sync (REQ-RESYNC-004..007):
 * aligning an existing copy, cloning a new template widget into a copy,
 * and putting a clone on its add-only spot.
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
use OCA\LaunchPad\Db\WidgetPlacement;

/**
 * The template-to-copy field copy of a re-sync.
 *
 * @spec openspec/changes/archive/2026-11-25-template-rollout-choices/specs/admin-templates/spec.md#requirement-req-resync-007-merge-leaves-a-widget-where-the-person-put-it
 */
class TemplatePlacementFields {

	/**
	 * Constructor
	 *
	 * @param PlacementLayout $layout Reads and stamps a placement's layout.
	 */
	public function __construct(
		private readonly PlacementLayout $layout,
	) {
	}//end __construct()

	/**
	 * Mutate a copy placement in place so its reconcilable fields match
	 * the template placement's current fields (REQ-RESYNC-004 "position
	 * and flags aligned").
	 *
	 * @param WidgetPlacement $copy The copy's placement (mutated).
	 * @param WidgetPlacement $template The template placement to copy
	 *                                  from.
	 *
	 * @return void
	 * @spec openspec/changes/archive/2026-11-24-visibility-dialog-board-sync/specs/conditional-visibility/spec.md#requirement-all-or-one-rule-must-match-req-vis-014
	 * @spec openspec/changes/archive/2026-11-25-template-rollout-choices/specs/admin-templates/spec.md#requirement-req-resync-007-merge-leaves-a-widget-where-the-person-put-it
	 */
	public function apply(
		WidgetPlacement $copy,
		WidgetPlacement $template,
	): void {
		$this->copyLayoutFields(copy: $copy, template: $template);
		$this->copyTileFields(copy: $copy, template: $template);
		$this->copyAcknowledgementFields(copy: $copy, template: $template);
		$copy->setUpdatedAt(
			(new DateTime())->format(format: 'Y-m-d H:i:s')
		);
	}//end apply()

	/**
	 * Copy the layout, title and content fields of a template placement.
	 *
	 * @param WidgetPlacement $copy     The placement written to.
	 * @param WidgetPlacement $template The template placement read from.
	 *
	 * @return void
	 */
	private function copyLayoutFields(WidgetPlacement $copy, WidgetPlacement $template): void {
		$copy->setWidgetId($template->getWidgetId());
		$copy->setGridX($template->getGridX());
		$copy->setGridY($template->getGridY());
		$copy->setGridWidth($template->getGridWidth());
		$copy->setGridHeight($template->getGridHeight());
		$copy->setIsCompulsory($template->getIsCompulsory());
		$copy->setIsVisible($template->getIsVisible());
		$copy->setStyleConfig($template->getStyleConfig());
		$copy->setCustomTitle($template->getCustomTitle());
		$copy->setTextTranslations($template->getTextTranslations());
		$copy->setCustomIcon($template->getCustomIcon());
		$copy->setShowTitle($template->getShowTitle());
		$copy->setSortOrder($template->getSortOrder());
		$copy->setContent($template->getContent());
		$copy->setRuleMatch($template->getRuleMatch());
	}//end copyLayoutFields()

	/**
	 * Copy the tile fields of a template placement.
	 *
	 * @param WidgetPlacement $copy     The placement written to.
	 * @param WidgetPlacement $template The template placement read from.
	 *
	 * @return void
	 */
	private function copyTileFields(WidgetPlacement $copy, WidgetPlacement $template): void {
		$copy->setTileType($template->getTileType());
		$copy->setTileTitle($template->getTileTitle());
		$copy->setTileIcon($template->getTileIcon());
		$copy->setTileIconType($template->getTileIconType());
		$copy->setTileBackgroundColor($template->getTileBackgroundColor());
		$copy->setTileTextColor($template->getTileTextColor());
		$copy->setTileLinkType($template->getTileLinkType());
		$copy->setTileLinkValue($template->getTileLinkValue());
	}//end copyTileFields()

	/**
	 * Copy the acknowledgement fields of a template placement.
	 *
	 * @param WidgetPlacement $copy     The placement written to.
	 * @param WidgetPlacement $template The template placement read from.
	 *
	 * @return void
	 */
	private function copyAcknowledgementFields(WidgetPlacement $copy, WidgetPlacement $template): void {
		$copy->setRequiresAcknowledgement($template->getRequiresAcknowledgement());
		$copy->setAcknowledgementPrompt($template->getAcknowledgementPrompt());
		$copy->setAcknowledgementDeadline($template->getAcknowledgementDeadline());
		$copy->setReacknowledgeOnChange($template->getReacknowledgeOnChange());
		$copy->setAcknowledgementContentVersion($template->getAcknowledgementContentVersion());
		$copy->setAnnouncementKey($template->getAnnouncementKey());
	}//end copyAcknowledgementFields()

	/**
	 * Build a fresh placement for `$dashboardId` cloned from a template
	 * placement, stamping the origin key so future re-syncs recognise it
	 * as template-origin.
	 *
	 * @param WidgetPlacement $template The template placement to clone.
	 * @param int $dashboardId The target copy's dashboard ID.
	 *
	 * @return WidgetPlacement The new (uninserted) placement entity.
	 * @spec openspec/changes/archive/2026-11-24-visibility-dialog-board-sync/specs/conditional-visibility/spec.md#requirement-all-or-one-rule-must-match-req-vis-014
	 * @spec openspec/changes/archive/2026-11-25-template-rollout-choices/specs/admin-templates/spec.md#requirement-req-resync-006-add-only-strategy-adds-new-template-widgets-and-changes-nothing-else
	 */
	public function cloneInto(
		WidgetPlacement $template,
		int $dashboardId,
	): WidgetPlacement {
		$clone = new WidgetPlacement();
		$clone->setDashboardId($dashboardId);
		$this->copyLayoutFields(copy: $clone, template: $template);
		$this->copyTileFields(copy: $clone, template: $template);
		$this->copyAcknowledgementFields(copy: $clone, template: $template);
		$clone->setTemplatePlacementId($template->getId());
		$this->layout->stamp(placement: $clone);

		$now = (new DateTime())->format(format: 'Y-m-d H:i:s');
		$clone->setCreatedAt($now);
		$clone->setUpdatedAt($now);

		return $clone;
	}//end cloneInto()

	/**
	 * Put an added clone on its `add_only` spot and make that its baseline
	 * (REQ-RESYNC-006); without a spot it keeps the template's.
	 *
	 * @param WidgetPlacement                                               $clone The new placement (mutated).
	 * @param array{gridX:int,gridY:int,gridWidth:int,gridHeight:int}|null $spot  The spot, or null.
	 *
	 * @return WidgetPlacement The placement.
	 *
	 * @spec openspec/changes/archive/2026-11-25-template-rollout-choices/specs/admin-templates/spec.md#requirement-req-resync-006-add-only-strategy-adds-new-template-widgets-and-changes-nothing-else
	 */
	public function placed(WidgetPlacement $clone, ?array $spot): WidgetPlacement {
		if ($spot !== null) {
			$this->layout->apply(placement: $clone, rect: $spot);
			$this->layout->stamp(placement: $clone);
		}

		return $clone;
	}//end placed()
}//end class

<?php

/**
 * TemplatePlacementFields test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Service\PlacementLayout;
use OCA\LaunchPad\Service\TemplatePlacementFields;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A re-sync copies a template placement's fields onto a copy, and a clone
 * remembers the template it came from.
 *
 * @spec openspec/changes/archive/2026-11-25-template-rollout-choices/specs/admin-templates/spec.md#requirement-req-resync-007-merge-leaves-a-widget-where-the-person-put-it
 */
#[CoversClass(TemplatePlacementFields::class)]
#[UsesClass(WidgetPlacement::class)]
#[UsesClass(PlacementLayout::class)]
class TemplatePlacementFieldsTest extends TestCase {

	/**
	 * A template placement with every copied field set to a distinct value.
	 *
	 * @return WidgetPlacement The template placement.
	 */
	private function template(): WidgetPlacement {
		$template = new WidgetPlacement();
		$template->setId(41);
		$template->setWidgetId('news');
		$template->setGridX(2);
		$template->setGridY(3);
		$template->setGridWidth(4);
		$template->setGridHeight(5);
		$template->setCustomTitle('Company news');
		$template->setSortOrder(7);
		$template->setContent('{"body":"hello"}');
		$template->setTileType('link');
		$template->setTileTitle('Intranet');
		$template->setTileIcon('home');
		$template->setTileLinkValue('https://intranet.example');
		$template->setRequiresAcknowledgement(1);
		$template->setAcknowledgementPrompt('I have read this');
		$template->setAnnouncementKey('policy-2026');

		return $template;
	}//end template()

	/**
	 * Apply makes the copy carry the template's layout, tile and acknowledgement fields.
	 *
	 * @return void
	 */
	public function testApplyCopiesEveryFieldFamilyAndStampsUpdate(): void {
		$copy = new WidgetPlacement();
		$copy->setWidgetId('old');
		$copy->setGridX(0);
		$copy->setCustomTitle('Mine');

		(new TemplatePlacementFields(layout: new PlacementLayout()))->apply(copy: $copy, template: $this->template());

		self::assertSame('news', $copy->getWidgetId());
		self::assertSame(2, $copy->getGridX());
		self::assertSame(3, $copy->getGridY());
		self::assertSame(4, $copy->getGridWidth());
		self::assertSame(5, $copy->getGridHeight());
		self::assertSame('Company news', $copy->getCustomTitle());
		self::assertSame(7, $copy->getSortOrder());
		self::assertSame('{"body":"hello"}', $copy->getContent());
		self::assertSame('link', $copy->getTileType());
		self::assertSame('Intranet', $copy->getTileTitle());
		self::assertSame('https://intranet.example', $copy->getTileLinkValue());
		self::assertSame(1, $copy->getRequiresAcknowledgement());
		self::assertSame('I have read this', $copy->getAcknowledgementPrompt());
		self::assertSame('policy-2026', $copy->getAnnouncementKey());
		self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string)$copy->getUpdatedAt());
	}//end testApplyCopiesEveryFieldFamilyAndStampsUpdate()

	/**
	 * A clone is on the target dashboard, points at its template and has the layout as its baseline.
	 *
	 * @return void
	 */
	public function testCloneIntoPointsAtTheTemplateAndStampsTheBaseline(): void {
		$layout = new PlacementLayout();
		$clone  = (new TemplatePlacementFields(layout: $layout))->cloneInto(template: $this->template(), dashboardId: 9);

		self::assertSame(9, $clone->getDashboardId());
		self::assertSame(41, $clone->getTemplatePlacementId());
		self::assertSame('news', $clone->getWidgetId());
		self::assertSame('Intranet', $clone->getTileTitle());
		self::assertSame('policy-2026', $clone->getAnnouncementKey());
		self::assertSame($layout->layoutOf(placement: $clone), $clone->getSyncedLayout());
		self::assertSame('2,3,4,5', $clone->getSyncedLayout());
		self::assertNotEmpty($clone->getCreatedAt());
		self::assertSame($clone->getCreatedAt(), $clone->getUpdatedAt());
	}//end testCloneIntoPointsAtTheTemplateAndStampsTheBaseline()

	/**
	 * Placing an added clone moves it to its spot and makes the spot its baseline.
	 *
	 * @return void
	 */
	public function testPlacedMovesCloneToItsSpotAndRebasesIt(): void {
		$fields = new TemplatePlacementFields(layout: new PlacementLayout());
		$clone  = $fields->cloneInto(template: $this->template(), dashboardId: 9);

		$placed = $fields->placed(clone: $clone, spot: ['gridX' => 0, 'gridY' => 10, 'gridWidth' => 6, 'gridHeight' => 2]);

		self::assertSame($clone, $placed);
		self::assertSame(10, $placed->getGridY());
		self::assertSame(6, $placed->getGridWidth());
		self::assertSame('0,10,6,2', $placed->getSyncedLayout());
	}//end testPlacedMovesCloneToItsSpotAndRebasesIt()

	/**
	 * Without a spot the clone keeps the template's place and baseline.
	 *
	 * @return void
	 */
	public function testPlacedWithoutSpotChangesNothing(): void {
		$fields = new TemplatePlacementFields(layout: new PlacementLayout());
		$clone  = $fields->cloneInto(template: $this->template(), dashboardId: 9);

		$placed = $fields->placed(clone: $clone, spot: null);

		self::assertSame(3, $placed->getGridY());
		self::assertSame('2,3,4,5', $placed->getSyncedLayout());
	}//end testPlacedWithoutSpotChangesNothing()
}//end class

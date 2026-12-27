<?php

/**
 * PlacementFieldCopyTest
 *
 * What a forked placement carries over from its source: layout, tile and
 * acknowledgement fields (REQ-DASH-020, REQ-DASH-022, REQ-ACK-001).
 *
 * @category  Test
 * @package   Unit\Db
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-24-visibility-dialog-board-sync/specs/conditional-visibility/spec.md#requirement-all-or-one-rule-must-match-req-vis-014
 */

declare(strict_types=1);

namespace Unit\Db;

use OCA\LaunchPad\Db\PlacementFieldCopy;
use OCA\LaunchPad\Db\WidgetPlacement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PlacementFieldCopy::class)]
#[UsesClass(WidgetPlacement::class)]
class PlacementFieldCopyTest extends TestCase {

	/**
	 * A placement with every copied field set to a distinct value.
	 *
	 * @return WidgetPlacement
	 */
	private static function source(): WidgetPlacement {
		$row = new WidgetPlacement();
		$row->setWidgetId('nc-widget');
		$row->setGridX(3);
		$row->setGridY(4);
		$row->setGridWidth(6);
		$row->setGridHeight(2);
		$row->setCustomTitle('Mijn titel');
		$row->setSortOrder(7);
		$row->setRuleMatch('any');
		$row->setTileType('link');
		$row->setTileTitle('Portaal');
		$row->setTileIcon('/apps/launchpad/resource/icon.svg');
		$row->setTileIconType('url');
		$row->setTileBackgroundColor('#112233');
		$row->setTileTextColor('#ffffff');
		$row->setTileLinkType('url');
		$row->setTileLinkValue('https://example.nl');
		$row->setContent('{"widgetId":"weather"}');
		$row->setAnnouncementKey('ann-2026-12');
		$row->setAcknowledgementPrompt('Ik heb dit gelezen');
		$row->setAcknowledgementContentVersion(3);

		return $row;
	}//end source()

	/**
	 * The trait's private copy steps, called through a throwaway holder.
	 *
	 * @param string $method The copy step.
	 * @param WidgetPlacement $row The source.
	 * @param WidgetPlacement $clone The clone.
	 *
	 * @return void
	 */
	private static function copy(string $method, WidgetPlacement $row, WidgetPlacement $clone): void {
		$holder = new class () {
			use PlacementFieldCopy;

			/**
			 * Call one of the trait's private steps.
			 *
			 * @param string $method The step.
			 * @param WidgetPlacement $row The source.
			 * @param WidgetPlacement $clone The clone.
			 *
			 * @return void
			 */
			public function run(string $method, WidgetPlacement $row, WidgetPlacement $clone): void {
				$this->$method($row, $clone);
			}//end run()
		};
		$holder->run($method, $row, $clone);
	}//end copy()

	/**
	 * The layout step copies widget, grid, title, order and how the visibility rules combine.
	 *
	 * @return void
	 */
	public function testTheLayoutStepCopiesGridTitleOrderAndRuleMatch(): void {
		$row   = self::source();
		$clone = new WidgetPlacement();

		self::copy('copyLayout', $row, $clone);

		$this->assertSame('nc-widget', $clone->getWidgetId());
		$this->assertSame([3, 4, 6, 2], [$clone->getGridX(), $clone->getGridY(), $clone->getGridWidth(), $clone->getGridHeight()]);
		$this->assertSame('Mijn titel', $clone->getCustomTitle());
		$this->assertSame(7, $clone->getSortOrder());
		$this->assertSame('any', $clone->getRuleMatch());
		$this->assertNull($clone->getTileTitle(), 'The layout step leaves the tile fields alone.');
	}//end testTheLayoutStepCopiesGridTitleOrderAndRuleMatch()

	/**
	 * The tile step copies the tile and the widget content, keeping the shared icon URL.
	 *
	 * @return void
	 */
	public function testTheTileStepCopiesTheTileAndTheWidgetContent(): void {
		$row   = self::source();
		$clone = new WidgetPlacement();

		self::copy('copyTile', $row, $clone);

		$this->assertSame('link', $clone->getTileType());
		$this->assertSame('Portaal', $clone->getTileTitle());
		$this->assertSame('/apps/launchpad/resource/icon.svg', $clone->getTileIcon());
		$this->assertSame('#112233', $clone->getTileBackgroundColor());
		$this->assertSame('https://example.nl', $clone->getTileLinkValue());
		$this->assertSame('{"widgetId":"weather"}', $clone->getContent(), 'Dropping the content would fork the widget into a sourceless state.');
		$this->assertNotSame('nc-widget', $clone->getWidgetId(), 'The tile step leaves the layout alone.');
	}//end testTheTileStepCopiesTheTileAndTheWidgetContent()

	/**
	 * The acknowledgement step keeps the announcement identity and the requirement.
	 *
	 * @return void
	 */
	public function testTheAcknowledgementStepKeepsTheAnnouncementKey(): void {
		$row   = self::source();
		$clone = new WidgetPlacement();

		self::copy('copyAcknowledgement', $row, $clone);

		$this->assertSame('ann-2026-12', $clone->getAnnouncementKey());
		$this->assertSame('Ik heb dit gelezen', $clone->getAcknowledgementPrompt());
		$this->assertSame(3, $clone->getAcknowledgementContentVersion());
		$this->assertNull($clone->getCustomTitle(), 'The acknowledgement step leaves the layout alone.');
	}//end testTheAcknowledgementStepKeepsTheAnnouncementKey()
}//end class

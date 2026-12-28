<?php

/**
 * PlacementFieldCopy Test
 *
 * The field copy a dashboard fork uses: every layout, tile and
 * acknowledgement field of a placement reaches the clone, and fields outside
 * the three groups stay the clone's own.
 *
 * @category Test
 * @package  OCA\LaunchPad\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Db;

use OCA\LaunchPad\Db\PlacementFieldCopy;
use OCA\LaunchPad\Db\WidgetPlacement;
use PHPUnit\Framework\TestCase;

class PlacementFieldCopyTest extends TestCase {

	/**
	 * A host that exposes the trait's private copies.
	 *
	 * @var object
	 */
	private object $copier;

	/**
	 * Build the trait host.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->copier = new class {
			use PlacementFieldCopy {
				copyLayout as public;
				copyTile as public;
				copyAcknowledgement as public;
			}
		};
	}//end setUp()

	/**
	 * A source placement with a non-default value in every copied field.
	 *
	 * @return WidgetPlacement
	 */
	private function source(): WidgetPlacement {
		$row = new WidgetPlacement();
		$row->setDashboardId(7);
		$row->setWidgetId('nc-widget');
		$row->setGridX(3);
		$row->setGridY(5);
		$row->setGridWidth(6);
		$row->setGridHeight(2);
		$row->setIsCompulsory(1);
		$row->setIsVisible(0);
		$row->setStyleConfig('{"background":"#123456"}');
		$row->setCustomTitle('Team news');
		$row->setCustomIcon('icon-news');
		$row->setShowTitle(0);
		$row->setSortOrder(9);
		$row->setRuleMatch(WidgetPlacement::RULE_MATCH_ALL);
		$row->setTileType('link');
		$row->setTileTitle('Intranet');
		$row->setTileIcon('/apps/launchpad/resource/42');
		$row->setTileIconType('url');
		$row->setTileBackgroundColor('#ff0000');
		$row->setTileTextColor('#ffffff');
		$row->setTileLinkType('url');
		$row->setTileLinkValue('https://intranet.example');
		$row->setContent('{"widgetId":"activity"}');
		$row->setRequiresAcknowledgement(1);
		$row->setAcknowledgementPrompt('Read the policy');
		$row->setAcknowledgementDeadline('2027-01-31');
		$row->setReacknowledgeOnChange(1);
		$row->setAcknowledgementContentVersion(4);
		$row->setAnnouncementKey('policy-2027');
		return $row;
	}//end source()

	/**
	 * The layout copy carries the widget, the grid, the style and the rule match.
	 *
	 * @return void
	 */
	public function testCopyLayoutCarriesEveryLayoutField(): void {
		$clone = new WidgetPlacement();
		$this->copier->copyLayout($this->source(), $clone);

		$this->assertSame(expected: 'nc-widget', actual: $clone->getWidgetId());
		$this->assertSame(expected: [3, 5, 6, 2], actual: [$clone->getGridX(), $clone->getGridY(), $clone->getGridWidth(), $clone->getGridHeight()]);
		$this->assertSame(expected: 1, actual: $clone->getIsCompulsory());
		$this->assertSame(expected: 0, actual: $clone->getIsVisible());
		$this->assertSame(expected: '{"background":"#123456"}', actual: $clone->getStyleConfig());
		$this->assertSame(expected: 'Team news', actual: $clone->getCustomTitle());
		$this->assertSame(expected: 'icon-news', actual: $clone->getCustomIcon());
		$this->assertSame(expected: 0, actual: $clone->getShowTitle());
		$this->assertSame(expected: 9, actual: $clone->getSortOrder());
		$this->assertSame(expected: WidgetPlacement::RULE_MATCH_ALL, actual: $clone->getRuleMatch());
	}//end testCopyLayoutCarriesEveryLayoutField()

	/**
	 * The layout copy leaves the tile, the content and the dashboard alone.
	 *
	 * @return void
	 */
	public function testCopyLayoutLeavesOtherFieldsAlone(): void {
		$clone = new WidgetPlacement();
		$clone->setDashboardId(99);
		$this->copier->copyLayout($this->source(), $clone);

		$this->assertSame(expected: 99, actual: $clone->getDashboardId());
		$this->assertNull(actual: $clone->getTileType());
		$this->assertNull(actual: $clone->getContent());
		$this->assertNull(actual: $clone->getAnnouncementKey());
	}//end testCopyLayoutLeavesOtherFieldsAlone()

	/**
	 * The tile copy carries every tile field and the widget content, and the
	 * icon keeps the shared resource URL.
	 *
	 * @return void
	 */
	public function testCopyTileCarriesTileFieldsAndContent(): void {
		$clone = new WidgetPlacement();
		$this->copier->copyTile($this->source(), $clone);

		$this->assertSame(expected: 'link', actual: $clone->getTileType());
		$this->assertSame(expected: 'Intranet', actual: $clone->getTileTitle());
		$this->assertSame(expected: '/apps/launchpad/resource/42', actual: $clone->getTileIcon());
		$this->assertSame(expected: 'url', actual: $clone->getTileIconType());
		$this->assertSame(expected: '#ff0000', actual: $clone->getTileBackgroundColor());
		$this->assertSame(expected: '#ffffff', actual: $clone->getTileTextColor());
		$this->assertSame(expected: 'url', actual: $clone->getTileLinkType());
		$this->assertSame(expected: 'https://intranet.example', actual: $clone->getTileLinkValue());
		$this->assertSame(expected: '{"widgetId":"activity"}', actual: $clone->getContent());
		$this->assertSame(expected: '', actual: $clone->getWidgetId());
	}//end testCopyTileCarriesTileFieldsAndContent()

	/**
	 * The acknowledgement copy carries the requirement and keeps the shared
	 * announcement key.
	 *
	 * @return void
	 */
	public function testCopyAcknowledgementKeepsTheAnnouncementIdentity(): void {
		$clone = new WidgetPlacement();
		$this->copier->copyAcknowledgement($this->source(), $clone);

		$this->assertSame(expected: 1, actual: $clone->getRequiresAcknowledgement());
		$this->assertSame(expected: 'Read the policy', actual: $clone->getAcknowledgementPrompt());
		$this->assertSame(expected: '2027-01-31', actual: $clone->getAcknowledgementDeadline());
		$this->assertSame(expected: 1, actual: $clone->getReacknowledgeOnChange());
		$this->assertSame(expected: 4, actual: $clone->getAcknowledgementContentVersion());
		$this->assertSame(expected: 'policy-2027', actual: $clone->getAnnouncementKey());
		$this->assertNull(actual: $clone->getTileType());
	}//end testCopyAcknowledgementKeepsTheAnnouncementIdentity()
}//end class

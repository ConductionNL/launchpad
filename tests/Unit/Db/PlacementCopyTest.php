<?php

/**
 * Unit tests for PlacementCopy and PlacementFieldCopy.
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

namespace OCA\LaunchPad\Tests\Unit\Db;

use OCA\LaunchPad\Db\PlacementCopy;
use OCA\LaunchPad\Db\PlacementFieldCopy;
use OCA\LaunchPad\Db\WidgetPlacement;
use PHPUnit\Framework\TestCase;

/**
 * A fork keeps every layout, tile and acknowledgement field of its source.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
class PlacementCopyTest extends TestCase {

	/**
	 * The fields a fork keeps, with a value for each that is distinct from the empty default.
	 *
	 * @var array<string, mixed>
	 */
	private const FIELDS = [
		'layout'          => [
			'WidgetId'      => 'weather',
			'GridX'         => 3,
			'GridY'         => 4,
			'GridWidth'     => 5,
			'GridHeight'    => 6,
			'IsCompulsory'  => 1,
			'IsVisible'     => 0,
			'StyleConfig'   => '{"color":"red"}',
			'CustomTitle'   => 'My weather',
			'CustomIcon'    => 'sun',
			'ShowTitle'     => 0,
			'SortOrder'     => 9,
			'RuleMatch'     => 'any',
		],
		'tile'            => [
			'TileType'            => 'link',
			'TileTitle'           => 'Docs',
			'TileIcon'            => '/apps/launchpad/resource/1',
			'TileIconType'        => 'url',
			'TileBackgroundColor' => '#112233',
			'TileTextColor'       => '#ffffff',
			'TileLinkType'        => 'external',
			'TileLinkValue'       => 'https://example.org',
			'Content'             => '{"widgetId":"x"}',
		],
		'acknowledgement' => [
			'RequiresAcknowledgement'       => 1,
			'AcknowledgementPrompt'         => 'I have read this',
			'AcknowledgementDeadline'       => '2027-01-31',
			'ReacknowledgeOnChange'         => 1,
			'AcknowledgementContentVersion' => 4,
			'AnnouncementKey'               => 'ann-1',
		],
	];

	/**
	 * A placement with every kept field set.
	 *
	 * @return WidgetPlacement
	 */
	private function source(): WidgetPlacement {
		$row = new WidgetPlacement();
		foreach (self::FIELDS as $group) {
			foreach ($group as $name => $value) {
				$row->{'set' . $name}($value);
			}
		}

		return $row;
	}//end source()

	/**
	 * Assert that the clone holds the given group's values.
	 *
	 * @param WidgetPlacement $clone The clone.
	 * @param string          $group The field group.
	 *
	 * @return void
	 */
	private function assertGroupCopied(WidgetPlacement $clone, string $group): void {
		foreach (self::FIELDS[$group] as $name => $value) {
			self::assertSame($value, $clone->{'get' . $name}(), $name . ' is copied');
		}
	}//end assertGroupCopied()

	/**
	 * The copy carries every field of every group.
	 *
	 * @return void
	 */
	public function testIntoCopiesEveryKeptField(): void {
		$clone = new WidgetPlacement();
		(new PlacementCopy())->into($this->source(), $clone);

		foreach (array_keys(self::FIELDS) as $group) {
			$this->assertGroupCopied($clone, $group);
		}
	}//end testIntoCopiesEveryKeptField()

	/**
	 * The copy does not change the source, and leaves the clone's identity alone.
	 *
	 * @return void
	 */
	public function testIntoLeavesTheSourceAndTheCloneIdentityAlone(): void {
		$row   = $this->source();
		$clone = new WidgetPlacement();
		$clone->setDashboardId(42);
		(new PlacementCopy())->into($row, $clone);

		self::assertSame(42, $clone->getDashboardId());
		self::assertSame('weather', $row->getWidgetId());
		self::assertSame('ann-1', $row->getAnnouncementKey());
	}//end testIntoLeavesTheSourceAndTheCloneIdentityAlone()

	/**
	 * The trait's three steps each copy their own group and no other.
	 *
	 * @return void
	 */
	public function testTheTraitStepsCopyOneGroupEach(): void {
		$copier = new class () {
			use PlacementFieldCopy;

			/**
			 * Run one copy step.
			 *
			 * @param string          $step  The step method.
			 * @param WidgetPlacement $row   The source.
			 * @param WidgetPlacement $clone The clone.
			 *
			 * @return void
			 */
			public function run(string $step, WidgetPlacement $row, WidgetPlacement $clone): void {
				$this->$step($row, $clone);
			}//end run()
		};
		$steps = ['layout' => 'copyLayout', 'tile' => 'copyTile', 'acknowledgement' => 'copyAcknowledgement'];

		foreach ($steps as $group => $step) {
			$clone = new WidgetPlacement();
			$copier->run($step, $this->source(), $clone);
			$this->assertGroupCopied($clone, $group);
			foreach (array_diff(array_keys(self::FIELDS), [$group]) as $other) {
				$name = array_key_first(self::FIELDS[$other]);
				self::assertNotSame(self::FIELDS[$other][$name], $clone->{'get' . $name}(), $name . ' stays untouched by ' . $step);
			}
		}
	}//end testTheTraitStepsCopyOneGroupEach()
}//end class

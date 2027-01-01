<?php

/**
 * PlacementSnapshotFieldsTest
 *
 * Restoring a snapshot sets each field it carries: blobs decoded, a plain
 * field through its magic setter, an unknown field ignored.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-readers-always-get-the-published-version-req-pub-003
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Service\PlacementSnapshotFields;
use PHPUnit\Framework\TestCase;

/**
 * Tests for PlacementSnapshotFields.
 *
 * @covers \OCA\LaunchPad\Service\PlacementSnapshotFields
 * @uses \OCA\LaunchPad\Db\WidgetPlacement
 * @uses \OCA\LaunchPad\Support\WidgetTexts
 */
class PlacementSnapshotFieldsTest extends TestCase {

	/**
	 * A plain field goes through its magic setter (method_exists() is false for it).
	 *
	 * @return void
	 */
	public function testAPlainFieldIsSetThroughItsMagicSetter(): void {
		$placement = new WidgetPlacement();
		(new PlacementSnapshotFields(entity: $placement))->apply(fields: ['widgetId' => 'calendar', 'gridWidth' => 6]);

		$this->assertSame(expected: 'calendar', actual: $placement->getWidgetId());
		$this->assertSame(expected: 6, actual: $placement->getGridWidth());
	}//end testAPlainFieldIsSetThroughItsMagicSetter()

	/**
	 * A blob field arrives decoded and is stored as JSON, not as "Array".
	 *
	 * @return void
	 */
	public function testABlobFieldIsStoredDecoded(): void {
		$placement = new WidgetPlacement();
		(new PlacementSnapshotFields(entity: $placement))->apply(fields: ['styleConfig' => ['color' => 'red']]);

		$this->assertSame(expected: ['color' => 'red'], actual: $placement->getStyleConfigArray());
	}//end testABlobFieldIsStoredDecoded()

	/**
	 * A field the entity does not have is ignored instead of hitting __call.
	 *
	 * @return void
	 */
	public function testAnUnknownFieldIsIgnored(): void {
		$placement = new WidgetPlacement();
		(new PlacementSnapshotFields(entity: $placement))->apply(fields: ['noSuchColumn' => 'x']);

		$this->assertSame(expected: [], actual: $placement->getUpdatedFields());
	}//end testAnUnknownFieldIsIgnored()
}//end class

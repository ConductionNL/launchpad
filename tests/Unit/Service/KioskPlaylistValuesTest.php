<?php

/**
 * KioskPlaylistValuesTest
 *
 * Unit tests for KioskPlaylistValues: the dwell and refresh clamps, the
 * transition check and reading one raw playlist entry.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/dashboard-kiosk-mode/tasks.md#task-8
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Service\KioskPlaylistValues;
use OCA\LaunchPad\Service\KioskService;
use PHPUnit\Framework\TestCase;

/**
 * The value rules a playlist is stored with.
 */
class KioskPlaylistValuesTest extends TestCase {

	/**
	 * The rules under test.
	 *
	 * @var KioskPlaylistValues
	 */
	private KioskPlaylistValues $values;

	/**
	 * Build the rules.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->values = new KioskPlaylistValues();
	}//end setUp()

	/**
	 * A known transition passes; an unknown one is refused, naming the allowed ones.
	 *
	 * @return void
	 */
	public function testTransitionPassesAKnownOneAndRefusesAnUnknownOne(): void {
		foreach (KioskPlaylistValues::TRANSITIONS as $transition) {
			$this->assertSame(expected: $transition, actual: $this->values->transition(transition: $transition));
		}

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('transition must be one of: instant, fade, scroll, build');
		$this->values->transition(transition: 'spin');
	}//end testTransitionPassesAKnownOneAndRefusesAnUnknownOne()

	/**
	 * A refresh is clamped to its bounds, and zero or less is the default.
	 *
	 * @return void
	 */
	public function testRefreshIsClampedAndDefaultsWhenNotPositive(): void {
		$this->assertSame(expected: 300, actual: $this->values->refresh(refresh: 0));
		$this->assertSame(expected: 300, actual: $this->values->refresh(refresh: -5));
		$this->assertSame(expected: 30, actual: $this->values->refresh(refresh: 1));
		$this->assertSame(expected: 120, actual: $this->values->refresh(refresh: 120));
		$this->assertSame(expected: 86400, actual: $this->values->refresh(refresh: 999999));
	}//end testRefreshIsClampedAndDefaultsWhenNotPositive()

	/**
	 * An entry's dashboard UUID is read as a string, and is empty when the entry has none.
	 *
	 * @return void
	 */
	public function testEntryUuidReadsTheDashboardOrIsEmpty(): void {
		$this->assertSame(expected: 'd-1', actual: $this->values->entryUuid(entry: ['dashboardUuid' => 'd-1']));
		$this->assertSame(expected: '42', actual: $this->values->entryUuid(entry: ['dashboardUuid' => 42]));
		$this->assertSame(expected: '', actual: $this->values->entryUuid(entry: ['dwellSeconds' => 20]));
		$this->assertSame(expected: '', actual: $this->values->entryUuid(entry: 'd-1'));
	}//end testEntryUuidReadsTheDashboardOrIsEmpty()

	/**
	 * An entry's dwell time is clamped to its bounds, and is the minimum when the entry has none.
	 *
	 * @return void
	 */
	public function testEntryDwellIsClampedAndDefaultsToTheMinimum(): void {
		$this->assertSame(expected: 10, actual: $this->values->entryDwell(entry: ['dashboardUuid' => 'd-1']));
		$this->assertSame(expected: 10, actual: $this->values->entryDwell(entry: 'd-1'));
		$this->assertSame(expected: 10, actual: $this->values->entryDwell(entry: ['dwellSeconds' => 2]));
		$this->assertSame(expected: 45, actual: $this->values->entryDwell(entry: ['dwellSeconds' => '45']));
		$this->assertSame(expected: 86400, actual: $this->values->entryDwell(entry: ['dwellSeconds' => 100000]));
	}//end testEntryDwellIsClampedAndDefaultsToTheMinimum()

	/**
	 * KioskService keeps its public constants, now taken from these rules.
	 *
	 * @return void
	 */
	public function testKioskServiceKeepsItsConstants(): void {
		$this->assertSame(expected: 10, actual: KioskService::DWELL_MIN);
		$this->assertSame(expected: 86400, actual: KioskService::DWELL_MAX);
		$this->assertSame(expected: 30, actual: KioskService::REFRESH_MIN);
		$this->assertSame(expected: 86400, actual: KioskService::REFRESH_MAX);
		$this->assertSame(expected: 300, actual: KioskService::REFRESH_DEFAULT);
		$this->assertSame(expected: KioskPlaylistValues::TRANSITIONS, actual: KioskService::TRANSITIONS);
	}//end testKioskServiceKeepsItsConstants()
}//end class

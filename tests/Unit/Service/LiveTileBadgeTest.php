<?php

/**
 * LiveTileBadge unit tests (live tile threshold badges).
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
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

namespace OCA\LaunchPad\Tests\Unit\Service;

use OCA\LaunchPad\Service\LiveTileBadge;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The badge a live tile shows for a value, from its thresholds.
 *
 * @spec openspec/specs/live-data-tile-widget/spec.md
 */
#[CoversClass(LiveTileBadge::class)]
class LiveTileBadgeTest extends TestCase {

	/**
	 * A badge config with three tiers, given out of order.
	 *
	 * @return array<string, mixed>
	 */
	private function badge(): array {
		return ['thresholds' => [
			['max' => 100, 'state' => 'alert', 'label' => 'Too many'],
			['max' => 10, 'state' => 'ok', 'label' => 'Fine'],
			['max' => 50, 'state' => 'warn'],
		]];
	}

	public function testTheFirstTierByMaxHoldingTheValueWinsWhateverTheConfigOrder(): void {
		$badge = new LiveTileBadge();

		$this->assertSame(['state' => 'ok', 'label' => 'Fine'], $badge->forValue(value: 3, badge: $this->badge()));
		$this->assertSame(['state' => 'ok', 'label' => 'Fine'], $badge->forValue(value: '10', badge: $this->badge()));
		$this->assertSame(['state' => 'warn', 'label' => 'Warn'], $badge->forValue(value: 10.5, badge: $this->badge()));
		$this->assertSame(['state' => 'alert', 'label' => 'Too many'], $badge->forValue(value: 100, badge: $this->badge()));
	}

	public function testAValueAboveEveryTierShowsTheHighestTier(): void {
		$this->assertSame(
			['state' => 'alert', 'label' => 'Too many'],
			(new LiveTileBadge())->forValue(value: 5000, badge: $this->badge())
		);
	}

	public function testNoThresholdsOrANonNumericValueShowNoBadge(): void {
		$badge = new LiveTileBadge();

		$this->assertNull($badge->forValue(value: 5, badge: []));
		$this->assertNull($badge->forValue(value: 5, badge: ['thresholds' => []]));
		$this->assertNull($badge->forValue(value: 5, badge: ['thresholds' => 'x']));
		$this->assertNull($badge->forValue(value: 'many', badge: $this->badge()));
		$this->assertNull($badge->forValue(value: null, badge: $this->badge()));
	}

	public function testAnUnknownStateFallsBackToOkAndTheLabelDefaultsToTheState(): void {
		$badge = new LiveTileBadge();

		$this->assertSame(
			['state' => 'ok', 'label' => 'Boom'],
			$badge->forValue(value: 1, badge: ['thresholds' => [['max' => 5, 'state' => 'explode', 'label' => 'Boom']]])
		);
		$this->assertSame(
			['state' => 'ok', 'label' => 'Ok'],
			$badge->forValue(value: 1, badge: ['thresholds' => [['max' => 5]]])
		);
	}

	public function testAMalformedThresholdEntryIsIgnoredWithoutAnError(): void {
		$thresholds = $this->badge()['thresholds'];
		$badge = new LiveTileBadge();
		$malformed = ['thresholds' => array_merge(['oops', 7, null], $thresholds, ['trailing'])];

		$this->assertSame(['state' => 'ok', 'label' => 'Fine'], $badge->forValue(value: 3, badge: $malformed));
		$this->assertSame(['state' => 'alert', 'label' => 'Too many'], $badge->forValue(value: 5000, badge: $malformed), 'the highest tier is the last valid one');
		$this->assertNull($badge->forValue(value: 3, badge: ['thresholds' => ['oops', 7]]));
	}
}

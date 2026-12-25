<?php

/**
 * VersionStates Test
 *
 * Comparable placements of a decoded version snapshot.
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

use OCA\LaunchPad\Service\VersionStates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Service\VersionStates::class)]
class VersionStatesTest extends TestCase {

	/**
	 * Placements compare without their ids and timestamps, sorted, and a
	 * snapshot entry that is not an object is skipped.
	 *
	 * @return void
	 */
	public function testComparablePlacementsDropIdentityAndSkipNonObjects(): void {
		$payload = [
			'placements' => [
				['id' => 2, 'dashboardId' => 7, 'widgetId' => 'notes', 'gridX' => 1, 'createdAt' => 'a', 'updatedAt' => 'b'],
				'junk',
				['gridX' => 0, 'widgetId' => 'clock', 'id' => 1],
			],
		];

		$this->assertSame(
			['{"gridX":0,"widgetId":"clock"}', '{"gridX":1,"widgetId":"notes"}'],
			(new VersionStates())->comparablePlacements(payload: $payload)
		);
		$this->assertSame([], (new VersionStates())->comparablePlacements(payload: 'not a snapshot'));
	}//end testComparablePlacementsDropIdentityAndSkipNonObjects()
}//end class

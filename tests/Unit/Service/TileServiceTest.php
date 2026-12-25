<?php

/**
 * TileService test
 *
 * Pins that a user's tiles are read from the tile mapper.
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

use OCA\LaunchPad\Db\Tile;
use OCA\LaunchPad\Db\TileMapper;
use OCA\LaunchPad\Service\TileService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Service\TileService::class)]
class TileServiceTest extends TestCase {

	public function testAUsersTilesComeFromTheMapper(): void {
		$tiles  = [$this->createMock(Tile::class), $this->createMock(Tile::class)];
		$mapper = $this->createMock(TileMapper::class);
		$mapper->expects($this->once())->method('findByUserId')->with('noor')->willReturn($tiles);

		$this->assertSame(expected: $tiles, actual: (new TileService(tileMapper: $mapper))->getUserTiles(userId: 'noor'));
	}//end testAUsersTilesComeFromTheMapper()
}//end class

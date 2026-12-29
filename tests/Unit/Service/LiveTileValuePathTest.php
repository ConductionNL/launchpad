<?php

/**
 * Unit tests for LiveTileValuePath.
 *
 * @category  Test
 * @package   Unit\Service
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

namespace Unit\Service;

use OCA\LaunchPad\Service\LiveTileValuePath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The live data tile's JSONPath-lite reader.
 *
 * @spec openspec/specs/live-data-tile-widget/spec.md
 */
class LiveTileValuePathTest extends TestCase {

	/**
	 * Expression and the value it reads from the sample answer.
	 *
	 * @return array<string, array{0: string, 1: mixed}>
	 */
	public static function reads(): array {
		return [
			'property'          => ['$.data.open', 7],
			'index then key'    => ['$.items[1].name', 'b'],
			'whole list'        => ['$.items', [['name' => 'a'], ['name' => 'b']]],
			'missing key'       => ['$.data.closed', null],
			'index out of range' => ['$.items[5].name', null],
			'no dollar'         => ['data.open', null],
			'malformed'         => ['$.items[x', null],
		];
	}//end reads()

	/**
	 * An expression reads its value, or null when it does not resolve.
	 *
	 * @param string $expr     The expression.
	 * @param mixed  $expected The value read.
	 *
	 * @return void
	 */
	#[DataProvider('reads')]
	public function testAnExpressionReadsItsValue(string $expr, mixed $expected): void {
		$answer = ['data' => ['open' => 7], 'items' => [['name' => 'a'], ['name' => 'b']]];

		$this->assertSame(expected: $expected, actual: (new LiveTileValuePath())->extract(data: $answer, expr: $expr));
	}//end testAnExpressionReadsItsValue()
}//end class

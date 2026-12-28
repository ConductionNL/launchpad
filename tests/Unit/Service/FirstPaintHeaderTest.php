<?php

/**
 * FirstPaintHeaderTest
 *
 * Unit tests for FirstPaintHeader: the title widget, the greeting row and the plain page header.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\FirstPaintHeader;
use OCA\LaunchPad\Service\TitlePlacementService;
use PHPUnit\Framework\TestCase;

/**
 * Which header the first paint draws.
 */
class FirstPaintHeaderTest extends TestCase {

	/**
	 * Without a title or grounded header placement, the header is the dashboard's name and line.
	 *
	 * @return void
	 */
	public function testAPlainPageShowsTheDashboardsNameAndLine(): void {
		$header = (new FirstPaintHeader())->forPage(
			dashboard: ['name' => 'Start', 'description' => 'Our day'],
			placements: [['widgetId' => 'header', 'content' => ['ground' => false]]]
		);

		$this->assertSame(expected: ['page', 'Start', 'Our day', '', ''], actual: [$header['mode'], $header['name'], $header['description'], $header['groundId'], $header['title']]);
		$this->assertSame(expected: TitlePlacementService::HEIGHT, actual: $header['height']);
	}//end testAPlainPageShowsTheDashboardsNameAndLine()

	/**
	 * A grounded header placement makes a greeting row, titled by the dashboard's name when its own title is blank.
	 *
	 * @return void
	 */
	public function testAGroundedHeaderMakesAGreetingRow(): void {
		$header = (new FirstPaintHeader())->forPage(
			dashboard: ['name' => 'Start'],
			placements: [['id' => 7, 'widgetId' => 'header', 'content' => ['ground' => true, 'title' => '  ']]]
		);

		$this->assertSame(expected: ['greeting', '7', 'Start'], actual: [$header['mode'], $header['groundId'], $header['title']]);
	}//end testAGroundedHeaderMakesAGreetingRow()

	/**
	 * The title widget wins over a greeting row, with its switches defaulting to on and its own height.
	 *
	 * @return void
	 */
	public function testTheTitleWidgetWins(): void {
		$header = (new FirstPaintHeader())->forPage(
			dashboard: ['name' => 'Start'],
			placements: [
				['id' => 1, 'widgetId' => 'header', 'content' => ['ground' => true]],
				['id' => 2, 'widgetId' => TitlePlacementService::WIDGET_ID, 'gridHeight' => 1, 'content' => ['showWeek' => false, 'heading' => 'greeting', 'other' => 'x']],
			]
		);

		$this->assertSame(expected: ['title', '2', 'Start', 1], actual: [$header['mode'], $header['groundId'], $header['title'], $header['height']]);
		$this->assertSame(
			expected: ['subline' => TitlePlacementService::SUBLINE_GREETING, 'greeting' => true, 'showDate' => true, 'showWeek' => false, 'heading' => 'greeting'],
			actual: $header['content']
		);
	}//end testTheTitleWidgetWins()
}//end class

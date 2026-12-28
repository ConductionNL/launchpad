<?php

/**
 * SeedCountSourceTest
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Support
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

namespace Unit\Support;

use OCA\LaunchPad\Support\SeedCountSource;
use PHPUnit\Framework\TestCase;

/**
 * Which count sources a seed may declare, and what a tile stores for each.
 */
class SeedCountSourceTest extends TestCase {
	public function testADashboardWidgetBecomesAnNcWidgetSource(): void {
		$this->assertSame(
			['type' => 'nc-widget', 'widgetId' => 'spreed'],
			(new SeedCountSource())->resolve(['dashboardWidget' => 'spreed'])
		);
	}

	public function testARegisterSourceKeepsItsFilterOrGetsAnEmptyOne(): void {
		$source = new SeedCountSource();

		$this->assertSame(
			['type' => 'register', 'register' => 'r', 'schema' => 's', 'filter' => ['status' => 'open']],
			$source->resolve(['register' => 'r', 'schema' => 's', 'filter' => ['status' => 'open']])
		);
		$this->assertSame(
			['type' => 'register', 'register' => 'r', 'schema' => 's', 'filter' => []],
			$source->resolve(['register' => 'r', 'schema' => 's', 'filter' => 'not-a-list'])
		);
	}

	public function testAnythingElseHasNoSource(): void {
		$source = new SeedCountSource();

		$this->assertNull($source->resolve(null));
		$this->assertNull($source->resolve('spreed'));
		$this->assertNull($source->resolve(['dashboardWidget' => '']));
		$this->assertNull($source->resolve(['register' => 'r']));
	}
}

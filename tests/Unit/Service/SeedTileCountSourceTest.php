<?php

/**
 * SeedTileCountSourceTest
 *
 * Turning a seed tile count source into its stored shape.
 *
 * @category  Test
 * @package   Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\SeedTileCountSource;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for SeedTileCountSource.
 */
class SeedTileCountSourceTest extends TestCase {

	/**
	 * A dashboard widget source wins; a register and schema keep their
	 * filter or get an empty one.
	 *
	 * @return void
	 */
	public function testSourcesAreNormalised(): void {
		$sources = new SeedTileCountSource();

		$this->assertSame(['type' => 'nc-widget', 'widgetId' => 'mail'], $sources->normalise(['dashboardWidget' => 'mail', 'register' => 'r', 'schema' => 's']));
		$this->assertSame(
			['type' => 'register', 'register' => 'hr', 'schema' => 'leave', 'filter' => ['status' => 'open']],
			$sources->normalise(['register' => 'hr', 'schema' => 'leave', 'filter' => ['status' => 'open']])
		);
		$this->assertSame(
			['type' => 'register', 'register' => 'hr', 'schema' => 'leave', 'filter' => []],
			$sources->normalise(['register' => 'hr', 'schema' => 'leave', 'filter' => 'open'])
		);
	}//end testSourcesAreNormalised()

	/**
	 * Anything else is no source.
	 *
	 * @return void
	 */
	public function testIncompleteSourcesAreNone(): void {
		$sources = new SeedTileCountSource();

		$this->assertNull($sources->normalise(null));
		$this->assertNull($sources->normalise('mail'));
		$this->assertNull($sources->normalise(['dashboardWidget' => '']));
		$this->assertNull($sources->normalise(['register' => 'hr']));
	}//end testIncompleteSourcesAreNone()
}//end class

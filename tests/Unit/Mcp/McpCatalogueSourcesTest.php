<?php

/**
 * McpCatalogueSourcesTest
 *
 * Unit tests for McpCatalogueSources: it carries the template gallery and
 * the tile list the catalogue tools read.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Mcp
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Mcp;

use OCA\LaunchPad\Mcp\McpCatalogueSources;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\TileService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Mcp\McpCatalogueSources::class)]
class McpCatalogueSourcesTest extends TestCase {

	/**
	 * The sources carry exactly the services they were given.
	 *
	 * @return void
	 */
	public function testItCarriesTheGivenServices(): void {
		$templates = $this->createMock(AdminTemplateService::class);
		$tiles     = $this->createMock(TileService::class);

		$sources = new McpCatalogueSources(templates: $templates, tiles: $tiles);

		$this->assertSame(expected: $templates, actual: $sources->templates);
		$this->assertSame(expected: $tiles, actual: $sources->tiles);
	}//end testItCarriesTheGivenServices()
}//end class

<?php

/**
 * ReportDefinitionTemplatesTest
 *
 * Each report definition launchpad shipped has its template in the app that
 * owns the register it reads, with the same title, description, source and
 * grouping (report-definitions-to-templates).
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/report-definitions-to-templates/specs/dashboards-and-who-may-see-them/spec.md
 */

declare(strict_types=1);

namespace Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the report templates that replace launchpad's own definitions.
 */
class ReportDefinitionTemplatesTest extends TestCase {

	/**
	 * The app root.
	 *
	 * @var string
	 */
	private const ROOT = __DIR__ . '/../../..';

	/**
	 * A JSON file of the app, decoded.
	 *
	 * @param string $path The path below the app root.
	 *
	 * @return array<string, mixed>
	 */
	private static function json(string $path): array {
		$raw = (string)file_get_contents(filename: self::ROOT . '/' . $path);
		$decoded = json_decode(json: $raw, associative: true, depth: 512, flags: JSON_THROW_ON_ERROR);
		self::assertIsArray(actual: $decoded);

		return $decoded;
	}//end json()

	/**
	 * The dashboards-by-type template carries the old definition's text, source and grouping.
	 *
	 * @return void
	 */
	public function testTheDashboardsByTypeTemplateMatchesItsDefinition(): void {
		$objects = self::json(path: 'lib/Settings/register.d/report-definitions-to-templates.json')['components']['objects'];
		$this->assertCount(expectedCount: 1, haystack: $objects);
		$template = $objects[0];

		$self = ['register' => 'report-templates', 'schema' => 'report-templates', 'slug' => 'launchpad-dashboards-by-type'];
		$this->assertSame(expected: $self, actual: $template['@self']);
		$this->assertSame(expected: 'launchpad', actual: $template['app']);
		$this->assertSame(expected: 'Dashboards by type', actual: $template['name']);
		$this->assertSame(expected: 'How many dashboards of each type this instance holds.', actual: $template['description']);
		$this->assertSame(expected: ['register' => 'launchpad', 'schema' => 'dashboard'], actual: $template['dataSource']);
		$this->assertSame(expected: [], actual: ($template['filters'] ?? []));

		$this->assertCount(expectedCount: 1, haystack: $template['sections']);
		$section = $template['sections'][0];
		$this->assertSame(expected: 'grouped', actual: $section['type']);
		$this->assertSame(expected: 'type', actual: $section['groupBy']);
		$this->assertSame(expected: 'count', actual: $section['metric']);
		$this->assertSame(expected: 'No type', actual: $section['emptyLabel']);
	}//end testTheDashboardsByTypeTemplateMatchesItsDefinition()

	/**
	 * The template reads a schema the base register declares.
	 *
	 * @return void
	 */
	public function testTheTemplateReadsASchemaOfTheLaunchpadRegister(): void {
		$register = self::json(path: 'lib/Settings/launchpad_register.json');
		$slugs = array_map(callback: static fn (array $schema): string => (string)($schema['slug'] ?? ''), array: $register['components']['schemas']);

		$this->assertContains(needle: 'dashboard', haystack: $slugs);
	}//end testTheTemplateReadsASchemaOfTheLaunchpadRegister()

	/**
	 * The report engine of launchpad is gone: no controller, no services, no settings file, no routes.
	 *
	 * @return void
	 */
	public function testTheLaunchpadReportEngineIsGone(): void {
		foreach (
			[
				'lib/Controller/ReportApiController.php',
				'lib/Service/Reporting/ReportLibrary.php',
				'lib/Service/Reporting/ReportDefinitions.php',
				'lib/Service/Reporting/AreaAggregation.php',
				'lib/Settings/reports.json',
			] as $path
		) {
			$this->assertFileDoesNotExist(filename: self::ROOT . '/' . $path);
		}

		$routes = (string)file_get_contents(filename: self::ROOT . '/appinfo/routes.php');
		$this->assertStringNotContainsString(needle: "'url' => '/api/reports", haystack: $routes);
		$this->assertStringNotContainsString(needle: 'reportApi#', haystack: $routes);
	}//end testTheLaunchpadReportEngineIsGone()

	/**
	 * The gallery reads the report-templates register instead of an endpoint of launchpad.
	 *
	 * @return void
	 */
	public function testTheGalleryReadsTheReportTemplatesRegister(): void {
		$pages = self::json(path: 'src/manifest.d/dashboards-and-who-may-see-them.json')['pages'];
		$this->assertNotEmpty(actual: $pages);
		foreach ($pages as $page) {
			$this->assertSame(expected: 'report-templates', actual: $page['config']['register']);
			$this->assertSame(expected: 'report-templates', actual: $page['config']['schema']);
			$this->assertArrayNotHasKey(key: 'entitySource', array: $page['config']);
		}
	}//end testTheGalleryReadsTheReportTemplatesRegister()
}//end class

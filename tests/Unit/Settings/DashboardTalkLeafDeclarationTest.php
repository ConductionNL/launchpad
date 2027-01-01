<?php

/**
 * DashboardTalkLeafDeclarationTest
 *
 * The dashboard-talk-leaf scenarios that state a fact of the app's files:
 * the base register declares no linked types (the fragment does), and no
 * Talk or discussion proxy route or controller exists.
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
 * @spec openspec/specs/dashboard-talk-leaf/spec.md
 */

declare(strict_types=1);

namespace Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the dashboard-talk-leaf declarations in the app's files.
 */
class DashboardTalkLeafDeclarationTest extends TestCase {

	/**
	 * The app root.
	 *
	 * @var string
	 */
	private const ROOT = __DIR__ . '/../../..';

	/**
	 * The base register holds no `linkedTypes` key anywhere; the declaration
	 * lives only in register.d/dashboard-talk-leaf.json.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard-talk-leaf/spec.md
	 */
	public function testTheBaseRegisterDeclaresNoLinkedTypes(): void {
		$base = (string)file_get_contents(filename: self::ROOT . '/lib/Settings/launchpad_register.json');
		$fragment = (string)file_get_contents(filename: self::ROOT . '/lib/Settings/register.d/dashboard-talk-leaf.json');

		$this->assertIsArray(actual: json_decode(json: $base, associative: true));
		$this->assertStringNotContainsString(needle: '"linkedTypes"', haystack: $base);
		$this->assertIsArray(actual: json_decode(json: $fragment, associative: true));
		$this->assertStringContainsString(needle: '"linkedTypes"', haystack: $fragment);
	}//end testTheBaseRegisterDeclaresNoLinkedTypes()

	/**
	 * The overlay's Dashboard schema declares exactly the talk leaf, and no
	 * other register file of the app declares a linked type.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard-talk-leaf/spec.md
	 */
	public function testTheOverlayDeclaresExactlyTheTalkLeaf(): void {
		$fragment = json_decode(
			json: (string)file_get_contents(filename: self::ROOT . '/lib/Settings/register.d/dashboard-talk-leaf.json'),
			associative: true
		);

		$this->assertSame(
			expected: ['talk'],
			actual: $fragment['components']['schemas']['Dashboard']['configuration']['linkedTypes'] ?? null
		);

		$others = [];
		foreach (glob(pattern: self::ROOT . '/lib/Settings/register.d/*.json') as $file) {
			if (basename(path: $file) !== 'dashboard-talk-leaf.json' && str_contains(haystack: (string)file_get_contents(filename: $file), needle: '"linkedTypes"') === true) {
				$others[] = basename(path: $file);
			}
		}

		$this->assertSame(expected: [], actual: $others);
	}//end testTheOverlayDeclaresExactlyTheTalkLeaf()

	/**
	 * No route in appinfo/routes.php and no controller under lib/Controller
	 * is a Talk or discussion proxy.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard-talk-leaf/spec.md
	 */
	public function testNoTalkOrDiscussionProxyExists(): void {
		$routes = (string)file_get_contents(filename: self::ROOT . '/appinfo/routes.php');
		preg_match_all(pattern: "/'(?:name|url)'\s*=>\s*'([^']*)'/", subject: $routes, matches: $found);

		$this->assertNotEmpty(actual: $found[1]);
		$this->assertSame(expected: [], actual: array_values(array_filter($found[1], static fn (string $value): bool => self::namesTalk(value: $value))));

		$controllers = array_map('basename', (array)glob(pattern: self::ROOT . '/lib/Controller/*.php'));
		$this->assertNotEmpty(actual: $controllers);
		$this->assertSame(expected: [], actual: array_values(array_filter($controllers, static fn (string $file): bool => self::namesTalk(value: $file))));
	}//end testNoTalkOrDiscussionProxyExists()

	/**
	 * Whether a route name, URL or file name names Talk or a discussion.
	 *
	 * @param string $value The value.
	 *
	 * @return bool True when it does.
	 */
	private static function namesTalk(string $value): bool {
		return preg_match(pattern: '/talk|spreed|discussion/i', subject: $value) === 1;
	}//end namesTalk()
}//end class

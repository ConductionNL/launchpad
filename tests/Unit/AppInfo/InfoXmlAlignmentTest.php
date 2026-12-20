<?php

/**
 * Info.xml alignment test
 *
 * Pins that appinfo/info.xml agrees with the architecture rules and with its
 * own description text: no install-time OpenRegister or OpenConnector
 * dependency, and a licence tag that matches the licence the descriptions state.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\AppInfo
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\AppInfo;

use PHPUnit\Framework\TestCase;
use SimpleXMLElement;

class InfoXmlAlignmentTest extends TestCase {

	/**
	 * Load appinfo/info.xml.
	 *
	 * @return SimpleXMLElement The parsed document
	 */
	private function info(): SimpleXMLElement {
		// File_get_contents() + simplexml_load_string(), not simplexml_load_file():
		// under the Nextcloud bootstrap lib/base.php disables the external entity
		// loader, so loading by file name returns false.
		$xml = simplexml_load_string(data: (string) file_get_contents(filename: dirname(__DIR__, 3).'/appinfo/info.xml'));
		$this->assertInstanceOf(expected: SimpleXMLElement::class, actual: $xml);
		return $xml;
	}//end info()

	/**
	 * The dependencies block names no app the architecture forbids.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beta-alignment/spec.md
	 */
	public function testInfoXmlListsNoForbiddenInstallTimeDependency(): void {
		$architecture = (string) file_get_contents(filename: dirname(__DIR__, 3).'/docs/architecture.md');
		$this->assertStringContainsString(needle: '`appinfo/info.xml`', haystack: $architecture);
		$this->assertStringContainsString(needle: 'MUST NOT list `openregister` or `openconnector`', haystack: preg_replace('/\s+/', ' ', $architecture));

		$info = $this->info();
		$this->assertCount(expectedCount: 0, haystack: $info->dependencies->app);
		$block = (string) $info->dependencies->asXML();
		$this->assertStringNotContainsString(needle: 'openregister', haystack: $block);
		$this->assertStringNotContainsString(needle: 'openconnector', haystack: $block);
	}//end testInfoXmlListsNoForbiddenInstallTimeDependency()

	/**
	 * The licence element equals the licence every description states.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beta-alignment/spec.md
	 */
	public function testTheLicenceTagMatchesTheDescriptionText(): void {
		$info    = $this->info();
		$licence = (string) $info->licence;
		$this->assertSame(expected: 'EUPL-1.2', actual: $licence);

		$descriptions = $info->description;
		$this->assertGreaterThanOrEqual(expected: 2, actual: count($descriptions));
		foreach ($descriptions as $description) {
			$this->assertStringContainsString(needle: $licence, haystack: (string) $description);
		}

		$header = (string) file_get_contents(filename: dirname(__DIR__, 3).'/appinfo/info.xml', length: 400);
		$this->assertStringContainsString(needle: 'SPDX-License-Identifier: '.$licence, haystack: $header);
	}//end testTheLicenceTagMatchesTheDescriptionText()
}//end class

<?php

/**
 * CatalogueLinkRulesTest
 *
 * Checking the address of an app catalogue entry.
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

use InvalidArgumentException;
use OCA\LaunchPad\Service\CatalogueLinkRules;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for CatalogueLinkRules.
 */
class CatalogueLinkRulesTest extends TestCase {

	/**
	 * A web address and an app id pass, trimmed; the type defaults to url.
	 *
	 * @return void
	 */
	public function testValidLinks(): void {
		$rules = new CatalogueLinkRules();

		$this->assertSame(['url', 'https://example.com/a'], $rules->valid(['linkValue' => ' https://example.com/a ']));
		$this->assertSame(['app', 'files_sharing'], $rules->valid(['linkType' => 'app', 'linkValue' => 'files_sharing']));
	}//end testValidLinks()

	/**
	 * Each bad link is refused with the message for its type.
	 *
	 * @return void
	 */
	public function testBadLinksAreRefused(): void {
		$rules = new CatalogueLinkRules();
		$cases = [
			'Give a web address that starts with http:// or https://.' => ['linkType' => 'url', 'linkValue' => 'javascript:alert(1)'],
			'Give the id of a Nextcloud app.' => ['linkType' => 'app', 'linkValue' => '../files'],
			'The address is a Nextcloud app or a web address.' => ['linkType' => 'ftp', 'linkValue' => 'ftp://x'],
		];

		foreach ($cases as $message => $input) {
			try {
				$rules->valid($input);
				$this->fail('Expected a refusal: ' . $message);
			} catch (InvalidArgumentException $exception) {
				$this->assertSame($message, $exception->getMessage());
			}
		}
	}//end testBadLinksAreRefused()
}//end class

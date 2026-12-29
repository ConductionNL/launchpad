<?php

/**
 * NewsSummarySanitiserTest
 *
 * Cleaning the summary HTML of a feed item.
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

use OCA\LaunchPad\Service\NewsSummarySanitiser;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for NewsSummarySanitiser.
 */
class NewsSummarySanitiserTest extends TestCase {

	/**
	 * Allowed tags stay, everything else is stripped to its text.
	 *
	 * @return void
	 */
	public function testOnlyAllowedTagsStay(): void {
		$clean = (new NewsSummarySanitiser())->sanitise('<p>Read <strong>this</strong> <em>now</em></p><script>alert(1)</script><img src="x"><ul><li>one</li></ul>');

		$this->assertStringContainsString('<p>Read <strong>this</strong> <em>now</em></p>', $clean);
		$this->assertStringContainsString('<ul><li>one</li></ul>', $clean);
		$this->assertStringNotContainsString('<script', $clean);
		$this->assertStringNotContainsString('<img', $clean);
	}//end testOnlyAllowedTagsStay()

	/**
	 * Script and data links are neutralised, and every link opens without
	 * handing over the opener or referrer.
	 *
	 * @return void
	 */
	public function testLinksAreMadeSafe(): void {
		$sanitiser = new NewsSummarySanitiser();

		$script = $sanitiser->sanitise('<a href=" JavaScript:alert(1)">x</a><a href="data:text/html,x">y</a>');
		$this->assertStringNotContainsString('javascript:', strtolower($script));
		$this->assertStringNotContainsString('data:', $script);
		$this->assertSame(2, substr_count($script, 'href="#"'));

		$safe = $sanitiser->sanitise('<a href="https://example.com/post">Post</a>');
		$this->assertStringContainsString('href="https://example.com/post"', $safe);
		$this->assertStringContainsString('rel="noopener noreferrer"', $safe);
	}//end testLinksAreMadeSafe()

	/**
	 * An empty summary stays empty.
	 *
	 * @return void
	 */
	public function testEmptyStaysEmpty(): void {
		$this->assertSame('', (new NewsSummarySanitiser())->sanitise(''));
	}//end testEmptyStaysEmpty()
}//end class

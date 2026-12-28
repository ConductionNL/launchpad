<?php

/**
 * FooterHtmlSanitiserTest
 *
 * Covers the footer HTML allow-list sanitiser on its own (REQ-FTR-005):
 * scripts, tags and attributes outside the lists, and external links.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/footer-customization/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\FooterHtmlSanitiser;
use PHPUnit\Framework\TestCase;

class FooterHtmlSanitiserTest extends TestCase {
	/**
	 * The sanitiser under test.
	 *
	 * @var FooterHtmlSanitiser
	 */
	private FooterHtmlSanitiser $sanitiser;

	/**
	 * Builds the sanitiser.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->sanitiser = new FooterHtmlSanitiser();
	}

	/**
	 * A script element goes with its content.
	 *
	 * @return void
	 */
	public function testAScriptElementGoesWithItsContent(): void {
		$this->assertSame(
			expected: '<p>Text  here</p>',
			actual: $this->sanitiser->clean(html: '<p>Text <script>alert("xss")</script> here</p>')
		);
	}

	/**
	 * A tag outside the list is dropped and its text kept.
	 *
	 * @return void
	 */
	public function testATagOutsideTheListIsDroppedAndItsTextKept(): void {
		$this->assertSame(
			expected: 'Not allowed<p>Allowed</p>',
			actual: $this->sanitiser->clean(html: '<div>Not allowed</div><p>Allowed</p>')
		);
	}

	/**
	 * Attributes outside the per tag list are dropped.
	 *
	 * @return void
	 */
	public function testAttributesOutsideThePerTagListAreDropped(): void {
		$this->assertSame(
			expected: '<p>Click</p>',
			actual: $this->sanitiser->clean(html: '<p onclick="evil()" class="x" style="color:red">Click</p>')
		);
	}

	/**
	 * An external link keeps its href and gains rel and target.
	 *
	 * @return void
	 */
	public function testAnExternalLinkKeepsItsHrefAndGainsRelAndTarget(): void {
		$out = $this->sanitiser->clean(html: '<a href="https://example.com" onclick="x()">Link</a>');
		$this->assertStringContainsString(needle: 'href="https://example.com"', haystack: $out);
		$this->assertStringContainsString(needle: 'rel="noopener noreferrer"', haystack: $out);
		$this->assertStringContainsString(needle: 'target="_blank"', haystack: $out);
		$this->assertStringNotContainsString(needle: 'onclick', haystack: $out);
	}

	/**
	 * An image keeps only its source.
	 *
	 * @return void
	 */
	public function testAnImageKeepsOnlyItsSource(): void {
		$this->assertSame(
			expected: '<img src="https://example.com/a.png" />',
			actual: $this->sanitiser->clean(html: '<img alt="x" src="https://example.com/a.png" title=\'y\'>')
		);
	}
}

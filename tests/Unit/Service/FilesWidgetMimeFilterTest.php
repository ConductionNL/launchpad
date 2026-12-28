<?php

/**
 * FilesWidgetMimeFilterTest
 *
 * Normalising and applying a Files widget placement's MIME type filter.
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

use OCA\LaunchPad\Service\FilesWidgetMimeFilter;
use OCP\Files\Node;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for FilesWidgetMimeFilter.
 */
class FilesWidgetMimeFilterTest extends TestCase {

	/**
	 * The configured list is trimmed and lowercased; anything else is dropped.
	 *
	 * @return void
	 */
	public function testNormaliseKeepsOnlyNonEmptyStrings(): void {
		$filter = new FilesWidgetMimeFilter();

		$this->assertSame(['image/*', 'application/pdf'], $filter->normaliseMimeFilter([' Image/* ', '', 42, 'application/PDF', null]));
		$this->assertSame([], $filter->normaliseMimeFilter('image/png'));
	}//end testNormaliseKeepsOnlyNonEmptyStrings()

	/**
	 * An empty filter lets everything through; otherwise exact types and
	 * wildcard prefixes match.
	 *
	 * @return void
	 */
	public function testMimeMatchesExactAndWildcard(): void {
		$filter = new FilesWidgetMimeFilter();

		$this->assertTrue($filter->mimeMatchesFilter('text/plain', []));
		$this->assertTrue($filter->mimeMatchesFilter('image/png', ['image/*']));
		$this->assertTrue($filter->mimeMatchesFilter('application/pdf', ['image/*', 'application/pdf']));
		$this->assertFalse($filter->mimeMatchesFilter('application/pdfx', ['application/pdf']));
		$this->assertFalse($filter->mimeMatchesFilter('imagery/png', ['image/*']));
	}//end testMimeMatchesExactAndWildcard()

	/**
	 * A node matches on its own MIME type, case-insensitively.
	 *
	 * @return void
	 */
	public function testNodeMatchesOnItsMimeType(): void {
		$node = $this->createStub(Node::class);
		$node->method('getMimetype')->willReturn('Image/JPEG');

		$filter = new FilesWidgetMimeFilter();
		$this->assertTrue($filter->matchesMimeFilter($node, ['image/jpeg']));
		$this->assertFalse($filter->matchesMimeFilter($node, ['text/*']));
	}//end testNodeMatchesOnItsMimeType()

	/**
	 * The type of an upload is read from its content, not its name.
	 *
	 * @return void
	 */
	public function testDetectReadsTheContent(): void {
		$path = tempnam(sys_get_temp_dir(), 'lp-mime');
		file_put_contents($path, "%PDF-1.4\n%\xe2\xe3\xcf\xd3\n");
		try {
			$this->assertSame('application/pdf', (new FilesWidgetMimeFilter())->detectMimeType($path));
		} finally {
			unlink($path);
		}
	}//end testDetectReadsTheContent()
}//end class

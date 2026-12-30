<?php

/**
 * ParsedArchiveTest
 *
 * The counts a parsed Confluence archive reports.
 *
 * @category  Test
 * @package   Unit\Service\Confluence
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

namespace Unit\Service\Confluence;

use OCA\LaunchPad\Service\Confluence\ParsedArchive;
use OCA\LaunchPad\Service\Confluence\ParsedPage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The page count counts pages; the asset count adds attachments and images.
 *
 * @spec openspec/specs/confluence-html-import/spec.md
 */
#[CoversClass(ParsedArchive::class)]
#[UsesClass(ParsedPage::class)]
final class ParsedArchiveTest extends TestCase {

	/**
	 * Pages are counted on their own, apart from the assets.
	 *
	 * @return void
	 */
	public function testThePageCountIsTheNumberOfPages(): void {
		$pages   = [
			new ParsedPage(relPath: 'a.html', pageId: '1', title: 'A', body: '<p>a</p>', sortOrder: 0),
			new ParsedPage(relPath: 'b.html', pageId: '2', title: 'B', body: '<p>b</p>', sortOrder: 1, parentPageId: '1'),
		];
		$archive = new ParsedArchive(pages: $pages, attachments: ['attachments/a.pdf'], images: [], warnings: []);

		$this->assertSame(expected: 2, actual: $archive->pageCount());
	}//end testThePageCountIsTheNumberOfPages()

	/**
	 * Attachments and shared images are added together, warnings are left out.
	 *
	 * @return void
	 */
	public function testTheAssetCountAddsAttachmentsAndImages(): void {
		$archive = new ParsedArchive(
			pages: [],
			attachments: ['attachments/a.pdf', 'attachments/b.docx'],
			images: ['images/logo.png'],
			warnings: ['one page had no title', 'one link was broken']
		);

		$this->assertSame(expected: 3, actual: $archive->attachmentCount());
	}//end testTheAssetCountAddsAttachmentsAndImages()

	/**
	 * An archive with nothing in it reports zero of both.
	 *
	 * @return void
	 */
	public function testAnEmptyArchiveCountsNothing(): void {
		$archive = new ParsedArchive(pages: [], attachments: [], images: [], warnings: []);

		$this->assertSame(expected: 0, actual: $archive->pageCount());
		$this->assertSame(expected: 0, actual: $archive->attachmentCount());
	}//end testAnEmptyArchiveCountsNothing()
}//end class

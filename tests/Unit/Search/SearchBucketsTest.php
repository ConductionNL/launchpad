<?php

/**
 * SearchBucketsTest
 *
 * Unit coverage for the result buckets of one unified-search pass: the
 * buckets start empty, keep the needle and localizer, and rank dashboard
 * matches before widget matches before metadata matches.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Search
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/nc-unified-search-integration/spec.md
 */

declare(strict_types=1);

namespace Unit\Search;

use OCA\LaunchPad\Search\SearchBuckets;
use OCP\IL10N;
use OCP\Search\SearchResultEntry;
use PHPUnit\Framework\TestCase;

/**
 * Tests for {@see SearchBuckets}.
 */
class SearchBucketsTest extends TestCase {
	/**
	 * A new pass holds its needle and localizer and no entries.
	 *
	 * @return void
	 */
	public function testStartsEmptyAndKeepsNeedleAndLocalizer(): void {
		$l10n    = $this->createStub(type: IL10N::class);
		$buckets = new SearchBuckets(needle: 'sales', l10n: $l10n);

		$this->assertSame(expected: 'sales', actual: $buckets->needle);
		$this->assertSame(expected: $l10n, actual: $buckets->l10n);
		$this->assertSame(expected: [], actual: $buckets->dashboardEntries);
		$this->assertSame(expected: [], actual: $buckets->widgetEntries);
		$this->assertSame(expected: [], actual: $buckets->metadataEntries);
		$this->assertSame(expected: [], actual: $buckets->rankedEntries());
	}//end testStartsEmptyAndKeepsNeedleAndLocalizer()

	/**
	 * Dashboard matches come first, then widget content, then metadata.
	 *
	 * @return void
	 */
	public function testRankedEntriesOrderDashboardThenWidgetThenMetadata(): void {
		$buckets = new SearchBuckets(needle: 'x', l10n: $this->createStub(type: IL10N::class));
		$meta    = $this->entry(title: 'meta');
		$widget  = $this->entry(title: 'widget');
		$dash    = $this->entry(title: 'dashboard');

		$buckets->metadataEntries  = [$meta];
		$buckets->widgetEntries    = [$widget];
		$buckets->dashboardEntries = [$dash];

		$this->assertSame(expected: [$dash, $widget, $meta], actual: $buckets->rankedEntries());
	}//end testRankedEntriesOrderDashboardThenWidgetThenMetadata()

	/**
	 * Entries keep their order inside a bucket and empty buckets add nothing.
	 *
	 * @return void
	 */
	public function testRankedEntriesKeepOrderInsideBucketAndSkipEmptyBuckets(): void {
		$buckets = new SearchBuckets(needle: 'x', l10n: $this->createStub(type: IL10N::class));
		$first   = $this->entry(title: 'first');
		$second  = $this->entry(title: 'second');
		$meta    = $this->entry(title: 'meta');

		$buckets->dashboardEntries = [$first, $second];
		$buckets->metadataEntries  = [$meta];

		$this->assertSame(expected: [$first, $second, $meta], actual: $buckets->rankedEntries());
	}//end testRankedEntriesKeepOrderInsideBucketAndSkipEmptyBuckets()

	/**
	 * A search result entry with the given title.
	 *
	 * @param string $title Entry title.
	 *
	 * @return SearchResultEntry
	 */
	private function entry(string $title): SearchResultEntry {
		return new SearchResultEntry(thumbnailUrl: '', title: $title, subline: '', resourceUrl: '');
	}//end entry()
}//end class

<?php

/**
 * EmbedSubjectCache unit tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/embed-subjects-read-once/specs/dashboards/spec.md#requirement-req-pub-002a-the-embed-subjects-are-read-once-not-per-page-render
 */

declare(strict_types=1);

namespace Unit\Service\Embed;

use OCA\LaunchPad\Service\Embed\EmbedSubjectCache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Unit\Service\Embed\Support\InMemoryDistributedCache;

require_once __DIR__ . '/Support/InMemoryDistributedCache.php';

#[CoversClass(EmbedSubjectCache::class)]
class EmbedSubjectCacheTest extends TestCase {

	use InMemoryDistributedCache;

	/**
	 * Only dashboard subjects with an id count, each once.
	 *
	 * @return void
	 */
	public function testSubjectsAreTheDashboardsTheTokensName(): void {
		$tokens = [
			['subject' => ['type' => 'dashboard', 'id' => 'mijn-week']],
			['subject' => ['type' => 'dashboard', 'id' => 12]],
			['subject' => ['type' => 'dashboard', 'id' => 'mijn-week']],
			['subject' => ['type' => 'widget', 'id' => 'teller']],
			['subject' => ['type' => 'dashboard', 'id' => '']],
			['subject' => 'dashboard'],
			[],
		];
		$this->assertSame(['mijn-week', '12'], EmbedSubjectCache::subjectsOf(tokens: $tokens));
	}//end testSubjectsAreTheDashboardsTheTokensName()

	/**
	 * Nothing is kept until keep; keep holds the list for the TTL; forget drops it.
	 *
	 * @return void
	 */
	public function testKeepThenReadThenForget(): void {
		$subjects = new EmbedSubjectCache(cacheFactory: $this->inMemoryCacheFactory());
		$this->assertNull($subjects->read());

		$kept = $subjects->keep(tokens: [['subject' => ['type' => 'dashboard', 'id' => 'mijn-week']]]);
		$this->assertSame(['mijn-week'], $kept);
		$this->assertSame(['mijn-week'], $subjects->read());
		$this->assertSame(EmbedSubjectCache::TTL, $this->ttl);

		$subjects->forget();
		$this->assertNull($subjects->read());
	}//end testKeepThenReadThenForget()

	/**
	 * An empty list is kept too: no tokens is an answer, not a miss.
	 *
	 * @return void
	 */
	public function testNoTokensIsKeptAsAnEmptyList(): void {
		$subjects = new EmbedSubjectCache(cacheFactory: $this->inMemoryCacheFactory());
		$subjects->keep(tokens: []);
		$this->assertSame([], $subjects->read());
	}//end testNoTokensIsKeptAsAnEmptyList()

	/**
	 * Without a factory, or with one that fails, nothing is kept and nothing throws.
	 *
	 * @return void
	 */
	public function testWithoutACacheNothingIsKept(): void {
		$none = new EmbedSubjectCache();
		$this->assertSame(['a'], $none->keep(tokens: [['subject' => ['type' => 'dashboard', 'id' => 'a']]]));
		$this->assertNull($none->read());
		$none->forget();

		$broken = $this->createMock(ICacheFactory::class);
		$broken->method('createDistributed')->willThrowException(new RuntimeException('no redis'));
		$failing = new EmbedSubjectCache(cacheFactory: $broken);
		$failing->keep(tokens: []);
		$this->assertNull($failing->read());
		$failing->forget();
	}//end testWithoutACacheNothingIsKept()
}//end class

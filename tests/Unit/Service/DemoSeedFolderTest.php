<?php

/**
 * DemoSeedFolderTest
 *
 * The demo seed folder lists its seeds by id: every `<id>.json`, never a
 * `<id>.<lang>.json` translation, sorted, and it includes the default seed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/demo-seed-from-data-folder/specs/demo-data-showcases/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\DemoSeedFolder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for DemoSeedFolder.
 */
#[CoversClass(\OCA\LaunchPad\Service\DemoSeedFolder::class)]
class DemoSeedFolderTest extends TestCase {

	/**
	 * The directory is the app's data/demo-seed folder, with a trailing slash.
	 *
	 * @return void
	 */
	public function testTheDirectoryIsTheAppsDemoSeedFolder(): void {
		$directory = DemoSeedFolder::directory();

		$this->assertStringEndsWith('/data/demo-seed/', $directory);
		$this->assertDirectoryExists($directory);
	}//end testTheDirectoryIsTheAppsDemoSeedFolder()

	/**
	 * The default seed is one of the seeds in the folder.
	 *
	 * @return void
	 */
	public function testTheDefaultSeedIsListed(): void {
		$this->assertContains(DemoSeedFolder::DEFAULT_SEED_ID, DemoSeedFolder::seedIds());
		$this->assertFileExists(DemoSeedFolder::directory() . DemoSeedFolder::DEFAULT_SEED_ID . '.json');
	}//end testTheDefaultSeedIsListed()

	/**
	 * Translations (`<id>.<lang>.json`) are not seeds, and the ids come back sorted.
	 *
	 * @return void
	 */
	public function testTranslationsAreNotSeedsAndTheIdsAreSorted(): void {
		$ids = DemoSeedFolder::seedIds();

		$this->assertNotEmpty($ids);
		foreach ($ids as $id) {
			$this->assertStringNotContainsString('.', $id);
			$this->assertFileExists(DemoSeedFolder::directory() . $id . '.json');
		}

		$sorted = $ids;
		sort($sorted);
		$this->assertSame($sorted, $ids);
		$this->assertSame(array_values(array_unique($ids)), $ids);

		$translations = glob(DemoSeedFolder::directory() . '*.*.json');
		$this->assertNotEmpty($translations, 'The folder ships translations, so the filter has something to leave out.');
		$this->assertSame(
			count(glob(DemoSeedFolder::directory() . '*.json')) - count($translations),
			count($ids)
		);
	}//end testTranslationsAreNotSeedsAndTheIdsAreSorted()
}//end class

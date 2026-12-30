<?php

/**
 * DemoSeedFilesTest
 *
 * Unit tests for DemoSeedFiles: the demo team folder is created once in the
 * owner's home, only missing files are added, the folder is shared with the
 * group once, and any failure is logged and reported instead of thrown.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\DemoSeedFiles;
use OCP\Constants;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Share\IManager as IShareManager;
use OCP\Share\IShare;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\LaunchPad\Service\DemoSeedFiles::class)]
class DemoSeedFilesTest extends TestCase {

	/**
	 * Root folder double.
	 *
	 * @var IRootFolder&MockObject
	 */
	private $rootFolder;

	/**
	 * Share manager double.
	 *
	 * @var IShareManager&MockObject
	 */
	private $shares;

	/**
	 * Logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private $logger;

	/**
	 * The owner's home folder.
	 *
	 * @var Folder&MockObject
	 */
	private $home;

	/**
	 * Build the doubles; pieter's home is the user folder.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->shares     = $this->createMock(IShareManager::class);
		$this->logger     = $this->createMock(LoggerInterface::class);
		$this->home       = $this->createMock(Folder::class);
		$this->rootFolder->method('getUserFolder')->with('pieter')->willReturn($this->home);
	}//end setUp()

	/**
	 * The service under test.
	 *
	 * @return DemoSeedFiles
	 */
	private function service(): DemoSeedFiles {
		return new DemoSeedFiles(rootFolder: $this->rootFolder, shareManager: $this->shares, logger: $this->logger);
	}//end service()

	/**
	 * A new team folder with the given files.
	 *
	 * @param list<string> $existing Names already in the folder.
	 *
	 * @return Folder&MockObject
	 */
	private function teamFolder(array $existing = []): Folder {
		$folder = $this->createMock(Folder::class);
		$folder->method('nodeExists')->willReturnCallback(callback: static fn (string $path): bool => in_array($path, $existing, true));
		return $folder;
	}//end teamFolder()

	/**
	 * A fresh run creates the folder, every file, and the group share with full permissions.
	 *
	 * @return void
	 */
	public function testAFreshRunCreatesTheFolderTheFilesAndTheShare(): void {
		$folder = $this->teamFolder();
		$this->home->method('nodeExists')->with('Team')->willReturn(false);
		$this->home->expects($this->once())->method('newFolder')->with('Team')->willReturn($folder);
		$folder->expects($this->exactly(count: 2))->method('newFile')->willReturn($this->createMock(File::class));

		$share = $this->createMock(IShare::class);
		$this->shares->method('getSharesBy')->with('pieter', IShare::TYPE_GROUP, $folder)->willReturn([]);
		$this->shares->method('newShare')->willReturn($share);
		$share->expects($this->once())->method('setNode')->with($folder)->willReturnSelf();
		$share->expects($this->once())->method('setShareType')->with(IShare::TYPE_GROUP)->willReturnSelf();
		$share->expects($this->once())->method('setSharedWith')->with('medewerkers')->willReturnSelf();
		$share->expects($this->once())->method('setSharedBy')->with('pieter')->willReturnSelf();
		$share->expects($this->once())->method('setShareOwner')->with('pieter')->willReturnSelf();
		$share->expects($this->once())->method('setPermissions')->with(Constants::PERMISSION_ALL)->willReturnSelf();
		$this->shares->expects($this->once())->method('createShare')->with($share);

		$result = $this->service()->ensure(
			definition: ['owner' => 'pieter', 'folder' => 'Team', 'names' => ['Plan.md', 'Notulen.md'], 'shareWithGroup' => 'medewerkers']
		);

		$this->assertSame(expected: ['createdFiles' => 2, 'shared' => true], actual: $result);
	}//end testAFreshRunCreatesTheFolderTheFilesAndTheShare()

	/**
	 * A second run reuses the folder, adds only the missing file and does not share twice.
	 *
	 * @return void
	 */
	public function testASecondRunAddsOnlyWhatIsMissing(): void {
		$folder = $this->teamFolder(existing: ['Plan.md']);
		$this->home->method('nodeExists')->with('Team')->willReturn(true);
		$this->home->method('get')->with('Team')->willReturn($folder);
		$this->home->expects($this->never())->method('newFolder');
		$folder->expects($this->once())->method('newFile')->with('Notulen.md', '');

		$existingShare = $this->createMock(IShare::class);
		$existingShare->method('getSharedWith')->willReturn('medewerkers');
		$this->shares->method('getSharesBy')->willReturn([$existingShare]);
		$this->shares->expects($this->never())->method('createShare');

		$result = $this->service()->ensure(
			definition: ['owner' => 'pieter', 'folder' => 'Team', 'names' => ['Plan.md', 'Notulen.md'], 'shareWithGroup' => 'medewerkers']
		);

		$this->assertSame(expected: ['createdFiles' => 1, 'shared' => false], actual: $result);
	}//end testASecondRunAddsOnlyWhatIsMissing()

	/**
	 * A file where the folder should be is not reused: a folder is created.
	 *
	 * @return void
	 */
	public function testAFileWithTheFolderNameIsNotUsedAsTheFolder(): void {
		$folder = $this->teamFolder();
		$this->home->method('nodeExists')->willReturn(true);
		$this->home->method('get')->willReturn($this->createMock(File::class));
		$this->home->expects($this->once())->method('newFolder')->with('Team')->willReturn($folder);
		$this->shares->expects($this->never())->method('getSharesBy');

		$result = $this->service()->ensure(definition: ['owner' => 'pieter', 'folder' => 'Team']);

		$this->assertSame(expected: ['createdFiles' => 0, 'shared' => false], actual: $result);
	}//end testAFileWithTheFolderNameIsNotUsedAsTheFolder()

	/**
	 * A new file gets the document the seed ships; an existing empty file is
	 * filled with it, an existing file with content is kept.
	 *
	 * @return void
	 */
	public function testFilesAreCopiesOfTheShippedDocuments(): void {
		$name     = 'Besluit kapvergunning Molenweg 4.docx';
		$shipped  = DemoSeedFiles::shippedContent(directory: 'files/zuiddrecht-boards', name: $name);
		$empty    = $this->createMock(File::class);
		$filled   = $this->createMock(File::class);
		$folder   = $this->teamFolder(existing: ['Planning Havenpark Q4.xlsx', 'Checklist omgevingsvergunning.xlsx']);
		$empty->method('getSize')->willReturn(0);
		$filled->method('getSize')->willReturn(2048);
		$folder->method('get')->willReturnCallback(
			callback: fn (string $path): File => $path === 'Planning Havenpark Q4.xlsx' ? $empty : $filled
		);
		$this->home->method('nodeExists')->willReturn(false);
		$this->home->method('newFolder')->willReturn($folder);
		$folder->expects($this->once())->method('newFile')->with($name, $shipped)->willReturn($this->createMock(File::class));
		$empty->expects($this->once())->method('putContent')->with(
			DemoSeedFiles::shippedContent(directory: 'files/zuiddrecht-boards', name: 'Planning Havenpark Q4.xlsx')
		);
		$filled->expects($this->never())->method('putContent');

		$result = $this->service()->ensure(
			definition: [
				'owner'     => 'pieter',
				'folder'    => 'Vergunningen',
				'directory' => 'files/zuiddrecht-boards',
				'names'     => [$name, 'Planning Havenpark Q4.xlsx', 'Checklist omgevingsvergunning.xlsx'],
			]
		);

		$this->assertNotSame(expected: '', actual: $shipped);
		$this->assertSame(expected: ['createdFiles' => 1, 'shared' => false], actual: $result);
	}//end testFilesAreCopiesOfTheShippedDocuments()

	/**
	 * A `modified` entry dates the file, new or existing, relative to now;
	 * a file without one keeps its time.
	 *
	 * @return void
	 */
	public function testModifiedEntriesDateTheFiles(): void {
		$new      = $this->createMock(File::class);
		$existing = $this->createMock(File::class);
		$plain    = $this->createMock(File::class);
		$folder   = $this->teamFolder(existing: ['Notulen.md']);
		$folder->method('get')->willReturn($existing);
		$folder->method('newFile')->willReturnCallback(
			callback: fn (string $path): File => $path === 'Plan.md' ? $new : $plain
		);
		$this->home->method('nodeExists')->willReturn(false);
		$this->home->method('newFolder')->willReturn($folder);

		// '-3 days 09:30' is 09:30 on the day three days back, so the expected
		// time depends on the clock only through the date; a run that crosses
		// midnight may see either day's value.
		$before = time();
		$new->expects($this->once())->method('touch')->with(
			$this->callback(
				callback: static fn (int $t): bool => $t === strtotime('-3 days 09:30', $before)
					|| $t === strtotime('-3 days 09:30', time())
			)
		);
		$existing->expects($this->once())->method('touch');
		$plain->expects($this->never())->method('touch');

		$this->service()->ensure(
			definition: [
				'owner'    => 'pieter',
				'folder'   => 'Team',
				'names'    => ['Plan.md', 'Notulen.md', 'Agenda.md'],
				'modified' => ['Plan.md' => '-3 days 09:30', 'Notulen.md' => 'today 10:12'],
			]
		);
	}//end testModifiedEntriesDateTheFiles()

	/**
	 * A relative time is read against the given now; an empty or unreadable entry gives none.
	 *
	 * @return void
	 */
	public function testModifiedAtReadsARelativeTime(): void {
		$now = mktime(hour: 14, minute: 0, second: 0, month: 10, day: 5, year: 2026);

		$this->assertSame(expected: mktime(hour: 10, minute: 12, second: 0, month: 10, day: 5, year: 2026), actual: DemoSeedFiles::modifiedAt(spec: 'today 10:12', now: $now));
		$this->assertSame(expected: mktime(hour: 9, minute: 30, second: 0, month: 10, day: 2, year: 2026), actual: DemoSeedFiles::modifiedAt(spec: '-3 days 09:30', now: $now));
		$this->assertNull(actual: DemoSeedFiles::modifiedAt(spec: '', now: $now));
		$this->assertNull(actual: DemoSeedFiles::modifiedAt(spec: 'not a time at all', now: $now));
	}//end testModifiedAtReadsARelativeTime()

	/**
	 * No directory, an unknown file or a path that climbs out gives no content.
	 *
	 * @return void
	 */
	public function testShippedContentStaysInsideTheSeedDirectory(): void {
		$this->assertSame(expected: '', actual: DemoSeedFiles::shippedContent(directory: '', name: 'Roadmap 2027.xlsx'));
		$this->assertSame(expected: '', actual: DemoSeedFiles::shippedContent(directory: 'files/frankendesk-boards', name: 'Missing.docx'));
		$this->assertSame(expected: '', actual: DemoSeedFiles::shippedContent(directory: 'files/../..', name: 'composer.json'));
	}//end testShippedContentStaysInsideTheSeedDirectory()

	/**
	 * A definition that is no array is skipped without touching the files.
	 *
	 * @return void
	 */
	public function testEnsureSafelySkipsAMissingDefinition(): void {
		$this->rootFolder->expects($this->never())->method('getUserFolder');

		$this->assertSame(expected: ['skipped' => true], actual: $this->service()->ensureSafely(definition: null));
	}//end testEnsureSafelySkipsAMissingDefinition()

	/**
	 * A failure is logged as a warning and returned, so the rest of the seed goes on.
	 *
	 * @return void
	 */
	public function testEnsureSafelyReportsAFailure(): void {
		$this->home->method('nodeExists')->willReturn(false);
		$this->home->method('newFolder')->willThrowException(new RuntimeException(message: 'disk full'));
		$this->logger->expects($this->once())->method('warning')
			->with('Demo seed could not create the team folder: disk full', $this->anything());

		$this->assertSame(
			expected: ['error' => 'disk full'],
			actual: $this->service()->ensureSafely(definition: ['owner' => 'pieter', 'folder' => 'Team'])
		);
	}//end testEnsureSafelyReportsAFailure()

	/**
	 * Files in a demo account's home are dated back, inside folders too, and the
	 * seeded team folder is left alone.
	 *
	 * @return void
	 */
	public function testHomeFilesAreDatedBackExceptTheTeamFolder(): void {
		$expected = strtotime(datetime: '-60 days');
		$touched  = [];
		$file     = function (string $name) use (&$touched): File {
			$node = $this->createMock(type: File::class);
			$node->method('touch')->willReturnCallback(function (?int $mtime=null) use ($name, &$touched): void {
				$touched[$name] = $mtime;
			});
			return $node;
		};
		$folder   = function (string $name, array $children): Folder {
			$node = $this->createMock(type: Folder::class);
			$node->method('getName')->willReturn($name);
			$node->method('getDirectoryListing')->willReturn($children);
			return $node;
		};
		$this->home->method('getDirectoryListing')->willReturn([
			$file('Readme.md'),
			$folder('Documents', [$file('Welcome.odt'), $folder('Old', [$file('Notes.md')])]),
			$folder('Vergunningen', [$file('Besluit.docx')]),
		]);

		$files = new DemoSeedFiles(rootFolder: $this->rootFolder, shareManager: $this->shares, logger: $this->logger);
		$aged  = $files->ageHomeFiles(age: ['users' => ['pieter'], 'to' => '-60 days'], teamFolder: 'Vergunningen');

		$this->assertSame(expected: 3, actual: $aged);
		$this->assertSame(expected: ['Readme.md', 'Welcome.odt', 'Notes.md'], actual: array_keys(array: $touched));
		foreach ($touched as $mtime) {
			$this->assertEqualsWithDelta(expected: $expected, actual: $mtime, delta: 5);
		}
	}//end testHomeFilesAreDatedBackExceptTheTeamFolder()

	/**
	 * A time strtotime cannot read dates nothing back.
	 *
	 * @return void
	 */
	public function testAnUnreadableTimeDatesNothingBack(): void {
		$files = new DemoSeedFiles(rootFolder: $this->rootFolder, shareManager: $this->shares, logger: $this->logger);

		$this->assertSame(expected: 0, actual: $files->ageHomeFiles(age: ['users' => ['pieter'], 'to' => 'not a time']));
	}//end testAnUnreadableTimeDatesNothingBack()
}//end class

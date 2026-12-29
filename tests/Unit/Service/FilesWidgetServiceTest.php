<?php

/**
 * FilesWidgetService Test
 *
 * Covers REQ-FLS-003 (folder listing + pagination), REQ-FLS-004
 * (view-time ACL — unreadable nodes are filtered out, unreadable
 * folder triggers NoAccessException), REQ-FLS-007 (upload dual-gate
 * — placement allowUpload + viewer write permission), REQ-FLS-008
 * (delete dual-gate + descendant containment check), REQ-FLS-009
 * (FolderNotFoundException for missing folder), REQ-FLS-010 (MIME
 * filter applied server-side).
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Exception\FolderNotFoundException;
use OCA\LaunchPad\Exception\NoAccessException;
use OCA\LaunchPad\Service\FilesWidgetService;
use OCP\Constants;
use OCP\Files\Cache\ICacheEntry;
use OCP\Files\Cache\IFileAccess;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IPreview;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class FilesWidgetServiceTest extends TestCase {
	private FilesWidgetService $service;

	/** @var IRootFolder&MockObject */
	private $rootFolder;

	/** @var IURLGenerator&MockObject */
	private $urlGenerator;

	/** @var IPreview&MockObject */
	private $previewManager;

	/** @var Folder&MockObject */
	private $userFolder;

	/** @var Folder&MockObject */
	private $configuredFolder;

	protected function setUp(): void {
		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->urlGenerator = $this->createMock(IURLGenerator::class);
		$this->previewManager = $this->createMock(IPreview::class);
		$this->userFolder = $this->createMock(Folder::class);
		$this->configuredFolder = $this->createMock(Folder::class);

		$this->urlGenerator->method('linkToRouteAbsolute')
			->willReturn('https://nc/preview');

		// isAvailable is left unconfigured (returns null → no thumbnail) so it
		// stays false-y for existing tests; the thumbnail test opts in.
		$this->rootFolder->method('getUserFolder')->willReturn($this->userFolder);

		$this->service = new FilesWidgetService(
			rootFolder: $this->rootFolder,
			urlGenerator: $this->urlGenerator,
			previewManager: $this->previewManager,
		);
	}

	/**
	 * Build a File mock with the supplied metadata.
	 */
	private function buildFile(
		int $id,
		string $name,
		string $mime = 'text/plain',
		int $size = 100,
		int $mtime = 1700000000,
		bool $readable = true,
		bool $updateable = false,
		bool $deletable = false,
	): MockObject {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn($id);
		$file->method('getName')->willReturn($name);
		$file->method('getInternalPath')->willReturn($name);
		$file->method('getMimetype')->willReturn($mime);
		$file->method('getSize')->willReturn($size);
		$file->method('getMTime')->willReturn($mtime);
		$file->method('isReadable')->willReturn($readable);
		$file->method('isUpdateable')->willReturn($updateable);
		$file->method('isDeletable')->willReturn($deletable);

		$perms = 0;
		if ($readable === true) {
			$perms |= Constants::PERMISSION_READ;
		}
		if ($updateable === true) {
			$perms |= Constants::PERMISSION_UPDATE;
		}
		if ($deletable === true) {
			$perms |= Constants::PERMISSION_DELETE;
		}
		$file->method('getPermissions')->willReturn($perms);

		return $file;
	}

	/**
	 * REQ-FLS-003: lists every readable child as a metadata blob and
	 * returns nextCursor=null when the page covers everything.
	 */
	public function testGetContentsForPlacementListsReadableChildren(): void {
		$a = $this->buildFile(id: 1, name: 'a.txt');
		$b = $this->buildFile(id: 2, name: 'b.txt');

		$this->configuredFolder->method('isReadable')->willReturn(true);
		$this->configuredFolder->method('getDirectoryListing')->willReturn([$a, $b]);
		$this->userFolder->method('getById')->willReturn([$this->configuredFolder]);

		$page = $this->service->getContentsForPlacement(
			userId: 'alice',
			config: ['fileId' => 99]
		);

		$this->assertCount(2, $page['items']);
		$this->assertNull($page['nextCursor']);
		$names = array_map(static fn (array $item): string => $item['name'], $page['items']);
		$this->assertContains('a.txt', $names);
		$this->assertContains('b.txt', $names);
	}

	/**
	 * REQ-FLS-003: an item's path is relative to the widget root, not the
	 * storage-internal path.
	 */
	public function testListedItemPathIsRelativeToTheWidgetRoot(): void {
		$sub = $this->createMock(Folder::class);
		$sub->method('getId')->willReturn(5);
		$sub->method('getName')->willReturn('sub');
		$sub->method('getPath')->willReturn('/alice/files/Root/sub');
		$sub->method('getInternalPath')->willReturn('files/Root/sub');
		$sub->method('getMimetype')->willReturn('httpd/unix-directory');
		$sub->method('getSize')->willReturn(0);
		$sub->method('getMTime')->willReturn(1700000000);
		$sub->method('isReadable')->willReturn(true);
		$sub->method('getPermissions')->willReturn(Constants::PERMISSION_READ);

		$this->configuredFolder->method('isReadable')->willReturn(true);
		$this->configuredFolder->method('getDirectoryListing')->willReturn([$sub]);
		$this->configuredFolder->method('getRelativePath')
			->willReturnMap([['/alice/files/Root/sub', '/sub']]);
		$this->userFolder->method('getById')->willReturn([$this->configuredFolder]);

		$page = $this->service->getContentsForPlacement(
			userId: 'alice',
			config: ['fileId' => 99]
		);

		$this->assertSame('/sub', $page['items'][0]['path']);
	}

	/**
	 * REQ-FLS-004: silently omits unreadable children.
	 */
	public function testUnreadableChildrenAreSilentlyOmitted(): void {
		$readable = $this->buildFile(id: 1, name: 'visible.txt', readable: true);
		$unreadable = $this->buildFile(id: 2, name: 'hidden.txt', readable: false);

		$this->configuredFolder->method('isReadable')->willReturn(true);
		$this->configuredFolder->method('getDirectoryListing')->willReturn([$readable, $unreadable]);
		$this->userFolder->method('getById')->willReturn([$this->configuredFolder]);

		$page = $this->service->getContentsForPlacement(
			userId: 'alice',
			config: ['fileId' => 99]
		);

		$this->assertCount(1, $page['items']);
		$this->assertSame('visible.txt', $page['items'][0]['name']);
	}

	/**
	 * REQ-FLS-009: throws FolderNotFoundException when the configured
	 * folder cannot be resolved.
	 */
	public function testFolderNotFoundExceptionWhenFolderMissing(): void {
		$this->userFolder->method('getById')->willReturn([]);

		$this->expectException(FolderNotFoundException::class);
		$this->service->getContentsForPlacement(
			userId: 'alice',
			config: ['fileId' => 99]
		);
	}

	/**
	 * A service whose file cache knows the folder id under the given path.
	 *
	 * @param string|null $cachePath The cache path, or null for no entry.
	 */
	private function serviceWithCachePath(?string $cachePath): FilesWidgetService {
		$fileAccess = $this->createMock(IFileAccess::class);
		$entry = null;
		if ($cachePath !== null) {
			$entry = $this->createMock(ICacheEntry::class);
			$entry->method('getPath')->willReturn($cachePath);
		}
		$fileAccess->method('getByFileId')->with(99)->willReturn($entry);

		return new FilesWidgetService(
			rootFolder: $this->rootFolder,
			urlGenerator: $this->urlGenerator,
			previewManager: $this->previewManager,
			fileAccess: $fileAccess,
		);
	}

	/**
	 * REQ-FLS-004: a folder another user can read, but the viewer cannot
	 * see at all, is a NoAccessException, not a missing folder.
	 */
	public function testNoAccessWhenTheFolderExistsOutsideTheViewersFiles(): void {
		$this->userFolder->method('getById')->willReturn([]);
		$this->userFolder->method('nodeExists')->willReturn(false);

		$this->expectException(NoAccessException::class);
		$this->serviceWithCachePath('files/private')->getContentsForPlacement(
			userId: 'alice',
			config: ['fileId' => 99, 'folderPath' => '/private']
		);
	}

	/**
	 * REQ-FLS-009: a folder in its owner's trash bin, or unknown to the
	 * file cache, is gone.
	 */
	#[DataProvider('goneFolderProvider')]
	public function testFolderNotFoundWhenTheFolderIsTrashedOrUnknown(?string $cachePath): void {
		$this->userFolder->method('getById')->willReturn([]);

		$this->expectException(FolderNotFoundException::class);
		$this->serviceWithCachePath($cachePath)->getContentsForPlacement(
			userId: 'alice',
			config: ['fileId' => 99]
		);
	}

	/**
	 * Cache paths of folders that are gone.
	 *
	 * @return array<string, array{0: string|null}>
	 */
	public static function goneFolderProvider(): array {
		return [
			'trashed' => ['files_trashbin/files/private.d1700000000'],
			'unknown' => [null],
		];
	}

	/**
	 * REQ-FLS-009: a file-cache lookup that throws reads as "gone", so
	 * the viewer gets FolderNotFoundException rather than NoAccess.
	 */
	public function testFolderNotFoundWhenTheFileCacheLookupThrows(): void {
		$this->userFolder->method('getById')->willReturn([]);
		$fileAccess = $this->createMock(IFileAccess::class);
		$fileAccess->expects($this->once())
			->method('getByFileId')
			->with(99)
			->willThrowException(new \RuntimeException('db down'));
		$service = new FilesWidgetService(
			rootFolder: $this->rootFolder,
			urlGenerator: $this->urlGenerator,
			previewManager: $this->previewManager,
			fileAccess: $fileAccess,
		);

		$this->expectException(FolderNotFoundException::class);
		$service->getContentsForPlacement(userId: 'alice', config: ['fileId' => 99]);
	}

	/**
	 * REQ-FLS-010: a non-array mimeTypeFilter is ignored — every file lists.
	 */
	public function testNonArrayMimeFilterListsEveryFile(): void {
		$image = $this->buildFile(id: 1, name: 'pic.png', mime: 'image/png');
		$pdf = $this->buildFile(id: 2, name: 'doc.pdf', mime: 'application/pdf');
		$this->configuredFolder->method('isReadable')->willReturn(true);
		$this->configuredFolder->method('getDirectoryListing')->willReturn([$image, $pdf]);
		$this->userFolder->method('getById')->willReturn([$this->configuredFolder]);

		$page = $this->service->getContentsForPlacement(
			userId: 'alice',
			config: ['fileId' => 99, 'mimeTypeFilter' => 'image/*']
		);

		$this->assertSame(['doc.pdf', 'pic.png'], array_column($page['items'], 'name'));
	}

	/**
	 * REQ-FLS-004: throws NoAccessException when the configured folder
	 * is not readable by the viewer.
	 */
	public function testNoAccessExceptionWhenFolderUnreadable(): void {
		$this->configuredFolder->method('isReadable')->willReturn(false);
		$this->userFolder->method('getById')->willReturn([$this->configuredFolder]);

		$this->expectException(NoAccessException::class);
		$this->service->getContentsForPlacement(
			userId: 'alice',
			config: ['fileId' => 99]
		);
	}

	/**
	 * REQ-FLS-010: server-side MIME filter only returns matching files.
	 */
	public function testMimeFilterIsApplied(): void {
		$image = $this->buildFile(id: 1, name: 'pic.png', mime: 'image/png');
		$pdf = $this->buildFile(id: 2, name: 'doc.pdf', mime: 'application/pdf');
		$text = $this->buildFile(id: 3, name: 'note.txt', mime: 'text/plain');

		$this->configuredFolder->method('isReadable')->willReturn(true);
		$this->configuredFolder->method('getDirectoryListing')->willReturn([$image, $pdf, $text]);
		$this->userFolder->method('getById')->willReturn([$this->configuredFolder]);

		$page = $this->service->getContentsForPlacement(
			userId: 'alice',
			config: [
				'fileId' => 99,
				'mimeTypeFilter' => ['image/*'],
			]
		);

		$this->assertCount(1, $page['items']);
		$this->assertSame('pic.png', $page['items'][0]['name']);
	}

	/**
	 * REQ-FLS-003 / design D3: cursor-based pagination slices the
	 * result and emits a nextCursor when more items remain.
	 */
	public function testPaginationProducesNextCursorWhenMoreItemsRemain(): void {
		$files = [];
		for ($i = 1; $i <= 75; $i++) {
			$files[] = $this->buildFile(id: $i, name: sprintf('file-%03d.txt', $i));
		}

		$this->configuredFolder->method('isReadable')->willReturn(true);
		$this->configuredFolder->method('getDirectoryListing')->willReturn($files);
		$this->userFolder->method('getById')->willReturn([$this->configuredFolder]);

		$first = $this->service->getContentsForPlacement(
			userId: 'alice',
			config: ['fileId' => 99]
		);
		$this->assertCount(50, $first['items']);
		$this->assertSame('50', $first['nextCursor']);

		$second = $this->service->getContentsForPlacement(
			userId: 'alice',
			config: ['fileId' => 99],
			page: ['currentSubPath' => '/', 'limit' => 50, 'cursor' => '50']
		);
		$this->assertCount(25, $second['items']);
		$this->assertNull($second['nextCursor']);
	}

	/**
	 * List one page of the configured folder.
	 *
	 * @param array<string, mixed> $page The page options.
	 *
	 * @return array<string, mixed>
	 */
	private function listPage(array $page): array {
		return $this->service->getContentsForPlacement(userId: 'alice', config: ['fileId' => 99, 'sortDescending' => true], page: $page);
	}

	/**
	 * REQ-FLS-003: the page a set of paging options selects (sub-path,
	 * page size, cursor), or the refusal, pinned against a fixture.
	 */
	public function testPagesMatchTheRecordedFixture(): void {
		$files = [];
		for ($i = 1; $i <= 120; $i++) {
			$files[] = $this->buildFile(id: $i, name: sprintf('file-%03d.txt', $i));
		}
		$sub = $this->createMock(Folder::class);
		$sub->method('isReadable')->willReturn(true);
		$sub->method('getDirectoryListing')->willReturn([$this->buildFile(id: 500, name: 'inner.txt')]);
		$this->configuredFolder->method('isReadable')->willReturn(true);
		$this->configuredFolder->method('getDirectoryListing')->willReturn($files);
		$this->configuredFolder->method('get')->willReturnCallback(
			static function (string $path) use ($sub): Folder {
				if ($path === 'sub') {
					return $sub;
				}
				throw new \OCP\Files\NotFoundException($path);
			}
		);
		$this->userFolder->method('getById')->willReturn([$this->configuredFolder]);

		$cases = [
			'defaults'      => [],
			'root path'     => ['currentSubPath' => '/'],
			'null path'     => ['currentSubPath' => null],
			'sub path'      => ['currentSubPath' => '/sub/'],
			'missing path'  => ['currentSubPath' => 'nope'],
			'traversal'     => ['currentSubPath' => '/sub/../..'],
			'small page'    => ['limit' => 7],
			'second page'   => ['limit' => 7, 'cursor' => '7'],
			'last page'     => ['limit' => 50, 'cursor' => '100'],
			'past the end'  => ['limit' => 50, 'cursor' => '500'],
			'zero limit'    => ['limit' => 0],
			'huge limit'    => ['limit' => 100000],
			'junk cursor'   => ['cursor' => 'abc'],
			'all three'     => ['currentSubPath' => '/', 'limit' => 3, 'cursor' => '3'],
		];
		$actual = [];
		foreach ($cases as $name => $page) {
			try {
				$result = $this->listPage($page);
				$actual[$name] = [
					'names' => array_map(static fn (array $item): string => $item['name'], $result['items']),
					'nextCursor' => $result['nextCursor'],
				];
			} catch (FolderNotFoundException | NoAccessException $e) {
				$actual[$name] = ['error' => $e::class];
			}
		}

		$fixture = __DIR__ . '/fixtures/files-widget-pages.json';
		if (getenv('LAUNCHPAD_RECORD_GOLDEN') === '1') {
			file_put_contents($fixture, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
			$this->markTestIncomplete('Fixture recorded.');
		}

		$this->assertSame(json_decode((string)file_get_contents($fixture), true), $actual);
	}

	/**
	 * REQ-FLS-003: per-item canEdit / canDelete flags reflect the
	 * underlying NC permission bits.
	 */
	public function testBuildFileMetadataSurfacesPermissionFlags(): void {
		$file = $this->buildFile(
			id: 42,
			name: 'editable.txt',
			updateable: true,
			deletable: true
		);

		$metadata = $this->service->buildFileMetadata(node: $file);
		$this->assertSame(42, $metadata['fileId']);
		$this->assertTrue($metadata['canEdit']);
		$this->assertTrue($metadata['canDelete']);
		$this->assertFalse($metadata['isFolder']);
	}

	/**
	 * A preview URL is emitted for any file the preview manager can render
	 * (not just images), and stays null for non-previewable files.
	 */
	public function testBuildFileMetadataEmitsThumbnailWhenPreviewAvailable(): void {
		$previewable = $this->buildFile(id: 7, name: 'doc.pdf', mime: 'application/pdf');
		$this->previewManager->method('isAvailable')->willReturn(true);

		$metadata = $this->service->buildFileMetadata(node: $previewable);
		$this->assertSame('https://nc/preview', $metadata['thumbnailUrl']);
	}

	/**
	 * Non-previewable files carry no thumbnail URL, so the frontend renders
	 * the generic icon.
	 */
	public function testBuildFileMetadataOmitsThumbnailWhenNoPreview(): void {
		$file = $this->buildFile(id: 8, name: 'archive.zip', mime: 'application/zip');
		// Stated, not left to the mock's default: IPreview::isAvailable() has no
		// native bool return type before Nextcloud 33, so an unconfigured mock
		// answers null there instead of false.
		$this->previewManager->method('isAvailable')->willReturn(false);

		$metadata = $this->service->buildFileMetadata(node: $file);
		$this->assertNull($metadata['thumbnailUrl']);
	}

	/**
	 * REQ-FLS-007: upload throws NoAccessException when allowUpload
	 * is false in the placement config.
	 */
	public function testUploadThrowsNoAccessWhenAllowUploadIsFalse(): void {
		$this->expectException(NoAccessException::class);
		$this->service->uploadFiles(
			userId: 'alice',
			config: ['fileId' => 99, 'allowUpload' => false],
			currentSubPath: null,
			uploadedFiles: []
		);
	}

	/**
	 * REQ-FLS-007: upload throws NoAccessException when allowUpload
	 * is true but the viewer cannot write to the target folder.
	 */
	public function testUploadThrowsNoAccessWhenFolderNotWriteable(): void {
		$this->configuredFolder->method('isReadable')->willReturn(true);
		$this->configuredFolder->method('isUpdateable')->willReturn(false);
		$this->userFolder->method('getById')->willReturn([$this->configuredFolder]);

		$this->expectException(NoAccessException::class);
		$this->service->uploadFiles(
			userId: 'alice',
			config: ['fileId' => 99, 'allowUpload' => true],
			currentSubPath: null,
			uploadedFiles: []
		);
	}

	/**
	 * REQ-FLS-008: delete throws NoAccessException when the placement
	 * does not allow delete actions.
	 */
	public function testDeleteThrowsNoAccessWhenAllowDeleteIsFalse(): void {
		$this->expectException(NoAccessException::class);
		$this->service->deleteFile(
			userId: 'alice',
			config: ['fileId' => 99, 'allowDelete' => false],
			fileId: 1
		);
	}

	/**
	 * M3: MAX_UPLOAD_BYTES constant is 50 MiB (50 * 1024 * 1024).
	 */
	public function testMaxUploadBytesIs50Mib(): void {
		$this->assertSame(52428800, FilesWidgetService::MAX_UPLOAD_BYTES);
	}//end testMaxUploadBytesIs50Mib()

	/**
	 * M3: upload entries with UPLOAD_ERR_* flags produce an upload_failed
	 * error and do not attempt to write a file.
	 */
	public function testUploadReturnsErrorForFailedUploadEntries(): void {
		$this->configuredFolder->method('isReadable')->willReturn(true);
		$this->configuredFolder->method('isUpdateable')->willReturn(true);
		$this->userFolder->method('getById')->willReturn([$this->configuredFolder]);

		$result = $this->service->uploadFiles(
			userId: 'alice',
			config: ['fileId' => 99, 'allowUpload' => true],
			currentSubPath: null,
			uploadedFiles: [
				[
					'name' => 'bad.txt',
					'tmp_name' => '/tmp/doesnotexist',
					'error' => UPLOAD_ERR_PARTIAL,
					'size' => 100,
				],
			]
		);

		$this->assertCount(0, $result['uploaded']);
		$this->assertCount(1, $result['errors']);
		$this->assertSame('upload_failed', $result['errors'][0]['error']);
		$this->assertSame('bad.txt', $result['errors'][0]['name']);
	}//end testUploadReturnsErrorForFailedUploadEntries()

	/**
	 * A file PHP refused for its size answers file_too_large, not upload_failed,
	 * so the widget can say why; other transport errors stay upload_failed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/files-widget/spec.md
	 */
	public function testUploadNamesAFileRefusedForItsSize(): void {
		$this->configuredFolder->method('isReadable')->willReturn(true);
		$this->configuredFolder->method('isUpdateable')->willReturn(true);
		$this->userFolder->method('getById')->willReturn([$this->configuredFolder]);
		$this->configuredFolder->expects($this->never())->method('newFile');

		$entry = static fn (string $name, int $error): array => ['name' => $name, 'tmp_name' => '', 'error' => $error, 'size' => 0];
		$result = $this->service->uploadFiles(
			userId: 'alice',
			config: ['fileId' => 99, 'allowUpload' => true],
			currentSubPath: null,
			uploadedFiles: [
				$entry('ini.bin', UPLOAD_ERR_INI_SIZE),
				$entry('form.bin', UPLOAD_ERR_FORM_SIZE),
				$entry('partial.bin', UPLOAD_ERR_PARTIAL),
			]
		);

		$this->assertSame(expected: [], actual: $result['uploaded']);
		$this->assertSame(
			expected: [
				['name' => 'ini.bin', 'error' => 'file_too_large'],
				['name' => 'form.bin', 'error' => 'file_too_large'],
				['name' => 'partial.bin', 'error' => 'upload_failed'],
			],
			actual: $result['errors']
		);
	}//end testUploadNamesAFileRefusedForItsSize()

	/**
	 * M3: when a file comes through with UPLOAD_ERR_OK but the path is
	 * not a genuine PHP upload (is_uploaded_file returns false), the
	 * entry must be rejected with upload_failed.
	 *
	 * In a unit-test environment every file path fails is_uploaded_file,
	 * so this covers the security invariant.
	 */
	public function testUploadRejectsNonUploadedFilePaths(): void {
		$this->configuredFolder->method('isReadable')->willReturn(true);
		$this->configuredFolder->method('isUpdateable')->willReturn(true);
		$this->userFolder->method('getById')->willReturn([$this->configuredFolder]);

		$result = $this->service->uploadFiles(
			userId: 'alice',
			config: ['fileId' => 99, 'allowUpload' => true],
			currentSubPath: null,
			uploadedFiles: [
				[
					'name' => 'crafted.txt',
					'tmp_name' => '/etc/passwd',
					'error' => UPLOAD_ERR_OK,
					'size' => 100,
				],
			]
		);

		$this->assertCount(0, $result['uploaded']);
		$this->assertCount(1, $result['errors']);
		$this->assertSame('upload_failed', $result['errors'][0]['error']);
	}//end testUploadRejectsNonUploadedFilePaths()
}

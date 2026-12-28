<?php

/**
 * FilesWidgetFoldersTest
 *
 * Finding the folder a Files widget placement shows and the subfolders below it.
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

use OCA\LaunchPad\Exception\FolderNotFoundException;
use OCA\LaunchPad\Exception\NoAccessException;
use OCA\LaunchPad\Service\FilesWidgetFolders;
use OCP\Files\Cache\ICacheEntry;
use OCP\Files\Cache\IFileAccess;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for FilesWidgetFolders.
 */
class FilesWidgetFoldersTest extends TestCase {

	/**
	 * A readable (or not) folder stub.
	 *
	 * @param bool $readable Whether the user may read it.
	 *
	 * @return Folder
	 */
	private function folder(bool $readable = true): Folder {
		$folder = $this->createStub(Folder::class);
		$folder->method('isReadable')->willReturn($readable);
		return $folder;
	}//end folder()

	/**
	 * The resolver over a user folder.
	 *
	 * @param Folder           $home   The user's home folder.
	 * @param IFileAccess|null $access File cache lookup.
	 *
	 * @return FilesWidgetFolders
	 */
	private function folders(Folder $home, ?IFileAccess $access = null): FilesWidgetFolders {
		$root = $this->createStub(IRootFolder::class);
		$root->method('getUserFolder')->willReturn($home);
		return new FilesWidgetFolders(rootFolder: $root, fileAccess: $access);
	}//end folders()

	/**
	 * A file id wins over a path, a path is read below home, and an
	 * unconfigured placement shows the home folder.
	 *
	 * @return void
	 */
	public function testResolvesByIdThenPathThenHome(): void {
		$byId   = $this->folder();
		$byPath = $this->folder();
		$home   = $this->createStub(Folder::class);
		$home->method('isReadable')->willReturn(true);
		$home->method('getById')->willReturnMap([[7, [$byId]], [8, [$this->createStub(File::class)]]]);
		$home->method('get')->willReturnCallback(static fn (string $path) => $path === '/Docs' ? $byPath : throw new NotFoundException());

		$folders = $this->folders($home);
		$this->assertSame($byId, $folders->resolveConfiguredFolder('alice', ['fileId' => '7', 'folderPath' => 'Docs']));
		$this->assertSame($byPath, $folders->resolveConfiguredFolder('alice', ['fileId' => 8, 'folderPath' => '/Docs/']));
		$this->assertSame($home, $folders->resolveConfiguredFolder('alice', []));
	}//end testResolvesByIdThenPathThenHome()

	/**
	 * A configured folder that is gone is not found; one that exists in
	 * someone else's files, or that the user cannot read, is no access.
	 *
	 * @return void
	 */
	public function testMissingAndUnreadableFolders(): void {
		$home = $this->createStub(Folder::class);
		$home->method('getById')->willReturn([]);
		$home->method('get')->willReturn($this->folder(false));

		$entry = $this->createStub(ICacheEntry::class);
		$entry->method('getPath')->willReturn('files/Shared');
		$access = $this->createStub(IFileAccess::class);
		$access->method('getByFileId')->willReturnCallback(static fn (int $id) => $id === 5 ? $entry : null);

		$folders = $this->folders($home, $access);
		try {
			$folders->resolveConfiguredFolder('alice', ['fileId' => 9]);
			$this->fail('A missing folder must not resolve.');
		} catch (FolderNotFoundException $e) {
			$this->addToAssertionCount(1);
		}

		$this->expectException(NoAccessException::class);
		$folders->resolveConfiguredFolder('alice', ['fileId' => 5]);
	}//end testMissingAndUnreadableFolders()

	/**
	 * A configured folder the user cannot read is no access.
	 *
	 * @return void
	 */
	public function testUnreadableConfiguredFolderIsNoAccess(): void {
		$home = $this->createStub(Folder::class);
		$home->method('get')->willReturn($this->folder(false));

		$this->expectException(NoAccessException::class);
		$this->folders($home)->resolveConfiguredFolder('alice', ['folderPath' => 'Private']);
	}//end testUnreadableConfiguredFolderIsNoAccess()

	/**
	 * Browsing below the root: the root itself, a readable subfolder, and
	 * refusals for traversal, files, unreadable and missing paths.
	 *
	 * @return void
	 */
	public function testDescendInto(): void {
		$sub  = $this->folder();
		$root = $this->createStub(Folder::class);
		$root->method('get')->willReturnCallback(
			fn (string $path) => match ($path) {
				'Sub'     => $sub,
				'File'    => $this->createStub(File::class),
				'Locked'  => $this->folder(false),
				'Denied'  => throw new NotPermittedException(),
				default   => throw new NotFoundException(),
			}
		);

		$folders = $this->folders($this->folder());
		$this->assertSame($root, $folders->descendInto($root, '/'));
		$this->assertSame($sub, $folders->descendInto($root, '/Sub/'));
		foreach (['../etc', 'File', 'Locked', 'Denied', 'Gone'] as $path) {
			try {
				$folders->descendInto($root, $path);
				$this->fail($path . ' must be refused.');
			} catch (FolderNotFoundException $e) {
				$this->addToAssertionCount(1);
			}
		}
	}//end testDescendInto()
}//end class

<?php

/**
 * DemoSeedFiles
 *
 * Creates the shared team folder of a demo seed (for example Vergunningen
 * in Marieke's files, shared with the group vergunningen) with its example
 * files, so the Files widgets of the demo dashboards have content. Each
 * file is a copy of the document the seed ships under `data/demo-seed/` in
 * its `directory`. Existing files and an existing share are kept; an existing
 * empty file is filled with the shipped document.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 * @spec      openspec/specs/demo-data-showcases/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCP\Constants;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Share\IManager as IShareManager;
use OCP\Share\IShare;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Seed the demo team folder and its group share.
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 */
class DemoSeedFiles {
	/**
	 * Constructor.
	 *
	 * @param IRootFolder     $rootFolder   The user folders.
	 * @param IShareManager   $shareManager Creates the group share.
	 * @param LoggerInterface $logger       Logs a folder that could not be created.
	 */
	public function __construct(
		private readonly IRootFolder $rootFolder,
		private readonly IShareManager $shareManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Ensure the team folder when the seed has one. A failure is logged and
	 * reported: the dashboards still load without the folder.
	 *
	 * @param mixed $definition The seed's `files` entry, or null.
	 *
	 * @return array<string, mixed> What this run added, `{skipped: true}`, or `{error}`.
	 *
	 * @spec openspec/changes/archive/2026-11-25-launchpad-demo-seed/specs/demo-data-showcases/spec.md
	 */
	public function ensureSafely(mixed $definition): array {
		if (is_array($definition) === false) {
			return ['skipped' => true];
		}

		try {
			return $this->ensure(definition: $definition);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: 'Demo seed could not create the team folder: ' . $e->getMessage(),
				context: ['exception' => $e]
			);
			return ['error' => $e->getMessage()];
		}
	}//end ensureSafely()

	/**
	 * Ensure the folder, its files and its group share exist.
	 *
	 * @param array<string, mixed> $definition `{owner, folder, directory, shareWithGroup, names, modified, ageHomeFiles}`;
	 *                                         `modified` maps a name to a relative time, `ageHomeFiles` is `{users, to}`.
	 *
	 * @return array{createdFiles: int, shared: bool, agedHomeFiles?: int} What this run added.
	 *
	 * @spec openspec/changes/archive/2026-11-25-launchpad-demo-seed/specs/demo-data-showcases/spec.md
	 */
	public function ensure(array $definition): array {
		$owner      = (string)$definition['owner'];
		$folderName = (string)$definition['folder'];
		$folder     = $this->folderIn(home: $this->rootFolder->getUserFolder(userId: $owner), name: $folderName);

		$result = [
			'createdFiles' => $this->createFiles(folder: $folder, definition: $definition),
			'shared'       => $this->shareFrom(folder: $folder, definition: $definition),
		];
		$age    = (array)($definition['ageHomeFiles'] ?? []);
		if ($age !== []) {
			$result['agedHomeFiles'] = $this->ageHomeFiles(age: $age, teamFolder: $folderName);
		}

		return $result;
	}//end ensure()

	/**
	 * Create the definition's files in the folder, dating the ones that name a time.
	 *
	 * @param Folder               $folder     The seeded folder.
	 * @param array<string, mixed> $definition The definition: `{directory, names, modified}`.
	 *
	 * @return int The number of files created in this run.
	 */
	private function createFiles(Folder $folder, array $definition): int {
		$modified = (array)($definition['modified'] ?? []);
		$created  = 0;
		foreach ((array)($definition['names'] ?? []) as $name) {
			$content = self::shippedContent(directory: (string)($definition['directory'] ?? ''), name: (string)$name);
			$exists  = $folder->nodeExists(path: (string)$name);
			$node    = $this->fileIn(folder: $folder, name: (string)$name, content: $content);
			if ($exists === false) {
				$created++;
			}

			$this->date(node: $node, spec: (string)($modified[(string)$name] ?? ''));
		}

		return $created;
	}//end createFiles()

	/**
	 * Share the folder with the definition's group, when it names one.
	 *
	 * @param Folder               $folder     The seeded folder.
	 * @param array<string, mixed> $definition The definition: `{owner, shareWithGroup}`.
	 *
	 * @return bool Whether the share exists.
	 */
	private function shareFrom(Folder $folder, array $definition): bool {
		$group = (string)($definition['shareWithGroup'] ?? '');
		if ($group === '') {
			return false;
		}

		return $this->shareWithGroup(folder: $folder, share: ['owner' => (string)$definition['owner'], 'group' => $group]);
	}//end shareFrom()

	/**
	 * Date every file already in the given accounts' homes back to one time, so
	 * the files a new account gets at its first login (Nextcloud's skeleton) sort
	 * below the seeded team files in a recent-files list. Files in the seeded
	 * team folder are left alone.
	 *
	 * @param array<string, mixed> $age        `{users, to}`: the demo accounts and a relative time such as "-60 days".
	 * @param string               $teamFolder The seeded folder's name, '' for none.
	 *
	 * @return int The number of files dated back.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	public function ageHomeFiles(array $age, string $teamFolder=''): int {
		$time = self::modifiedAt(spec: (string)($age['to'] ?? ''), now: time());
		if ($time === null) {
			return 0;
		}

		$aged = 0;
		foreach ((array)($age['users'] ?? []) as $user) {
			$nodes = $this->homeNodes(user: (string)$user, teamFolder: $teamFolder);
			$aged += $this->ageNodes(nodes: $nodes, time: $time);
		}

		return $aged;
	}//end ageHomeFiles()

	/**
	 * What an account's home holds, without the seeded team folder.
	 *
	 * @param string $user       The account.
	 * @param string $teamFolder The seeded folder's name, '' for none.
	 *
	 * @return array<int, mixed> The nodes.
	 */
	private function homeNodes(string $user, string $teamFolder): array {
		$nodes = [];
		foreach ($this->rootFolder->getUserFolder(userId: $user)->getDirectoryListing() as $node) {
			if ($node instanceof Folder === false || $node->getName() !== $teamFolder) {
				$nodes[] = $node;
			}
		}

		return $nodes;
	}//end homeNodes()

	/**
	 * Date every node, and the files under it, back to the given time.
	 *
	 * @param array<int, mixed> $nodes The files and folders.
	 * @param int               $time  The Unix time.
	 *
	 * @return int The number of files dated back.
	 */
	private function ageNodes(array $nodes, int $time): int {
		$aged = 0;
		foreach ($nodes as $node) {
			$aged += $this->ageNode(node: $node, time: $time);
		}

		return $aged;
	}//end ageNodes()

	/**
	 * Date a file, or every file under a folder, back to the given time.
	 *
	 * @param mixed $node The file or folder.
	 * @param int   $time The Unix time.
	 *
	 * @return int The number of files dated back.
	 */
	private function ageNode(mixed $node, int $time): int {
		if ($node instanceof File) {
			$node->touch(mtime: $time);
			return 1;
		}

		$aged = 0;
		if ($node instanceof Folder) {
			foreach ($node->getDirectoryListing() as $child) {
				$aged += $this->ageNode(node: $child, time: $time);
			}
		}

		return $aged;
	}//end ageNode()

	/**
	 * The named file in a folder: an existing one gets the shipped content
	 * only when it is empty, a missing one is created with it.
	 *
	 * @param Folder $folder  The folder.
	 * @param string $name    The file name.
	 * @param string $content The shipped content.
	 *
	 * @return mixed The file.
	 */
	private function fileIn(Folder $folder, string $name, string $content): mixed {
		if ($folder->nodeExists(path: $name) === false) {
			return $folder->newFile(path: $name, content: $content);
		}

		$node = $folder->get(path: $name);
		$this->fillEmpty(node: $node, content: $content);
		return $node;
	}//end fileIn()

	/**
	 * The document the seed ships for a file, '' when it ships none.
	 *
	 * @param string $directory The seed's file directory under `data/demo-seed/`, '' for none.
	 * @param string $name      The file name.
	 *
	 * @return string The file content.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-010-demo-seed-of-the-boards
	 */
	public static function shippedContent(string $directory, string $name): string {
		if ($directory === '' || str_contains(haystack: $directory . '/' . $name, needle: '..') === true) {
			return '';
		}

		$path = dirname(path: __DIR__, levels: 2) . '/data/demo-seed/' . $directory . '/' . basename(path: $name);
		if (is_readable(filename: $path) === false) {
			return '';
		}

		return (string)file_get_contents(filename: $path);
	}//end shippedContent()

	/**
	 * The moment a seed file was last changed, from its `modified` entry: a
	 * time relative to now as strtotime reads it ("today 10:12", "-3 days
	 * 09:30"), so the demo's files keep their age on any day.
	 *
	 * @param string $spec The entry, '' for none.
	 * @param int    $now  The current Unix time.
	 *
	 * @return int|null The Unix time, null for no entry or one strtotime cannot read.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	public static function modifiedAt(string $spec, int $now): ?int {
		if (trim(string: $spec) === '') {
			return null;
		}

		$time = strtotime(datetime: $spec, baseTimestamp: $now);
		if ($time === false) {
			return null;
		}

		return $time;
	}//end modifiedAt()

	/**
	 * Set a seed file's change time when the seed gives one.
	 *
	 * @param mixed  $node The file.
	 * @param string $spec Its `modified` entry, '' for none.
	 *
	 * @return void
	 */
	private function date(mixed $node, string $spec): void {
		$time = self::modifiedAt(spec: $spec, now: time());
		if ($time !== null && $node instanceof File) {
			$node->touch(mtime: $time);
		}
	}//end date()

	/**
	 * Give an existing empty file the shipped document, so a placeholder an
	 * earlier run left opens in an editor.
	 *
	 * @param mixed  $node    The existing node.
	 * @param string $content The shipped document, '' for none.
	 *
	 * @return void
	 */
	private function fillEmpty(mixed $node, string $content): void {
		if ($content !== '' && $node instanceof File && $node->getSize() === 0) {
			$node->putContent(data: $content);
		}
	}//end fillEmpty()

	/**
	 * The named folder in a home folder, created when absent.
	 *
	 * @param Folder $home The home folder.
	 * @param string $name The folder name.
	 *
	 * @return Folder The folder.
	 */
	private function folderIn(Folder $home, string $name): Folder {
		if ($home->nodeExists(path: $name) === true) {
			$node = $home->get(path: $name);
			if ($node instanceof Folder) {
				return $node;
			}
		}

		return $home->newFolder(path: $name);
	}//end folderIn()

	/**
	 * Share the folder with a group unless that share exists.
	 *
	 * @param Folder                $folder The folder.
	 * @param array<string, string> $share  `{owner, group}`: who shares it, and with which group.
	 *
	 * @return bool True when this run created the share.
	 */
	private function shareWithGroup(Folder $folder, array $share): bool {
		['owner' => $owner, 'group' => $group] = $share;
		$existing = $this->shareManager->getSharesBy(
			userId: $owner,
			shareType: IShare::TYPE_GROUP,
			path: $folder
		);
		foreach ($existing as $share) {
			if ($share->getSharedWith() === $group) {
				return false;
			}
		}

		$share = $this->shareManager->newShare();
		$share->setNode(node: $folder);
		$share->setShareType(shareType: IShare::TYPE_GROUP);
		$share->setSharedWith(sharedWith: $group);
		$share->setSharedBy(sharedBy: $owner);
		$share->setShareOwner(shareOwner: $owner);
		$share->setPermissions(permissions: Constants::PERMISSION_ALL);
		$this->shareManager->createShare(share: $share);

		return true;
	}//end shareWithGroup()
}//end class

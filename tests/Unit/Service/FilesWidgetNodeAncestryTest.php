<?php

/**
 * FilesWidgetNodeAncestryTest
 *
 * Whether a node lies inside a folder.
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

use OCA\LaunchPad\Service\FilesWidgetNodeAncestry;
use OCP\Files\Folder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for FilesWidgetNodeAncestry.
 */
class FilesWidgetNodeAncestryTest extends TestCase {

	/**
	 * A folder node with an id, path and parent.
	 *
	 * @param int         $id     Node id.
	 * @param string      $path   Node path.
	 * @param Folder|null $parent Parent, null: reading the parent fails.
	 *
	 * @return Folder
	 */
	private function folder(int $id, string $path, ?Folder $parent): Folder {
		$folder = $this->createStub(Folder::class);
		$folder->method('getId')->willReturn($id);
		$folder->method('getPath')->willReturn($path);
		if ($parent === null) {
			$folder->method('getParent')->willThrowException(new NotFoundException());
		} else {
			$folder->method('getParent')->willReturn($parent);
		}

		return $folder;
	}//end folder()

	/**
	 * The folder itself and anything below it are inside; a sibling, a node
	 * whose parent cannot be read and the user root are not.
	 *
	 * @return void
	 */
	public function testDescendants(): void {
		$root    = $this->folder(1, '/', null);
		$docs    = $this->folder(10, '/alice/files/Docs', $root);
		$sub     = $this->folder(11, '/alice/files/Docs/Sub', $docs);
		$sibling = $this->folder(20, '/alice/files/Other', $root);
		$file    = $this->createStub(Node::class);
		$file->method('getId')->willReturn(12);
		$file->method('getParent')->willReturn($sub);

		$ancestry = new FilesWidgetNodeAncestry();
		$this->assertTrue($ancestry->isDescendantOf($docs, $docs));
		$this->assertTrue($ancestry->isDescendantOf($docs, $sub));
		$this->assertTrue($ancestry->isDescendantOf($docs, $file));
		$this->assertFalse($ancestry->isDescendantOf($docs, $sibling));
		$this->assertFalse($ancestry->isDescendantOf($docs, $this->folder(30, '/x', null)));
	}//end testDescendants()
}//end class

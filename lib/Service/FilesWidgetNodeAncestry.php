<?php

/**
 * FilesWidgetNodeAncestry
 *
 * Whether a node lies inside a folder, walking up its parents. The Files
 * widget uses it to refuse deleting anything outside the configured
 * folder. Split from FilesWidgetService.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCP\Files\Folder;
use OCP\Files\Node;
use Throwable;

/**
 * Whether a node lies inside a folder.
 *
 * @spec openspec/specs/files-widget/spec.md
 */
class FilesWidgetNodeAncestry {
	/**
	 * Walk parents of `$candidate` and return true when `$parent` is
	 * one of them (or the same node).
	 *
	 * @param Folder $parent Putative ancestor.
	 * @param Node $candidate Node to test.
	 *
	 * @return boolean
	 *
	 * @spec openspec/specs/files-widget/spec.md
	 */
	public function isDescendantOf(Folder $parent, Node $candidate): bool {
		$parentId = $parent->getId();
		if ($candidate->getId() === $parentId) {
			return true;
		}

		return $this->hasAncestorWithId(node: $candidate, ancestorId: $parentId);
	}//end isDescendantOf()

	/**
	 * Walk at most 32 parents up from a node looking for an id; the walk
	 * stops at the user-folder root or on a parent that cannot be read.
	 *
	 * @param Node  $node       The node to start from.
	 * @param mixed $ancestorId The id to look for.
	 *
	 * @return bool True when a parent within reach has the id.
	 */
	private function hasAncestorWithId(Node $node, mixed $ancestorId): bool {
		$cursor = $node;
		for ($depth = 0; $depth < 32; $depth++) {
			$next = $this->parentOf(node: $cursor);
			if ($next === null || $next->getId() === $ancestorId) {
				return $next !== null;
			}

			// Reached the user-folder root without hitting the ancestor.
			if (in_array(needle: $next->getPath(), haystack: ['/', ''], strict: true) === true) {
				return false;
			}

			$cursor = $next;
		}

		return false;
	}//end hasAncestorWithId()

	/**
	 * A node's parent, null when it cannot be read.
	 *
	 * @param Node $node The node.
	 *
	 * @return Node|null The parent, or null.
	 */
	private function parentOf(Node $node): ?Node {
		try {
			return $node->getParent();
		} catch (Throwable $e) {
			return null;
		}
	}//end parentOf()
}//end class

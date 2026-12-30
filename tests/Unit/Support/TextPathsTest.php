<?php

/**
 * TextPathsTest
 *
 * The child paths of a content node: a list keeps its own path for every
 * index, a map extends the path with each key.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/widget-texts-per-language/spec.md
 */

declare(strict_types=1);

namespace Unit\Support;

use OCA\LaunchPad\Support\TextPaths;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for TextPaths.
 */
#[CoversClass(\OCA\LaunchPad\Support\TextPaths::class)]
class TextPathsTest extends TestCase {

	/**
	 * A map's children extend the node's path with their key.
	 *
	 * @return void
	 */
	public function testAMapExtendsThePathWithEachKey(): void {
		$paths = (new TextPaths())->ofChildren(node: ['title' => 'a', 'items' => []], prefix: 'content');

		$this->assertSame(['title' => 'content.title', 'items' => 'content.items'], $paths);
	}//end testAMapExtendsThePathWithEachKey()

	/**
	 * The root node has no prefix, so a child path does not start with a dot.
	 *
	 * @return void
	 */
	public function testTheRootHasNoLeadingDot(): void {
		$paths = (new TextPaths())->ofChildren(node: ['title' => 'a'], prefix: '');

		$this->assertSame(['title' => 'title'], $paths);
	}//end testTheRootHasNoLeadingDot()

	/**
	 * A list leaves its indexes out: every item keeps the list's own path.
	 *
	 * @return void
	 */
	public function testAListKeepsItsOwnPathForEveryIndex(): void {
		$paths = (new TextPaths())->ofChildren(node: ['x', 'y', 'z'], prefix: 'content.items');

		$this->assertSame([0 => 'content.items', 1 => 'content.items', 2 => 'content.items'], $paths);
	}//end testAListKeepsItsOwnPathForEveryIndex()

	/**
	 * An empty node has no children, and a map with numeric-looking gaps is not a list.
	 *
	 * @return void
	 */
	public function testAnEmptyNodeHasNoChildrenAndAGappedMapIsNotAList(): void {
		$this->assertSame([], (new TextPaths())->ofChildren(node: [], prefix: 'a'));
		$this->assertSame([1 => 'a.1', 3 => 'a.3'], (new TextPaths())->ofChildren(node: [1 => 'x', 3 => 'y'], prefix: 'a'));
	}//end testAnEmptyNodeHasNoChildrenAndAGappedMapIsNotAList()
}//end class

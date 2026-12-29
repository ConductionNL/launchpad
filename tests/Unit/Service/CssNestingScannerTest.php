<?php

/**
 * CssNestingScanner Test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-administrators-add-custom-css-cleaned-and-scoped-req-thm-003
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\CssNestingScanner;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CssNestingScanner::class)]
class CssNestingScannerTest extends TestCase {

	private CssNestingScanner $scanner;

	protected function setUp(): void {
		parent::setUp();
		$this->scanner = new CssNestingScanner();
	}//end setUp()

	public function testFindTopLevelSkipsStopsInsideStringsAndBrackets(): void {
		$css = 'a[href="x;y"] { b: url(a;b); } ;';
		$this->assertSame(strpos($css, '{'), $this->scanner->findTopLevel(css: $css, from: 0, stops: '{;'));
		$this->assertSame(strlen($css) - 1, $this->scanner->findTopLevel(css: $css, from: strpos($css, '}'), stops: ';'));
	}//end testFindTopLevelSkipsStopsInsideStringsAndBrackets()

	public function testFindTopLevelReturnsTheLengthWhenThereIsNoStop(): void {
		$this->assertSame(3, $this->scanner->findTopLevel(css: 'abc', from: 0, stops: ';'));
		$this->assertSame(6, $this->scanner->findTopLevel(css: 'a(b;c);', from: 0, stops: ';'));
	}//end testFindTopLevelReturnsTheLengthWhenThereIsNoStop()

	public function testMatchingBraceFindsTheClosingBraceOfNestedBlocks(): void {
		$css = '@media x { a { b: c } } d { }';
		$this->assertSame(strpos($css, '} d'), $this->scanner->matchingBrace(css: $css, open: strpos($css, '{')));
	}//end testMatchingBraceFindsTheClosingBraceOfNestedBlocks()

	public function testMatchingBraceReturnsTheLengthWhenNeverClosed(): void {
		$css = 'a { b: c';
		$this->assertSame(strlen($css), $this->scanner->matchingBrace(css: $css, open: 2));
	}//end testMatchingBraceReturnsTheLengthWhenNeverClosed()

	public function testMatchingBraceIgnoresBracesInsideStrings(): void {
		$css = 'a { content: "}" }';
		$this->assertSame(strlen($css) - 1, $this->scanner->matchingBrace(css: $css, open: 2));
	}//end testMatchingBraceIgnoresBracesInsideStrings()

	public function testSplitTopLevelKeepsSeparatorsInsideBracketsAndStrings(): void {
		$this->assertSame(
			['a:b', ' c: url(x;y)', " d: 'e;f'", ''],
			$this->scanner->splitTopLevel(text: "a:b; c: url(x;y); d: 'e;f';", separator: ';')
		);
		$this->assertSame(['a', 'b'], $this->scanner->splitTopLevel(text: 'a,b', separator: ','));
	}//end testSplitTopLevelKeepsSeparatorsInsideBracketsAndStrings()

	public function testLeavesTheCompoundBySiblingReadsTheFirstCombinator(): void {
		$this->assertTrue($this->scanner->leavesTheCompoundBySibling(rest: ' + p'));
		$this->assertTrue($this->scanner->leavesTheCompoundBySibling(rest: '.x ~ p'));
		$this->assertFalse($this->scanner->leavesTheCompoundBySibling(rest: ' > p'));
		$this->assertFalse($this->scanner->leavesTheCompoundBySibling(rest: ' p'));
		$this->assertFalse($this->scanner->leavesTheCompoundBySibling(rest: '.x'));
	}//end testLeavesTheCompoundBySiblingReadsTheFirstCombinator()

	public function testLeavesTheCompoundBySiblingSkipsBracketedCombinators(): void {
		$this->assertFalse($this->scanner->leavesTheCompoundBySibling(rest: ':not(a + b)'));
		$this->assertFalse($this->scanner->leavesTheCompoundBySibling(rest: '[data-x="a + b"]'));
	}//end testLeavesTheCompoundBySiblingSkipsBracketedCombinators()
}//end class

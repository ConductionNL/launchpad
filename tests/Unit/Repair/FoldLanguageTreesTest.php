<?php

/**
 * FoldLanguageTrees test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Repair
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Repair;

use OCA\LaunchPad\Repair\FoldLanguageTrees;
use OCA\LaunchPad\Service\LanguageFold;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The fold step prints one line per folded dashboard (REQ-WTL-004).
 *
 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-per-language-tree-copies-are-folded-into-the-one-tree-req-wtl-004
 */
#[CoversClass(\OCA\LaunchPad\Repair\FoldLanguageTrees::class)]
#[UsesClass(\OCA\LaunchPad\Service\LanguageFold::class)]
class FoldLanguageTreesTest extends TestCase {

	/**
	 * The step names what it does.
	 *
	 * @return void
	 */
	public function testTheStepIsNamed(): void {
		$this->assertSame(
			expected: 'Fold the widget tree copies of each dashboard language into the one widget tree',
			actual: (new FoldLanguageTrees(fold: $this->createMock(LanguageFold::class)))->getName()
		);
	}//end testTheStepIsNamed()

	/**
	 * Each dashboard the fold reports is one info line.
	 *
	 * @return void
	 */
	public function testEachFoldedDashboardIsOneLine(): void {
		$fold = $this->createMock(LanguageFold::class);
		$fold->expects($this->once())->method('foldAll')->willReturn(
			[
				['dashboard' => 'dash-1', 'folded' => 3, 'appended' => 1, 'widgets' => ['text-9']],
				['dashboard' => 'dash-2', 'folded' => 0, 'appended' => 0, 'widgets' => []],
			]
		);
		$lines  = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			static function (string $message) use (&$lines): void {
				$lines[] = $message;
			}
		);

		(new FoldLanguageTrees(fold: $fold))->run($output);

		$this->assertSame(
			expected: [
				'dash-1: 3 texts folded, 1 widgets appended hidden (text-9)',
				'dash-2: 0 texts folded, 0 widgets appended hidden',
			],
			actual: $lines
		);
	}//end testEachFoldedDashboardIsOneLine()
}//end class

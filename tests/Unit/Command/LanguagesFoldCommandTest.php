<?php

/**
 * LanguagesFoldCommandTest
 *
 * `occ launchpad:languages:fold [--dry-run]` prints one line per dashboard
 * (widget-texts-per-language task 4).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/widget-texts-per-language/tasks.md#task-4
 */

declare(strict_types=1);

namespace Unit\Command;

use OCA\LaunchPad\Command\LanguagesFoldCommand;
use OCA\LaunchPad\Service\LanguageFold;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Tests for LanguagesFoldCommand.
 *
 * @covers \OCA\LaunchPad\Command\LanguagesFoldCommand
 * @uses \OCA\LaunchPad\Service\LanguageFold
 */
class LanguagesFoldCommandTest extends TestCase {

	/**
	 * A dry run passes the flag on and reports each dashboard.
	 *
	 * @return void
	 */
	public function testDryRunReportsEachDashboard(): void {
		$fold = $this->createMock(LanguageFold::class);
		$fold->expects($this->once())->method('foldAll')->with(true)->willReturn([
			['dashboard' => 'd-1', 'folded' => 3, 'appended' => 1, 'widgets' => ['en text Notice']],
		]);
		$tester = new CommandTester(new LanguagesFoldCommand(fold: $fold));

		$this->assertSame(0, $tester->execute(['--dry-run' => true]));
		$this->assertStringContainsString('d-1: 3 texts folded, 1 widgets appended hidden (en text Notice) [dry run]', $tester->getDisplay());
	}//end testDryRunReportsEachDashboard()

	/**
	 * Nothing to fold says so.
	 *
	 * @return void
	 */
	public function testNothingToFold(): void {
		$fold = $this->createMock(LanguageFold::class);
		$fold->method('foldAll')->willReturn([]);
		$tester = new CommandTester(new LanguagesFoldCommand(fold: $fold));

		$tester->execute([]);
		$this->assertStringContainsString('No dashboard has a widget tree copy to fold.', $tester->getDisplay());
	}//end testNothingToFold()
}//end class

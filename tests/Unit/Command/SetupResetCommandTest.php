<?php

/**
 * SetupResetCommand Test
 *
 * Pins `occ launchpad:setup:reset` (#3476): it clears the finished flag
 * and nothing else.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Command
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Tests\Unit\Command;

use OCA\LaunchPad\Command\SetupResetCommand;
use OCA\LaunchPad\Kernel\Contracts\SetupWizardServiceInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class SetupResetCommandTest extends TestCase {
	public function testResetClearsTheFinishedFlagOnly(): void {
		$wizard = $this->createMock(SetupWizardServiceInterface::class);
		$wizard->expects($this->once())
			->method('resetWizard')
			->willReturn(['complete' => false, 'currentRecommendedStep' => 2, 'stepStatuses' => []]);
		$wizard->expects($this->never())->method('markWizardComplete');

		$tester = new CommandTester(new SetupResetCommand(wizardService: $wizard));
		$exit = $tester->execute([]);

		$this->assertSame(0, $exit);
		$this->assertStringContainsString('not finished', $tester->getDisplay());
		$this->assertStringContainsString('Recommended step: 2', $tester->getDisplay());
	}

	/**
	 * The admin UI offers no way back: only the occ command calls the reset,
	 * and no route reaches a reset of the wizard (#3476).
	 *
	 * @spec openspec/specs/setup-wizard/spec.md
	 *
	 * @return void
	 */
	public function testOnlyTheCommandResetsAFinishedSetup(): void {
		$root    = dirname(__DIR__, 3);
		$callers = [];
		$files   = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/lib', \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() === 'php' && str_contains((string) file_get_contents($file->getPathname()), '->resetWizard(') === true) {
				$callers[] = substr($file->getPathname(), strlen($root) + 1);
			}
		}

		$this->assertSame(['lib/Command/SetupResetCommand.php'], $callers);
		$this->assertDoesNotMatchRegularExpression('/setup[A-Za-z]*#reset/i', (string) file_get_contents($root.'/appinfo/routes.php'));
	}

	public function testCommandName(): void {
		$wizard = $this->createMock(SetupWizardServiceInterface::class);
		$this->assertSame('launchpad:setup:reset', (new SetupResetCommand(wizardService: $wizard))->getName());
	}
}

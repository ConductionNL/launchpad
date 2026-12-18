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

	public function testCommandName(): void {
		$wizard = $this->createMock(SetupWizardServiceInterface::class);
		$this->assertSame('launchpad:setup:reset', (new SetupResetCommand(wizardService: $wizard))->getName());
	}
}

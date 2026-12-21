<?php

/**
 * ActionSeedFileFailuresTest
 *
 * Both ADR-023 repair steps read the shipped actions.seed.json. A missing,
 * unreadable, malformed or action-less seed must leave the matrix untouched
 * and say so, instead of aborting the upgrade. The shipped file is a
 * constant path, so the failures are injected through the pass-through
 * file_exists/file_get_contents shadows for OCA\LaunchPad\Repair.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Repair
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Repair;

use OCA\LaunchPad\Repair\ApplyActionBaseline;
use OCA\LaunchPad\Repair\InitializeActions;
use OCA\LaunchPad\Service\ActionAuthService;
use OCA\LaunchPad\Tests\Support\FunctionShadow;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\LaunchPad\Repair\ApplyActionBaseline::class)]
#[CoversClass(\OCA\LaunchPad\Repair\InitializeActions::class)]
class ActionSeedFileFailuresTest extends TestCase {

	/**
	 * Calls made in the current run.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $calls = [];

	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * Make the seed file missing, unreadable, or read as the given contents.
	 *
	 * @param string $failure 'missing', 'unreadable' or 'contents'.
	 * @param string $raw     The contents for 'contents'.
	 *
	 * @return void
	 */
	private function breakSeed(string $failure, string $raw = ''): void {
		FunctionShadow::override(
			'file_exists',
			static fn (array $args, callable $real): bool => ($failure === 'missing') ? false : $real(...$args)
		);
		FunctionShadow::override(
			'file_get_contents',
			static function (array $args, callable $real) use ($failure, $raw): string|false {
				if ($failure === 'unreadable') {
					return false;
				}

				return ($failure === 'contents') ? $raw : $real(...$args);
			}
		);
	}//end breakSeed()

	/**
	 * The baseline step reports an unusable seed and writes nothing.
	 *
	 * @return void
	 */
	public function testBaselineLeavesTheMatrixAloneOnAnUnusableSeed(): void {
		$unreadable = [
			['warning', 'actions.seed.json unreadable or declares no baseline actions — matrix left unchanged.'],
			['log warning', '[launchpad] ADR-023 baseline seed unreadable at '],
		];
		$cases = [
			'missing' => ['missing', '', $unreadable],
			'unreadable' => ['unreadable', '', $unreadable],
			'malformed' => ['contents', '{"actions": [', array_merge([['log error', '[launchpad] ADR-023 baseline seed malformed: Syntax error']], $unreadable)],
			'no actions object' => ['contents', '{"actions": "all"}', $unreadable],
			'numeric key, non-list groups' => ['contents', '{"actions": {"0": ["@all"], "tile.list": "@all"}}', $unreadable],
		];

		foreach ($cases as $name => [$failure, $raw, $expected]) {
			$this->calls = [];
			$this->breakSeed(failure: $failure, raw: $raw);
			$this->baselineStep()->run($this->recordingOutput());
			$this->assertSame($expected, $this->trimPaths(), $name);
		}
	}//end testBaselineLeavesTheMatrixAloneOnAnUnusableSeed()

	/**
	 * The initialize step leaves an empty matrix empty (default-deny) on a missing or unreadable seed.
	 *
	 * @return void
	 */
	public function testInitializeLeavesAnEmptyMatrixOnAMissingOrUnreadableSeed(): void {
		$this->breakSeed(failure: 'missing');
		$this->initializeStep()->run($this->recordingOutput());
		$this->assertSame(
			[
				['warning', 'actions.seed.json not found — matrix left empty (default-deny).'],
				['log warning', '[launchpad] ADR-023 seed file missing at '],
			],
			$this->trimPaths()
		);

		$this->calls = [];
		$this->breakSeed(failure: 'unreadable');
		$this->initializeStep()->run($this->recordingOutput());
		$this->assertSame(
			[['warning', 'Could not read actions.seed.json — matrix left empty (default-deny).']],
			$this->trimPaths()
		);
	}//end testInitializeLeavesAnEmptyMatrixOnAMissingOrUnreadableSeed()

	/**
	 * The recorded calls with the seed path cut off the log lines that name it.
	 *
	 * @return array<int, array<int, mixed>>
	 */
	private function trimPaths(): array {
		return array_map(
			static function (array $call): array {
				if ($call[0] === 'log warning') {
					$call[1] = preg_replace('/ at .*$/', ' at ', $call[1]);
				}

				return $call;
			},
			$this->calls
		);
	}//end trimPaths()

	/**
	 * An output that records its messages.
	 *
	 * @return IOutput
	 */
	private function recordingOutput(): IOutput {
		$output = $this->createMock(IOutput::class);
		foreach (['info', 'warning'] as $method) {
			$output->method($method)->willReturnCallback(
				function (string $message) use ($method): void {
					$this->calls[] = [$method, $message];
				}
			);
		}

		return $output;
	}//end recordingOutput()

	/**
	 * A logger that records warnings and errors.
	 *
	 * @return LoggerInterface
	 */
	private function recordingLogger(): LoggerInterface {
		$logger = $this->createMock(LoggerInterface::class);
		foreach (['warning', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message) use ($level): void {
					$this->calls[] = ['log ' . $level, $message];
				}
			);
		}

		return $logger;
	}//end recordingLogger()

	/**
	 * An action store that must never be written.
	 *
	 * @return ActionAuthService
	 */
	private function untouchedStore(): ActionAuthService {
		$auth = $this->createMock(ActionAuthService::class);
		$auth->method('getMatrix')->willReturn([]);
		$auth->expects($this->never())->method('setMatrix');
		return $auth;
	}//end untouchedStore()

	/**
	 * The baseline step at stored version 0.
	 *
	 * @return ApplyActionBaseline
	 */
	private function baselineStep(): ApplyActionBaseline {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueInt')->willReturn(0);
		$config->expects($this->never())->method('setValueInt');

		return new ApplyActionBaseline(actionAuth: $this->untouchedStore(), appConfig: $config, logger: $this->recordingLogger());
	}//end baselineStep()

	/**
	 * The initialize step over an empty matrix.
	 *
	 * @return InitializeActions
	 */
	private function initializeStep(): InitializeActions {
		return new InitializeActions(actionAuth: $this->untouchedStore(), logger: $this->recordingLogger());
	}//end initializeStep()
}//end class

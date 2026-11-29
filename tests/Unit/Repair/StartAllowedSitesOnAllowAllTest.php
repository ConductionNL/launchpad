<?php

/**
 * StartAllowedSitesOnAllowAllTest
 *
 * REQ-ASET-022: a new install starts on Allow all; an install with a stored
 * mode or any host list keeps it.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Repair
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-29-allowed-websites-mode/specs/admin-settings/spec.md#requirement-the-allowed-websites-have-a-mode-req-aset-022
 */

declare(strict_types=1);

namespace Unit\Repair;

use OCA\LaunchPad\Repair\StartAllowedSitesOnAllowAll;
use OCA\LaunchPad\Service\AllowedSitesService;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[Small]
class StartAllowedSitesOnAllowAllTest extends TestCase {

	/**
	 * Run the step over stored values.
	 *
	 * @param array<string, string> $values The stored values.
	 *
	 * @return array<string, string> The values afterwards.
	 */
	private function runOver(array $values): array {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use (&$values): string {
				return $values[$key] ?? $default;
			}
		);
		$config->method('setValueString')->willReturnCallback(
			static function (string $app, string $key, string $value) use (&$values): bool {
				$values[$key] = $value;
				return true;
			}
		);

		$step = new StartAllowedSitesOnAllowAll(
			appConfig: $config,
			allowedSites: new AllowedSitesService(appConfig: $config),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
		$this->assertNotSame(expected: '', actual: $step->getName());
		$step->run(output: $this->createMock(originalClassName: IOutput::class));

		return $values;
	}//end runOver()

	/**
	 * A new install starts on Allow all.
	 *
	 * @return void
	 */
	public function testNewInstallStartsOnAllowAll(): void {
		$this->assertSame(expected: 'all', actual: $this->runOver(values: ['iframe_allowed_hosts' => '[]'])[AllowedSitesService::MODE_KEY] ?? null);
	}//end testNewInstallStartsOnAllowAll()

	/**
	 * @return array<string, array{array<string, string>}>
	 */
	public static function installsThatKeepTheirMode(): array {
		return [
			'stored mode'        => [[AllowedSitesService::MODE_KEY => 'none']],
			'allowed websites'   => [[AllowedSitesService::CONFIG_KEY => '[{"host":"app.powerbi.com","embed":true,"fetch":false}]']],
			'per-feature list'   => [['healthping_allowed_hosts' => '["status.example.com"]']],
		];
	}//end installsThatKeepTheirMode()

	/**
	 * An install with a mode or a list is left alone.
	 *
	 * @param array<string, string> $values The stored values.
	 *
	 * @return void
	 */
	#[DataProvider('installsThatKeepTheirMode')]
	public function testAnInstallWithAModeOrAListIsLeftAlone(array $values): void {
		$this->assertSame(expected: $values, actual: $this->runOver(values: $values));
	}//end testAnInstallWithAModeOrAListIsLeftAlone()

	/**
	 * A failure is a warning, never a failed install.
	 *
	 * @return void
	 */
	public function testAFailureIsAWarning(): void {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willThrowException(exception: new RuntimeException('db down'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		(new StartAllowedSitesOnAllowAll(appConfig: $config, allowedSites: new AllowedSitesService(appConfig: $config), logger: $logger))
			->run(output: $this->createMock(originalClassName: IOutput::class));
	}//end testAFailureIsAWarning()
}//end class

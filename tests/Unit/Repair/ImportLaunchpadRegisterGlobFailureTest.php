<?php

/**
 * ImportLaunchpadRegisterGlobFailureTest
 *
 * When the register.d fragment directory cannot be listed (glob() fails),
 * the import still runs with the base descriptor, unmerged, instead of
 * aborting the repair step.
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

use OCA\LaunchPad\Repair\ImportLaunchpadRegister;
use OCA\LaunchPad\Tests\Support\FunctionShadow;
use OCP\App\IAppManager;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\LaunchPad\Repair\ImportLaunchpadRegister::class)]
#[UsesClass(\OCA\LaunchPad\Service\OpenRegisterAppImport::class)]
class ImportLaunchpadRegisterGlobFailureTest extends TestCase {

	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * The descriptor the import hands to OpenRegister.
	 *
	 * @return array<string, mixed>
	 */
	private function imported(): array {
		$importer = new class {
			/**
			 * @var list<array<string, mixed>>
			 */
			public array $runs = [];

			/**
			 * Keep what the import hands over.
			 *
			 * @param string               $appId   The app.
			 * @param array<string, mixed> $data    The descriptor.
			 * @param string               $version The version.
			 * @param bool                 $force   Whether to force.
			 *
			 * @return void
			 */
			public function importFromApp(string $appId, array $data, string $version, bool $force): void {
				$this->runs[] = $data;
			}
		};
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($importer);
		$apps = $this->createMock(originalClassName: IAppManager::class);
		$apps->method('getAppPath')->willReturn(dirname(__DIR__, 3));
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->never())->method('warning');

		(new ImportLaunchpadRegister(container: $container, appManager: $apps, logger: new NullLogger()))->run(output: $output);

		$this->assertCount(1, $importer->runs);
		return $importer->runs[0];
	}//end imported()

	/**
	 * A failing fragment listing imports the base descriptor as it is on disk.
	 *
	 * @return void
	 */
	public function testAnUnlistableFragmentDirectoryImportsTheBaseDescriptor(): void {
		$base = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/launchpad_register.json'), true);

		$merged = $this->imported();
		$this->assertNotSame($base, $merged, 'the shipped fragments change the descriptor, so the failure case below is distinguishable');

		FunctionShadow::override('glob', static fn (array $args, callable $real): bool => false);
		$this->assertSame($base, $this->imported());
		$this->assertCount(1, FunctionShadow::$calls['glob']);
	}//end testAnUnlistableFragmentDirectoryImportsTheBaseDescriptor()
}//end class

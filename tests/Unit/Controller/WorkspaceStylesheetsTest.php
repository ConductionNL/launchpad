<?php

/**
 * WorkspaceStylesheetsTest
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/first-paint-shell/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Tests\Unit\Controller;

use OCA\LaunchPad\Controller\WorkspaceStylesheets;
use OCP\App\IAppManager;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The Workspace preloads nextcloud-vue's and launchpad-main's sheets, at a
 * versioned address, and no other page preloads any (REQ-FPS-007).
 */
#[CoversClass(\OCA\LaunchPad\Controller\WorkspaceStylesheets::class)]
final class WorkspaceStylesheetsTest extends TestCase
{

	/**
	 * The sheets for an app version.
	 *
	 * @param string ...$versions What the app manager answers, call by call.
	 *
	 * @return WorkspaceStylesheets
	 */
	private function sheets(string ...$versions): WorkspaceStylesheets {
		$urls = $this->createMock(originalClassName: IURLGenerator::class);
		$urls->method('linkTo')->willReturnCallback(static fn (string $app, string $file): string => '/apps/'.$app.'/'.$file);
		$apps = $this->createMock(originalClassName: IAppManager::class);
		$apps->method('getAppVersion')->willReturnOnConsecutiveCalls(...$versions);

		return new WorkspaceStylesheets(urlGenerator: $urls, appManager: $apps);
	}//end sheets()

	/**
	 * The Workspace preloads the library sheet, then its own component styles.
	 *
	 * @spec openspec/specs/first-paint-shell/spec.md
	 *
	 * @return void
	 */
	public function testTheWorkspacePreloadsTheLibrarySheetThenItsOwn(): void {
		$v = substr(string: md5(string: '1.2.0'), offset: 0, length: 8);

		$this->assertSame(
			expected: [
				['rel' => 'preload', 'as' => 'style', 'href' => '/apps/launchpad/css/nextcloud-vue.css?v='.$v, 'data-launchpad-style' => 'nextcloud-vue'],
				['rel' => 'preload', 'as' => 'style', 'href' => '/apps/launchpad/css/launchpad-main.css?v='.$v, 'data-launchpad-style' => 'launchpad-main'],
			],
			actual: $this->sheets('1.2.0', '1.2.0')->preloads(script: 'launchpad-main')
		);
	}//end testTheWorkspacePreloadsTheLibrarySheetThenItsOwn()

	/**
	 * The public page, the kiosk screen and the embed keep their linked sheets.
	 *
	 * @spec openspec/specs/first-paint-shell/spec.md
	 *
	 * @return void
	 */
	public function testNoOtherPagePreloads(): void {
		foreach (['launchpad-public', 'launchpad-kiosk', 'launchpad-embed', 'launchpad-settings'] as $script) {
			$this->assertSame(expected: [], actual: $this->sheets()->preloads(script: $script));
		}
	}//end testNoOtherPagePreloads()

	/**
	 * A new app version gives a new address, so an update is not served a stale sheet.
	 *
	 * @spec openspec/specs/first-paint-shell/spec.md
	 *
	 * @return void
	 */
	public function testANewAppVersionGivesANewAddress(): void {
		$sheets = $this->sheets('1.2.0', '1.2.1');

		$this->assertNotSame(expected: $sheets->href(style: 'nextcloud-vue'), actual: $sheets->href(style: 'nextcloud-vue'));
	}//end testANewAppVersionGivesANewAddress()

	/**
	 * Without an app manager the address still carries a version query.
	 *
	 * @spec openspec/specs/first-paint-shell/spec.md
	 *
	 * @return void
	 */
	public function testWithoutAnAppManagerTheAddressStillHasAVersion(): void {
		$urls = $this->createMock(originalClassName: IURLGenerator::class);
		$urls->method('linkTo')->willReturn('/apps/launchpad/css/nextcloud-vue.css');

		$href = (new WorkspaceStylesheets(urlGenerator: $urls))->href(style: 'nextcloud-vue');

		$this->assertSame(expected: '/apps/launchpad/css/nextcloud-vue.css?v='.substr(string: md5(string: ''), offset: 0, length: 8), actual: $href);
	}//end testWithoutAnAppManagerTheAddressStillHasAVersion()
}//end class

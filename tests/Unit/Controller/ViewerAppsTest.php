<?php

/**
 * ViewerAppsTest
 *
 * Which optional apps behind the integration widgets are enabled for the
 * signed-in user (wiki-widget REQ-WIKI-004).
 *
 * @category  Test
 * @package   Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/wiki-widget/specs/wiki-widget/spec.md#requirement-the-picker-offers-the-wiki-only-where-it-can-work-req-wiki-004
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\ViewerApps;
use OCA\LaunchPad\Support\FleetAppId;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ViewerApps::class)]
#[UsesClass(FleetAppId::class)]
class ViewerAppsTest extends TestCase {

	private IUserSession&MockObject $session;

	private IAppManager&MockObject $apps;

	/**
	 * A signed-in user and an app manager that enables whatever a test says.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->session = $this->createMock(IUserSession::class);
		$this->session->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->apps = $this->createMock(IAppManager::class);
	}//end setUp()

	/**
	 * Without a signed-in user no app is enabled.
	 *
	 * @return void
	 */
	public function testNoSignedInUserEnablesNothing(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$this->apps->expects($this->never())->method('isEnabledForUser');

		$this->assertFalse((new ViewerApps($session, $this->apps))->isEnabled(appId: 'spreed'));
	}//end testNoSignedInUserEnablesNothing()

	/**
	 * Without an app manager every app reads as disabled, including the renamed fleet app.
	 *
	 * @return void
	 */
	public function testNoAppManagerReadsEveryAppAsDisabled(): void {
		$viewer = new ViewerApps($this->session, null);

		$this->assertFalse($viewer->isEnabled(appId: 'spreed'));
		$this->assertFalse($viewer->enabledFleetAppId(canonical: 'dossiq'));
		$this->assertSame(
			['openregister' => false, 'integration_openproject' => false, 'dossiq' => false, 'integriq' => false, 'activity' => false, 'spreed' => false, 'financeq' => false, 'hermiq' => false],
			$viewer->integrationApps()
		);
	}//end testNoAppManagerReadsEveryAppAsDisabled()

	/**
	 * An app is enabled when the manager says it is enabled for this user.
	 *
	 * @return void
	 */
	public function testAnAppIsEnabledWhenTheManagerSaysSo(): void {
		$this->apps->method('isEnabledForUser')->willReturnCallback(
			static fn (string $appId): bool => ($appId === 'spreed')
		);
		$viewer = new ViewerApps($this->session, $this->apps);

		$this->assertTrue($viewer->isEnabled(appId: 'spreed'));
		$this->assertFalse($viewer->isEnabled(appId: 'activity'));
	}//end testAnAppIsEnabledWhenTheManagerSaysSo()

	/**
	 * A check that throws reads as disabled instead of breaking the page.
	 *
	 * @return void
	 */
	public function testAFailingCheckReadsAsDisabled(): void {
		$this->apps->method('isEnabledForUser')->willThrowException(new RuntimeException('app manager down'));

		$this->assertFalse((new ViewerApps($this->session, $this->apps))->isEnabled(appId: 'spreed'));
	}//end testAFailingCheckReadsAsDisabled()

	/**
	 * A fleet app is reported under the id it is installed under, only when it is also enabled.
	 *
	 * @return void
	 */
	public function testAFleetAppIsReportedUnderItsInstalledId(): void {
		$this->apps->method('isInstalled')->willReturnCallback(
			static fn (string $appId): bool => ($appId === 'dossiq')
		);
		$this->apps->method('isEnabledForUser')->willReturn(true);
		$viewer = new ViewerApps($this->session, $this->apps);

		$this->assertSame('dossiq', $viewer->enabledFleetAppId(canonical: 'dossiq'));
		$this->assertTrue($viewer->integrationApps()['integriq']);
		$this->assertSame('dossiq', $viewer->integrationApps()['dossiq']);
	}//end testAFleetAppIsReportedUnderItsInstalledId()

	/**
	 * A fleet app that is installed but not enabled for the user, or not installed at all, is false.
	 *
	 * @return void
	 */
	public function testAnInstalledButDisabledFleetAppIsFalse(): void {
		$this->apps->method('isInstalled')->willReturn(true);
		$this->apps->method('isEnabledForUser')->willReturn(false);
		$viewer = new ViewerApps($this->session, $this->apps);

		$this->assertFalse($viewer->enabledFleetAppId(canonical: 'dossiq'));

		$absent = $this->createMock(IAppManager::class);
		$absent->method('isInstalled')->willReturn(false);
		$this->assertFalse((new ViewerApps($this->session, $absent))->enabledFleetAppId(canonical: 'dossiq'));
	}//end testAnInstalledButDisabledFleetAppIsFalse()
}//end class

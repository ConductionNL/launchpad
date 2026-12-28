<?php

/**
 * ViewerAppsSliceTest
 *
 * Which optional apps are enabled for the signed-in user (wiki-widget REQ-WIKI-004).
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

#[CoversClass(ViewerApps::class)]
#[UsesClass(FleetAppId::class)]
class ViewerAppsSliceTest extends TestCase {

	private IUserSession&MockObject $session;

	private IAppManager&MockObject $appManager;

	protected function setUp(): void {
		parent::setUp();
		$this->session    = $this->createMock(IUserSession::class);
		$this->appManager = $this->createMock(IAppManager::class);
	}

	private function signedIn(): void {
		$this->session->method('getUser')->willReturn($this->createMock(IUser::class));
	}

	public function testNobodySignedInMeansEveryAppIsDisabled(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->appManager->expects($this->never())->method('isEnabledForUser');

		$this->assertFalse((new ViewerApps($this->session, $this->appManager))->isEnabled(appId: 'spreed'));
	}

	public function testWithoutAnAppManagerEveryAppIsDisabled(): void {
		$this->signedIn();
		$apps = new ViewerApps($this->session, null);

		$this->assertFalse($apps->isEnabled(appId: 'spreed'));
		$this->assertFalse($apps->enabledFleetAppId(canonical: 'dossiq'));
		$this->assertSame(
			['openregister', 'integration_openproject', 'dossiq', 'integriq', 'activity', 'spreed', 'financeq', 'hermiq'],
			array_keys($apps->integrationApps())
		);
		$this->assertSame([], array_filter($apps->integrationApps()));
	}

	public function testAnAppIsEnabledWhenNextcloudEnablesItForTheUser(): void {
		$this->signedIn();
		$this->appManager->method('isEnabledForUser')->willReturnCallback(static fn (string $appId): bool => $appId === 'spreed');

		$apps = new ViewerApps($this->session, $this->appManager);

		$this->assertTrue($apps->isEnabled(appId: 'spreed'));
		$this->assertFalse($apps->isEnabled(appId: 'hermiq'));
	}

	public function testAFailingCheckReadsAsDisabled(): void {
		$this->signedIn();
		$this->appManager->method('isEnabledForUser')->willThrowException(new \RuntimeException('no'));

		$this->assertFalse((new ViewerApps($this->session, $this->appManager))->isEnabled(appId: 'spreed'));
	}

	public function testARenamedFleetAppIsReportedUnderTheIdItIsInstalledAs(): void {
		$this->signedIn();
		$this->appManager->method('isInstalled')->willReturnCallback(static fn (string $appId): bool => $appId === 'procest');
		$this->appManager->method('isEnabledForUser')->willReturn(true);

		$apps = new ViewerApps($this->session, $this->appManager);

		$this->assertSame('procest', $apps->enabledFleetAppId(canonical: 'dossiq'));
		$this->assertSame('procest', $apps->integrationApps()['dossiq']);
	}

	public function testAFleetAppThatIsNotInstalledOrNotEnabledIsFalse(): void {
		$this->signedIn();
		$this->appManager->method('isInstalled')->willReturn(false);
		$this->assertFalse((new ViewerApps($this->session, $this->appManager))->enabledFleetAppId(canonical: 'dossiq'));

		$installed = $this->createMock(IAppManager::class);
		$installed->method('isInstalled')->willReturn(true);
		$installed->method('isEnabledForUser')->willReturn(false);
		$this->assertFalse((new ViewerApps($this->session, $installed))->enabledFleetAppId(canonical: 'dossiq'));
	}
}

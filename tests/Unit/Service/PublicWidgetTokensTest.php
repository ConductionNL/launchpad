<?php

/**
 * PublicWidgetTokensTest
 *
 * @category  Test
 * @package   Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Exception\PlaylistNotFoundException;
use OCA\LaunchPad\Exception\ShareNotFoundException;
use OCA\LaunchPad\Service\KioskService;
use OCA\LaunchPad\Service\PublicShareContext;
use OCA\LaunchPad\Service\PublicShareService;
use OCA\LaunchPad\Service\PublicWidgetTokens;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The dashboards behind a public share or kiosk token, and the read-only
 * bearer mark that is set only once the token has opened.
 *
 * @spec openspec/changes/archive/2026-11-24-public-live-widgets/specs/dashboard-public-share/spec.md#requirement-live-widgets-on-a-public-link-and-a-kiosk-screen-req-pshr-011
 */
#[CoversClass(PublicWidgetTokens::class)]
#[UsesClass(\OCA\LaunchPad\Exception\PlaylistNotFoundException::class)]
#[UsesClass(\OCA\LaunchPad\Exception\ShareNotFoundException::class)]
class PublicWidgetTokensTest extends TestCase {

	/**
	 * The share service.
	 *
	 * @var PublicShareService&MockObject
	 */
	private PublicShareService $shares;

	/**
	 * The kiosk service.
	 *
	 * @var KioskService&MockObject
	 */
	private KioskService $kiosk;

	/**
	 * The bearer context.
	 *
	 * @var PublicShareContext&MockObject
	 */
	private PublicShareContext $context;

	/**
	 * Fresh mocks per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->shares  = $this->createMock(type: PublicShareService::class);
		$this->kiosk   = $this->createMock(type: KioskService::class);
		$this->context = $this->createMock(type: PublicShareContext::class);
	}//end setUp()

	/**
	 * The class under test over the mocks.
	 *
	 * @return PublicWidgetTokens
	 */
	private function tokens(): PublicWidgetTokens {
		return new PublicWidgetTokens(shares: $this->shares, kiosk: $this->kiosk, shareContext: $this->context);
	}//end tokens()

	/**
	 * An open share token gives its one dashboard and marks the request as a bearer.
	 *
	 * @return void
	 */
	public function testAShareTokenGivesItsDashboardAndMarksTheBearer(): void {
		$this->shares->expects($this->once())->method('sharedDashboardId')->with('tok', '10.0.0.1', 'pw')->willReturn(42);
		$this->context->expects($this->once())->method('markBearer')->with('tok');

		$this->assertSame(expected: [42], actual: $this->tokens()->shareDashboards(token: 'tok', ipAddress: '10.0.0.1', password: 'pw'));
	}//end testAShareTokenGivesItsDashboardAndMarksTheBearer()

	/**
	 * A refused share token is not marked as a bearer.
	 *
	 * @return void
	 */
	public function testARefusedShareTokenIsNotMarked(): void {
		$this->shares->method('sharedDashboardId')->willThrowException(new ShareNotFoundException());
		$this->context->expects($this->never())->method('markBearer');

		$this->expectException(exception: ShareNotFoundException::class);
		$this->tokens()->shareDashboards(token: 'gone', ipAddress: '10.0.0.1', password: null);
	}//end testARefusedShareTokenIsNotMarked()

	/**
	 * A kiosk token gives its playlist's dashboards in order and marks the bearer.
	 *
	 * @return void
	 */
	public function testAKioskTokenGivesItsPlaylistInOrderAndMarksTheBearer(): void {
		$this->kiosk->expects($this->once())->method('playlistDashboardIds')->with('screen')->willReturn([7, 3, 9]);
		$this->context->expects($this->once())->method('markBearer')->with('screen');

		$this->assertSame(expected: [7, 3, 9], actual: $this->tokens()->kioskDashboards(token: 'screen'));
	}//end testAKioskTokenGivesItsPlaylistInOrderAndMarksTheBearer()

	/**
	 * An unknown kiosk token is not marked as a bearer.
	 *
	 * @return void
	 */
	public function testAnUnknownKioskTokenIsNotMarked(): void {
		$this->kiosk->method('playlistDashboardIds')->willThrowException(new PlaylistNotFoundException());
		$this->context->expects($this->never())->method('markBearer');

		$this->expectException(exception: PlaylistNotFoundException::class);
		$this->tokens()->kioskDashboards(token: 'nope');
	}//end testAnUnknownKioskTokenIsNotMarked()
}//end class

<?php

/**
 * ColleagueActivityController Test
 *
 * REQ-DWMS-007: the widget's data, for the signed-in reader only.
 *
 * @category  Test
 * @package   Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/specs/dashboards-and-who-may-see-them/spec.md
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\ColleagueActivityController;
use OCA\LaunchPad\Service\ColleagueActivity\ColleagueActivityService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ColleagueActivityController::class)]
class ColleagueActivityControllerTest extends TestCase {

	public function testTheActivityIsReadForTheSignedInCaller(): void {
		$answer   = ['available' => true, 'days' => 7, 'entries' => [], 'total' => 0, 'counts' => [], 'actors' => 0];
		$activity = $this->createMock(ColleagueActivityService::class);
		$activity->expects($this->once())->method('recent')->with('anna', ['limit' => 5, 'days' => 3])->willReturn($answer);

		$response = (new ColleagueActivityController($this->createMock(IRequest::class), $activity, 'anna'))->index('5', 3);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($answer, $response->getData());
	}

	public function testWithoutASignedInUserNothingIsRead(): void {
		$activity = $this->createMock(ColleagueActivityService::class);
		$activity->expects($this->never())->method('recent');

		$response = (new ColleagueActivityController($this->createMock(IRequest::class), $activity, null))->index();

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}

	public function testALimitThatIsNoNumberIsRefusedWith400(): void {
		$activity = $this->createMock(ColleagueActivityService::class);
		$activity->expects($this->never())->method('recent');

		$response = (new ColleagueActivityController($this->createMock(IRequest::class), $activity, 'anna'))->index('abc');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'limit_not_a_number'], $response->getData());
	}

	public function testANumberOutsideTheRangeReachesTheServiceToBeClampedAndAnEmptyOneIsTheDefault(): void {
		$activity = $this->createMock(ColleagueActivityService::class);
		$activity->expects($this->exactly(2))->method('recent')
			->willReturnCallback(function (string $reader, array $window): array {
				$this->assertContains($window['limit'], [1000, ColleagueActivityService::DEFAULT_LIMIT]);
				return ['available' => true, 'days' => 7, 'entries' => [], 'total' => 0, 'counts' => [], 'actors' => 0];
			});
		$controller = new ColleagueActivityController($this->createMock(IRequest::class), $activity, 'anna');

		$this->assertSame(Http::STATUS_OK, $controller->index('1000')->getStatus());
		$this->assertSame(Http::STATUS_OK, $controller->index('')->getStatus());
	}
}

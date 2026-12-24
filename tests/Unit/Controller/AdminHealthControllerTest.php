<?php

/**
 * AdminHealthController test
 *
 * Pins that the Health card answers with the figures the service reads.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\AdminHealthController;
use OCA\LaunchPad\Service\AdminHealthService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Controller\AdminHealthController::class)]
class AdminHealthControllerTest extends TestCase {

	public function testShowAnswersWithTheFigures(): void {
		$figures = ['checkedAt' => '2026-12-09T10:00:00+00:00', 'database' => 'ok', 'lastCron' => null, 'feeds' => [], 'storageBytes' => 1024];
		$health  = $this->createMock(AdminHealthService::class);
		$health->expects($this->once())->method('figures')->willReturn($figures);

		$response = (new AdminHealthController(request: $this->createMock(IRequest::class), health: $health))->show();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: $figures, actual: $response->getData());
	}//end testShowAnswersWithTheFigures()
}//end class

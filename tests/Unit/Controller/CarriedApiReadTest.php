<?php

/**
 * CarriedApiReadTest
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

namespace Unit\Controller;

use Exception;
use OCA\LaunchPad\Controller\CarriedApiRead;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * An API read carried in the page: its path, params and data on a wanted
 * status, nothing (and a warning) when the read fails or answers otherwise.
 *
 * @spec openspec/specs/dashboards/spec.md
 */
#[CoversClass(CarriedApiRead::class)]
class CarriedApiReadTest extends TestCase {

	/**
	 * A 200 read carries its path, params and data, without a status.
	 *
	 * @return void
	 */
	public function testAnOkReadIsCarried(): void {
		$read = new CarriedApiRead(logger: $this->createStub(LoggerInterface::class));

		$carried = $read->read(
			request: ['path' => '/api/dashboards', 'params' => ['limit' => 5]],
			read: static fn () => new JSONResponse(data: ['items' => [1, 2]])
		);

		$this->assertSame(
			expected: ['path' => '/api/dashboards', 'params' => ['limit' => 5], 'data' => ['items' => [1, 2]]],
			actual: $carried
		);
	}//end testAnOkReadIsCarried()

	/**
	 * A request without params carries an empty params list.
	 *
	 * @return void
	 */
	public function testMissingParamsAreEmpty(): void {
		$read = new CarriedApiRead(logger: $this->createStub(LoggerInterface::class));

		$carried = $read->read(request: ['path' => '/api/x'], read: static fn () => new JSONResponse(data: []));

		$this->assertSame(expected: [], actual: $carried['params']);
	}//end testMissingParamsAreEmpty()

	/**
	 * A wanted status other than 200 is carried with its status.
	 *
	 * @return void
	 */
	public function testAWantedOtherStatusIsCarriedWithItsStatus(): void {
		$read = new CarriedApiRead(logger: $this->createStub(LoggerInterface::class));

		$carried = $read->read(
			request: ['path' => '/api/x'],
			read: static fn () => new JSONResponse(data: ['error' => 'gone'], statusCode: Http::STATUS_NOT_FOUND),
			statuses: [Http::STATUS_OK, Http::STATUS_NOT_FOUND]
		);

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $carried['status']);
		$this->assertSame(expected: ['error' => 'gone'], actual: $carried['data']);
	}//end testAWantedOtherStatusIsCarriedWithItsStatus()

	/**
	 * A status that is not wanted, or an answer that is not JSON, is left out.
	 *
	 * @return void
	 */
	public function testAnUnwantedAnswerIsLeftOut(): void {
		$read = new CarriedApiRead(logger: $this->createStub(LoggerInterface::class));

		$this->assertNull(
			actual: $read->read(
				request: ['path' => '/api/x'],
				read: static fn () => new JSONResponse(data: [], statusCode: Http::STATUS_FORBIDDEN)
			)
		);
		$this->assertNull(actual: $read->read(request: ['path' => '/api/x'], read: static fn () => ['not' => 'a response']));
	}//end testAnUnwantedAnswerIsLeftOut()

	/**
	 * A read that throws is left out with a warning naming the path and the reason.
	 *
	 * @return void
	 */
	public function testAThrowingReadIsLeftOutWithAWarning(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'LaunchPad: /api/x left out of the page: no database',
			['app' => 'launchpad']
		);

		$carried = (new CarriedApiRead(logger: $logger))->read(
			request: ['path' => '/api/x'],
			read: static function (): never {
				throw new Exception('no database');
			}
		);

		$this->assertNull(actual: $carried);
	}//end testAThrowingReadIsLeftOutWithAWarning()
}//end class

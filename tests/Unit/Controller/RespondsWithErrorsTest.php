<?php

/**
 * RespondsWithErrorsTest
 *
 * The three error envelopes the controllers share.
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
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\RespondsWithErrors;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

/**
 * Each envelope carries the shape and status its clients read.
 */
#[CoversTrait(RespondsWithErrors::class)]
final class RespondsWithErrorsTest extends TestCase {

	/**
	 * A class that uses the trait and makes its protected methods callable.
	 *
	 * @return object
	 */
	private function responder(): object {
		return new class {
			use RespondsWithErrors;

			/**
			 * Pass a call on to the trait's protected method.
			 *
			 * @param string       $method    The trait method.
			 * @param array<mixed> $arguments Its arguments.
			 *
			 * @return JSONResponse
			 */
			public function call(string $method, array $arguments): JSONResponse {
				return $this->$method(...$arguments);
			}//end call()
		};
	}//end responder()

	/**
	 * `failure` answers one message under `error` with the given status.
	 *
	 * @return void
	 */
	public function testFailureCarriesTheMessageAndTheStatus(): void {
		$response = $this->responder()->call('failure', ['Not allowed', Http::STATUS_FORBIDDEN]);

		$this->assertSame(expected: ['error' => 'Not allowed'], actual: $response->getData());
		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
	}//end testFailureCarriesTheMessageAndTheStatus()

	/**
	 * `errorCode` answers a status marker and the code, and no message.
	 *
	 * @return void
	 */
	public function testErrorCodeCarriesTheCodeUnderAnErrorStatus(): void {
		$response = $this->responder()->call('errorCode', ['not_found', Http::STATUS_NOT_FOUND]);

		$this->assertSame(expected: ['status' => 'error', 'error' => 'not_found'], actual: $response->getData());
		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
	}//end testErrorCodeCarriesTheCodeUnderAnErrorStatus()

	/**
	 * `badRequestWithCode` is always a 400 with the code and a message.
	 *
	 * @return void
	 */
	public function testBadRequestWithCodeIsA400WithCodeAndMessage(): void {
		$response = $this->responder()->call('badRequestWithCode', ['invalid_period', 'The period is not valid']);

		$this->assertSame(
			expected: ['status' => 'error', 'error' => 'invalid_period', 'message' => 'The period is not valid'],
			actual: $response->getData()
		);
		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
	}//end testBadRequestWithCodeIsA400WithCodeAndMessage()
}//end class

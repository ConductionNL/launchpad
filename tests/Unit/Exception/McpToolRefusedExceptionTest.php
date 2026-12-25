<?php

/**
 * McpToolRefusedExceptionTest
 *
 * Unit tests for McpToolRefusedException: the message carries the error
 * code and the refusal's message, with fallbacks for both, and the
 * refusal is kept as the tool built it.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Exception
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Exception;

use OCA\LaunchPad\Exception\McpToolRefusedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Exception\McpToolRefusedException::class)]
class McpToolRefusedExceptionTest extends TestCase {

	/**
	 * The message is `<error code>: <message>` and the refusal is kept whole.
	 *
	 * @return void
	 */
	public function testTheMessageNamesTheCodeAndTheReason(): void {
		$result    = ['isError' => true, 'error' => 'forbidden', 'message' => 'You may not edit this dashboard.', 'audit' => ['id' => 4]];
		$exception = new McpToolRefusedException(result: $result);

		$this->assertSame(expected: 'forbidden: You may not edit this dashboard.', actual: $exception->getMessage());
		$this->assertSame(expected: 'forbidden', actual: $exception->getErrorCode());
		$this->assertSame(expected: $result, actual: $exception->getResult());
	}//end testTheMessageNamesTheCodeAndTheReason()

	/**
	 * Without a code or a message the refusal reads as a generic failure.
	 *
	 * @return void
	 */
	public function testARefusalWithoutCodeOrMessageFallsBack(): void {
		$exception = new McpToolRefusedException(result: ['isError' => true]);

		$this->assertSame(expected: 'failed: The tool refused the call.', actual: $exception->getMessage());
		$this->assertSame(expected: 'failed', actual: $exception->getErrorCode());
		$this->assertSame(expected: ['isError' => true], actual: $exception->getResult());
	}//end testARefusalWithoutCodeOrMessageFallsBack()
}//end class

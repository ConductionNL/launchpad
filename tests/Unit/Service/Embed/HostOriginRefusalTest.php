<?php

/**
 * HostOriginRefusal Test
 *
 * How an embed token request with bad host origins is refused: the first
 * bad origin is named by index, and the message says what is wrong with it.
 *
 * @category Test
 * @package  OCA\LaunchPad\Tests\Unit\Service\Embed
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/embedded-analytics/spec.md#requirement-req-emb-001--token-issuance-returns-jwt-exactly-once
 */

declare(strict_types=1);

namespace Unit\Service\Embed;

use OCA\LaunchPad\Service\Embed\CspService;
use OCA\LaunchPad\Service\Embed\HostOriginRefusal;
use PHPUnit\Framework\TestCase;

class HostOriginRefusalTest extends TestCase {

	/**
	 * The refusal under test, on the real origin validator.
	 *
	 * @var HostOriginRefusal
	 */
	private HostOriginRefusal $refusal;

	/**
	 * Build the refusal.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->refusal = new HostOriginRefusal(csp: new CspService());
	}//end setUp()

	/**
	 * Plain origins are not refused.
	 *
	 * @return void
	 */
	public function testValidOriginsAreNotRefused(): void {
		$this->assertNull(actual: $this->refusal->refusal(origins: ['https://www.example.com', 'http://localhost:8080']));
	}//end testValidOriginsAreNotRefused()

	/**
	 * No list at all is refused at index 0 with the validator's message.
	 *
	 * @return void
	 */
	public function testMissingListIsRefusedAtIndexZero(): void {
		$result = $this->refusal->refusal(origins: null);

		$this->assertSame(expected: 'error', actual: $result['status']);
		$this->assertSame(expected: 'invalid_hostOrigins', actual: $result['error']);
		$this->assertStringStartsWith(prefix: 'Specify at least one origin', string: $result['message']);
		$this->assertSame(expected: ['hostOrigins[0]' => 'invalid_hostOrigins'], actual: $result['fieldErrors']);
	}//end testMissingListIsRefusedAtIndexZero()

	/**
	 * An empty list is refused at index 0 too.
	 *
	 * @return void
	 */
	public function testEmptyListIsRefusedAtIndexZero(): void {
		$result = $this->refusal->refusal(origins: []);

		$this->assertStringStartsWith(prefix: 'Specify at least one origin', string: $result['message']);
		$this->assertSame(expected: ['hostOrigins[0]' => 'invalid_hostOrigins'], actual: $result['fieldErrors']);
	}//end testEmptyListIsRefusedAtIndexZero()

	/**
	 * A wildcard is named by its index and keeps the validator's message.
	 *
	 * @return void
	 */
	public function testWildcardKeepsTheValidatorMessage(): void {
		$result = $this->refusal->refusal(origins: ['https://ok.example', '*']);

		$this->assertStringStartsWith(prefix: 'Wildcard origin', string: $result['message']);
		$this->assertSame(expected: ['hostOrigins[1]' => 'invalid_hostOrigins'], actual: $result['fieldErrors']);
	}//end testWildcardKeepsTheValidatorMessage()

	/**
	 * An origin without a scheme is named as missing its URI scheme.
	 *
	 * @return void
	 */
	public function testOriginWithoutSchemeSaysTheSchemeIsMissing(): void {
		$result = $this->refusal->refusal(origins: ['www.example.com']);

		$this->assertSame(
			expected: 'Invalid origin format at index 0: missing URI scheme. Expected format: https://domain.com',
			actual: $result['message']
		);
		$this->assertSame(expected: ['hostOrigins[0]' => 'invalid_hostOrigins'], actual: $result['fieldErrors']);
	}//end testOriginWithoutSchemeSaysTheSchemeIsMissing()

	/**
	 * An origin with a path is not an origin, and the first bad index is named.
	 *
	 * @return void
	 */
	public function testOriginWithPathIsNotAnOrigin(): void {
		$result = $this->refusal->refusal(origins: ['https://ok.example', 'https://bad.example/embed', 'nope']);

		$this->assertSame(
			expected: 'Invalid origin format at index 1: not an origin. Expected format: https://domain.com',
			actual: $result['message']
		);
		$this->assertSame(expected: ['hostOrigins[1]' => 'invalid_hostOrigins'], actual: $result['fieldErrors']);
	}//end testOriginWithPathIsNotAnOrigin()

	/**
	 * A value that is not a string is not an origin.
	 *
	 * @return void
	 */
	public function testNonStringOriginIsNotAnOrigin(): void {
		$result = $this->refusal->refusal(origins: ['https://ok.example', 42]);

		$this->assertSame(
			expected: 'Invalid origin format at index 1: not an origin. Expected format: https://domain.com',
			actual: $result['message']
		);
	}//end testNonStringOriginIsNotAnOrigin()

	/**
	 * Keys of the list do not matter: the index counts the listed values.
	 *
	 * @return void
	 */
	public function testIndexCountsListedValuesNotKeys(): void {
		$result = $this->refusal->refusal(origins: ['a' => 'https://ok.example', 'b' => 'ftp-less.example']);

		$this->assertSame(expected: ['hostOrigins[1]' => 'invalid_hostOrigins'], actual: $result['fieldErrors']);
		$this->assertStringContainsString(needle: 'missing URI scheme', haystack: $result['message']);
	}//end testIndexCountsListedValuesNotKeys()
}//end class

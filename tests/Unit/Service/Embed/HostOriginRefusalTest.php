<?php

/**
 * HostOriginRefusalTest
 *
 * How a refused list of host origins is worded: which origin is named, and why.
 *
 * @category  Test
 * @package   Unit\Service\Embed
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(HostOriginRefusal::class)]
#[UsesClass(CspService::class)]
class HostOriginRefusalTest extends TestCase {

	private HostOriginRefusal $refusal;

	/**
	 * The refusal over the real origin validator.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->refusal = new HostOriginRefusal(csp: new CspService());
	}//end setUp()

	/**
	 * Valid origins are not refused.
	 *
	 * @return void
	 */
	public function testValidOriginsAreNotRefused(): void {
		$this->assertNull($this->refusal->refusal(origins: ['https://www.example.com', 'http://intra.example.nl:8080']));
	}//end testValidOriginsAreNotRefused()

	/**
	 * No list, or an empty one, is refused with the validator's own message at index 0.
	 *
	 * @return void
	 */
	public function testAnEmptyListIsRefusedAtIndexZero(): void {
		$refusal = $this->refusal->refusal(origins: []);

		$this->assertSame('error', $refusal['status']);
		$this->assertSame('invalid_hostOrigins', $refusal['error']);
		$this->assertStringContainsString('at least one origin', $refusal['message']);
		$this->assertSame(['hostOrigins[0]' => 'invalid_hostOrigins'], $refusal['fieldErrors']);
	}//end testAnEmptyListIsRefusedAtIndexZero()

	/**
	 * Something that is not a list is refused like an empty one.
	 *
	 * @return void
	 */
	public function testANonListIsRefusedLikeAnEmptyOne(): void {
		$refusal = $this->refusal->refusal(origins: 'https://www.example.com');

		$this->assertStringContainsString('at least one origin', $refusal['message']);
		$this->assertSame(['hostOrigins[0]' => 'invalid_hostOrigins'], $refusal['fieldErrors']);
	}//end testANonListIsRefusedLikeAnEmptyOne()

	/**
	 * A wildcard is named by the validator's message, at the index of the wildcard.
	 *
	 * @return void
	 */
	public function testAWildcardIsRefusedAtItsOwnIndex(): void {
		$refusal = $this->refusal->refusal(origins: ['https://ok.example.com', 'https://*.example.com']);

		$this->assertStringContainsString("Wildcard origin '*' is not permitted", $refusal['message']);
		$this->assertSame(['hostOrigins[1]' => 'invalid_hostOrigins'], $refusal['fieldErrors']);
	}//end testAWildcardIsRefusedAtItsOwnIndex()

	/**
	 * An origin without a scheme is named with its index and the missing scheme.
	 *
	 * @return void
	 */
	public function testAnOriginWithoutASchemeNamesTheMissingScheme(): void {
		$refusal = $this->refusal->refusal(origins: ['https://ok.example.com', 'www.example.com']);

		$this->assertSame(
			'Invalid origin format at index 1: missing URI scheme. Expected format: https://domain.com',
			$refusal['message']
		);
		$this->assertSame(['hostOrigins[1]' => 'invalid_hostOrigins'], $refusal['fieldErrors']);
	}//end testAnOriginWithoutASchemeNamesTheMissingScheme()

	/**
	 * An origin with a path, and a value that is not a string, are "not an origin".
	 *
	 * @return void
	 */
	public function testAPathOrANonStringIsNotAnOrigin(): void {
		$withPath = $this->refusal->refusal(origins: ['https://www.example.com/app']);
		$this->assertSame(
			'Invalid origin format at index 0: not an origin. Expected format: https://domain.com',
			$withPath['message']
		);

		$nonString = $this->refusal->refusal(origins: ['https://ok.example.com', 42]);
		$this->assertSame(
			'Invalid origin format at index 1: not an origin. Expected format: https://domain.com',
			$nonString['message']
		);
		$this->assertSame(['hostOrigins[1]' => 'invalid_hostOrigins'], $nonString['fieldErrors']);
	}//end testAPathOrANonStringIsNotAnOrigin()
}//end class

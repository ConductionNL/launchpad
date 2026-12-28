<?php

/**
 * HostOriginRefusalEdgesTest
 *
 * Why an embed token's host origins are refused, and which one is named.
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
class HostOriginRefusalEdgesTest extends TestCase {

	private HostOriginRefusal $refusal;

	protected function setUp(): void {
		parent::setUp();
		$this->refusal = new HostOriginRefusal(csp: new CspService());
	}

	public function testPlainOriginsAreNotRefused(): void {
		$this->assertNull($this->refusal->refusal(origins: ['https://a.example.com', 'http://b.example.org:8080']));
	}

	public function testNoListIsRefusedWithTheValidatorsMessageAtIndexZero(): void {
		foreach ([[], null, 'https://a.example.com'] as $origins) {
			$result = $this->refusal->refusal(origins: $origins);

			$this->assertSame('invalid_hostOrigins', $result['error']);
			$this->assertSame('error', $result['status']);
			$this->assertStringStartsWith('Specify at least one origin', $result['message']);
			$this->assertSame(['hostOrigins[0]' => 'invalid_hostOrigins'], $result['fieldErrors']);
		}
	}

	public function testAWildcardKeepsTheValidatorsMessageAndNamesItsIndex(): void {
		$result = $this->refusal->refusal(origins: ['https://a.example.com', 'https://*.example.com']);

		$this->assertStringStartsWith("Wildcard origin '*' is not permitted", $result['message']);
		$this->assertSame(['hostOrigins[1]' => 'invalid_hostOrigins'], $result['fieldErrors']);
	}

	public function testAnOriginWithoutASchemeIsNamedByIndex(): void {
		$result = $this->refusal->refusal(origins: ['https://a.example.com', 'b.example.com']);

		$this->assertSame(
			'Invalid origin format at index 1: missing URI scheme. Expected format: https://domain.com',
			$result['message']
		);
		$this->assertSame(['hostOrigins[1]' => 'invalid_hostOrigins'], $result['fieldErrors']);
	}

	public function testAnOriginWithAPathIsNotAnOrigin(): void {
		$result = $this->refusal->refusal(origins: ['https://a.example.com/dashboard']);

		$this->assertSame(
			'Invalid origin format at index 0: not an origin. Expected format: https://domain.com',
			$result['message']
		);
	}

	public function testANonStringEntryIsNotAnOriginAndIsNamed(): void {
		$result = $this->refusal->refusal(origins: ['https://a.example.com', 42]);

		$this->assertSame(
			'Invalid origin format at index 1: not an origin. Expected format: https://domain.com',
			$result['message']
		);
		$this->assertSame(['hostOrigins[1]' => 'invalid_hostOrigins'], $result['fieldErrors']);
	}

	public function testTheFirstBadOriginIsTheOneNamed(): void {
		$result = $this->refusal->refusal(origins: ['https://a.example.com', 'no-scheme.example.com', 'https://c.example.com/x']);

		$this->assertSame(['hostOrigins[1]' => 'invalid_hostOrigins'], $result['fieldErrors']);
		$this->assertStringContainsString('index 1: missing URI scheme', $result['message']);
	}
}

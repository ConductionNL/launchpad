<?php

/**
 * EmbedTokenTest
 *
 * The record keeps every stored field through its grouped constructor, and a
 * revocation changes only the revocation fields and the update stamp.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Entity
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Entity;

use OCA\LaunchPad\Entity\EmbedToken;
use PHPUnit\Framework\TestCase;

class EmbedTokenTest extends TestCase {
	/**
	 * A stored object with every field set.
	 *
	 * @return array<string, mixed>
	 */
	private function stored(): array {
		return [
			'id' => 'tok-1',
			'name' => 'Intranet',
			'description' => 'Frames the team board',
			'tokenHash' => 'abc123',
			'subject' => ['type' => 'dashboard', 'id' => 'd-1'],
			'scope' => ['mode' => EmbedToken::MODE_READ],
			'hostOrigins' => ['https://intranet.example', 7],
			'tenantThemeId' => 'theme-9',
			'tokenExpiresAt' => '2027-01-01T00:00:00Z',
			'rateLimitPolicy' => ['requestsPerMinute' => 60, 'burstSize' => 10],
			'keyId' => 'kid-1',
			'createdBy' => 'admin',
			'createdAt' => '2026-12-01T00:00:00Z',
		];
	}

	public function testFromObjectKeepsEveryStoredField(): void {
		$token = EmbedToken::fromObject(object: $this->stored());

		$this->assertSame('tok-1', $token->id);
		$this->assertSame('Intranet', $token->name);
		$this->assertSame(['https://intranet.example'], $token->hostOrigins);
		$this->assertSame('theme-9', $token->tenantThemeId);
		$this->assertSame('2027-01-01T00:00:00Z', $token->tokenExpiresAt);
		$this->assertSame(['requestsPerMinute' => 60, 'burstSize' => 10], $token->rateLimitPolicy);
		$this->assertSame('kid-1', $token->keyId);
		$this->assertSame('admin', $token->createdBy);
		$this->assertFalse($token->isRevoked());
		$this->assertNull($token->updatedAt);
	}

	public function testRevokingChangesOnlyTheRevocationAndTheUpdateStamp(): void {
		$token   = EmbedToken::fromObject(object: $this->stored());
		$revoked = $token->revoked(revokedAt: '2026-12-20T10:00:00Z', reason: 'compromised', notes: 'leaked', revokedBy: 'boss');

		$this->assertTrue($revoked->isRevoked());
		$this->assertSame('compromised', $revoked->revocationReason);
		$this->assertSame('leaked', $revoked->revocationNotes);
		$this->assertSame('boss', $revoked->revokedBy);
		$this->assertSame('2026-12-20T10:00:00Z', $revoked->updatedAt);
		$this->assertSame($token->tokenHash, $revoked->tokenHash);
		$this->assertSame($token->rateLimitPolicy, $revoked->rateLimitPolicy);
		$this->assertSame($token->createdAt, $revoked->createdAt);
	}

	public function testRestoringClearsTheRevocation(): void {
		$token    = EmbedToken::fromObject(object: $this->stored());
		$restored = $token->revoked(revokedAt: '2026-12-20T10:00:00Z', reason: 'other', notes: null, revokedBy: 'boss')
			->unrevoked(restoredAt: '2026-12-21T10:00:00Z');

		$this->assertFalse($restored->isRevoked());
		$this->assertNull($restored->revocationReason);
		$this->assertNull($restored->revokedBy);
		$this->assertSame('2026-12-21T10:00:00Z', $restored->updatedAt);
	}
}

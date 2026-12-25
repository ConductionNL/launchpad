<?php

/**
 * PublicationPayload Test
 *
 * Display names in the publication payload (REQ-PUB-007).
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\PublicationPayload;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Service\PublicationPayload::class)]
class PublicationPayloadTest extends TestCase {

	/**
	 * No user id names nobody, without asking the user manager; an unknown
	 * user is named by their id.
	 *
	 * @return void
	 */
	public function testDisplayName(): void {
		$users = $this->createMock(IUserManager::class);
		$users->expects($this->exactly(2))
			->method('getDisplayName')
			->willReturnCallback(static fn (string $uid): ?string => $uid === 'alice' ? 'Alice A.' : null);
		$payload = new PublicationPayload(users: $users);

		$this->assertSame('', $payload->displayName(userId: ''));
		$this->assertSame('Alice A.', $payload->displayName(userId: 'alice'));
		$this->assertSame('ghost', $payload->displayName(userId: 'ghost'));
	}//end testDisplayName()
}//end class

<?php

/**
 * EmbedTokenNotifier unit tests (REQ-EMB-002).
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
 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md
 */

declare(strict_types=1);

namespace Unit\Service\Embed;

use OCA\LaunchPad\Entity\EmbedToken;
use OCA\LaunchPad\Entity\EmbedTokenLimits;
use OCA\LaunchPad\Entity\EmbedTokenRevocation;
use OCA\LaunchPad\Entity\EmbedTokenStamps;
use OCA\LaunchPad\Service\Embed\EmbedTokenNotifier;
use OCA\LaunchPad\Service\Embed\EmbedTokenService;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The creator of a token hears when it is revoked or restored.
 */
#[CoversClass(EmbedTokenNotifier::class)]
#[UsesClass(\OCA\LaunchPad\Entity\EmbedToken::class)]
#[UsesClass(\OCA\LaunchPad\Entity\EmbedTokenLimits::class)]
#[UsesClass(\OCA\LaunchPad\Entity\EmbedTokenRevocation::class)]
#[UsesClass(\OCA\LaunchPad\Entity\EmbedTokenStamps::class)]
class EmbedTokenNotifierTest extends TestCase {

	/**
	 * A token made by the given user, revoked when a time is given.
	 *
	 * @param string      $createdBy The creator.
	 * @param string|null $revokedAt When it was revoked.
	 *
	 * @return EmbedToken
	 */
	private function token(string $createdBy, ?string $revokedAt=null): EmbedToken {
		return new EmbedToken(
			name: 'WOO widget',
			description: '',
			tokenHash: 'hash',
			subject: ['type' => 'widget', 'id' => 'w1'],
			scope: ['mode' => 'read'],
			hostOrigins: ['https://example.nl'],
			limits: new EmbedTokenLimits(),
			stamps: new EmbedTokenStamps(id: 'tok-1', keyId: 'key-1', createdBy: $createdBy, createdAt: '2026-05-22T14:30:00Z', updatedAt: '2026-05-22T14:30:00Z'),
			revocation: new EmbedTokenRevocation(revokedAt: $revokedAt, revocationReason: 'leaked', revocationNotes: 'n', revokedBy: 'admin'),
		);
	}//end token()

	/**
	 * A notification mock that records the subject it is given.
	 *
	 * @param array<int, mixed> $recorded Receives the subject and its parameters.
	 *
	 * @return INotification
	 */
	private function notification(array &$recorded): INotification {
		$notification = $this->createMock(INotification::class);
		$notification->method('setApp')->willReturnSelf();
		$notification->method('setUser')->willReturnSelf();
		$notification->method('setDateTime')->willReturnSelf();
		$notification->method('setObject')->willReturnSelf();
		$notification->method('setSubject')->willReturnCallback(
			function (string $subject, array $parameters) use ($notification, &$recorded): INotification {
				$recorded = [$subject, $parameters];
				return $notification;
			}
		);

		return $notification;
	}//end notification()

	/**
	 * A revoked token's creator is notified with the reason and the revoker.
	 *
	 * @return void
	 */
	public function testTheCreatorIsToldOfARevocation(): void {
		$recorded = [];
		$manager  = $this->createMock(IManager::class);
		$manager->method('createNotification')->willReturn($this->notification($recorded));
		$manager->expects($this->once())->method('notify');

		(new EmbedTokenNotifier($manager, $this->createMock(LoggerInterface::class)))
			->revoked($this->token(createdBy: 'alice', revokedAt: '2026-05-23T10:00:00Z'));

		$this->assertSame(EmbedTokenService::REVOKED_SUBJECT, $recorded[0]);
		$this->assertSame(['WOO widget', 'admin', 'leaked', 'n', '2026-05-23T10:00:00Z'], $recorded[1]);
	}//end testTheCreatorIsToldOfARevocation()

	/**
	 * A token without a creator sends nothing.
	 *
	 * @return void
	 */
	public function testATokenWithoutACreatorSendsNothing(): void {
		$manager = $this->createMock(IManager::class);
		$manager->expects($this->never())->method('notify');

		(new EmbedTokenNotifier($manager, $this->createMock(LoggerInterface::class)))
			->revoked($this->token(createdBy: '', revokedAt: '2026-05-23T10:00:00Z'));
	}//end testATokenWithoutACreatorSendsNothing()

	/**
	 * A failing notification is logged and not thrown.
	 *
	 * @return void
	 */
	public function testAFailingNoticeIsLoggedNotThrown(): void {
		$recorded = [];
		$manager  = $this->createMock(IManager::class);
		$manager->method('createNotification')->willReturn($this->notification($recorded));
		$manager->method('notify')->willThrowException(new \RuntimeException('down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('revocation notice could not be sent'));

		(new EmbedTokenNotifier($manager, $logger))->revoked($this->token(createdBy: 'alice', revokedAt: '2026-05-23T10:00:00Z'));
	}//end testAFailingNoticeIsLoggedNotThrown()

	/**
	 * A restored token's creator is told who restored it and when.
	 *
	 * @return void
	 */
	public function testTheCreatorIsToldOfARestore(): void {
		$recorded = [];
		$manager  = $this->createMock(IManager::class);
		$manager->method('createNotification')->willReturn($this->notification($recorded));
		$manager->expects($this->once())->method('notify');

		(new EmbedTokenNotifier($manager, $this->createMock(LoggerInterface::class)))->restored(
			$this->token(createdBy: 'alice'),
			['unrevokedAt' => '2026-05-24T09:00:00Z', 'unrevokedBy' => 'admin']
		);

		$this->assertSame(EmbedTokenService::RESTORED_SUBJECT, $recorded[0]);
		$this->assertSame(['WOO widget', 'admin', '2026-05-24T09:00:00Z'], $recorded[1]);
	}//end testTheCreatorIsToldOfARestore()

	/**
	 * A failing restore notice is logged and not thrown.
	 *
	 * @return void
	 */
	public function testAFailingRestoreNoticeIsLogged(): void {
		$manager = $this->createMock(IManager::class);
		$manager->method('createNotification')->willThrowException(new \RuntimeException('down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('restore notice could not be sent'));

		(new EmbedTokenNotifier($manager, $logger))->restored(
			$this->token(createdBy: 'alice'),
			['unrevokedAt' => '2026-05-24T09:00:00Z', 'unrevokedBy' => 'admin']
		);
	}//end testAFailingRestoreNoticeIsLogged()
}//end class

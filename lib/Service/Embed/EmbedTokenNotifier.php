<?php

/**
 * EmbedTokenNotifier
 *
 * Tells the creator of an embed token that it was revoked or restored. A
 * failure to notify is logged and never thrown, so a lifecycle step is not
 * undone by a notification outage.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service\Embed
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

namespace OCA\LaunchPad\Service\Embed;

use DateTime;
use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Entity\EmbedToken;
use OCP\Notification\IManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Sends the revoked and restored notices of an embed token.
 *
 * @spec openspec/specs/embedded-analytics/spec.md
 */
class EmbedTokenNotifier {

	/**
	 * Constructor.
	 *
	 * @param IManager        $notifications Sends the notice.
	 * @param LoggerInterface $logger        Logs a notice that could not be sent.
	 */
	public function __construct(
		private readonly IManager $notifications,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Tell the token's creator it was revoked; a failure is logged, never thrown.
	 *
	 * @param EmbedToken $token The revoked token.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/embedded-analytics/spec.md
	 */
	public function revoked(EmbedToken $token): void {
		if ($token->createdBy === '') {
			return;
		}

		try {
			$notification = $this->notifications->createNotification();
			$notification->setApp(Application::APP_ID)
				->setUser($token->createdBy)
				->setDateTime(new DateTime((string)$token->revokedAt))
				->setObject('embed_token', $token->id)
				->setSubject(
					EmbedTokenService::REVOKED_SUBJECT,
					[$token->name, (string)$token->revokedBy, (string)$token->revocationReason, (string)$token->revocationNotes, (string)$token->revokedAt]
				);
			$this->notifications->notify($notification);
		} catch (Throwable $failure) {
			$this->logger->warning('[EmbedTokenService] The revocation notice could not be sent: ' . $failure->getMessage(), ['token' => $token->id]);
		}
	}//end revoked()

	/**
	 * Tell the token's creator it was restored; a failure is logged, never thrown.
	 *
	 * @param EmbedToken                 $token   The restored token.
	 * @param array<string, string|null> $history The restore time and the admin.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/embedded-analytics/spec.md
	 */
	public function restored(EmbedToken $token, array $history): void {
		try {
			$notification = $this->notifications->createNotification();
			$notification->setApp(Application::APP_ID)
				->setUser($token->createdBy)
				->setDateTime(new DateTime((string)$history['unrevokedAt']))
				->setObject('embed_token', $token->id)
				->setSubject(EmbedTokenService::RESTORED_SUBJECT, [$token->name, (string)$history['unrevokedBy'], (string)$history['unrevokedAt']]);
			$this->notifications->notify($notification);
		} catch (Throwable $failure) {
			$this->logger->warning('[EmbedTokenService] The restore notice could not be sent: ' . $failure->getMessage(), ['token' => $token->id]);
		}
	}//end restored()
}//end class

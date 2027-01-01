<?php

/**
 * EmbedTokenAudit
 *
 * Writes the lifecycle steps of an embed token (issued, revoked, restored,
 * re-issued) to the Nextcloud audit log.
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

use OCP\EventDispatcher\IEventDispatcher;
use OCP\Log\Audit\CriticalActionPerformedEvent;

/**
 * Records an embed token lifecycle step as an audit event.
 *
 * @spec openspec/changes/embedded-analytics/tasks.md#task-40
 */
class EmbedTokenAudit {

	/**
	 * Constructor.
	 *
	 * @param IEventDispatcher $dispatcher Carries the audit events of the token lifecycle.
	 */
	public function __construct(
		private readonly IEventDispatcher $dispatcher,
	) {
	}//end __construct()

	/**
	 * Write a token lifecycle step to the audit log.
	 *
	 * @param string       $message The audit message, sprintf-style.
	 * @param list<string> $params  Its parameters.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/embedded-analytics/tasks.md#task-40
	 */
	public function record(string $message, array $params): void {
		$this->dispatcher->dispatchTyped(new CriticalActionPerformedEvent($message, $params));
	}//end record()
}//end class

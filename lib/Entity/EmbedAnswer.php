<?php

/**
 * EmbedAnswer
 *
 * What an embed request was answered: the event type, the status code and
 * the latency.
 * @category  Entity
 * @package   OCA\LaunchPad\Entity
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

namespace OCA\LaunchPad\Entity;

/**
 * The answer half of a usage event (REQ-EMB-008).
 *
 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-008--usage-telemetry-without-leaking-pii
 */
final class EmbedAnswer {

	/**
	 * The answer.
	 *
	 * @param string $eventType One of EmbedUsageEvent::TYPES (anything else is a pageView).
	 * @param int    $status    The response status code.
	 * @param int    $latencyMs The response latency.
	 *
	 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-008--usage-telemetry-without-leaking-pii
	 */
	public function __construct(
		public readonly string $eventType,
		public readonly int $status,
		public readonly int $latencyMs,
	) {
	}//end __construct()
}//end class

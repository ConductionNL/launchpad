<?php

/**
 * EmbedTokenRevocation
 *
 * The revocation fields of an embed token; all null while it holds.
 *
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
 * How and when an embed token was revoked.
 *
 * @spec openspec/changes/embedded-analytics/tasks.md#task-2
 */
final class EmbedTokenRevocation {

	/**
	 * Constructor.
	 *
	 * @param string|null $revokedAt        ISO 8601 once revoked.
	 * @param string|null $revocationReason One of EmbedToken::REASONS once revoked.
	 * @param string|null $revocationNotes  Free text once revoked.
	 * @param string|null $revokedBy        The admin who revoked it.
	 */
	public function __construct(
		public readonly ?string $revokedAt=null,
		public readonly ?string $revocationReason=null,
		public readonly ?string $revocationNotes=null,
		public readonly ?string $revokedBy=null,
	) {
	}//end __construct()
}//end class

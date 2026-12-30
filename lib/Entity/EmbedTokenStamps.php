<?php

/**
 * EmbedTokenStamps
 *
 * Who issued an embed token, when, with which key, and when it last changed.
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
 * The id and issue stamps of an embed token.
 *
 * @spec openspec/changes/embedded-analytics/tasks.md#task-2
 */
final class EmbedTokenStamps {

	/**
	 * Constructor.
	 *
	 * @param string      $id        The object id ('' before the first save).
	 * @param string      $keyId     The kid it was signed with.
	 * @param string      $createdBy The admin who issued it.
	 * @param string      $createdAt ISO 8601.
	 * @param string|null $updatedAt ISO 8601 of the last change.
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $keyId,
		public readonly string $createdBy,
		public readonly string $createdAt,
		public readonly ?string $updatedAt=null,
	) {
	}//end __construct()
}//end class

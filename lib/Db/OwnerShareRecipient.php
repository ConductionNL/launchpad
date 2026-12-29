<?php

/**
 * OwnerShareRecipient
 *
 * One dashboard owner and one share recipient: the scope of the shares that
 * owner has granted to that recipient (REQ-SHARE-010).
 *
 * @category  Database
 * @package   OCA\LaunchPad\Db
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

namespace OCA\LaunchPad\Db;

/**
 * Owner user id, share type and recipient user/group id.
 */
final class OwnerShareRecipient {
	/**
	 * Constructor
	 *
	 * @param string $ownerId   The dashboard owner.
	 * @param string $shareType The share type.
	 * @param string $shareWith The recipient user/group ID.
	 */
	public function __construct(
		public readonly string $ownerId,
		public readonly string $shareType,
		public readonly string $shareWith,
	) {
	}//end __construct()
}//end class

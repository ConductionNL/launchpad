<?php
/**
 * ImportOwnership
 *
 * Who runs an import and whether it keeps the archive's identities.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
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

namespace OCA\LaunchPad\Service;

/**
 * The importing user and the preserve-identities choice, which together decide
 * who owns an imported dashboard.
 *
 * @spec openspec/specs/dashboard-export-import/spec.md
 */
final class ImportOwnership {

	/**
	 * Constructor.
	 *
	 * @param string $currentUserId The importing user.
	 * @param bool   $preserveUuids Whether the archive's UUIDs and owners are kept (a same-instance restore).
	 */
	public function __construct(
		public readonly string $currentUserId,
		public readonly bool $preserveUuids,
	) {
	}//end __construct()
}//end class

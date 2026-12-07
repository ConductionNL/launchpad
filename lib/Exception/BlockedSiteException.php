<?php

/**
 * BlockedSiteException
 *
 * A server-side request refused before its connection opened.
 *
 * @category  Exception
 * @package   OCA\LaunchPad\Exception
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-the-server-never-fetches-private-loopback-or-link-local-addresses-req-aset-022
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Exception;

use RuntimeException;

/**
 * Carries the reason (REQ-ASET-023) and the host; the message names both,
 * never the URL's query string.
 *
 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-the-server-never-fetches-private-loopback-or-link-local-addresses-req-aset-022
 */
final class BlockedSiteException extends RuntimeException {
	/**
	 * Constructor.
	 *
	 * @param string $reason The refusal reason.
	 * @param string $host   The refused host.
	 */
	public function __construct(
		public readonly string $reason,
		public readonly string $host,
	) {
		parent::__construct(message: 'Refused a request to '.$host.': '.$reason);
	}//end __construct()
}//end class

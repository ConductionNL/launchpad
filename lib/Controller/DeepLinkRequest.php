<?php

/**
 * DeepLinkRequest
 *
 * The deep link a page request opens, with who opens it.
 *
 * @category  Controller
 * @package   OCA\LaunchPad\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/runtime-shell/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

/**
 * A deep link and the caller resolving it.
 *
 * @spec openspec/specs/runtime-shell/spec.md
 */
final class DeepLinkRequest {

	/**
	 * Constructor.
	 *
	 * @param string     $userId   The caller's uid.
	 * @param string     $deepLink The address `dashboards/<id or uuid>` or a slug-chain from the URL.
	 * @param array|null $visible  The caller's visible dashboards when already read, or null.
	 */
	public function __construct(
		public readonly string $userId,
		public readonly string $deepLink,
		public readonly ?array $visible=null,
	) {
	}//end __construct()
}//end class

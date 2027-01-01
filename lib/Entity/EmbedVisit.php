<?php

/**
 * EmbedVisit
 *
 * What the embedding page sent with a request: the Origin, Referer and
 * User-Agent headers and the viewport the SDK reported.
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
 * The request facts a usage event is built from (REQ-EMB-008).
 *
 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-008--usage-telemetry-without-leaking-pii
 */
final class EmbedVisit {

	/**
	 * The visit.
	 *
	 * @param string|null $origin    The Origin header.
	 * @param string|null $referer   The Referer header, used only for its origin.
	 * @param string|null $userAgent The User-Agent header.
	 * @param string|null $viewport  A width, "WxH" or a bucket name, from the SDK.
	 *
	 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-008--usage-telemetry-without-leaking-pii
	 */
	public function __construct(
		public readonly ?string $origin=null,
		public readonly ?string $referer=null,
		public readonly ?string $userAgent=null,
		public readonly ?string $viewport=null,
	) {
	}//end __construct()
}//end class

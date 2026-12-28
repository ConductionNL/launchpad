<?php

/**
 * Asset reference
 *
 * A value in an exported dashboard that may name a launchpad resource, with
 * the archive folder the resource goes to.
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard-export-import/spec.md#requirement-req-exim-001-zip-format-definition
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

/**
 * A payload value and the archive folder its resource would be written to.
 *
 * @spec openspec/specs/dashboard-export-import/spec.md#requirement-req-exim-001-zip-format-definition
 */
final class AssetReference {
	/**
	 * Constructor.
	 *
	 * @param string $value  The payload value, possibly a resource URL.
	 * @param string $folder The archive folder, without a trailing slash.
	 */
	public function __construct(
		public readonly string $value,
		public readonly string $folder,
	) {
	}//end __construct()
}//end class

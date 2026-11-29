<?php

/**
 * TemplateResyncRequest
 *
 * Which template to resync, and how.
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
 * The template whose copies a resync updates, and the strategy (merge or
 * overwrite) it applies.
 *
 * @spec openspec/specs/admin-templates/spec.md
 */
final class TemplateResyncRequest {
	/**
	 * Constructor
	 *
	 * @param integer $templateId The template dashboard id.
	 * @param string  $strategy   The resync strategy.
	 * @param bool    $publishCopies Whether every changed copy publishes its new version.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/admin-templates/spec.md#requirement-req-resync-001-re-sync-action-pushes-template-updates-to-existing-copies
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Publishing every changed copy is an opt-in on the same re-sync, not a separate operation.
	 */
	public function __construct(
		public readonly int $templateId,
		public readonly string $strategy,
		public readonly bool $publishCopies=false,
	) {
	}//end __construct()
}//end class

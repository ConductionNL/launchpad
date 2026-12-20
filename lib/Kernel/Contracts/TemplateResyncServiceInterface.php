<?php

/**
 * Contract of TemplateResyncService
 *
 * The public surface of TemplateResyncService that other components call, so they depend
 * on this contract instead of the implementation.
 *
 * @category Kernel
 * @package  OCA\LaunchPad\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec exclude Structural contract, no functional requirement.
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Kernel\Contracts;

use OCA\LaunchPad\Service\TemplateResyncRequest;

/**
 * Contract of TemplateResyncService.
 *
 * @category Kernel
 * @package  OCA\LaunchPad\Kernel\Contracts
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface TemplateResyncServiceInterface {
	/**
	 * Controller-facing entry point (REQ-RESYNC-001).
	 *
	 * Validates the template + strategy up front (before any dry-run or
	 * mutation work), then dispatches to the dry-run report, the
	 * synchronous apply, or the async job enqueue depending on `$dryRun`
	 * and the provisioned-copy count.
	 *
	 * @param TemplateResyncRequest $request The template, the strategy (`'overwrite'`,
	 *                                       `'merge'` or `'add_only'`) and whether
	 *                                       every changed copy publishes its new version
	 *                                       (otherwise it is a draft).
	 * @param bool $dryRun When true, compute and return the plan
	 *                     without mutating anything.
	 * @param string $actingAdminId The acting admin's NC user ID (for the
	 *                              audit record).
	 *
	 * @return array<string, mixed> The dry-run report, the applied result,
	 *                              or the async-accepted envelope.
	 *
	 * @throws \InvalidArgumentException When the strategy is invalid or the
	 *                                  dashboard is not an admin template.
	 *
	 * @spec openspec/specs/admin-templates/spec.md#requirement-req-resync-001-re-sync-action-pushes-template-updates-to-existing-copies
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The dry run previews the same re-sync, it is not a separate operation.
	 */
	public function resync(TemplateResyncRequest $request, bool $dryRun, string $actingAdminId): array;

	/**
	 * Recompute the plan and apply it, per copy, inside its own
	 * transaction (REQ-RESYNC-005). Writes exactly one audit record for
	 * the whole run and notifies every user whose copy actually changed.
	 *
	 * Idempotent: when a copy's diff has no add/update/remove entries the
	 * copy is left untouched (no transaction opened, no notification
	 * queued) — re-running against an unchanged template is a no-op for
	 * every copy (REQ-RESYNC-005 "Re-sync is idempotent").
	 *
	 * Called both inline (small target groups, from {@see self::resync()})
	 * and from {@see TemplateResyncJob::run()} (large target groups).
	 *
	 * @param int $templateId The admin template's dashboard ID.
	 * @param string $strategy `'overwrite'`, `'merge'` or `'add_only'`.
	 * @param string $actingAdminId The acting admin's NC user ID.
	 * @param bool $publishCopies Whether every changed copy publishes its new version.
	 *
	 * @return array<string, mixed> `{templateId, strategy, dryRun: false,
	 *                              async: false, totalCopies,
	 *                              affectedCount, copies: [...]}`.
	 *
	 * @spec openspec/specs/admin-templates/spec.md#requirement-req-resync-005-re-sync-is-idempotent-audited-async-capable-and-notifies-users
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Publishing every changed copy is an opt-in on the same re-sync, not a separate operation.
	 */
	public function applyResync(
		int $templateId,
		string $strategy,
		string $actingAdminId,
		bool $publishCopies=false,
	): array;
}//end interface

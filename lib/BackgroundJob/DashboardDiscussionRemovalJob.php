<?php

/**
 * DashboardDiscussionRemovalJob
 *
 * Removes the discussion object of a deleted dashboard from OpenRegister.
 * A one-off {@see QueuedJob} queued by
 * {@see \OCA\LaunchPad\Listener\DashboardDiscussionListener}: an OpenRegister
 * soft delete runs its whole event pipeline, so it runs here instead of
 * inside the request that deleted the dashboard.
 *
 * @category  BackgroundJob
 * @package   OCA\LaunchPad\BackgroundJob
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/openregister-leaf-integrations/tasks.md#task-8
 */

declare(strict_types=1);

namespace OCA\LaunchPad\BackgroundJob;

use OCA\LaunchPad\Service\Discussion\DashboardDiscussionMirror;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;

/**
 * Removes one deleted dashboard's discussion object.
 *
 * @spec openspec/changes/openregister-leaf-integrations/tasks.md#task-8
 */
class DashboardDiscussionRemovalJob extends QueuedJob {

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory              $time   Time factory (parent requirement).
	 * @param DashboardDiscussionMirror $mirror Writes the discussion objects.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly DashboardDiscussionMirror $mirror,
	) {
		parent::__construct(time: $time);
	}//end __construct()

	/**
	 * Remove the discussion object of `$argument['dashboardUuid']`. An
	 * argument without a uuid removes nothing; the mirror logs its own
	 * failures, so the job never throws.
	 *
	 * @param mixed $argument `{dashboardUuid: string}`.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/openregister-leaf-integrations/tasks.md#task-8
	 */
	#[\Override]
	protected function run($argument): void {
		$uuid = '';
		if (is_array($argument) === true && is_string($argument['dashboardUuid'] ?? null) === true) {
			$uuid = $argument['dashboardUuid'];
		}

		$this->mirror->remove(dashboardUuid: $uuid);
	}//end run()
}//end class

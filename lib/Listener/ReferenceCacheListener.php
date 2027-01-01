<?php

/**
 * ReferenceCacheListener
 *
 * Drops a dashboard's cached reference cards when it is saved, deleted,
 * or its audience or public links change.
 *
 * @category  Listener
 * @package   OCA\LaunchPad\Listener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2027 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-005-cards-are-cached-per-viewer-and-dropped-on-change
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Listener;

use OCA\LaunchPad\Event\DashboardAudienceChangedEvent;
use OCA\LaunchPad\Event\DashboardChangedEvent;
use OCA\LaunchPad\Event\DashboardDeletedEvent;
use OCA\LaunchPad\Reference\DashboardReferenceCache;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Invalidates the reference cache of the dashboard an event names.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-005-cards-are-cached-per-viewer-and-dropped-on-change
 */
class ReferenceCacheListener implements IEventListener {
	/**
	 * Constructor.
	 *
	 * @param DashboardReferenceCache $cache The dashboard reference cache.
	 */
	public function __construct(
		private readonly DashboardReferenceCache $cache,
	) {
	}//end __construct()

	/**
	 * Handle a dashboard save, delete or audience change.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-005-cards-are-cached-per-viewer-and-dropped-on-change
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof DashboardDeletedEvent) {
			$this->cache->invalidate(uuid: $event->getDashboardUuid(), dashboardId: $event->getDashboardId());
			return;
		}

		if ($event instanceof DashboardChangedEvent) {
			$this->cache->invalidate(uuid: $event->dashboardUuid, dashboardId: $event->dashboardId);
			return;
		}

		if ($event instanceof DashboardAudienceChangedEvent) {
			$this->cache->invalidateById(dashboardId: $event->dashboardId);
		}
	}//end handle()
}//end class

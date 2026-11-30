<?php

/**
 * TreeListener
 *
 * Recursively dispatches `DashboardDeletedEvent` for every child
 * dashboard of the parent that was just deleted, so that the full
 * cascade-listener stack runs for every node in the tree. Stub
 * registered as part of the cascade-events scaffolding; the live
 * implementation is owned by the dashboard-tree follow-up.
 * REQ-CSC-003, REQ-CSC-010.
 *
 * @category  Listener
 * @package   OCA\LaunchPad\Listener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Listener;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Event\DashboardDeletedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Recursively dispatches DashboardDeletedEvent for each child.
 * C4 fix (REQ-CSC-003, REQ-CSC-010).
 *
 * @implements IEventListener<DashboardDeletedEvent>
 */
class TreeListener implements IEventListener {
	/**
	 * Constructor.
	 *
	 * @param DashboardMapper $dashboardMapper Dashboard row mapper (read
	 *                                         children by parentUuid).
	 * @param IEventDispatcher $dispatcher NC event dispatcher for
	 *                                     recursive child dispatch.
	 * @param LoggerInterface $logger PSR-3 logger for
	 *                                log-and-continue failure
	 *                                handling per REQ-CSC-006.
	 */
	public function __construct(
		private readonly DashboardMapper $dashboardMapper,
		private readonly IEventDispatcher $dispatcher,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle the DashboardDeletedEvent.
	 *
	 * Dispatches a fresh DashboardDeletedEvent for each direct child so the
	 * full listener stack (placements, locks, shares, …) runs for every node
	 * in the tree. The event dispatcher will invoke this listener again for
	 * each child, providing recursive cascade without a manual loop.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard-cascade-events/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof DashboardDeletedEvent) === false) {
			return;
		}

		$uuid = $event->getDashboardUuid();

		try {
			$childCount = $this->cascadeToChildren(parent: $event);

			$this->logger->debug(
				message: sprintf(
					'launchpad TreeListener: dispatched delete for %d children of dashboard %s',
					$childCount,
					$uuid
				),
				context: ['app' => 'launchpad']
			);
		} catch (Throwable $t) {
			$this->logger->warning(
				message: sprintf(
					'launchpad TreeListener: failed for dashboard %s: %s',
					$uuid,
					$t->getMessage()
				),
				context: ['app' => 'launchpad']
			);
		}//end try
	}//end handle()

	/**
	 * Dispatch a delete event for every child of the deleted dashboard
	 * that has a UUID.
	 *
	 * @param DashboardDeletedEvent $parent The parent's delete event.
	 *
	 * @return int The number of children found.
	 */
	private function cascadeToChildren(DashboardDeletedEvent $parent): int {
		$children = $this->dashboardMapper->findByParent(
			parentUuid: $parent->getDashboardUuid()
		);

		foreach ($children as $child) {
			if ((string)$child->getUuid() !== '') {
				$this->dispatchChildDeleted(child: $child, parent: $parent);
			}
		}

		return count($children);
	}//end cascadeToChildren()

	/**
	 * Dispatch the delete event of one child; owner and type fall back to
	 * the parent's.
	 *
	 * @param Dashboard             $child  The child dashboard.
	 * @param DashboardDeletedEvent $parent The parent's delete event.
	 *
	 * @return void
	 */
	private function dispatchChildDeleted(Dashboard $child, DashboardDeletedEvent $parent): void {
		$this->dispatcher->dispatchTyped(
			new DashboardDeletedEvent(
				dashboardUuid: (string)$child->getUuid(),
				ownerUserId:   (string)($child->getUserId() ?? $parent->getOwnerUserId()),
				type:          (string)($child->getType() ?? $parent->getType()),
				deletedAt:     $parent->getDeletedAt(),
				dashboardId:   $child->getId()
			)
		);
	}//end dispatchChildDeleted()
}//end class

<?php

/**
 * DeepLinkLookup
 *
 * Finds the dashboard a workspace URL addresses and the canonical slug-chain
 * of the dashboard that opened.
 *
 * @category  Controller
 * @package   OCA\LaunchPad\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Service\DashboardService;
use OCA\LaunchPad\Service\DashboardTreeService;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads a deep link into a dashboard, and a dashboard into its slug-chain.
 *
 * Every failure is logged and degrades to "nothing found", so a stale
 * bookmark still opens the default dashboard instead of breaking the page.
 *
 * @spec openspec/changes/deep-link-address-in-first-load/tasks.md#task-1
 */
final class DeepLinkLookup {

	/**
	 * Constructor.
	 *
	 * @param DashboardService     $dashboards Dashboard listing and resolver.
	 * @param DashboardTreeService $tree       Slug-chain resolver.
	 * @param LoggerInterface      $logger     Records the silent fallbacks.
	 */
	public function __construct(
		private readonly DashboardService $dashboards,
		private readonly DashboardTreeService $tree,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The dashboard the caller may read at the given address or slug-chain.
	 *
	 * @param string     $userId   The caller's uid.
	 * @param string     $deepLink The address or slug-chain from the URL.
	 * @param array|null $visible  The user's visible dashboards when already read, or null.
	 *
	 * @return array{dashboard: Dashboard, source: string}|null The matched entry, or null.
	 *
	 * @spec openspec/changes/deep-link-address-in-first-load/tasks.md#task-1
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) VisibleDashboards is a stateless helper of pure functions.
	 */
	public function dashboardAt(string $userId, string $deepLink, ?array $visible=null): ?array {
		$active = null;
		try {
			$dashboardId = VisibleDashboards::addressed(
				deepLink: $deepLink,
				visible: $visible,
				read: fn (): array => $this->dashboards->getVisibleToUser(userId: $userId)
			);
			if ($dashboardId === null) {
				$dashboardId = $this->tree->resolvePath(path: $deepLink)?->getId();
			}

			if ($dashboardId !== null) {
				$active = $this->dashboards->getDashboardForUser(
					dashboardId: $dashboardId,
					userId: $userId
				);
			}
		} catch (Throwable $t) {
			$this->logger->warning(
				message: 'launchpad: deep-link resolution failed for path "{path}": {message}',
				context: [
					'path' => $deepLink,
					'message' => $t->getMessage(),
				]
			);
		}

		if ($active === null) {
			$this->logger->info(
				message: 'launchpad: deep-link path "{path}" not visible — falling back to default resolver',
				context: ['path' => $deepLink]
			);
		}

		return $active;
	}//end dashboardAt()

	/**
	 * The canonical slug-chain of a dashboard, so the frontend can keep the URL in sync.
	 *
	 * @param Dashboard $dashboard The active dashboard.
	 *
	 * @return string The slug-chain, or '' when it could not be computed.
	 */
	public function pathOf(Dashboard $dashboard): string {
		try {
			return $this->tree->computePath(uuid: (string)$dashboard->getUuid());
		} catch (Throwable $t) {
			$this->logger->warning(
				message: 'launchpad: failed to compute path for active dashboard {uuid}: {message}',
				context: [
					'uuid' => (string)$dashboard->getUuid(),
					'message' => $t->getMessage(),
				]
			);
		}

		return '';
	}//end pathOf()
}//end class

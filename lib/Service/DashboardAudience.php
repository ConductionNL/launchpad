<?php
/**
 * DashboardAudience
 *
 * Whether anyone besides the people who may change a dashboard can see it
 * (publication-is-a-version REQ-PUB-002).
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardShareMapper;
use OCA\LaunchPad\Db\KioskPlaylistMapper;
use OCA\LaunchPad\Db\PublicShareMapper;
use OCA\LaunchPad\Service\Embed\EmbedTokenService;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * A dashboard has readers when it has a share, a public link, a kiosk
 * link, an embed token, a group audience, is a template, or has a child
 * dashboard. A dashboard without readers publishes on every save.
 *
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-dashboard-nobody-else-can-see-publishes-on-save-req-pub-002
 */
class DashboardAudience {

	/**
	 * Constructor.
	 *
	 * @param DashboardMapper           $dashboards   Finds child dashboards.
	 * @param DashboardShareMapper      $shares       Finds user and group shares.
	 * @param PublicShareMapper         $publicShares Finds public links.
	 * @param KioskPlaylistMapper       $kiosk        Finds the kiosk screen link.
	 * @param LoggerInterface           $logger       Notes a lookup that failed.
	 * @param ContainerInterface|null   $container    Resolves the embed token service on first use; its
	 *                                                dependencies are too heavy to build on every request.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-dashboard-nobody-else-can-see-publishes-on-save-req-pub-002
	 */
	public function __construct(
		private readonly DashboardMapper $dashboards,
		private readonly DashboardShareMapper $shares,
		private readonly PublicShareMapper $publicShares,
		private readonly KioskPlaylistMapper $kiosk,
		private readonly LoggerInterface $logger,
		private readonly ?ContainerInterface $container=null,
	) {
	}//end __construct()

	/**
	 * Whether anyone besides its editors can see the dashboard. A lookup that
	 * fails counts as readers, so a draft never goes live by accident.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return bool True when the dashboard has readers.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-dashboard-nobody-else-can-see-publishes-on-save-req-pub-002
	 */
	public function hasReaders(Dashboard $dashboard): bool {
		if ($this->hasStaticAudience(dashboard: $dashboard) === true) {
			return true;
		}

		$uuid = (string)$dashboard->getUuid();
		try {
			return $this->shares->findByDashboardId(dashboardId: (int)$dashboard->getId()) !== []
				|| $this->publicShares->findByDashboardUuid(dashboardUuid: $uuid) !== []
				|| $this->kiosk->findActiveScreenLink(dashboardUuid: $uuid) !== null
				|| $this->dashboards->findByParent(parentUuid: $uuid) !== []
				|| $this->isEmbedded(dashboard: $dashboard) === true;
		} catch (Throwable $t) {
			$this->logger->warning(
				message: '[DashboardAudience] could not read the audience of {uuid}: ' . $t->getMessage(),
				context: ['uuid' => $uuid]
			);
			return true;
		}
	}//end hasReaders()

	/**
	 * The audience the dashboard row itself names: a group, target groups or the template type.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return bool True when the row names an audience.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-dashboard-nobody-else-can-see-publishes-on-save-req-pub-002
	 */
	private function hasStaticAudience(Dashboard $dashboard): bool {
		if ($dashboard->getType() !== Dashboard::TYPE_USER) {
			return true;
		}

		$groupId = $dashboard->getGroupId();
		if ($groupId !== null && $groupId !== '') {
			return true;
		}

		return $dashboard->getTargetGroupsArray() !== [];
	}//end hasStaticAudience()

	/**
	 * Whether an embed token renders the dashboard.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return bool True when a token names it as its subject.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-dashboard-nobody-else-can-see-publishes-on-save-req-pub-002
	 */
	private function isEmbedded(Dashboard $dashboard): bool {
		if ($this->container === null) {
			return false;
		}

		$ids = [(string)$dashboard->getUuid(), (string)$dashboard->getId()];
		try {
			$tokens = $this->container->get(EmbedTokenService::class)->listTokens();
		} catch (Throwable) {
			// Without a readable token store no embed can render the dashboard either.
			return false;
		}

		foreach ($tokens as $token) {
			$subject = $token['subject'] ?? [];
			if (is_array($subject) === true
				&& ($subject['type'] ?? '') === 'dashboard'
				&& in_array((string)($subject['id'] ?? ''), $ids, true) === true
			) {
				return true;
			}
		}

		return false;
	}//end isEmbedded()
}//end class

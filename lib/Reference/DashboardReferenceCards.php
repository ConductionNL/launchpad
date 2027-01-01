<?php

/**
 * DashboardReferenceCards
 *
 * Builds the reference card of a dashboard and the neutral "No access"
 * card.
 *
 * @category  Reference
 * @package   OCA\LaunchPad\Reference
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2027 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Reference;

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Db\Dashboard;
use OCP\Collaboration\Reference\IReference;
use OCP\Collaboration\Reference\Reference;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\L10N\IFactory;

/**
 * A card carries the dashboard's name, one line naming its owner or group,
 * and Launchpad's icon. The "No access" card carries nothing about the
 * target, so a hidden dashboard and a missing one look the same.
 *
 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
 */
class DashboardReferenceCards {
	/**
	 * Rich object type of a resolved dashboard card.
	 *
	 * @var string
	 */
	public const DASHBOARD_TYPE = 'launchpad-dashboard';

	/**
	 * App-neutral rich object type of the fleet's "No access" card.
	 *
	 * @var string
	 */
	public const NO_ACCESS_TYPE = 'conduction-no-access';

	/**
	 * Constructor.
	 *
	 * @param IURLGenerator $urlGenerator Builds the icon URL.
	 * @param IFactory      $l10nFactory  Launchpad's translations.
	 * @param IUserManager  $userManager  The owner's display name.
	 * @param IGroupManager $groupManager The group's display name.
	 */
	public function __construct(
		private readonly IURLGenerator $urlGenerator,
		private readonly IFactory $l10nFactory,
		private readonly IUserManager $userManager,
		private readonly IGroupManager $groupManager,
	) {
	}//end __construct()

	/**
	 * The card of a dashboard the viewer may see. A public card names no
	 * owner or group.
	 *
	 * @param string    $link      The link as given.
	 * @param Dashboard $dashboard The dashboard.
	 * @param bool      $public    Whether an anonymous reader resolves it.
	 *
	 * @return IReference The card.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
	 */
	public function card(string $link, Dashboard $dashboard, bool $public): IReference {
		$l10n = $this->l10nFactory->get(app: Application::APP_ID);
		$title = (string)$dashboard->getName();
		$line = $l10n->t('Launchpad dashboard');
		if ($public === false) {
			$line = $this->detailLine(dashboard: $dashboard, l10n: $l10n);
		}

		$reference = new Reference(reference: $link);
		$reference->setTitle(title: $title);
		$reference->setDescription(description: $line);
		$reference->setImageUrl(imageUrl: $this->iconUrl());
		$reference->setUrl(url: $link);
		$reference->setRichObject(
			type: self::DASHBOARD_TYPE,
			richObject: [
				'id'          => (string)$dashboard->getUuid(),
				'name'        => $title,
				'description' => $line,
				'url'         => $link,
				'icon_url'    => $this->iconUrl(),
			]
		);

		return $reference;
	}//end card()

	/**
	 * The "No access" card: a translated title, the link as given and the
	 * app id, nothing else.
	 *
	 * @param string $link The link as given.
	 *
	 * @return IReference The card.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-002-a-dashboard-the-viewer-may-not-see-gets-the-no-access-card
	 */
	public function noAccess(string $link): IReference {
		$reference = new Reference(reference: $link);
		$reference->setTitle(title: $this->l10nFactory->get(app: Application::APP_ID)->t('No access'));
		$reference->setUrl(url: $link);
		$reference->setRichObject(type: self::NO_ACCESS_TYPE, richObject: ['app' => Application::APP_ID]);

		return $reference;
	}//end noAccess()

	/**
	 * Launchpad's absolute icon URL.
	 *
	 * @return string The icon URL.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
	 */
	public function iconUrl(): string {
		return $this->urlGenerator->getAbsoluteURL(
			url: $this->urlGenerator->imagePath(appName: Application::APP_ID, file: 'app.svg')
		);
	}//end iconUrl()

	/**
	 * "Group dashboard of <group>" for a group dashboard, "Dashboard of
	 * <owner>" for a personal one, otherwise "Launchpad dashboard".
	 *
	 * @param Dashboard $dashboard The dashboard.
	 * @param IL10N     $l10n      Launchpad's translations.
	 *
	 * @return string The detail line.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
	 */
	private function detailLine(Dashboard $dashboard, IL10N $l10n): string {
		$groupId = (string)$dashboard->getGroupId();
		if ($dashboard->getType() === Dashboard::TYPE_GROUP_SHARED && $groupId !== '' && $groupId !== Dashboard::DEFAULT_GROUP_ID) {
			$group = $this->groupManager->get(gid: $groupId);
			$name = $groupId;
			if ($group !== null && $group->getDisplayName() !== '') {
				$name = $group->getDisplayName();
			}

			return $l10n->t('Group dashboard of %s', [$name]);
		}

		$ownerId = (string)$dashboard->getUserId();
		if ($ownerId === '') {
			return $l10n->t('Launchpad dashboard');
		}

		$owner = $this->userManager->getDisplayName(uid: $ownerId);
		if ($owner === null || $owner === '') {
			$owner = $ownerId;
		}

		return $l10n->t('Dashboard of %s', [$owner]);
	}//end detailLine()
}//end class

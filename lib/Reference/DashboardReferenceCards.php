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
use OCA\LaunchPad\Search\DashboardSubline;
use OCP\Collaboration\Reference\IReference;
use OCP\Collaboration\Reference\Reference;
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
	 * @param IURLGenerator    $urlGenerator Builds the icon URL.
	 * @param IFactory         $l10nFactory  Launchpad's translations.
	 * @param IUserManager     $userManager  The owner's display name.
	 * @param DashboardSubline $subline      The group line search results use.
	 */
	public function __construct(
		private readonly IURLGenerator $urlGenerator,
		private readonly IFactory $l10nFactory,
		private readonly IUserManager $userManager,
		private readonly DashboardSubline $subline,
	) {
	}//end __construct()

	/**
	 * The card of a dashboard the viewer may see, naming its owner or group.
	 *
	 * @param string    $link      The link as given.
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return IReference The card.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
	 */
	public function card(string $link, Dashboard $dashboard): IReference {
		$reference = new Reference(reference: $link);
		$reference->setDescription(
			description: $this->detailLine(dashboard: $dashboard, l10n: $this->l10nFactory->get(app: Application::APP_ID))
		);

		return $this->withDashboard(reference: $reference, dashboard: $dashboard);
	}//end card()

	/**
	 * The card of a public dashboard for an anonymous reader; it names no
	 * owner or group.
	 *
	 * @param string    $link      The link as given.
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return IReference The card.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-003-public-pages-resolve-only-public-dashboards
	 */
	public function publicCard(string $link, Dashboard $dashboard): IReference {
		$reference = new Reference(reference: $link);
		$reference->setDescription(description: $this->l10nFactory->get(app: Application::APP_ID)->t('Launchpad dashboard'));

		return $this->withDashboard(reference: $reference, dashboard: $dashboard);
	}//end publicCard()

	/**
	 * Fill a card whose id is the link and whose description is set: the
	 * dashboard's name, Launchpad's icon, the link and the rich object.
	 *
	 * @param Reference $reference The card so far.
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return IReference The card.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
	 */
	private function withDashboard(Reference $reference, Dashboard $dashboard): IReference {
		$reference->setTitle(title: (string)$dashboard->getName());
		$reference->setImageUrl(imageUrl: $this->iconUrl());
		$reference->setUrl(url: $reference->getId());
		$reference->setRichObject(type: self::DASHBOARD_TYPE, richObject: $this->richObject(reference: $reference, uuid: (string)$dashboard->getUuid()));

		return $reference;
	}//end withDashboard()

	/**
	 * The rich object of a filled card.
	 *
	 * @param Reference $reference The card.
	 * @param string    $uuid      The dashboard uuid.
	 *
	 * @return array<string, string|null> The rich object.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
	 */
	private function richObject(Reference $reference, string $uuid): array {
		return [
			'id'          => $uuid,
			'name'        => $reference->getTitle(),
			'description' => $reference->getDescription(),
			'url'         => $reference->getId(),
			'icon_url'    => $reference->getImageUrl(),
		];
	}//end richObject()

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
		$ownerId = (string)$dashboard->getUserId();
		if ($dashboard->getType() === Dashboard::TYPE_GROUP_SHARED) {
			return $this->subline->forDashboard(dashboard: $dashboard, source: Dashboard::SOURCE_GROUP, l10n: $l10n)
				?? $l10n->t('Launchpad dashboard');
		}

		if ($ownerId === '') {
			return $l10n->t('Launchpad dashboard');
		}

		$owner = (string)$this->userManager->getDisplayName(uid: $ownerId);
		if ($owner === '') {
			$owner = $ownerId;
		}

		return $l10n->t('Dashboard of %s', [$owner]);
	}//end detailLine()
}//end class

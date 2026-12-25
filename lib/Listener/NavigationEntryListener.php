<?php

/**
 * NavigationEntryListener
 *
 * Adds Launchpad to the app menu for everyone but a portal-only user
 * (REQ-DASH-041).
 *
 * @category  Listener
 * @package   OCA\LaunchPad\Listener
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

namespace OCA\LaunchPad\Listener;

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Service\PortalUserPolicy;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\INavigationManager;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\L10N\IFactory;
use OCP\Navigation\Events\LoadAdditionalEntriesEvent;

/**
 * The app menu entry, which used to be a static `<navigation>` in info.xml:
 * a static entry cannot be left out for one kind of user. Same id, order,
 * route, icon and name as before.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/specs/dashboards/spec.md#requirement-req-dash-041-portal-only-users-get-no-launchpad-dashboard
 */
class NavigationEntryListener implements IEventListener {
	/**
	 * Constructor
	 *
	 * @param INavigationManager $navigation  The app menu.
	 * @param IUserSession       $userSession The signed-in user.
	 * @param PortalUserPolicy   $portalUsers Who only signs in to a portal.
	 * @param IURLGenerator      $urls        Builds the route and icon.
	 * @param IFactory           $l10n        Translates the name.
	 */
	public function __construct(
		private readonly INavigationManager $navigation,
		private readonly IUserSession $userSession,
		private readonly PortalUserPolicy $portalUsers,
		private readonly IURLGenerator $urls,
		private readonly IFactory $l10n,
	) {
	}//end __construct()

	/**
	 * Add the entry, unless the signed-in user is portal-only.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/tasks.md#task-5
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof LoadAdditionalEntriesEvent === false) {
			return;
		}

		$user = $this->userSession->getUser();
		if ($user !== null && $this->portalUsers->isPortalOnly(userId: $user->getUID()) === true) {
			return;
		}

		$this->navigation->add(entry: [
			'id'    => Application::APP_ID,
			'order' => -5,
			'href'  => $this->urls->linkToRoute(routeName: Application::APP_ID.'.page.index'),
			'icon'  => $this->urls->imagePath(appName: Application::APP_ID, file: 'app.svg'),
			'type'  => 'link',
			'name'  => $this->l10n->get(app: Application::APP_ID)->t(text: 'Launchpad'),
			'app'   => Application::APP_ID,
		]);
	}//end handle()
}//end class

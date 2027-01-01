<?php

/**
 * ViewerApps
 *
 * Which optional apps the signed-in user has enabled, for the widgets that
 * need them: Talk, and the apps behind the integration widgets
 * (engagement-communities REQ-COMM-004, wiki-widget REQ-WIKI-004,
 * assigned-cases-widget REQ-CASES-004). An absent app manager, a missing
 * user or a failing check all read as not enabled.
 *
 * @category  Controller
 * @package   OCA\LaunchPad\Controller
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

namespace OCA\LaunchPad\Controller;

use OCA\LaunchPad\Support\FleetAppId;
use OCP\App\IAppManager;
use OCP\IUserSession;
use Throwable;

/**
 * The optional apps enabled for the signed-in user.
 *
 * @spec openspec/changes/wiki-widget/specs/wiki-widget/spec.md#requirement-the-picker-offers-the-wiki-only-where-it-can-work-req-wiki-004
 *
 * @SuppressWarnings(PHPMD.StaticAccess) FleetAppId is a stateless lookup of an app's former names.
 */
class ViewerApps {

	/**
	 * Constructor
	 *
	 * @param IUserSession     $userSession The signed-in user.
	 * @param IAppManager|null $appManager  The app manager; null reads every app as disabled.
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly ?IAppManager $appManager,
	) {
	}//end __construct()

	/**
	 * Which apps behind the integration widgets are enabled for the
	 * signed-in user, by app id (wiki-widget REQ-WIKI-004).
	 *
	 * @return array<string, bool|string> Whether each app is enabled, or the id it is installed under.
	 *
	 * @spec openspec/changes/wiki-widget/specs/wiki-widget/spec.md#requirement-the-picker-offers-the-wiki-only-where-it-can-work-req-wiki-004
	 * @spec openspec/changes/archive/2026-11-25-dashboard-connections-widget/specs/app-connections/spec.md#requirement-req-lp-conn-005-a-dashboard-shows-the-state-of-its-own-connections
	 */
	public function integrationApps(): array {
		return [
			'openregister'            => $this->isEnabled(appId: 'openregister'),
			'integration_openproject' => $this->isEnabled(appId: 'integration_openproject'),
			'dossiq'                  => $this->enabledFleetAppId(canonical: 'dossiq'),
			'integriq'                => $this->isEnabled(appId: 'integriq'),
			// #3485, #3733: Activity, Talk and FinanceQ behind the activity,
			// communities and spend analytics widgets.
			'activity'                => $this->isEnabled(appId: 'activity'),
			'spreed'                  => $this->isEnabled(appId: 'spreed'),
			'financeq'                => $this->isEnabled(appId: 'financeq'),
			// #3733: Hermiq behind the Assistant widget.
			'hermiq'                  => $this->isEnabled(appId: 'hermiq'),
		];
	}//end integrationApps()

	/**
	 * Whether an app is enabled for the signed-in user. Talk and the apps
	 * behind the integration widgets are optional: when one is absent,
	 * disabled for this user, or the check fails, its widget explains itself
	 * or stays out of the picker (engagement-communities REQ-COMM-004,
	 * wiki-widget REQ-WIKI-004).
	 *
	 * @param string $appId The app id.
	 *
	 * @return bool True when the app is enabled for the viewer.
	 *
	 * @spec openspec/changes/engagement-communities/specs/communities-widget/spec.md#requirement-without-talk-the-widget-explains-itself-req-comm-004
	 * @spec openspec/changes/wiki-widget/specs/wiki-widget/spec.md#requirement-the-picker-offers-the-wiki-only-where-it-can-work-req-wiki-004
	 */
	public function isEnabled(string $appId): bool {
		$user = $this->userSession->getUser();
		if ($user === null || $this->appManager === null) {
			return false;
		}

		try {
			return $this->appManager->isEnabledForUser(appId: $appId, user: $user);
		} catch (Throwable) {
			return false;
		}
	}//end isEnabled()

	/**
	 * The id under which a renamed fleet app is installed and enabled for the
	 * signed-in user, or false. The app is looked up by every name it has had
	 * ({@see FleetAppId}), never by one spelling (assigned-cases-widget REQ-CASES-004).
	 *
	 * @param string $canonical The app's current name.
	 *
	 * @return string|false The installed id, or false.
	 *
	 * @spec openspec/changes/assigned-cases-widget/specs/assigned-cases-widget/spec.md#requirement-the-widget-is-offered-only-with-dossiq-req-cases-004
	 */
	public function enabledFleetAppId(string $canonical): string|false {
		if ($this->appManager === null) {
			return false;
		}

		$installed = FleetAppId::resolve(appManager: $this->appManager, canonical: $canonical);
		if ($installed === null || $this->isEnabled(appId: $installed) === false) {
			return false;
		}

		return $installed;
	}//end enabledFleetAppId()
}//end class

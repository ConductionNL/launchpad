<?php

/**
 * Notifier
 *
 * INotifier implementation for LaunchPad. Renders `dashboard_shared` and
 * `dashboard_ownership_transferred` notifications in the Nextcloud bell,
 * activity stream, and email digest. REQ-SHARE-011.
 *
 * @category  Notification
 * @package   OCA\LaunchPad\Notification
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

namespace OCA\LaunchPad\Notification;

use OCA\LaunchPad\Db\AnnouncementMapper;
use OCA\LaunchPad\Support\AnnouncementTexts;
use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Settings\AdminTabs;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Notification\INotification;
use OCP\Notification\INotifier;
use OCP\Notification\UnknownNotificationException;

/**
 * LaunchPad notification renderer.
 *
 * Handles five subjects:
 * - `dashboard_shared` — published when a dashboard is shared with a user or
 *   when a share's permission_level is upgraded (REQ-SHARE-008).
 * - `dashboard_ownership_transferred` — published when a UserDeletedEvent
 *   causes ownership of a dashboard to be transferred to a new owner
 *   (REQ-SHARE-013).
 * - `mentioned_in_comment` — published when a user is `@-mentioned` inside
 *   a dashboard comment (REQ-CMNT-006). For this subject the
 *   `INotification::getObjectId()` is the dashboard UUID directly (not
 *   the DB id), so the URL builder takes a different branch.
 * - `dashboard_template_resynced` — published by
 *   {@see \OCA\LaunchPad\Service\TemplateResyncService} when an admin
 *   re-sync changes a user's provisioned copy (REQ-RESYNC-005).
 * - `announcement_published` — sent by
 *   {@see \OCA\LaunchPad\Service\AnnouncementFollowNotifier} to the followers
 *   of a category when an announcement in it becomes visible (REQ-ANN-003).
 * - `announcement_reminder` — sent by
 *   {@see \OCA\LaunchPad\Service\AnnouncementReminder} on Send reminder to
 *   every reader who has not confirmed an announcement (REQ-ANN-009).
 */
class Notifier implements INotifier {
	/**
	 * Constructor
	 *
	 * @param IFactory $l10nFactory The L10N factory.
	 * @param IURLGenerator $urlGenerator The URL generator.
	 * @param DashboardMapper $dashboardMapper The dashboard mapper.
	 * @param AnnouncementMapper|null $announcements The announcements, to name one in the recipient's language.
	 */
	public function __construct(
		private readonly IFactory $l10nFactory,
		private readonly IURLGenerator $urlGenerator,
		private readonly DashboardMapper $dashboardMapper,
		private readonly ?AnnouncementMapper $announcements = null,
	) {
	}//end __construct()

	/**
	 * Return the notifier app ID.
	 *
	 * @return string The app ID.
	 */
	#[\Override]
	public function getID(): string {
		return Application::APP_ID;
	}//end getID()

	/**
	 * Return a human-readable notifier name.
	 *
	 * @return string The notifier name.
	 */
	#[\Override]
	public function getName(): string {
		return $this->l10nFactory->get(app: Application::APP_ID)->t('Launchpad');
	}//end getName()

	/**
	 * Prepare and render an INotification for display.
	 *
	 * Handles `dashboard_shared` and `dashboard_ownership_transferred`.
	 * Throws `UnknownNotificationException` for any other subject so that
	 * the Nextcloud notification chain can pass it to the next notifier.
	 *
	 * @param INotification $notification The raw notification.
	 * @param string $languageCode The language code for the recipient.
	 *
	 * @return INotification The prepared notification.
	 *
	 * @throws UnknownNotificationException When the subject is not handled.
	 */
	#[\Override]
	public function prepare(
		INotification $notification,
		string $languageCode,
	): INotification {
		if ($notification->getApp() !== Application::APP_ID) {
			throw new UnknownNotificationException(
				message: 'Unknown app: ' . $notification->getApp()
			);
		}

		$l = $this->l10nFactory->get(
			app: Application::APP_ID,
			lang: $languageCode
		);

		$url  = $this->linkFor(notification: $notification);
		$copy = $this->copyFor(
			notification: $notification,
			l: $l,
			params: $this->subjectParameters(notification: $notification, languageCode: $languageCode)
		);

		$notification->setRichSubject(subject: $copy->richSubject, parameters: []);
		$notification->setParsedSubject(subject: $copy->parsedSubject);
		$notification->setRichMessage(message: $copy->message, parameters: []);
		$notification->setParsedMessage(message: $copy->message);
		$notification->setLink(link: $url);

		return $notification;
	}//end prepare()

	/**
	 * Build the deep link of a notification.
	 *
	 * The mention subject ships the dashboard UUID directly as the
	 * notification's objectId; the share / transfer / resync subjects ship
	 * the dashboard DB id (legacy contract). REQ-CMNT-006.
	 *
	 * @param INotification $notification The notification.
	 *
	 * @return string The URL.
	 *
	 * @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/specs/admin-settings/spec.md#requirement-the-admin-page-lives-in-nextclouds-settings-framework-req-adm-036
	 */
	private function linkFor(INotification $notification): string {
		if ($notification->getSubject() === 'announcement_published' || $notification->getSubject() === 'announcement_reminder') {
			return $this->urlGenerator->linkToRouteAbsolute(routeName: 'launchpad.page.index');
		}

		if ($notification->getSubject() === 'mentioned_in_comment') {
			return $this->buildDashboardUrlFromUuid(uuid: $notification->getObjectId());
		}

		if (in_array($notification->getSubject(), ['embed_token_revoked', 'embed_token_restored'], true) === true) {
			return $this->adminPageLink(tab: 'embeds');
		}

		// The app catalogue (launcher-app-catalogue): a request opens the admin
		// tab where it is decided; a decision opens LaunchPad, where Add lists the catalogue.
		if ($notification->getSubject() === 'app_requested') {
			return $this->adminPageLink(tab: 'app-catalogue');
		}

		if ($notification->getSubject() === 'app_request_decided') {
			return $this->buildDashboardUrl(objectId: '');
		}

		if ($notification->getSubject() === 'scheduled_export_failed') {
			return $this->buildDashboardUrl(objectId: '');
		}

		return $this->buildDashboardUrl(objectId: $notification->getObjectId());
	}//end linkFor()

	/**
	 * The admin settings page on one tab, `/settings/admin/launchpad#<tab>`
	 * (REQ-ADM-032); a former tab opens its host tab at that section.
	 *
	 * @param string $tab The tab.
	 *
	 * @return string The absolute URL.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AdminTabs is a stateless list of the page's tabs.
	 *
	 * @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/specs/admin-settings/spec.md#requirement-the-admin-page-lives-in-nextclouds-settings-framework-req-adm-036
	 */
	private function adminPageLink(string $tab): string {
		$url = $this->urlGenerator->linkToRouteAbsolute(
			routeName: 'settings.AdminSettings.index',
			arguments: ['section' => Application::APP_ID]
		);

		return $url.'#'.AdminTabs::fragment(tab: $tab);
	}//end adminPageLink()

	/**
	 * The subject parameters, with an announcement's title in the recipient's
	 * language: the announcement is read by its uuid, and the title stored at
	 * send time stays when it no longer exists (REQ-ATL-004).
	 *
	 * @param INotification $notification The notification.
	 * @param string        $languageCode The recipient's language.
	 *
	 * @return array The parameters.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AnnouncementTexts is a stateless helper of pure functions over the text value shape.
	 *
	 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-every-path-shows-the-readers-language-with-the-primary-as-fallback-req-atl-004
	 */
	private function subjectParameters(INotification $notification, string $languageCode): array {
		$params = $notification->getSubjectParameters();
		$index  = ['announcement_published' => 1, 'announcement_reminder' => 0][$notification->getSubject()] ?? null;
		if ($index === null || $this->announcements === null) {
			return $params;
		}

		try {
			$announcement = $this->announcements->findByUuid(uuid: $notification->getObjectId());
		} catch (DoesNotExistException) {
			return $params;
		}

		$params[$index] = AnnouncementTexts::textFor(announcement: $announcement, field: 'title', language: $languageCode);
		return $params;
	}//end subjectParameters()

	/**
	 * Render the subject and message text of a notification.
	 *
	 * @param INotification $notification The notification.
	 * @param IL10N         $l            The L10N instance.
	 * @param array         $params       The subject parameters, announcement titles in the reader's language.
	 *
	 * @return NotificationCopy The rendered text.
	 *
	 * @throws UnknownNotificationException When the subject is not handled.
	 */
	private function copyFor(INotification $notification, IL10N $l, array $params): NotificationCopy {

		return match ($notification->getSubject()) {
			'mentioned_in_comment' => $this->mentionCopy(params: $params, l: $l),
			'embed_token_revoked', 'embed_token_restored' => $this->embedTokenCopy(subject: $notification->getSubject(), params: $params, l: $l),
			'dashboard_shared' => $this->sharedCopy(params: $params, l: $l),
			'dashboard_ownership_transferred' => $this->transferredCopy(params: $params, l: $l),
			'dashboard_template_resynced' => $this->resyncedCopy(params: $params, l: $l),
			'scheduled_export_failed' => $this->exportFailedCopy(params: $params, l: $l),
			'app_requested' => $this->appRequestedCopy(params: $params, l: $l),
			'app_request_decided' => $this->appDecidedCopy(params: $params, l: $l),
			'announcement_published' => $this->announcementCopy(params: $params, l: $l),
			'announcement_reminder' => $this->reminderCopy(params: $params, l: $l),
			default => throw new UnknownNotificationException(
				message: 'Unknown subject: ' . $notification->getSubject()
			),
		};
	}//end copyFor()

	/**
	 * Render a `mentioned_in_comment` notification (REQ-CMNT-006).
	 *
	 * Subject parameters: [authorUserId, dashboardUuid].
	 *
	 * @param array $params The subject parameters.
	 * @param IL10N $l      The L10N instance.
	 *
	 * @return NotificationCopy The rendered text.
	 */
	private function mentionCopy(array $params, IL10N $l): NotificationCopy {
		$copy = new NotificationCopy();
		$copy->richSubject   = $l->t(
			'%1$s mentioned you in a dashboard comment',
			[(string)($params[0] ?? '')]
		);
		$copy->parsedSubject = $copy->richSubject;
		$copy->message       = $l->t('Open the dashboard to read the comment');

		return $copy;
	}//end mentionCopy()

	/**
	 * Copy for an embed token notice: revoked or restored.
	 *
	 * @param string                   $subject The notification subject.
	 * @param array<int|string, mixed> $params  The subject parameters.
	 * @param IL10N                    $l       Translations.
	 *
	 * @return NotificationCopy
	 */
	private function embedTokenCopy(string $subject, array $params, IL10N $l): NotificationCopy {
		if ($subject === 'embed_token_restored') {
			return $this->embedRestoredCopy(params: $params, l: $l);
		}

		return $this->embedRevokedCopy(params: $params, l: $l);
	}//end embedTokenCopy()

	/**
	 * Copy for an embed token that was revoked: who, why and when (REQ-EMB-009 9.2).
	 *
	 * @param array<int|string, mixed> $params [name, revokedBy, reason, notes, revokedAt].
	 * @param IL10N                    $l      Translations.
	 *
	 * @return NotificationCopy
	 *
	 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-009--token-revocation-takes-effect-within-60-seconds
	 */
	private function embedRevokedCopy(array $params, IL10N $l): NotificationCopy {
		$names = [(string)($params[0] ?? ''), (string)($params[1] ?? '')];

		$copy = new NotificationCopy();
		$copy->richSubject   = $l->t('Token **%1$s** has been revoked by %2$s', $names);
		$copy->parsedSubject = $l->t('Token %1$s has been revoked by %2$s', $names);
		$copy->message       = $l->t('Reason: %1$s', [(string)($params[2] ?? '')]);
		if ((string)($params[3] ?? '') !== '') {
			$copy->message .= "\n" . $l->t('Notes: %1$s', [(string)$params[3]]);
		}

		$copy->message .= "\n" . $l->t('Revocation timestamp: %1$s', [(string)($params[4] ?? '')]);

		return $copy;
	}//end embedRevokedCopy()

	/**
	 * Copy for an embed token that was restored: who and when.
	 *
	 * @param array<int|string, mixed> $params [name, unrevokedBy, unrevokedAt].
	 * @param IL10N                    $l      Translations.
	 *
	 * @return NotificationCopy
	 *
	 * @spec openspec/specs/embedded-analytics/spec.md
	 */
	private function embedRestoredCopy(array $params, IL10N $l): NotificationCopy {
		$names = [(string)($params[0] ?? ''), (string)($params[1] ?? '')];

		$copy = new NotificationCopy();
		$copy->richSubject   = $l->t('Token **%1$s** has been restored by %2$s', $names);
		$copy->parsedSubject = $l->t('Token %1$s has been restored by %2$s', $names);
		$copy->message       = $l->t('Restored on: %1$s', [(string)($params[2] ?? '')]);

		return $copy;
	}//end embedRestoredCopy()

	/**
	 * Render a `dashboard_shared` notification.
	 *
	 * Subject parameters: [sharerUserId, dashboardName, permissionLevel].
	 *
	 * @param array $params The subject parameters.
	 * @param IL10N $l      The L10N instance.
	 *
	 * @return NotificationCopy The rendered text.
	 */
	private function sharedCopy(array $params, IL10N $l): NotificationCopy {
		$names = [($params[0] ?? ''), ($params[1] ?? '')];

		$copy = new NotificationCopy();
		$copy->richSubject   = $l->t('%1$s shared **%2$s** with you', $names);
		$copy->parsedSubject = $l->t('%1$s shared %2$s with you', $names);
		$copy->message       = $this->permissionLabel(l: $l, level: ($params[2] ?? ''));

		return $copy;
	}//end sharedCopy()

	/**
	 * Render a `dashboard_ownership_transferred` notification.
	 *
	 * Subject parameters: [dashboardName].
	 *
	 * @param array $params The subject parameters.
	 * @param IL10N $l      The L10N instance.
	 *
	 * @return NotificationCopy The rendered text.
	 */
	private function transferredCopy(array $params, IL10N $l): NotificationCopy {
		$name = [($params[0] ?? '')];

		$copy = new NotificationCopy();
		$copy->richSubject   = $l->t('**%1$s** is now yours', $name);
		$copy->parsedSubject = $l->t('%1$s is now yours', $name);
		$copy->message       = $l->t(
			'Ownership transferred after the previous owner was removed'
		);

		return $copy;
	}//end transferredCopy()

	/**
	 * Render a `dashboard_template_resynced` notification (REQ-RESYNC-005
	 * "Affected users are notified").
	 *
	 * Subject parameters: [dashboardName].
	 *
	 * @param array $params The subject parameters.
	 * @param IL10N $l      The L10N instance.
	 *
	 * @return NotificationCopy The rendered text.
	 */
	private function resyncedCopy(array $params, IL10N $l): NotificationCopy {
		$name = [($params[0] ?? '')];

		$copy = new NotificationCopy();
		$copy->richSubject   = $l->t('An administrator updated your **%1$s** dashboard', $name);
		$copy->parsedSubject = $l->t('An administrator updated your %1$s dashboard', $name);
		$copy->message       = $l->t(
			'The dashboard template you received was updated by an administrator'
		);

		return $copy;
	}//end resyncedCopy()

	/**
	 * Copy for a scheduled export that failed for good (scheduled-exports
	 * REQ-SCH-002, REQ-SCH-006): parameters are the export name and the reason.
	 *
	 * @param array<int, string> $params The export name and the reason.
	 * @param IL10N              $l      The translator.
	 *
	 * @return NotificationCopy
	 *
	 * @spec openspec/changes/scheduled-exports/specs/scheduled-exports/spec.md#requirement-req-sch-006-retry-with-exponential-backoff-and-dead-letter
	 */
	private function exportFailedCopy(array $params, IL10N $l): NotificationCopy {
		$name = [($params[0] ?? '')];

		$copy = new NotificationCopy();
		$copy->richSubject   = $l->t('The scheduled export **%1$s** failed', $name);
		$copy->parsedSubject = $l->t('The scheduled export %1$s failed', $name);
		$copy->message       = (string)($params[1] ?? '');

		return $copy;
	}//end exportFailedCopy()

	/**
	 * Copy for `app_requested`: a user asked for an app the catalogue lacks
	 * (launcher-app-catalogue, REQ-ACAT-003).
	 *
	 * @param array<int, string> $params [requester display name, app name].
	 * @param IL10N              $l      The L10N instance.
	 *
	 * @return NotificationCopy
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-app-catalogue/specs/app-catalogue/spec.md#requirement-users-can-ask-for-a-missing-app-req-acat-003
	 */
	private function appRequestedCopy(array $params, IL10N $l): NotificationCopy {
		$names = [(string)($params[0] ?? ''), (string)($params[1] ?? '')];

		$copy = new NotificationCopy();
		$copy->richSubject   = $l->t('%1$s asked for the app **%2$s**', $names);
		$copy->parsedSubject = $l->t('%1$s asked for the app %2$s', $names);
		$copy->message       = $l->t('Approve or decline it under App catalogue in the Launchpad admin settings');

		return $copy;
	}//end appRequestedCopy()

	/**
	 * Copy for `app_request_decided`: the requester hears how their request
	 * was decided (launcher-app-catalogue, REQ-ACAT-004).
	 *
	 * @param array<int, string> $params [app name, `approved` or `declined`, the decline note].
	 * @param IL10N              $l      The L10N instance.
	 *
	 * @return NotificationCopy
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-app-catalogue/specs/app-catalogue/spec.md#requirement-administrators-decide-on-requests-and-the-requester-hears-back-req-acat-004
	 */
	private function appDecidedCopy(array $params, IL10N $l): NotificationCopy {
		$name = (string)($params[0] ?? '');
		$copy = new NotificationCopy();

		if (($params[1] ?? '') === 'approved') {
			$copy->richSubject   = $l->t('**%1$s** is now in the app catalogue', [$name]);
			$copy->parsedSubject = $l->t('%1$s is now in the app catalogue', [$name]);
			$copy->message       = $l->t('Add it as a tile from Add on your dashboard');

			return $copy;
		}

		$args = [$name, (string)($params[2] ?? '')];
		$copy->richSubject   = $l->t('Your request for **%1$s** was declined: %2$s', $args);
		$copy->parsedSubject = $l->t('Your request for %1$s was declined: %2$s', $args);
		$copy->message       = $l->t('An administrator decided on your request in the app catalogue');

		return $copy;
	}//end appDecidedCopy()

	/**
	 * Copy for `announcement_published`: a new announcement in a followed category (REQ-ANN-003).
	 *
	 * @param array $params The subject parameters: category, title.
	 * @param IL10N $l      The localisation.
	 *
	 * @return NotificationCopy
	 *
	 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-readers-follow-categories-req-ann-003
	 */
	private function announcementCopy(array $params, IL10N $l): NotificationCopy {
		$names = [(string)($params[0] ?? ''), (string)($params[1] ?? '')];

		$copy = new NotificationCopy();
		$copy->richSubject   = $l->t('New announcement in %1$s: **%2$s**', $names);
		$copy->parsedSubject = $l->t('New announcement in %1$s: %2$s', $names);
		$copy->message       = $l->t('Open Launchpad to read the announcement');

		return $copy;
	}//end announcementCopy()

	/**
	 * Copy for `announcement_reminder`: Send reminder to a reader who has not confirmed (REQ-ANN-009).
	 *
	 * @param array $params The subject parameters: title.
	 * @param IL10N $l      The localisation.
	 *
	 * @return NotificationCopy
	 *
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
	 */
	private function reminderCopy(array $params, IL10N $l): NotificationCopy {
		$title = [(string)($params[0] ?? '')];

		$copy = new NotificationCopy();
		$copy->richSubject   = $l->t('Please confirm you have read: **%s**', $title);
		$copy->parsedSubject = $l->t('Please confirm you have read: %s', $title);
		$copy->message       = $l->t('Open Launchpad and press the check on the announcement');

		return $copy;
	}//end reminderCopy()

	/**
	 * Build the deep-link URL for a dashboard.
	 *
	 * Falls back to the base index route when the objectId cannot be
	 * resolved to a UUID (e.g. when the dashboard was deleted between
	 * notification creation and rendering).
	 *
	 * @param string $objectId The dashboard DB ID (as string per INotification).
	 *
	 * @return string The URL.
	 */
	private function buildDashboardUrl(string $objectId): string {
		$base = $this->urlGenerator->linkToRouteAbsolute(
			routeName: 'launchpad.page.index'
		);

		if ($objectId === '') {
			return $base;
		}

		try {
			$dashboard = $this->dashboardMapper->find(id: (int)$objectId);
			$uuid = $dashboard->getUuid();
			if ($uuid !== null && $uuid !== '') {
				return $base . '?dashboard=' . urlencode(string: $uuid);
			}
		} catch (DoesNotExistException) {
			// Dashboard deleted — return base URL.
		}

		return $base;
	}//end buildDashboardUrl()

	/**
	 * Build a deep-link URL when the objectId is already the dashboard
	 * UUID — used by the comment-mention notification (REQ-CMNT-006).
	 *
	 * @param string $uuid The dashboard UUID.
	 *
	 * @return string The URL.
	 */
	private function buildDashboardUrlFromUuid(string $uuid): string {
		$base = $this->urlGenerator->linkToRouteAbsolute(
			routeName: 'launchpad.page.index'
		);

		if ($uuid === '') {
			return $base;
		}

		return $base . '?dashboard=' . urlencode(string: $uuid);
	}//end buildDashboardUrlFromUuid()

	/**
	 * Return the human-readable label for a permission level.
	 *
	 * @param IL10N $l The L10N instance.
	 * @param string $level The permission level identifier.
	 *
	 * @return string The translated label.
	 */
	private function permissionLabel(
		IL10N $l,
		string $level,
	): string {
		return match ($level) {
			'full' => $l->t('Full access'),
			'add_only' => $l->t('Add-only access'),
			'view_only' => $l->t('View-only access'),
			default => $l->t('Shared access'),
		};
	}//end permissionLabel()
}//end class

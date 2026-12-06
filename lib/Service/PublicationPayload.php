<?php
/**
 * PublicationPayload
 *
 * How the dashboard payload words a version and a person
 * (publication-is-a-version).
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
use OCA\LaunchPad\Db\DashboardVersion;
use OCP\IUserManager;

/**
 * The version summaries and display names of the publication fields.
 *
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-exactly-one-version-of-a-dashboard-is-published-req-pub-001
 */
class PublicationPayload {

	/**
	 * Constructor.
	 *
	 * @param IUserManager $users Display names.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-exactly-one-version-of-a-dashboard-is-published-req-pub-001
	 */
	public function __construct(
		private readonly IUserManager $users,
	) {
	}//end __construct()

	/**
	 * The derived status: published while a version is live, scheduled while
	 * one waits, otherwise draft.
	 *
	 * @param DashboardVersion|null $published The published version.
	 * @param DashboardVersion|null $scheduled The scheduled version.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-exactly-one-version-of-a-dashboard-is-published-req-pub-001
	 */
	public function status(?DashboardVersion $published, ?DashboardVersion $scheduled): string {
		if ($published !== null) {
			return Dashboard::STATUS_PUBLISHED;
		}

		if ($scheduled !== null) {
			return Dashboard::STATUS_SCHEDULED;
		}

		return Dashboard::STATUS_DRAFT;
	}//end status()

	/**
	 * A version as the payload names it.
	 *
	 * @param DashboardVersion|null $version The version.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-exactly-one-version-of-a-dashboard-is-published-req-pub-001
	 */
	public function summary(?DashboardVersion $version): ?array {
		if ($version === null) {
			return null;
		}

		$author = (string)$version->getCreatedBy();

		return [
			'versionNumber' => $version->getVersionNumber(),
			'createdAt'     => $version->getCreatedAt(),
			'createdBy'     => $author,
			'createdByName' => $this->displayName(userId: $author),
			'publishedAt'   => $version->getPublishedAt(),
			'publishAt'     => $version->getPublishAt(),
			'unpublishAt'   => $version->getUnpublishAt(),
		];
	}//end summary()

	/**
	 * A user's display name, or the id when the user is unknown.
	 *
	 * @param string $userId The user id.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-draft-bar-says-what-colleagues-see-req-pub-007
	 */
	public function displayName(string $userId): string {
		if ($userId === '') {
			return '';
		}

		return $this->users->getDisplayName(uid: $userId) ?? $userId;
	}//end displayName()
}//end class


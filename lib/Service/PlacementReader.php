<?php
/**
 * PlacementReader
 *
 * The one place that decides which widgets a viewer of a dashboard gets:
 * the working copy for people who may change it, the published version for
 * everyone else (publication-is-a-version REQ-PUB-003).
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
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;

/**
 * Readers (colleagues who may only view, the start page, kiosk, public
 * share and embed) get the published version's snapshot; a dashboard with
 * nothing published gives them nothing. Editors get the working copy.
 *
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-readers-always-get-the-published-version-req-pub-003
 */
class PlacementReader {

	/**
	 * The dashboard fields a reader takes from the published version.
	 *
	 * @var list<string>
	 */
	public const PUBLISHED_FIELDS = [
		'name',
		'description',
		'icon',
		'gridColumns',
		'themeAccent',
		'themeBackgroundColor',
		'themeBackgroundResource',
		'themeTextColor',
		'customCss',
	];

	/**
	 * Constructor.
	 *
	 * @param WidgetPlacementMapper       $placements  The working copy's widgets.
	 * @param DashboardPublicationService $publication The published version.
	 * @param DashboardVersionService     $versioning  Turns a snapshot entry back into a widget.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-readers-always-get-the-published-version-req-pub-003
	 */
	public function __construct(
		private readonly WidgetPlacementMapper $placements,
		private readonly DashboardPublicationService $publication,
		private readonly DashboardVersionService $versioning,
	) {
	}//end __construct()

	/**
	 * The widgets this viewer gets.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 * @param bool      $mayChange Whether the viewer may change the dashboard.
	 *
	 * @return list<WidgetPlacement> The widgets, empty for a reader when nothing is published.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-readers-always-get-the-published-version-req-pub-003
	 */
	public function forViewer(Dashboard $dashboard, bool $mayChange): array {
		$snapshot = null;
		if ($mayChange === false) {
			$snapshot = $this->publishedSnapshot(dashboard: $dashboard);
		}

		if ($snapshot === null) {
			if ($mayChange === false && $this->isUnmappedLive(dashboard: $dashboard) === false) {
				return [];
			}

			return array_values($this->placements->findByDashboardId(dashboardId: (int)$dashboard->getId()));
		}

		$widgets = [];
		foreach ($snapshot['placements'] ?? [] as $entry) {
			if (is_array($entry) === false) {
				continue;
			}

			$widget = $this->versioning->hydratePlacement(placementData: $entry, dashboardId: (int)$dashboard->getId());
			if ($widget === null) {
				continue;
			}

			// The snapshot's ids stay: widget data routes answer by placement id.
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$widget->setId((int)($entry['id'] ?? 0));
			$widgets[] = $widget;
		}

		return $widgets;
	}//end forViewer()

	/**
	 * The dashboard fields a reader sees: those of the published version
	 * (name, columns, look), empty for an editor or when nothing is published.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 * @param bool      $mayChange Whether the viewer may change the dashboard.
	 *
	 * @return array<string, mixed> The fields to lay over the dashboard payload.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-readers-always-get-the-published-version-req-pub-003
	 */
	public function dashboardFieldsForViewer(Dashboard $dashboard, bool $mayChange): array {
		if ($mayChange === true) {
			return [];
		}

		$stored = $this->publishedSnapshot(dashboard: $dashboard)['dashboard'] ?? null;
		if (is_array($stored) === false) {
			return [];
		}

		return array_intersect_key($stored, array_flip(self::PUBLISHED_FIELDS));
	}//end dashboardFieldsForViewer()

	/**
	 * The languages a reader gets: those of the published version's language
	 * variants, the primary first. Null for an editor, when nothing is
	 * published, or for a snapshot written before versions held languages.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 * @param bool      $mayChange Whether the viewer may change the dashboard.
	 *
	 * @return array{primary: string, available: list<string>}|null
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-readers-always-get-the-published-version-req-pub-003
	 */
	public function languagesForViewer(Dashboard $dashboard, bool $mayChange): ?array {
		if ($mayChange === true) {
			return null;
		}

		$variants = $this->publishedSnapshot(dashboard: $dashboard)['translations'] ?? null;
		if (is_array($variants) === false || $variants === []) {
			return null;
		}

		return self::variantLanguages(variants: $variants);
	}//end languagesForViewer()

	/**
	 * The language codes of a snapshot's variants, the primary first. The
	 * first code stands in for the primary when no variant is marked as one.
	 *
	 * @param array<mixed> $variants The snapshot's `translations`.
	 *
	 * @return array{primary: string, available: list<string>}|null Null when no variant names a language.
	 */
	private static function variantLanguages(array $variants): ?array {
		$primary   = '';
		$available = [];
		foreach ($variants as $variant) {
			$code = strtolower((string)($variant['language'] ?? ''));
			if ($code === '' || in_array($code, $available, true) === true) {
				continue;
			}

			if ((bool)($variant['isPrimary'] ?? false) === true) {
				$primary = $code;
				array_unshift($available, $code);
				continue;
			}

			$available[] = $code;
		}

		if ($available === []) {
			return null;
		}

		if ($primary === '') {
			$primary = $available[0];
		}

		return ['primary' => $primary, 'available' => $available];
	}//end variantLanguages()

	/**
	 * The widgets a new copy of a template starts with: those of the
	 * template's published version, or its working copy when it has never
	 * been tied to a version.
	 *
	 * @param Dashboard $template The template.
	 *
	 * @return list<WidgetPlacement>
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-readers-always-get-the-published-version-req-pub-003
	 */
	public function forTemplateCopy(Dashboard $template): array {
		if ($this->publishedSnapshot(dashboard: $template) === null) {
			return array_values($this->placements->findByDashboardId(dashboardId: (int)$template->getId()));
		}

		return $this->forViewer(dashboard: $template, mayChange: false);
	}//end forTemplateCopy()

	/**
	 * The decoded snapshot of the published version, after applying a passed
	 * go-live or take-down; null when nothing is published.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return array<string, mixed>|null
	 */
	private function publishedSnapshot(Dashboard $dashboard): ?array {
		$this->publication->materialise(dashboard: $dashboard);
		$version = $this->publication->publishedVersion(dashboard: $dashboard);
		if ($version === null) {
			return null;
		}

		$decoded = json_decode((string)$version->getSnapshotJson(), true);
		if (is_array($decoded) === false) {
			return null;
		}

		return $decoded;
	}//end publishedSnapshot()

	/**
	 * A dashboard published by the old status only, never tied to a version
	 * (written after the upgrade by an import or a seed): its working copy is
	 * what is published.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return bool
	 */
	private function isUnmappedLive(Dashboard $dashboard): bool {
		return $dashboard->getPublishedVersionId() === null
			&& $dashboard->getScheduledVersionId() === null
			&& in_array($dashboard->getPublicationStatus(), [Dashboard::STATUS_PUBLISHED, ''], true);
	}//end isUnmappedLive()
}//end class

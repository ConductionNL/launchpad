<?php

/**
 * FirstPaintPage
 *
 * What the workspace template needs to print the first-paint shell
 * (first-paint-skeleton D1): the shell's view model, built from the dashboard
 * and placements the mounted page will draw first, and the reader's name and
 * time zone for the greeting row. The mounted page renders the
 * `dashboardFirstLoad.active` envelope (its placements after the role filter
 * and the visibility rules), so the shell is built from that envelope when it
 * is the opened dashboard; a deep link to another dashboard falls back to
 * that dashboard's `layout`. Nothing is read here that the page did not read.
 *
 * @category Controller
 * @package  OCA\LaunchPad\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use JsonSerializable;
use OCA\LaunchPad\Service\FirstPaintLook;
use OCA\LaunchPad\Service\FirstPaintNotices;
use OCA\LaunchPad\Service\FirstPaintShell;
use OCA\LaunchPad\Support\WidgetTexts;
use OCP\IUser;

/**
 * Builds the template's first-paint parameter.
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
 */
class FirstPaintPage {

	/**
	 * The shell's script beside the offer: drops the phone's install-offer box (the
	 * element before it) within 30 days of the reader's "Not now", which
	 * InstallBanner keeps in localStorage and the server cannot know.
	 */
	public const INSTALL_OFFER_SCRIPT = "try{var t=+localStorage.getItem('launchpad.installBanner.notNowAt');"
		."t&&Date.now()-t<2592e6&&document.currentScript.previousElementSibling.remove()}catch(e){}";

	/**
	 * Board LpMobile on a phone (below 768 px): the title's frame keeps the
	 * height of its content, the install offer and the hidden-widgets notice
	 * included, in the grid's packed rows of 68/80 px, as the mounted grid
	 * sizes the title's cell (CnDashboardGrid `contentFit`); the grid before
	 * it gets the difference with the authored rows as `--tg`, which moves
	 * the frames under the title. Runs before the first paint, so nothing jumps.
	 */
	public const TITLE_FIT_SCRIPT = "try{var g=document.currentScript.previousElementSibling,f=g.querySelector('.lp-fp__f--tt'),c=68/80;"
		."if(f&&innerWidth<768){g.style.setProperty('--tg',Math.ceil(f.getBoundingClientRect().height/c-1e-6)*c"
		."-parseFloat(getComputedStyle(f).getPropertyValue('--h'))*68+'px')}}catch(e){}";

	/**
	 * The first path segments of the app's pages that are not the dashboard
	 * canvas (src/manifest.json routes `/store`, `/reports`, `/flows`,
	 * `/features-roadmap`, `/settings/integrations` and the pages below
	 * them). They render the app navigation, which the shell has no slot
	 * for, so the shell paints nothing on them (first-paint-shell
	 * REQ-FPS-003: no layout shift).
	 */
	public const APP_PAGE_SEGMENTS = ['store', 'reports', 'flows', 'features-roadmap', 'settings'];

	/**
	 * The widget types that read through another app, and that app, as
	 * `requiresApp` in src/constants/widgetRegistry.js: the mounted page
	 * leaves them out for a viewer without the app (`offeredForViewer`), so
	 * the shell does too. FirstPaintPageTest keeps the two lists equal.
	 */
	public const REQUIRES_APP = [
		'wiki-pages'         => 'openregister',
		'work-packages'      => 'integration_openproject',
		'assigned-cases'     => 'dossiq',
		'connections'        => 'integriq',
		'colleague-activity' => 'activity',
		'recent-work'        => 'activity',
		'activity-report'    => 'activity',
		'communities'        => 'spreed',
		'discussion'         => 'spreed',
		'ai-assistant'       => 'hermiq',
	];

	/**
	 * More apps a type of REQUIRES_APP reads through, each of which must be
	 * enabled too: `requiresAlso` in src/constants/widgetRegistry.js. The
	 * discussion's leaf lives in OpenRegister and its room in Talk.
	 * FirstPaintPageTest keeps the two lists equal.
	 */
	public const REQUIRES_ALSO = [
		'discussion' => ['openregister'],
	];

	/**
	 * The types of REQUIRES_APP that a placed widget keeps on the page without
	 * that app, saying what it needs: `explainsWithoutApp` in
	 * src/constants/widgetRegistry.js (`shownForViewer`). FirstPaintPageTest
	 * keeps the two lists equal.
	 */
	public const EXPLAINS_WITHOUT_APP = ['ai-assistant', 'communities', 'recent-work', 'spend-analytics'];

	/**
	 * The template's parameters: the shell, drawn from the values the page's
	 * initial state carries, and the page's own address for the
	 * could-not-load line's Reload link.
	 *
	 * The global custom CSS goes with them, so the template prints it in the
	 * `<style id="launchpad-custom-css">` element applyCustomCss reuses.
	 *
	 * @param array<string, mixed> $page    The page values (see model()).
	 * @param array<string, mixed> $context `user` (IUser or null), `reloadUrl`, `kiosk` (opened with `kiosk=1`), `customCss` (the cleaned global
	 *                                      custom CSS), `resourceUrl` (the resource route with the file name
	 *                                      left out, ending in `/`) and `deepLink` (the path below the app, '' for `/`).
	 *
	 * @return array{firstPaint: array<string, mixed>|null, reloadUrl: string, customCss: string}
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/tasks.md#task-3
	 * @spec openspec/changes/archive/2026-12-04-standard-navigation-on-app-pages/tasks.md#task-1.6
	 */
	public static function params(array $page, array $context): array {
		$model = null;
		if (self::isAppPage(deepLink: (string) ($context['deepLink'] ?? '')) === false) {
			$model = self::model(page: $page, reader: ['user' => $context['user'] ?? null, 'timezone' => $page['timezone'] ?? '']);
		}

		if ($model !== null) {
			$model['look']    = (new FirstPaintLook())->style(dashboard: $model['dashboard'], resourceUrl: (string) ($context['resourceUrl'] ?? ''));
			$model['notices'] = (new FirstPaintNotices())->shown(reads: (array) ($page['apiReads'] ?? []), now: time());
			// The phone's install offer has its place in the shell, except in
			// the kiosk view, which never shows it (InstallBanner, REQ-PLB-009).
			$model['installOffer'] = ($context['kiosk'] ?? false) !== true;
		}

		return [
			'firstPaint' => $model,
			'reloadUrl'  => (string) ($context['reloadUrl'] ?? ''),
			'customCss'  => self::styleText(css: (string) ($context['customCss'] ?? '')),
		];
	}//end params()

	/**
	 * Whether a path below the app is one of its pages other than the
	 * dashboard canvas, which the shell does not paint.
	 *
	 * @param string $deepLink The path below `/apps/launchpad/`, '' for the app root.
	 *
	 * @return bool True for `/store`, `/reports`, `/flows`, `/features-roadmap`, `/settings/...` and below.
	 *
	 * @spec openspec/changes/archive/2026-12-04-standard-navigation-on-app-pages/tasks.md#task-1.6
	 */
	public static function isAppPage(string $deepLink): bool {
		$segment = explode('/', trim($deepLink, '/'))[0];

		return in_array(needle: $segment, haystack: self::APP_PAGE_SEGMENTS, strict: true);
	}//end isAppPage()

	/**
	 * CSS as the text of a `<style>` element: the sanitiser keeps `<` out of
	 * stored CSS, and any that is left is written as the CSS escape `\3c `, so
	 * the text can never close the element.
	 *
	 * @param string $css The cleaned CSS.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/tasks.md#task-3
	 */
	public static function styleText(string $css): string {
		return str_replace('<', '\\3c ', trim($css));
	}//end styleText()

	/**
	 * The shell the template prints, or null when the page opens without a
	 * dashboard (REQ-FPS-006).
	 *
	 * @param array<string, mixed> $page   `firstLoad`, `activeDashboardId`, `dashboardSource`, `layout`, `widgets`, `apps`
	 *                                     and `timezone` as the initial state carries them, and `active`, the opened
	 *                                     dashboard as resolved.
	 * @param array<string, mixed> $reader `user` (IUser or null) and `timezone`.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/tasks.md#task-3
	 */
	public static function model(array $page, array $reader): ?array {
		$uuid      = (string) ($page['activeDashboardId'] ?? '');
		$firstLoad = $page['firstLoad'] ?? null;
		if (is_array($firstLoad) === false || $uuid === '') {
			return null;
		}

		[$dashboard, $placements] = self::opened(page: $page, uuid: $uuid);
		if ($dashboard === []) {
			return null;
		}

		$placements = self::inReaderLanguage(page: $page, placements: $placements);

		return self::shellOf(page: $page, opened: ['dashboard' => $dashboard, 'placements' => $placements])
			+ self::openedFacts(page: $page, opened: ['uuid' => $uuid, 'dashboard' => $dashboard, 'reader' => $reader]);
	}//end model()

	/**
	 * The skeleton of the opened dashboard, built from the placements the
	 * reader's apps offer, the page's api reads and its widget catalogue.
	 *
	 * @param array<string, mixed> $page   The initial state, as for {@see self::model()}.
	 * @param array<string, mixed> $opened `dashboard`, the opened dashboard, and `placements`, its placements.
	 *
	 * @return array<string, mixed>
	 */
	private static function shellOf(array $page, array $opened): array {
		return (new FirstPaintShell())->build(
			page: [
				'dashboard'  => $opened['dashboard'],
				'placements' => self::offeredPlacements(placements: (array) $opened['placements'], apps: (array) ($page['apps'] ?? [])),
				'reads'      => array_values(array_filter((array) ($page['apiReads'] ?? []), 'is_array')),
			],
			catalogue: array_values(array_filter((array) ($page['widgets'] ?? []), 'is_array'))
		);
	}//end shellOf()

	/**
	 * The placements whose widget one of the reader's apps offers, in order.
	 *
	 * @param array<mixed>         $placements The placements in the reader's language.
	 * @param array<string, mixed> $apps       The apps the page carries.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function offeredPlacements(array $placements, array $apps): array {
		return array_values(
			array_filter(
				$placements,
				static fn (mixed $placement): bool => is_array($placement) === true
					&& self::offered(widgetId: (string) ($placement['widgetId'] ?? ''), apps: $apps)
			)
		);
	}//end offeredPlacements()

	/**
	 * What the template prints beside the skeleton: the dashboard, the reader's
	 * permission level, the source, whether it is the default, and the reader.
	 *
	 * @param array<string, mixed> $page   The initial state, as for {@see self::model()}.
	 * @param array<string, mixed> $opened `uuid` and `dashboard` of the opened dashboard, and `reader` as for {@see self::model()}.
	 *
	 * @return array<string, mixed>
	 */
	private static function openedFacts(array $page, array $opened): array {
		$reader = (array) $opened['reader'];
		return [
			'dashboard'       => $opened['dashboard'],
			'permissionLevel' => self::permissionLevel(page: $page, uuid: $opened['uuid']),
			'source'          => (string) ($page['dashboardSource'] ?? ''),
			'isDefault'       => self::isDefault(page: $page, uuid: $opened['uuid'], dashboard: $opened['dashboard']),
			'reader'          => [
				'name'     => self::displayName(user: $reader['user'] ?? null),
				'timezone' => (string) ($reader['timezone'] ?? ''),
			],
		];
	}//end openedFacts()

	/**
	 * The dashboard and placements the mounted page draws first: the store
	 * renders the first-load envelope (placements after the visibility rules)
	 * when it is the opened dashboard; a deep link to another dashboard draws
	 * that dashboard's `layout`.
	 *
	 * @param array<string, mixed> $page The page values (see model()).
	 * @param string               $uuid The opened dashboard's uuid.
	 *
	 * @return array{0: array<string, mixed>, 1: array}
	 */
	private static function opened(array $page, string $uuid): array {
		$envelope = $page['firstLoad']['active'] ?? null;
		if (is_array($envelope) === true && (string) ($envelope['dashboard']['uuid'] ?? '') === $uuid) {
			return [(array) $envelope['dashboard'], (array) ($envelope['placements'] ?? [])];
		}

		$dashboard = [];
		if (($page['active']['dashboard'] ?? null) instanceof JsonSerializable) {
			$dashboard = (array) $page['active']['dashboard']->jsonSerialize();
		}

		return [$dashboard, (array) ($page['layout'] ?? [])];
	}//end opened()

	/**
	 * The placements with their widget texts in the reader's Nextcloud
	 * language, the primary as fallback, so the first paint prints the title
	 * the mounted card shows (REQ-WTL-003).
	 *
	 * @param array<string, mixed>    $page       The page's values: `language` and the first-load envelope.
	 * @param array<array-key, mixed> $placements The serialised placements.
	 *
	 * @return array<array-key, mixed> The placements.
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-every-render-path-shows-the-readers-language-with-the-primary-as-fallback-req-wtl-003
	 */
	private static function inReaderLanguage(array $page, array $placements): array {
		$texts    = new WidgetTexts();
		$language = (string) ($page['language'] ?? '');
		$primary  = (string) ($page['firstLoad']['active']['languages']['primaryLanguage'] ?? '');
		foreach ($placements as $index => $placement) {
			if (is_array($placement) === true) {
				$placements[$index] = $texts->resolvePlacement(placement: $placement, language: $language, primary: $primary);
			}
		}

		return $placements;
	}//end inReaderLanguage()

	/**
	 * The reader's level on the opened dashboard, as the page knows it at
	 * mount: the first-load envelope's for the dashboard it holds, '' for a
	 * deep link (the page reads that level later).
	 *
	 * @param array<string, mixed> $page The page's values.
	 * @param string               $uuid The opened dashboard.
	 *
	 * @return string full, add_only, view_only or ''.
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-the-page-header-as-text-req-fps-001
	 */
	private static function permissionLevel(array $page, string $uuid): string {
		$envelope = $page['firstLoad']['active'] ?? null;
		if (is_array($envelope) === true && (string) ($envelope['dashboard']['uuid'] ?? '') === $uuid) {
			return (string) ($envelope['permissionLevel'] ?? '');
		}

		return '';
	}//end permissionLevel()

	/**
	 * Whether the opened dashboard is the reader's start dashboard, as the
	 * page header reads it at mount: the pinned uuid the boot reads carry,
	 * else the dashboard's own flag.
	 *
	 * @param array<string, mixed> $page      The page's values (`defaultDashboardUuid`, null when not read).
	 * @param string               $uuid      The opened dashboard.
	 * @param array<string, mixed> $dashboard The opened dashboard's fields.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-the-page-header-as-text-req-fps-001
	 */
	private static function isDefault(array $page, string $uuid, array $dashboard): bool {
		$pinned = $page['defaultDashboardUuid'] ?? null;
		if (is_string($pinned) === true) {
			return $pinned !== '' && $pinned === $uuid;
		}

		return (int) ($dashboard['isDefault'] ?? 0) === 1;
	}//end isDefault()

	/**
	 * The reader's display name, '' without a user.
	 *
	 * @param mixed $user The IUser, or null.
	 *
	 * @return string
	 */
	private static function displayName(mixed $user): string {
		if ($user instanceof IUser) {
			return (string) $user->getDisplayName();
		}

		return '';
	}//end displayName()

	/**
	 * Whether the mounted page shows a widget type to this viewer: always,
	 * unless it reads through an app that is not enabled for them and does
	 * not explain itself without it (EXPLAINS_WITHOUT_APP).
	 *
	 * @param string               $widgetId The widget type.
	 * @param array<string, mixed> $apps     The `integrationApps` state.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/tasks.md#task-3
	 * @spec openspec/specs/widgets/spec.md
	 * @spec openspec/specs/communities-widget/spec.md
	 * @spec openspec/changes/dashboard-discussion-widget/specs/dashboard-talk-leaf/spec.md#requirement-req-leaf-002-the-discussion-is-a-widget-on-shared-dashboards
	 */
	public static function offered(string $widgetId, array $apps): bool {
		$app = self::REQUIRES_APP[$widgetId] ?? null;
		if ($app === null || in_array(needle: $widgetId, haystack: self::EXPLAINS_WITHOUT_APP, strict: true) === true) {
			return true;
		}

		foreach ([$app, ...(self::REQUIRES_ALSO[$widgetId] ?? [])] as $required) {
			$enabled = $apps[$required] ?? false;
			if ($enabled !== true && (is_string($enabled) === false || $enabled === '')) {
				return false;
			}
		}

		return true;
	}//end offered()
}//end class

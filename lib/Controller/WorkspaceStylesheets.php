<?php

/**
 * WorkspaceStylesheets
 *
 * The app stylesheets the Workspace preloads instead of linking, so they do not
 * hold back the first-paint shell's first paint.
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
 *
 * @spec openspec/specs/first-paint-shell/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use OCA\LaunchPad\AppInfo\Application;
use OCP\App\IAppManager;
use OCP\IURLGenerator;

/**
 * The Workspace's first-paint shell carries its own inline styles, so the
 * ~1.5 MB of nextcloud-vue's and launchpad-main's sheets need not block its
 * first paint: the page preloads them and launchpad-main links them, at the
 * place WorkspaceStylesheets::stylesFor() gave them in the cascade, before it mounts
 * (src/utils/deferredStyles.js). Measured 23 Dec 2026 (CI dispatch
 * 51251038905): the shell painted 34 ms after the same page without
 * launchpad's assets (316 vs 282 ms), over the 300 ms first-paint rule.
 *
 * @spec openspec/specs/first-paint-shell/spec.md
 */
final class WorkspaceStylesheets
{

	/**
	 * Constructor.
	 *
	 * @param IURLGenerator    $urlGenerator Builds the app's css/ addresses.
	 * @param IAppManager|null $appManager   Gives the app version for the address's version query.
	 *
	 * @spec openspec/specs/first-paint-shell/spec.md
	 */
	public function __construct(
		private readonly IURLGenerator $urlGenerator,
		private readonly ?IAppManager $appManager=null,
	) {
	}//end __construct()

	/**
	 * The app stylesheets a page with this script links, in order.
	 *
	 * The Workspace links only `launchpad` and preloads the rest (WorkspaceStylesheets).
	 * The public page and the kiosk screen link nextcloud-vue's stylesheet (`css/nextcloud-vue.css`,
	 * copied there by the build) instead of launchpad-main inserting its ~1 MB
	 * as text from JavaScript: the browser keeps a linked sheet parsed between
	 * page loads, which took ~30-100 ms off every warm Workspace load. The
	 * script's own components' styles come last, from `css/<script>.css`, which
	 * the build extracts from the bundle for the same reason.
	 *
	 * @param string $script The script, `launchpad-main`, `launchpad-public` or `launchpad-kiosk`.
	 *
	 * @return array<int, string> The stylesheet names under css/.
	 *
	 * @spec openspec/specs/runtime-shell/spec.md
	 */
	public static function stylesFor(string $script): array {
		if ($script === 'launchpad-main') {
			return ['launchpad'];
		}

		if (in_array(needle: $script, haystack: ['launchpad-public', 'launchpad-kiosk'], strict: true) === true) {
			return ['nextcloud-vue', 'launchpad', $script];
		}

		return ['launchpad'];
	}//end stylesFor()

	/**
	 * The stylesheet names under css/ a page with this script preloads, in order.
	 *
	 * @param string $script The page's script.
	 *
	 * @return array<int, string> The names, without `.css`.
	 *
	 * @spec openspec/specs/first-paint-shell/spec.md
	 */
	public static function deferredFor(string $script): array {
		if ($script === 'launchpad-main') {
			return ['nextcloud-vue', 'launchpad-main'];
		}

		return [];
	}//end deferredFor()

	/**
	 * The preload link attributes for every deferred sheet of a page, in order.
	 *
	 * @param string $script The page's script.
	 *
	 * @return array<int, array<string, string>> One attribute set per link.
	 *
	 * @spec openspec/specs/first-paint-shell/spec.md
	 */
	public function preloads(string $script): array {
		$links = [];
		foreach (self::deferredFor(script: $script) as $style) {
			$links[] = ['rel' => 'preload', 'as' => 'style', 'href' => $this->href(style: $style), 'data-launchpad-style' => $style];
		}

		return $links;
	}//end preloads()

	/**
	 * The versioned address of an app stylesheet under css/.
	 *
	 * @param string $style The stylesheet name, without `.css`.
	 *
	 * @return string The address, with a `v` query that changes with the app version.
	 *
	 * @spec openspec/specs/first-paint-shell/spec.md
	 */
	public function href(string $style): string {
		$version = (string) $this->appManager?->getAppVersion(appId: Application::APP_ID);
		$path    = $this->urlGenerator->linkTo(appName: Application::APP_ID, file: 'css/'.$style.'.css');

		return $path.'?v='.substr(string: md5(string: $version), offset: 0, length: 8);
	}//end href()

	/**
	 * The app stylesheets a page with this script links, in order.
	 *
	 * The Workspace links only `launchpad` and preloads the rest (WorkspaceStylesheets).
	 * The public page and the kiosk screen link nextcloud-vue's stylesheet (`css/nextcloud-vue.css`,
	 * copied there by the build) instead of launchpad-main inserting its ~1 MB
	 * as text from JavaScript: the browser keeps a linked sheet parsed between
	 * page loads, which took ~30-100 ms off every warm Workspace load. The
	 * script's own components' styles come last, from `css/<script>.css`, which
	 * the build extracts from the bundle for the same reason.
	 *
	 * @param string $script The script, `launchpad-main`, `launchpad-public` or `launchpad-kiosk`.
	 *
	 * @return array<int, string> The stylesheet names under css/.
	 *
	 * @spec openspec/specs/runtime-shell/spec.md
	 */
	public static function stylesFor(string $script): array {
		if ($script === 'launchpad-main') {
			return ['launchpad'];
		}

		if (in_array(needle: $script, haystack: ['launchpad-public', 'launchpad-kiosk'], strict: true) === true) {
			return ['nextcloud-vue', 'launchpad', $script];
		}

		return ['launchpad'];
	}//end stylesFor()
}//end class

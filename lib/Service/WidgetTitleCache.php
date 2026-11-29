<?php

/**
 * WidgetTitleCache
 *
 * Remembers each dashboard widget's title per language and installed app versions.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/widgets/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCP\Dashboard\IWidget;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\L10N\IFactory;

/**
 * Remembers each dashboard widget's title per language and installed app versions.
 *
 * A widget's getTitle() is usually its app's first translated string of the request, so asking
 * it loads that app's whole l10n catalogue (several ms per app on a fleet install) only for the
 * widget catalogue the workspace page carries. A title depends on the widget, the language and
 * the app's version (an upgrade ships new strings), so the cache key holds all three and an
 * upgrade of any app starts a fresh set.
 *
 * @spec openspec/specs/widgets/spec.md
 */
class WidgetTitleCache {
	/**
	 * Seconds a remembered title is kept.
	 */
	private const TTL = 86400;

	/**
	 * The local cache, created on first use; false when no local cache is available.
	 *
	 * @var ICache|false|null
	 */
	private ICache|false|null $cache = null;

	/**
	 * The key prefix of this request: language and installed app versions.
	 *
	 * @var string|null
	 */
	private ?string $prefix = null;

	/**
	 * Constructor.
	 *
	 * @param ICacheFactory $cacheFactory The local (APCu) cache factory.
	 * @param IFactory      $l10nFactory  Names the current user's language.
	 * @param IAppConfig    $appConfig    The installed app versions.
	 */
	public function __construct(
		private readonly ICacheFactory $cacheFactory,
		private readonly IFactory $l10nFactory,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The widget's title, from the cache when this language and app versions have it.
	 *
	 * @param IWidget $widget The widget.
	 *
	 * @return string The title.
	 *
	 * @spec openspec/specs/widgets/spec.md
	 */
	public function title(IWidget $widget): string {
		$cache = $this->cache();
		if ($cache === false) {
			return $widget->getTitle();
		}

		$key = $this->prefix() . $widget->getId();
		$hit = $cache->get($key);
		if (is_string($hit) === true) {
			return $hit;
		}

		$title = $widget->getTitle();
		$cache->set($key, $title, self::TTL);
		return $title;
	}//end title()

	/**
	 * The local cache, or false when the instance has none.
	 *
	 * @return ICache|false
	 */
	private function cache(): ICache|false {
		if ($this->cache === null) {
			$this->cache = false;
			if ($this->cacheFactory->isLocalCacheAvailable() === true) {
				$this->cache = $this->cacheFactory->createLocal('launchpad-widget-titles');
			}
		}

		return $this->cache;
	}//end cache()

	/**
	 * The key prefix: a hash of the language and every installed app version.
	 *
	 * @return string
	 */
	private function prefix(): string {
		if ($this->prefix === null) {
			$versions = $this->appConfig->getAppInstalledVersions();
			ksort($versions);
			$this->prefix = sha1($this->l10nFactory->findLanguage() . '|' . json_encode($versions)) . ':';
		}

		return $this->prefix;
	}//end prefix()
}//end class

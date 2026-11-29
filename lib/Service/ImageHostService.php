<?php

/**
 * ImageHostService
 *
 * The administrator's allow-list of external hosts image widgets may load
 * pictures from (REQ-IMG-006). The list is a JSON array of hostnames under
 * `image_allowed_hosts` (IAppConfig), the same shape as
 * `iframe_allowed_hosts`, and it is FAIL-CLOSED: an empty or missing list
 * admits no external image host. {@see \OCA\LaunchPad\Listener\CspListener}
 * adds each host to the `img-src` directive of LaunchPad pages.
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
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Exception\InvalidAllowedSiteException;
use OCA\LaunchPad\Service\InitialState\Page;
use OCP\AppFramework\Services\IInitialState;
use OCP\IAppConfig;

/**
 * Reads the hosts image widgets may load from, and backs the image-hosts alias.
 *
 * @spec openspec/specs/image-widget/spec.md#requirement-req-img-006-external-image-hosts-are-allow-listed-by-an-administrator
 */
class ImageHostService {

	/**
	 * IAppConfig key: JSON array of hostnames image widgets may load from.
	 *
	 * @var string
	 */
	public const CONFIG_KEY_ALLOWED_HOSTS = 'image_allowed_hosts';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig         $appConfig    Holds the allow-list.
	 * @param IInitialState|null $initialState Hands a page its initial state.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ?IInitialState $initialState=null,
	) {
	}//end __construct()

	/**
	 * Hand the page being rendered what image widgets may load from
	 * (`imageSites`), so a refused external image says why on every page that
	 * renders a dashboard (REQ-IMG-006).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-board-differences/specs/image-widget/spec.md
	 */
	public function provideImageSites(): void {
		if ($this->initialState === null) {
			return;
		}

		(new InitialStateBuilder(initialState: $this->initialState, page: Page::READER))
			->setImageSites($this->imageSites())
			->apply();
	}//end provideImageSites()

	/**
	 * The hosts images may load from: this list and the allowed websites
	 * with purpose embed (REQ-ASET-021). The CSP reads this.
	 *
	 * @return string[]
	 *
	 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
	 */
	public function getPermittedHosts(): array {
		return (new HostAllowList(
			appConfig: $this->appConfig,
			configKey: self::CONFIG_KEY_ALLOWED_HOSTS,
			purpose: AllowedSitesService::PURPOSE_EMBED
		))->hosts();
	}//end getPermittedHosts()
	/**
	 * The hosts of the allowed websites with purpose Embed, which the former
	 * `/api/admin/image-hosts` routes read for one release (REQ-IMG-006).
	 *
	 * @return string[]
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/image-widget/spec.md#requirement-req-img-006-external-image-hosts-are-allow-listed-by-an-administrator
	 */
	public function getEmbedHosts(): array {
		return (new AllowedSitesService(appConfig: $this->appConfig))->hostsFor(purpose: AllowedSitesService::PURPOSE_EMBED);
	}//end getEmbedHosts()

	/**
	 * What an image widget may load from: the allowed websites mode and the
	 * hosts with purpose Embed, the rule the page's `img-src` follows, so a
	 * blocked image can say why (REQ-ASET-023).
	 *
	 * @return array{mode: string, hosts: string[]}
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/image-widget/spec.md#requirement-req-img-006-external-image-hosts-are-allow-listed-by-an-administrator
	 */
	public function imageSites(): array {
		$sites = new AllowedSitesService(appConfig: $this->appConfig);

		return ['mode' => $sites->mode(), 'hosts' => $sites->hostsFor(purpose: AllowedSitesService::PURPOSE_EMBED)];
	}//end imageSites()

	/**
	 * Replace the hosts with purpose Embed and keep every Fetch purpose; a
	 * site left with no purpose leaves the list. An entry must be a bare
	 * host name: a scheme, path, port, wildcard or space is refused rather
	 * than stripped, and nothing is stored then.
	 *
	 * @param mixed $hosts The submitted host names.
	 *
	 * @return string[] The Embed hosts after the change.
	 *
	 * @throws InvalidAllowedSiteException When the list or an entry is not a host name.
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/image-widget/spec.md#requirement-req-img-006-external-image-hosts-are-allow-listed-by-an-administrator
	 */
	public function setEmbedHosts(mixed $hosts): array {
		$wanted = $this->readHosts(hosts: $hosts);
		$sites  = new AllowedSitesService(appConfig: $this->appConfig);

		$kept = [];
		foreach ($sites->getSites() as $site) {
			$site['embed'] = isset($wanted[$site['host']]);
			unset($wanted[$site['host']]);
			$kept[] = $site;
		}

		foreach (array_keys(array: $wanted) as $host) {
			$kept[] = ['host' => $host, 'embed' => true, 'fetch' => false];
		}

		$withPurpose = array_filter(array: $kept, callback: static fn (array $site): bool => $site['embed'] || $site['fetch']);
		$sites->setSites(sites: array_values(array: $withPurpose));

		return $sites->hostsFor(purpose: AllowedSitesService::PURPOSE_EMBED);
	}//end setEmbedHosts()

	/**
	 * The submitted hosts, lower case and keyed, blanks dropped.
	 *
	 * @param mixed $hosts The submitted host names.
	 *
	 * @return array<string, true>
	 *
	 * @throws InvalidAllowedSiteException When the list or an entry is not a host name.
	 */
	private function readHosts(mixed $hosts): array {
		if (is_array(value: $hosts) === false) {
			throw new InvalidAllowedSiteException(message: 'The hosts must be a list of host names.');
		}

		$wanted = [];
		foreach ($hosts as $raw) {
			if (is_string(value: $raw) === false) {
				throw new InvalidAllowedSiteException(message: 'The hosts must be a list of host names.');
			}

			$host = strtolower(string: trim(string: $raw));
			if ($host !== '' && preg_match(pattern: AllowedSitesService::HOST_PATTERN, subject: $host) !== 1) {
				throw new InvalidAllowedSiteException(
					message: sprintf('"%s" is not a host name. Enter a host such as www.example.com, without https:// or a path.', trim(string: $raw))
				);
			}

			if ($host !== '') {
				$wanted[$host] = true;
			}
		}

		return $wanted;
	}//end readHosts()
}//end class

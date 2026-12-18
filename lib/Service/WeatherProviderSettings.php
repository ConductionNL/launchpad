<?php

/**
 * WeatherProviderSettings
 *
 * The weather provider an administrator sets on the admin page: the URL
 * template and its server-held API key, in Nextcloud's app config where
 * WeatherService reads them.
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-weather-002-resolve-provider-fetch-and-cache
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use InvalidArgumentException;
use OCA\LaunchPad\AppInfo\Application;
use OCP\IAppConfig;

/**
 * Reads and writes the weather provider. The API key is write-only: it is
 * stored as a sensitive value and reported back as a boolean, never as a
 * value (REQ-WEATHER-001 "key never exposed").
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-weather-002-resolve-provider-fetch-and-cache
 */
class WeatherProviderSettings {

	/**
	 * Constructor
	 *
	 * @param IAppConfig $appConfig Holds the provider URL and key.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The provider as the admin page shows it: the URL template, and whether
	 * a key is set.
	 *
	 * @return array{providerUrl: string, apiKeyConfigured: bool}
	 *
	 * @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-weather-001-register-weather-widget-with-server-side-fetch
	 */
	public function get(): array {
		return [
			'providerUrl'      => $this->value(key: WeatherService::CONFIG_KEY_PROVIDER_URL),
			'apiKeyConfigured' => ($this->value(key: WeatherService::CONFIG_KEY_PROVIDER_API_KEY) !== ''),
		];
	}//end get()

	/**
	 * Write the provider. A null leaves that value alone, so a form can change
	 * the URL without sending the key again; an empty string clears it.
	 *
	 * @param string|null $providerUrl The URL template (http or https), or null to leave it.
	 * @param string|null $apiKey      The API key, or null to leave it.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the URL is neither empty nor an http(s) address.
	 *
	 * @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-weather-002-resolve-provider-fetch-and-cache
	 */
	public function update(?string $providerUrl, ?string $apiKey): void {
		if ($providerUrl !== null) {
			$providerUrl = trim($providerUrl);
			if ($providerUrl !== '' && preg_match(pattern: '#^https?://[^\s/]+#i', subject: $providerUrl) !== 1) {
				throw new InvalidArgumentException(message: 'The provider URL must start with https:// or http://.');
			}

			$this->appConfig->setValueString(
				app: Application::APP_ID,
				key: WeatherService::CONFIG_KEY_PROVIDER_URL,
				value: $providerUrl
			);
		}

		if ($apiKey !== null) {
			$this->appConfig->setValueString(
				app: Application::APP_ID,
				key: WeatherService::CONFIG_KEY_PROVIDER_API_KEY,
				value: trim($apiKey),
				sensitive: true
			);
		}
	}//end update()

	/**
	 * One stored value, '' when unset.
	 *
	 * @param string $key The app config key.
	 *
	 * @return string
	 */
	private function value(string $key): string {
		return $this->appConfig->getValueString(app: Application::APP_ID, key: $key, default: '');
	}//end value()
}//end class

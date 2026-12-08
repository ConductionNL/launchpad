<?php

/**
 * WeatherSettingsController
 *
 * The weather provider on the admin page: read it, write it.
 *
 * @category Controller
 * @package  OCA\LaunchPad\Controller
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

namespace OCA\LaunchPad\Controller;

use InvalidArgumentException;
use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Service\WeatherProviderSettings;
use OCA\LaunchPad\Settings\LaunchPadAdmin;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Admin endpoints for the weather provider. The API key is never returned.
 *
 * @category Controller
 * @package  OCA\LaunchPad\Controller
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-weather-002-resolve-provider-fetch-and-cache
 */
class WeatherSettingsController extends Controller {

	/**
	 * Constructor
	 *
	 * @param IRequest                $request  The request.
	 * @param WeatherProviderSettings $settings The stored provider.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly WeatherProviderSettings $settings,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Read the weather provider.
	 *
	 * The API key is reported as a boolean and never as a value.
	 *
	 * @return JSONResponse 200 with `{providerUrl, apiKeyConfigured}`.
	 *
	 * @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-weather-001-register-weather-widget-with-server-side-fetch
	 */
	#[AuthorizedAdminSetting(LaunchPadAdmin::class)]
	public function show(): JSONResponse {
		return new JSONResponse(data: $this->settings->get(), statusCode: Http::STATUS_OK);
	}//end show()

	/**
	 * Write the weather provider.
	 *
	 * An omitted key leaves the stored value alone, so a form can change the
	 * URL without resubmitting the API key. An empty string clears it.
	 *
	 * @return JSONResponse 200 with the redacted provider, 400 for a URL that is not http(s).
	 *
	 * @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-weather-002-resolve-provider-fetch-and-cache
	 */
	#[AuthorizedAdminSetting(LaunchPadAdmin::class)]
	public function update(): JSONResponse {
		try {
			$this->settings->update(
				providerUrl: $this->stringParam(name: 'providerUrl'),
				apiKey: $this->stringParam(name: 'apiKey')
			);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(data: ['message' => $e->getMessage()], statusCode: Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse(data: $this->settings->get(), statusCode: Http::STATUS_OK);
	}//end update()

	/**
	 * One request parameter as a string, or null when it was not sent.
	 *
	 * @param string $name The parameter.
	 *
	 * @return string|null
	 */
	private function stringParam(string $name): ?string {
		$value = $this->request->getParam($name);
		if (is_string($value) === false) {
			return null;
		}

		return $value;
	}//end stringParam()
}//end class

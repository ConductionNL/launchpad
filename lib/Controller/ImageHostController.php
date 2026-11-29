<?php

/**
 * ImageHostController
 *
 * The former external image host allow-list (REQ-IMG-006), kept for one
 * release as an alias of the allowed websites with purpose Embed.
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

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Exception\InvalidAllowedSiteException;
use OCA\LaunchPad\Service\AllowedSitesService;
use OCA\LaunchPad\Settings\LaunchPadAdmin;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * `GET` and `PUT /api/admin/image-hosts`, for LaunchPad administrators only.
 *
 * @spec openspec/specs/image-widget/spec.md#requirement-req-img-006-external-image-hosts-are-allow-listed-by-an-administrator
 */
class ImageHostController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest            $request The request.
	 * @param AllowedSitesService $sites   Reads and stores the allowed websites.
	 */
	public function __construct(
		IRequest $request,
		private readonly AllowedSitesService $sites,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The allow-listed image hosts.
	 *
	 * @return JSONResponse `{hosts}`.
	 *
	 * @spec openspec/changes/admin-security-tab/specs/image-widget/spec.md#requirement-req-img-006-external-image-hosts-are-allow-listed-by-an-administrator
	 */
	#[AuthorizedAdminSetting(LaunchPadAdmin::class)]
	public function show(): JSONResponse {
		return new JSONResponse(['hosts' => $this->sites->hostsFor(purpose: AllowedSitesService::PURPOSE_EMBED)]);
	}//end show()

	/**
	 * Replace the allow-list; a list holding something other than host names is refused with 400.
	 *
	 * @param mixed $hosts The host names.
	 *
	 * @return JSONResponse `{hosts}` as stored, or `{message}` with 400.
	 *
	 * @spec openspec/changes/admin-security-tab/specs/image-widget/spec.md#requirement-req-img-006-external-image-hosts-are-allow-listed-by-an-administrator
	 */
	#[AuthorizedAdminSetting(LaunchPadAdmin::class)]
	public function update(mixed $hosts = []): JSONResponse {
		try {
			return new JSONResponse(['hosts' => $this->sites->setHostsFor(hosts: $hosts, purpose: AllowedSitesService::PURPOSE_EMBED)]);
		} catch (InvalidAllowedSiteException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}//end update()
}//end class

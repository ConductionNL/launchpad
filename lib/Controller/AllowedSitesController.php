<?php

/**
 * AllowedSitesController
 *
 * The administrator's side of the allowed websites list (REQ-ASET-021):
 * which outside sites launchpad may embed, fetch from, or both.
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
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;

/**
 * `GET` and `PUT /api/admin/allowed-sites`, for LaunchPad administrators only.
 *
 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
 */
class AllowedSitesController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest            $request      The request.
	 * @param AllowedSitesService $allowedSites Reads and stores the list.
	 */
	public function __construct(
		IRequest $request,
		private readonly AllowedSitesService $allowedSites,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The allowed websites.
	 *
	 * @return DataResponse `{mode, sites: [{host, embed, fetch}]}`.
	 *
	 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
	 * @spec openspec/changes/allowed-websites-mode/specs/admin-settings/spec.md#requirement-the-allowed-websites-have-a-mode-req-aset-022
	 */
	#[AuthorizedAdminSetting(LaunchPadAdmin::class)]
	public function show(): DataResponse {
		return new DataResponse(['mode' => $this->allowedSites->mode(), 'sites' => $this->allowedSites->getSites()]);
	}//end show()

	/**
	 * Replace the list, and the mode when one is sent; an entry that is not
	 * a host, one without a purpose, or an unknown mode is refused with 400
	 * and nothing is stored.
	 *
	 * @param mixed $sites The sites, each `{host, embed, fetch}`.
	 * @param mixed $mode  `all`, `none` or `list`; null keeps the stored mode.
	 *
	 * @return DataResponse `{mode, sites}` as stored, or `{message}` with 400.
	 *
	 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
	 * @spec openspec/changes/allowed-websites-mode/specs/admin-settings/spec.md#requirement-the-allowed-websites-have-a-mode-req-aset-022
	 */
	#[AuthorizedAdminSetting(LaunchPadAdmin::class)]
	public function update(mixed $sites = [], mixed $mode = null): DataResponse {
		try {
			if ($mode !== null && in_array(needle: $mode, haystack: [AllowedSitesService::MODE_ALL, AllowedSitesService::MODE_NONE, AllowedSitesService::MODE_LIST], strict: true) === false) {
				// Refuse before anything is stored.
				$this->allowedSites->setMode(mode: $mode);
			}

			$stored = $this->allowedSites->setSites(sites: $sites);
			if ($mode !== null) {
				$this->allowedSites->setMode(mode: $mode);
			}

			return new DataResponse(['mode' => $this->allowedSites->mode(), 'sites' => $stored]);
		} catch (InvalidAllowedSiteException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}//end update()
}//end class

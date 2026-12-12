<?php

/**
 * ColleagueActivityController
 *
 * The data of the colleague activity widget (REQ-DWMS-007).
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
 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/specs/dashboards-and-who-may-see-them/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Service\ColleagueActivity\ColleagueActivityService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Recent colleague activity for the signed-in reader.
 *
 * The reader is taken from the session; no parameter names another person,
 * so nobody reads somebody else's stream through it.
 *
 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/specs/dashboards-and-who-may-see-them/spec.md#requirement-req-dwms-007-recent-colleague-activity-filtered-by-what-you-may-see
 */
class ColleagueActivityController extends Controller {
	use RespondsWithErrors;

	/**
	 * Constructor.
	 *
	 * @param IRequest                 $request  The request.
	 * @param ColleagueActivityService $activity The filtered activity.
	 * @param string|null              $userId   The signed-in user.
	 *
	 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/tasks.md#task-5.1
	 */
	public function __construct(
		IRequest $request,
		private readonly ColleagueActivityService $activity,
		private readonly ?string $userId,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * GET the recent activity of other people the caller may see: `limit` entries over `days` days.
	 *
	 * `limit` is taken as text on purpose: Nextcloud's dispatcher range-checks every int parameter named
	 * `limit` (1 to 500) and answers a bare 500 page for anything outside it. As text it reaches this method,
	 * where a non-number is a 400 and a number is clamped by the service (1 to MAX_LIMIT).
	 *
	 * @param string $limit How many entries to list, as a whole number, or empty for the default.
	 * @param int    $days  How many days back.
	 *
	 * @return JSONResponse {available, days, entries, total, counts, actors}, 400 for a limit that is no number, or 401.
	 *
	 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/tasks.md#task-5.1
	 */
	#[NoAdminRequired]
	public function index(string $limit='', int $days=ColleagueActivityService::DEFAULT_DAYS): JSONResponse {
		if ($this->userId === null) {
			return $this->failure(message: 'not_logged_in', statusCode: Http::STATUS_UNAUTHORIZED);
		}

		$limit = trim($limit);
		if ($limit !== '' && preg_match(pattern: '/^-?\d+$/', subject: $limit) !== 1) {
			return $this->failure(message: 'limit_not_a_number', statusCode: Http::STATUS_BAD_REQUEST);
		}

		$entries = ColleagueActivityService::DEFAULT_LIMIT;
		if ($limit !== '') {
			$entries = (int) $limit;
		}

		return new JSONResponse($this->activity->recent(readerId: $this->userId, window: ['limit' => $entries, 'days' => $days]));
	}//end index()
}//end class

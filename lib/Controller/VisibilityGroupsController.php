<?php

/**
 * VisibilityGroupsController
 *
 * The groups a visibility rule may name, for the rule editor of any
 * dashboard owner (conditional-visibility-editor REQ-CVUI-002, #97): an
 * administrator picks from every Nextcloud group; anyone else from the
 * groups they are in, so no owner learns the names of groups they do not
 * belong to.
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
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * The groups the visibility rule editor offers the signed-in owner.
 *
 * @spec openspec/specs/conditional-visibility-editor/spec.md#requirement-req-cvui-002-per-rule-row-editor-for-all-four-rule-types
 */
class VisibilityGroupsController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest      $request      Inbound request.
	 * @param IUserSession  $userSession  The signed-in user.
	 * @param IGroupManager $groupManager The Nextcloud groups.
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * GET the groups a visibility rule may name: every group for an
	 * administrator, the caller's own groups for anyone else.
	 *
	 * @return JSONResponse `{groups: list<{id, displayName}>}`, or 401 without a user.
	 *
	 * @spec openspec/specs/conditional-visibility-editor/spec.md#requirement-req-cvui-002-per-rule-row-editor-for-all-four-rule-types
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		$groups = $this->groupManager->getUserGroups(user: $user);
		if ($this->groupManager->isAdmin(userId: $user->getUID()) === true) {
			$groups = $this->groupManager->search(search: '');
		}

		return new JSONResponse(data: ['groups' => self::described(groups: $groups)]);
	}//end index()

	/**
	 * The groups as `{id, displayName}`, sorted by display name.
	 *
	 * @param array<IGroup> $groups The groups.
	 *
	 * @return list<array{id: string, displayName: string}>
	 */
	private static function described(array $groups): array {
		$described = array_map(
			callback: static fn (IGroup $group): array => ['id' => $group->getGID(), 'displayName' => $group->getDisplayName()],
			array: array_values(array: $groups)
		);
		usort(
			array: $described,
			callback: static fn (array $a, array $b): int => strcasecmp(string1: $a['displayName'], string2: $b['displayName'])
		);

		return $described;
	}//end described()
}//end class

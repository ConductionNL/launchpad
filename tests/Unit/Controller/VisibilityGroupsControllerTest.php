<?php

/**
 * Unit tests for VisibilityGroupsController: the groups a visibility rule
 * may name (#97).
 *
 * @category  Tests
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/conditional-visibility-editor/spec.md#requirement-req-cvui-002-per-rule-row-editor-for-all-four-rule-types
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\VisibilityGroupsController;
use OCP\AppFramework\Http;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The visibility rule editor's group list, per caller.
 */
class VisibilityGroupsControllerTest extends TestCase {

	/**
	 * The signed-in user session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $session;

	/**
	 * The Nextcloud groups.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groups;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->session = $this->createMock(originalClassName: IUserSession::class);
		$this->groups  = $this->createMock(originalClassName: IGroupManager::class);
	}//end setUp()

	/**
	 * A non-admin owner gets their own groups, sorted by name, never the rest.
	 *
	 * @return void
	 */
	public function testAnOwnerGetsOnlyTheirOwnGroups(): void {
		$this->signIn(uid: 'pieter');
		$this->groups->method('isAdmin')->willReturn(false);
		$this->groups->method('getUserGroups')->willReturn([$this->group(gid: 'wijk', name: 'Wijkteam'), $this->group(gid: 'mkt', name: 'marketing')]);
		$this->groups->expects($this->never())->method('search');

		$response = $this->controller()->index();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(
			expected: ['groups' => [['id' => 'mkt', 'displayName' => 'marketing'], ['id' => 'wijk', 'displayName' => 'Wijkteam']]],
			actual: $response->getData()
		);
	}//end testAnOwnerGetsOnlyTheirOwnGroups()

	/**
	 * An administrator gets every group.
	 *
	 * @return void
	 */
	public function testAnAdministratorGetsEveryGroup(): void {
		$this->signIn(uid: 'admin');
		$this->groups->method('isAdmin')->willReturn(true);
		$this->groups->method('getUserGroups')->willReturn([$this->group(gid: 'admin', name: 'admin')]);
		$this->groups->method('search')->willReturn([$this->group(gid: 'admin', name: 'admin'), $this->group(gid: 'hr', name: 'HR')]);

		$data = $this->controller()->index()->getData();

		$this->assertSame(expected: ['admin', 'hr'], actual: array_column(array: $data['groups'], column_key: 'id'));
	}//end testAnAdministratorGetsEveryGroup()

	/**
	 * Without a signed-in user the answer is 401.
	 *
	 * @return void
	 */
	public function testWithoutAUserItIsUnauthorised(): void {
		$this->session->method('getUser')->willReturn(null);

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $this->controller()->index()->getStatus());
	}//end testWithoutAUserItIsUnauthorised()

	/**
	 * Sign a user in.
	 *
	 * @param string $uid The user id.
	 *
	 * @return void
	 */
	private function signIn(string $uid): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->session->method('getUser')->willReturn($user);
	}//end signIn()

	/**
	 * A group mock.
	 *
	 * @param string $gid  The group id.
	 * @param string $name The display name.
	 *
	 * @return IGroup&MockObject
	 */
	private function group(string $gid, string $name): IGroup&MockObject {
		$group = $this->createMock(originalClassName: IGroup::class);
		$group->method('getGID')->willReturn($gid);
		$group->method('getDisplayName')->willReturn($name);
		return $group;
	}//end group()

	/**
	 * The controller under test.
	 *
	 * @return VisibilityGroupsController
	 */
	private function controller(): VisibilityGroupsController {
		return new VisibilityGroupsController(
			request: $this->createMock(originalClassName: IRequest::class),
			userSession: $this->session,
			groupManager: $this->groups,
		);
	}//end controller()
}//end class

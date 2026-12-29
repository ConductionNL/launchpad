<?php

/**
 * AnnouncementReactionControllerTest
 *
 * Following categories, likes and comments check their action first and map
 * the services' refusals.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-readers-follow-categories-req-ann-003
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\AnnouncementReactionController;
use OCA\LaunchPad\Exception\ForbiddenException;
use OCA\LaunchPad\Service\AnnouncementCommentService;
use OCA\LaunchPad\Service\AnnouncementFollowService;
use OCA\LaunchPad\Service\RequestGuard;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for AnnouncementReactionController.
 */
#[CoversClass(\OCA\LaunchPad\Controller\AnnouncementReactionController::class)]
#[UsesClass(\OCA\LaunchPad\Exception\ForbiddenException::class)]
class AnnouncementReactionControllerTest extends TestCase {

	/**
	 * The follow service double.
	 *
	 * @var AnnouncementFollowService&MockObject
	 */
	private AnnouncementFollowService $follows;

	/**
	 * The actions checked, in order.
	 *
	 * @var list<string>
	 */
	private array $checked = [];

	/**
	 * The controller for user `pieter`, refusing the listed actions.
	 *
	 * @param array<string, mixed> $params    The request params.
	 * @param list<string>         $refused   Actions the matrix refuses.
	 * @param AnnouncementCommentService|null $reactions The comments service, when wired.
	 *
	 * @return AnnouncementReactionController
	 */
	private function controller(array $params = [], array $refused = [], ?AnnouncementCommentService $reactions = null): AnnouncementReactionController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn($params);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default));

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('pieter');

		$guard = $this->createMock(RequestGuard::class);
		$guard->method('actionRefusal')->willReturnCallback(function (string $action) use ($refused): ?JSONResponse {
			$this->checked[] = $action;
			return in_array($action, $refused, true) ? new JSONResponse(['error' => 'Forbidden'], 403) : null;
		});
		$guard->method('sessionUser')->willReturn($user);

		return new AnnouncementReactionController($request, $guard, $this->follows, $reactions);
	}//end controller()

	/**
	 * Set up the follow service double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->follows = $this->createMock(AnnouncementFollowService::class);
	}//end setUp()

	/**
	 * Follow and unfollow answer the categories followed.
	 *
	 * @return void
	 */
	public function testFollowAndUnfollow(): void {
		$this->follows->method('follow')->with('pieter', 'Privacy')->willReturn(['Privacy']);
		$this->follows->method('unfollow')->with('pieter', 'Privacy')->willReturn([]);

		$this->assertSame(['followedCategories' => ['Privacy']], $this->controller(['category' => 'Privacy'])->follow()->getData());
		$this->assertSame(['followedCategories' => []], $this->controller()->unfollow('Privacy')->getData());
		$this->assertSame(['announcement.follow', 'announcement.follow'], $this->checked);
	}//end testFollowAndUnfollow()

	/**
	 * A refused follow action stops before the follow service is asked anything.
	 *
	 * @return void
	 */
	public function testARefusedFollowStopsFirst(): void {
		$this->follows->expects($this->never())->method($this->anything());

		$controller = $this->controller([], ['announcement.follow']);

		$this->assertSame(403, $controller->follow()->getStatus());
		$this->assertSame(403, $controller->unfollow('Privacy')->getStatus());
	}//end testARefusedFollowStopsFirst()

	/**
	 * REQ-ANN-002: likes and comments go through the comments service and map its refusals.
	 *
	 * @return void
	 */
	public function testLikesAndCommentsGoThroughTheCommentsService(): void {
		$uuid = '11111111-2222-4333-8444-555555555555';
		$reactions = $this->createMock(AnnouncementCommentService::class);
		$reactions->method('like')->with('pieter', $uuid)->willReturn(['likes' => 1, 'liked' => true]);
		$reactions->method('unlike')->with('pieter', $uuid)->willReturn(['likes' => 0, 'liked' => false]);
		$reactions->method('commentsOn')->willReturn([['id' => '9', 'message' => 'Mooi!']]);
		$reactions->method('comment')->willReturnCallback(
			static fn (string $userId, string $id, string $message): array => ($message === '') ? throw new ForbiddenException(message: 'Comments are closed on this announcement') : ['id' => '10', 'message' => $message]
		);

		$this->assertSame(['likes' => 1, 'liked' => true], $this->controller(reactions: $reactions)->like(uuid: $uuid)->getData());
		$this->assertSame(['likes' => 0, 'liked' => false], $this->controller(reactions: $reactions)->unlike(uuid: $uuid)->getData());
		$this->assertSame(['comments' => [['id' => '9', 'message' => 'Mooi!']]], $this->controller(reactions: $reactions)->comments(uuid: $uuid)->getData());

		$created = $this->controller(params: ['message' => 'Komen er ook sta-bureaus?'], reactions: $reactions)->comment(uuid: $uuid);
		$this->assertSame(201, $created->getStatus());
		$this->assertSame('Komen er ook sta-bureaus?', $created->getData()['message']);
		$this->assertSame(403, $this->controller(reactions: $reactions)->comment(uuid: $uuid)->getStatus());
	}//end testLikesAndCommentsGoThroughTheCommentsService()

	/**
	 * A refused comment action stops before the comments service, and without the service the endpoints answer 503.
	 *
	 * @return void
	 */
	public function testARefusedOrUnwiredCommentEndpoint(): void {
		$uuid = '11111111-2222-4333-8444-555555555555';
		$reactions = $this->createMock(AnnouncementCommentService::class);
		$reactions->expects($this->never())->method('comment');

		$this->assertSame(403, $this->controller(params: ['message' => 'x'], refused: ['announcement.comment'], reactions: $reactions)->comment(uuid: $uuid)->getStatus());
		$this->assertSame(503, $this->controller()->like(uuid: $uuid)->getStatus());
		$this->assertSame(503, $this->controller()->comments(uuid: $uuid)->getStatus());
	}//end testARefusedOrUnwiredCommentEndpoint()
}//end class

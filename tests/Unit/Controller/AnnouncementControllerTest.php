<?php

/**
 * AnnouncementControllerTest
 *
 * Every endpoint checks its action first, and maps the service's refusals:
 * not visible is 404, not allowed is 403, invalid is 400
 * (engagement-announcements task 4).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
 */

declare(strict_types=1);

namespace Unit\Controller;

use InvalidArgumentException;
use OCA\LaunchPad\Controller\AnnouncementController;
use OCA\LaunchPad\Controller\AnnouncementReaderView;
use OCA\LaunchPad\Db\Announcement;
use OCA\LaunchPad\Exception\ForbiddenException;
use OCA\LaunchPad\Service\AnnouncementAudience;
use OCA\LaunchPad\Service\AnnouncementCommentService;
use OCA\LaunchPad\Service\AnnouncementFollowService;
use OCA\LaunchPad\Service\AnnouncementService;
use OCA\LaunchPad\Service\RequestGuard;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for AnnouncementController.
 */
#[CoversClass(\OCA\LaunchPad\Controller\AnnouncementController::class)]
#[UsesClass(\OCA\LaunchPad\Controller\AnnouncementReaderView::class)]
#[UsesClass(\OCA\LaunchPad\Controller\ResponseHelper::class)]
#[UsesClass(\OCA\LaunchPad\Db\Announcement::class)]
#[UsesClass(\OCA\LaunchPad\Exception\ForbiddenException::class)]
#[UsesClass(\OCA\LaunchPad\Support\AnnouncementTexts::class)]
#[UsesClass(\OCA\LaunchPad\Support\WidgetTexts::class)]
#[UsesClass(\OCA\LaunchPad\Support\AnnouncementCategoryTexts::class)]
class AnnouncementControllerTest extends TestCase {

	/**
	 * The service double.
	 *
	 * @var AnnouncementService&MockObject
	 */
	private AnnouncementService $service;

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
	 * @param array<string, mixed> $params  The request params.
	 * @param list<string>         $refused Actions the matrix refuses.
	 *
	 * @return AnnouncementController
	 */
	private function controller(
		array $params = [],
		array $refused = [],
		?AnnouncementCommentService $reactions = null,
		?IUserManager $users = null,
		?AnnouncementAudience $audience = null
	): AnnouncementController {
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

		return new AnnouncementController($request, $this->service, $guard, $this->follows, $reactions, new AnnouncementReaderView(users: $users), $audience);
	}//end controller()

	/**
	 * A stored announcement.
	 *
	 * @param string $title The title.
	 *
	 * @return Announcement
	 */
	private function announcement(string $title = 'Inloopspreekuur privacy'): Announcement {
		$announcement = new Announcement();
		$announcement->setUuid('11111111-2222-4333-8444-555555555555');
		$announcement->setKind('news');
		$announcement->setTitle($title);
		$announcement->setStatus('published');
		$announcement->setTargetGroupList(['Medewerkers']);
		return $announcement;
	}//end announcement()

	/**
	 * Set up the service double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->service = $this->createMock(AnnouncementService::class);
		$this->follows = $this->createMock(AnnouncementFollowService::class);
	}//end setUp()

	/**
	 * The list answers what the user sees, their drafts, follows and author right.
	 *
	 * @return void
	 */
	public function testIndexListsWhatTheUserSees(): void {
		$this->service->method('visibleTo')->with('pieter')->willReturn([$this->announcement()]);
		$this->follows->method('followedCategories')->willReturn(['Privacy']);
		$this->service->method('isAuthor')->willReturn(false);

		$data = $this->controller()->index()->getData();

		$this->assertSame(['Inloopspreekuur privacy'], array_column($data['announcements'], 'title'));
		$this->assertSame(['Medewerkers'], $data['announcements'][0]['targetGroups']);
		$this->assertArrayNotHasKey(key: 'drafts', array: $data);
		$this->assertSame(['Privacy'], $data['followedCategories']);
		$this->assertFalse($data['canAuthor']);
		$this->assertSame(['announcement.read'], $this->checked);
	}//end testIndexListsWhatTheUserSees()

	/**
	 * The reader gets the author's display name for a meta line; null when the account is gone or unset.
	 *
	 * @return void
	 */
	public function testTheReaderGetsTheAuthorsName(): void {
		$known = $this->announcement();
		$known->setAuthorId('iris.brouwer');
		$gone = $this->announcement(title: 'Oud bericht');
		$gone->setAuthorId('weg');
		$unset = $this->announcement(title: 'Zonder auteur');
		$this->service->method('visibleTo')->willReturn([$known, $gone, $unset]);
		$users = $this->createMock(IUserManager::class);
		$users->method('getDisplayName')->willReturnCallback(static fn (string $uid): ?string => ($uid === 'iris.brouwer' ? 'Iris Brouwer' : null));

		$data = $this->controller(users: $users)->index()->getData();

		$this->assertSame(['Iris Brouwer', null, null], array_column($data['announcements'], 'authorName'));
	}//end testTheReaderGetsTheAuthorsName()

	/**
	 * An announcement the user may not see is 404.
	 *
	 * @return void
	 */
	public function testAnInvisibleAnnouncementIsNotFound(): void {
		$this->service->method('findFor')->willThrowException(new DoesNotExistException('none'));

		$response = $this->controller()->show('11111111-2222-4333-8444-555555555555');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Announcement not found'], $response->getData());
	}//end testAnInvisibleAnnouncementIsNotFound()

	/**
	 * A reader who may not author gets 403 and nothing is written.
	 *
	 * @return void
	 */
	public function testAReaderCannotAuthor(): void {
		$this->service->method('create')->willThrowException(new ForbiddenException('Only announcement editors may write announcements'));

		$response = $this->controller(['title' => 'Mag ik dit?'])->create();

		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['announcement.manage'], $this->checked);
	}//end testAReaderCannotAuthor()

	/**
	 * Create passes only the author's fields and answers 201.
	 *
	 * @return void
	 */
	public function testCreatePassesOnlyTheAuthorFields(): void {
		$this->service->expects($this->once())->method('create')
			->with('pieter', ['title' => 'Nieuw', 'targetGroups' => ['Medewerkers']])
			->willReturn($this->announcement('Nieuw'));

		$response = $this->controller(['title' => 'Nieuw', 'targetGroups' => ['Medewerkers'], 'status' => 'published', 'authorId' => 'admin'])->create();

		$this->assertSame(201, $response->getStatus());
		$this->assertSame('Nieuw', $response->getData()['title']);
	}//end testCreatePassesOnlyTheAuthorFields()

	/**
	 * Publishing a notice without an end time is a 400 with the reason.
	 *
	 * @return void
	 */
	public function testPublishingANoticeWithoutEndIsRefused(): void {
		$this->service->method('publish')->willThrowException(new InvalidArgumentException('A notice needs an end time'));

		$response = $this->controller()->publish('11111111-2222-4333-8444-555555555555');

		$this->assertSame(400, $response->getStatus());
		$this->assertSame('A notice needs an end time', $response->getData()['message']);
	}//end testPublishingANoticeWithoutEndIsRefused()

	/**
	 * A refused action stops before the service is asked anything.
	 *
	 * @return void
	 */
	public function testARefusedActionStopsFirst(): void {
		$this->service->expects($this->never())->method($this->anything());
		$this->follows->expects($this->never())->method($this->anything());

		$controller = $this->controller([], ['announcement.read', 'announcement.manage', 'announcement.follow']);
		foreach ([
			$controller->index(),
			$controller->show('x'),
			$controller->create(),
			$controller->update('x'),
			$controller->publish('x'),
			$controller->destroy('x'),
			$controller->reach(),
			$controller->follow(),
			$controller->unfollow('Privacy'),
		] as $response) {
			$this->assertSame(403, $response->getStatus());
		}

		$this->assertSame(
			['announcement.read', 'announcement.read', 'announcement.manage', 'announcement.manage', 'announcement.manage', 'announcement.manage', 'announcement.manage', 'announcement.follow', 'announcement.follow'],
			$this->checked
		);
	}//end testARefusedActionStopsFirst()

	/**
	 * The reach is for authors only, and counts the groups asked for.
	 *
	 * @return void
	 */
	public function testReach(): void {
		$this->service->method('isAuthor')->willReturnOnConsecutiveCalls(false, true, true);
		$this->service->method('reach')->with(['Burgerzaken'])->willReturn(42);
		$this->service->method('reachesUser')->with(['Burgerzaken'], 'sanne')->willReturn(false);

		$this->assertSame(403, $this->controller(['groups' => ['Burgerzaken']])->reach()->getStatus());
		$this->assertSame(['reach' => 42], $this->controller(['groups' => ['Burgerzaken', 7]])->reach()->getData());
		// "Preview as" (D4): the answer says whether the chosen person is reached.
		$this->assertSame(['reach' => 42, 'reachesUser' => false], $this->controller(['groups' => ['Burgerzaken'], 'user' => ' sanne '])->reach()->getData());
	}//end testReach()

	/**
	 * "Preview as" searches the people the targeting reaches, for authors
	 * only; groups that are no list count as none.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/announcements/spec.md#requirement-authors-preview-before-publishing-req-ann-004
	 */
	public function testPeopleSearchesTheAudience(): void {
		$sanne = ['id' => 'sanne', 'displayName' => 'Sanne de Vries'];
		$this->service->method('isAuthor')->willReturnOnConsecutiveCalls(false, true, true, true);
		$audience = $this->createMock(AnnouncementAudience::class);
		$audience->method('search')->willReturnCallback(
			static fn (array $groups, string $query): array => ($groups === ['Burgerzaken'] && $query === 'san') ? [$sanne] : []
		);

		$this->assertSame(403, $this->controller(params: ['groups' => ['Burgerzaken'], 'query' => 'san'], audience: $audience)->people()->getStatus());
		$this->assertSame(['users' => [$sanne]], $this->controller(params: ['groups' => ['Burgerzaken', 7], 'query' => ' san '], audience: $audience)->people()->getData());
		$this->assertSame(['users' => []], $this->controller(params: ['groups' => 'Burgerzaken', 'query' => 'san'], audience: $audience)->people()->getData());
		// Without the audience service the answer is nobody, not an error.
		$this->assertSame(['users' => []], $this->controller()->people()->getData());
	}//end testPeopleSearchesTheAudience()

	/**
	 * The manage list is every announcement the author may manage, as stored (REQ-ANN-008).
	 *
	 * @return void
	 */
	public function testManageListsEveryAnnouncement(): void {
		$draft = $this->announcement(title: 'Concept');
		$draft->setStatus('draft');
		$this->service->expects($this->once())->method('allFor')->with('pieter')->willReturn([$this->announcement(), $draft]);

		$response = $this->controller()->manage();

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(
			expected: ['announcements' => [$this->announcement()->jsonSerialize(), $draft->jsonSerialize()]],
			actual: $response->getData()
		);
		$this->assertSame(expected: ['announcement.manage'], actual: $this->checked);
	}//end testManageListsEveryAnnouncement()

	/**
	 * Groups that are no list count as none.
	 *
	 * @return void
	 */
	public function testReachWithGroupsThatAreNoListCountsNone(): void {
		$this->service->method('isAuthor')->willReturn(true);
		$this->service->expects($this->once())->method('reach')->with([])->willReturn(0);

		$this->assertSame(expected: ['reach' => 0], actual: $this->controller(['groups' => 'Burgerzaken'])->reach()->getData());
	}//end testReachWithGroupsThatAreNoListCountsNone()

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
	}//end testFollowAndUnfollow()

	/**
	 * Delete answers the uuid it deleted.
	 *
	 * @return void
	 */
	public function testDestroy(): void {
		$this->service->expects($this->once())->method('delete')->with('pieter', 'abc');

		$this->assertSame(['deleted' => 'abc'], $this->controller()->destroy('abc')->getData());
	}//end testDestroy()
	/**
	 * REQ-ANN-002: the list carries the like and comment counts, and the
	 * reaction endpoints check their action and map refusals.
	 *
	 * @return void
	 */
	public function testLikesAndCommentsGoThroughTheCommentsService(): void {
		$uuid = '11111111-2222-4333-8444-555555555555';
		$reactions = $this->createMock(AnnouncementCommentService::class);
		$this->service->method('visibleTo')->willReturn([$this->announcement()]);
		$reactions->method('countsFor')->willReturn([$uuid => ['likes' => 1, 'comments' => 1, 'liked' => true]]);
		$reactions->method('like')->with('pieter', $uuid)->willReturn(['likes' => 1, 'liked' => true]);
		$reactions->method('unlike')->with('pieter', $uuid)->willReturn(['likes' => 0, 'liked' => false]);
		$reactions->method('commentsOn')->willReturn([['id' => '9', 'message' => 'Mooi!']]);
		$reactions->method('comment')->willReturnCallback(
			static fn (string $userId, string $id, string $message): array => ($message === '') ? throw new ForbiddenException(message: 'Comments are closed on this announcement') : ['id' => '10', 'message' => $message]
		);

		$this->assertEquals((object) [$uuid => ['likes' => 1, 'comments' => 1, 'liked' => true]], $this->controller(reactions: $reactions)->index()->getData()['reactions']);
		$this->assertSame(['likes' => 1, 'liked' => true], $this->controller(reactions: $reactions)->like(uuid: $uuid)->getData());
		$this->assertSame(['likes' => 0, 'liked' => false], $this->controller(reactions: $reactions)->unlike(uuid: $uuid)->getData());
		$this->assertSame(['comments' => [['id' => '9', 'message' => 'Mooi!']]], $this->controller(reactions: $reactions)->comments(uuid: $uuid)->getData());

		$created = $this->controller(params: ['message' => 'Komen er ook sta-bureaus?'], reactions: $reactions)->comment(uuid: $uuid);
		$this->assertSame(201, $created->getStatus());
		$this->assertSame('Komen er ook sta-bureaus?', $created->getData()['message']);
		$this->assertSame(403, $this->controller(reactions: $reactions)->comment(uuid: $uuid)->getStatus());
		$this->assertSame(
			['announcement.read', 'announcement.comment', 'announcement.comment', 'announcement.read', 'announcement.comment', 'announcement.comment'],
			$this->checked
		);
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

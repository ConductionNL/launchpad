<?php

/**
 * AnnouncementReactionController
 *
 * Following categories, likes and comments of the announcements API. Every
 * method checks its ADR-023 action first; an announcement a user may not see
 * answers 404, never 403, so an id reveals nothing.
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
 *
 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-readers-follow-categories-req-ann-003
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Kernel\Contracts\AnnouncementCommentServiceInterface;
use OCA\LaunchPad\Kernel\Contracts\AnnouncementFollowServiceInterface;
use OCA\LaunchPad\Service\RequestGuard;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Follow categories, and like and comment on announcements.
 *
 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-readers-follow-categories-req-ann-003
 */
class AnnouncementReactionController extends Controller {
	use AnswersAnnouncementRequests;

	/**
	 * Constructor.
	 *
	 * @param IRequest                                 $request   The request.
	 * @param RequestGuard                             $guard     The session user and the action check.
	 * @param AnnouncementFollowServiceInterface       $follows   The followed categories.
	 * @param AnnouncementCommentServiceInterface|null $reactions Likes and comments through Nextcloud's comments service.
	 */
	public function __construct(
		IRequest $request,
		private readonly RequestGuard $guard,
		private readonly AnnouncementFollowServiceInterface $follows,
		private readonly ?AnnouncementCommentServiceInterface $reactions = null,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * `POST /api/announcements/follows`: follow a category.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-readers-follow-categories-req-ann-003
	 */
	#[NoAdminRequired]
	public function follow(): JSONResponse {
		return $this->guard->actionRefusal(action: 'announcement.follow') ?? $this->asUser(run: fn (string $userId): JSONResponse => new JSONResponse(
			['followedCategories' => $this->follows->follow(userId: $userId, category: (string) $this->request->getParam(key: 'category', default: ''))]
		));
	}//end follow()

	/**
	 * `DELETE /api/announcements/follows/{category}`: stop following a category.
	 *
	 * @param string $category The category.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-readers-follow-categories-req-ann-003
	 */
	#[NoAdminRequired]
	public function unfollow(string $category): JSONResponse {
		return $this->guard->actionRefusal(action: 'announcement.follow') ?? $this->asUser(run: fn (string $userId): JSONResponse => new JSONResponse(
			['followedCategories' => $this->follows->unfollow(userId: $userId, category: $category)]
		));
	}//end unfollow()

	/**
	 * `GET /api/announcements/{uuid}/comments`: the comments on an announcement, oldest first.
	 *
	 * @param string $uuid The announcement.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-readers-like-and-comment-through-nextcloud-comments-req-ann-002
	 */
	#[NoAdminRequired]
	public function comments(string $uuid): JSONResponse {
		return $this->guard->actionRefusal(action: 'announcement.read') ?? $this->withReactions(
			run: fn (string $userId, AnnouncementCommentServiceInterface $reactions): JSONResponse => new JSONResponse(
				['comments' => $reactions->commentsOn(userId: $userId, uuid: $uuid)]
			)
		);
	}//end comments()

	/**
	 * `POST /api/announcements/{uuid}/comments`: comment on an announcement that allows comments.
	 *
	 * @param string $uuid The announcement.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-readers-like-and-comment-through-nextcloud-comments-req-ann-002
	 */
	#[NoAdminRequired]
	public function comment(string $uuid): JSONResponse {
		return $this->guard->actionRefusal(action: 'announcement.comment') ?? $this->withReactions(
			run: fn (string $userId, AnnouncementCommentServiceInterface $reactions): JSONResponse => new JSONResponse(
				$reactions->comment(userId: $userId, uuid: $uuid, message: (string) $this->request->getParam(key: 'message', default: '')),
				Http::STATUS_CREATED
			)
		);
	}//end comment()

	/**
	 * `POST /api/announcements/{uuid}/like`: like an announcement.
	 *
	 * @param string $uuid The announcement.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-readers-like-and-comment-through-nextcloud-comments-req-ann-002
	 */
	#[NoAdminRequired]
	public function like(string $uuid): JSONResponse {
		return $this->guard->actionRefusal(action: 'announcement.comment') ?? $this->withReactions(
			run: fn (string $userId, AnnouncementCommentServiceInterface $reactions): JSONResponse => new JSONResponse(
				$reactions->like(userId: $userId, uuid: $uuid)
			)
		);
	}//end like()

	/**
	 * `DELETE /api/announcements/{uuid}/like`: take back a like.
	 *
	 * @param string $uuid The announcement.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-readers-like-and-comment-through-nextcloud-comments-req-ann-002
	 */
	#[NoAdminRequired]
	public function unlike(string $uuid): JSONResponse {
		return $this->guard->actionRefusal(action: 'announcement.comment') ?? $this->withReactions(
			run: fn (string $userId, AnnouncementCommentServiceInterface $reactions): JSONResponse => new JSONResponse(
				$reactions->unlike(userId: $userId, uuid: $uuid)
			)
		);
	}//end unlike()

	/**
	 * Run a likes-and-comments call as the session user, or 503 when the comments service is not wired.
	 *
	 * @param callable $run Receives the user id and the comments service.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-readers-like-and-comment-through-nextcloud-comments-req-ann-002
	 */
	private function withReactions(callable $run): JSONResponse {
		$reactions = $this->reactions;
		if ($reactions === null) {
			return new JSONResponse(['error' => 'Likes and comments are not available'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return $this->asUser(run: fn (string $userId): JSONResponse => $run($userId, $reactions));
	}//end withReactions()
}//end class

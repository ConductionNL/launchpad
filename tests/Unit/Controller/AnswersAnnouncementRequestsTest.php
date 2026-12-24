<?php

/**
 * AnswersAnnouncementRequestsTest
 *
 * Unit tests for the AnswersAnnouncementRequests trait: mapping announcement errors to HTTP answers.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Controller;

use InvalidArgumentException;
use OCA\LaunchPad\Controller\AnswersAnnouncementRequests;
use OCA\LaunchPad\Exception\ForbiddenException;
use OCA\LaunchPad\Service\RequestGuard;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @uses \OCA\LaunchPad\Exception\ForbiddenException
 */
#[CoversTrait(\OCA\LaunchPad\Controller\AnswersAnnouncementRequests::class)]
#[UsesClass(\OCA\LaunchPad\Exception\ForbiddenException::class)]
class AnswersAnnouncementRequestsTest extends TestCase
{
    private function subject(IUser|JSONResponse $session): object
    {
        $guard = $this->createMock(RequestGuard::class);
        $guard->method('sessionUser')->willReturn($session);

        return new class ($guard) {
            use AnswersAnnouncementRequests;

            public function __construct(private readonly RequestGuard $guard)
            {
            }

            public function answer(callable $run): JSONResponse
            {
                return $this->asUser($run);
            }
        };
    }

    private function user(): IUser
    {
        $user = $this->createMock(IUser::class);
        $user->method('getUID')->willReturn('alice');
        return $user;
    }

    public function testAnUnauthenticatedSessionAnswerIsReturnedAsIs(): void
    {
        $denied = new JSONResponse(['error' => 'no session'], Http::STATUS_UNAUTHORIZED);

        $this->assertSame($denied, $this->subject($denied)->answer(static fn (string $uid): JSONResponse => new JSONResponse([])));
    }

    public function testTheRunnerReceivesTheUserIdAndItsResponseIsReturned(): void
    {
        $response = $this->subject($this->user())->answer(static fn (string $uid): JSONResponse => new JSONResponse(['uid' => $uid]));

        $this->assertSame(['uid' => 'alice'], $response->getData());
    }

    public function testAMissingAnnouncementIs404(): void
    {
        $response = $this->subject($this->user())->answer(static function (string $uid): JSONResponse {
            throw new DoesNotExistException('gone');
        });

        $this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
        $this->assertSame(['error' => 'Announcement not found'], $response->getData());
    }

    public function testAForbiddenAnnouncementIs403WithTheExceptionMessage(): void
    {
        $response = $this->subject($this->user())->answer(static function (string $uid): JSONResponse {
            throw new ForbiddenException('Not for you');
        });

        $this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
        $this->assertSame(['error' => 'Not for you'], $response->getData());
    }

    public function testAnInvalidArgumentIs400WithTheStableErrorCode(): void
    {
        $response = $this->subject($this->user())->answer(static function (string $uid): JSONResponse {
            throw new InvalidArgumentException('bad title');
        });

        $this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
        $this->assertSame(['status' => 'error', 'error' => 'invalid_argument', 'message' => 'bad title'], $response->getData());
    }
}

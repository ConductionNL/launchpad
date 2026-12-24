<?php

/**
 * GuardsActionsTest
 *
 * Unit tests for the GuardsActions trait: the 401 and 403 answers of guarded controller actions.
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

use OCA\LaunchPad\Controller\GuardsActions;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 */
#[CoversClass(\OCA\LaunchPad\Controller\GuardsActions::class)]
class GuardsActionsTest extends TestCase
{
    private object $subject;

    protected function setUp(): void
    {
        $this->subject = new class () {
            use GuardsActions;

            public function runGuard(?IUser $user, callable $check): ?JSONResponse
            {
                return $this->guard(user: $user, check: $check);
            }

            public function runGuardAdmin(?IUser $user, IGroupManager $groups, callable $check): ?JSONResponse
            {
                return $this->guardAdmin(user: $user, groupManager: $groups, check: $check);
            }
        };
    }

    private function user(): IUser
    {
        $user = $this->createMock(IUser::class);
        $user->method('getUID')->willReturn('alice');
        return $user;
    }

    public function testAnonymousCallersGet401AndTheCheckNeverRuns(): void
    {
        $ran      = false;
        $response = $this->subject->runGuard(null, function () use (&$ran): void {
            $ran = true;
        });

        $this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
        $this->assertSame(['error' => 'Not authenticated'], $response->getData());
        $this->assertFalse($ran);
    }

    public function testAForbiddenCheckGives403(): void
    {
        $response = $this->subject->runGuard($this->user(), function (): void {
            throw new OCSForbiddenException();
        });

        $this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
        $this->assertSame(['error' => 'Forbidden'], $response->getData());
    }

    public function testAPassingCheckGivesNullAndReceivesTheUser(): void
    {
        $user = $this->user();
        $seen = null;

        $this->assertNull($this->subject->runGuard($user, function (IUser $given) use (&$seen): void {
            $seen = $given;
        }));
        $this->assertSame($user, $seen);
    }

    public function testANonAdminGets403BeforeTheCheckRuns(): void
    {
        $groups = $this->createMock(IGroupManager::class);
        $groups->method('isAdmin')->with('alice')->willReturn(false);
        $ran = false;

        $response = $this->subject->runGuardAdmin($this->user(), $groups, function () use (&$ran): void {
            $ran = true;
        });

        $this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
        $this->assertSame(['error' => 'Admin required'], $response->getData());
        $this->assertFalse($ran);
    }

    public function testAnAdminFallsThroughToTheOrdinaryGuard(): void
    {
        $groups = $this->createMock(IGroupManager::class);
        $groups->method('isAdmin')->willReturn(true);

        $this->assertNull($this->subject->runGuardAdmin($this->user(), $groups, static function (): void {
        }));
        $this->assertSame(
            Http::STATUS_UNAUTHORIZED,
            $this->subject->runGuardAdmin(null, $groups, static function (): void {
            })->getStatus()
        );
    }
}

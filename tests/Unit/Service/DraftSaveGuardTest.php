<?php

/**
 * DraftSaveGuard test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Exception\ForbiddenException;
use OCA\LaunchPad\Kernel\Contracts\ConditionalServiceInterface;
use OCA\LaunchPad\Service\DashboardDraft;
use OCA\LaunchPad\Service\DraftRules;
use OCA\LaunchPad\Service\DraftSaveGuard;
use OCA\LaunchPad\Service\PermissionService;
use OCA\LaunchPad\Service\RoleFeaturePermissionService;
use OCA\LaunchPad\Service\WidgetPlacementService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The checks a draft save runs on each added and changed widget before it
 * writes anything.
 */
#[CoversClass(\OCA\LaunchPad\Service\DraftSaveGuard::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardDraft::class)]
#[UsesClass(\OCA\LaunchPad\Service\DraftRules::class)]
#[UsesClass(\OCA\LaunchPad\Exception\ForbiddenException::class)]
#[UsesClass(\OCA\LaunchPad\Exception\ResourceException::class)]
class DraftSaveGuardTest extends TestCase {

	/**
	 * @var PermissionService&MockObject
	 */
	private PermissionService $permissions;

	/**
	 * @var WidgetPlacementService&MockObject
	 */
	private WidgetPlacementService $placements;

	/**
	 * Everything allowed unless a test says otherwise.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->permissions = $this->createMock(originalClassName: PermissionService::class);
		$this->placements  = $this->createMock(originalClassName: WidgetPlacementService::class);
	}//end setUp()

	/**
	 * The guard over the mocks.
	 *
	 * @return DraftSaveGuard
	 */
	private function guard(): DraftSaveGuard {
		$roles = $this->createMock(originalClassName: RoleFeaturePermissionService::class);
		$roles->method('isWidgetAllowed')->willReturn(true);

		return new DraftSaveGuard(
			permissions: $this->permissions,
			roleWidgets: $roles,
			placements: $this->placements,
			rules: new DraftRules(rules: $this->createMock(originalClassName: ConditionalServiceInterface::class), permissions: $this->permissions)
		);
	}//end guard()

	/**
	 * A plan for alice on dashboard 3.
	 *
	 * @param array<int, array<string, mixed>> $add    The added placements.
	 * @param array<int, array<string, mixed>> $change The changed fields per placement.
	 *
	 * @return void
	 */
	private function authorize(array $add=[], array $change=[]): void {
		$this->guard()->authorize(
			draft: new DashboardDraft(dashboardId: 3, userId: 'alice', gridColumns: null, placements: []),
			plan: ['remove' => [], 'add' => $add, 'change' => $change]
		);
	}//end authorize()

	/**
	 * A new widget layout.
	 *
	 * @param array<string, mixed> $fields Fields over the defaults.
	 *
	 * @return array<string, mixed>
	 */
	private static function layout(array $fields=[]): array {
		return $fields + ['widgetId' => 'text', 'isCompulsory' => 0];
	}//end layout()

	/**
	 * A required widget is refused to someone who may not place one.
	 *
	 * @return void
	 */
	public function testARequiredWidgetNeedsTheRight(): void {
		$this->permissions->method('canAddWidget')->willReturn(true);
		$this->permissions->expects($this->once())->method('mayPlaceCompulsory')->with('alice', 3)->willReturn(false);

		$this->expectException(ForbiddenException::class);
		$this->expectExceptionMessage('Only an administrator may place a required widget');
		$this->authorize(add: [self::layout(fields: ['isCompulsory' => 1])]);
	}//end testARequiredWidgetNeedsTheRight()

	/**
	 * A required widget passes for someone who may place one, and its
	 * container content is depth-checked.
	 *
	 * @return void
	 */
	public function testARequiredWidgetPassesWithTheRight(): void {
		$this->permissions->method('canAddWidget')->willReturn(true);
		$this->permissions->method('mayPlaceCompulsory')->willReturn(true);
		$this->placements->expects($this->once())->method('validateContainerDepth')->with(['placements' => []]);

		$this->authorize(add: [self::layout(fields: ['isCompulsory' => 1, 'content' => ['placements' => []], 'calculatedFields' => []])]);
	}//end testARequiredWidgetPassesWithTheRight()

	/**
	 * A new widget may not carry calculated fields or an acknowledgement yet.
	 *
	 * @return void
	 */
	public function testANewWidgetCannotCarryFieldsThatNeedASavedWidget(): void {
		$this->permissions->method('canAddWidget')->willReturn(true);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('requiresAcknowledgement can be set once the widget is saved');
		$this->authorize(add: [self::layout(fields: ['calculatedFields' => [], 'requiresAcknowledgement' => 1])]);
	}//end testANewWidgetCannotCarryFieldsThatNeedASavedWidget()

	/**
	 * A change to a widget the person may not edit is refused with the
	 * permission service's reason.
	 *
	 * @return void
	 */
	public function testAChangeToAWidgetThePersonMayNotEditIsRefused(): void {
		$this->permissions->method('canStyleWidget')->willReturn(false);
		$this->permissions->expects($this->once())->method('widgetRefusal')->with('alice', null, 7)->willReturn('This widget is locked.');

		$this->expectException(ForbiddenException::class);
		$this->expectExceptionMessage('This widget is locked.');
		$this->authorize(change: [7 => ['gridX' => 1]]);
	}//end testAChangeToAWidgetThePersonMayNotEditIsRefused()

	/**
	 * An acknowledgement change needs the right to manage it.
	 *
	 * @return void
	 */
	public function testAnAcknowledgementChangeNeedsTheRight(): void {
		$this->permissions->method('canStyleWidget')->willReturn(true);
		$this->permissions->expects($this->once())->method('canManageAcknowledgement')->with('alice', 7)->willReturn(false);

		$this->expectException(ForbiddenException::class);
		$this->expectExceptionMessage('Only an admin or the template owner may set an acknowledgement requirement');
		$this->authorize(change: [7 => ['acknowledgementPrompt' => 'Read this']]);
	}//end testAnAcknowledgementChangeNeedsTheRight()

	/**
	 * A rule match other than any or all is malformed.
	 *
	 * @return void
	 */
	public function testARuleMatchMustBeAnyOrAll(): void {
		$this->permissions->method('canStyleWidget')->willReturn(true);
		$this->permissions->expects($this->never())->method('verifyPlacementOwnership');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('ruleMatch must be any or all');
		$this->authorize(change: [7 => ['ruleMatch' => 'some']]);
	}//end testARuleMatchMustBeAnyOrAll()

	/**
	 * A rule match set by someone who does not own the dashboard is refused.
	 *
	 * @return void
	 */
	public function testARuleMatchNeedsTheOwner(): void {
		$this->permissions->method('canStyleWidget')->willReturn(true);
		$this->permissions->expects($this->once())->method('verifyPlacementOwnership')->with('alice', 7)
			->willThrowException(new RuntimeException('not yours'));

		$this->expectException(ForbiddenException::class);
		$this->expectExceptionMessage('Only the dashboard owner or an admin may change how the rules combine');
		$this->authorize(change: [7 => ['ruleMatch' => 'all']]);
	}//end testARuleMatchNeedsTheOwner()

	/**
	 * The owner may change the rule match; the change's content is depth-checked.
	 *
	 * @return void
	 */
	public function testTheOwnerMayChangeTheRuleMatch(): void {
		$this->permissions->method('canStyleWidget')->willReturn(true);
		$this->permissions->expects($this->once())->method('verifyPlacementOwnership')->with('alice', 7);
		$this->placements->expects($this->once())->method('validateContainerDepth')->with(['a' => 1]);

		$this->authorize(change: [7 => ['ruleMatch' => 'any', 'content' => ['a' => 1]]]);
	}//end testTheOwnerMayChangeTheRuleMatch()
}//end class

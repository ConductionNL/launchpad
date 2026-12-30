<?php

/**
 * McpEngagementToolsTest
 *
 * @category  Test
 * @package   Unit\Mcp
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

namespace Unit\Mcp;

use OCA\LaunchPad\Mcp\McpArgumentValidator;
use OCA\LaunchPad\Mcp\McpDashboardGate;
use OCA\LaunchPad\Mcp\McpEngagementTools;
use OCA\LaunchPad\Service\AcknowledgementService;
use OCA\LaunchPad\Service\ReactionService;
use OCA\LaunchPad\Service\ReactionsDisabledException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The reaction and acknowledgement tools check their arguments and the action,
 * act as the caller, and turn a service failure into a refusal.
 */
#[CoversClass(McpEngagementTools::class)]
#[UsesClass(McpArgumentValidator::class)]
class McpEngagementToolsTest extends TestCase {

	private const UUID = '0b1e8a52-6c1f-4c3a-9d55-1a2b3c4d5e6f';

	/**
	 * @var McpDashboardGate&MockObject
	 */
	private McpDashboardGate $gate;

	/**
	 * @var ReactionService&MockObject
	 */
	private ReactionService $reactions;

	/**
	 * @var AcknowledgementService&MockObject
	 */
	private AcknowledgementService $acknowledgements;

	/**
	 * The actions the gate was asked for.
	 *
	 * @var list<string>
	 */
	private array $asked = [];

	/**
	 * Build the doubles; the gate allows every action and the caller is alice.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->gate = $this->createMock(type: McpDashboardGate::class);
		$this->gate->method('currentUserId')->willReturn('alice');
		$this->gate->method('requireUser')->willReturn(null);
		$this->gate->method('requireAction')->willReturnCallback(
			callback: function (string $action): ?array {
				$this->asked[] = $action;
				return null;
			}
		);
		$this->reactions        = $this->createMock(type: ReactionService::class);
		$this->acknowledgements = $this->createMock(type: AcknowledgementService::class);
	}//end setUp()

	/**
	 * The tools over the doubles and the real argument validator.
	 *
	 * @return McpEngagementTools
	 */
	private function tools(): McpEngagementTools {
		return new McpEngagementTools(
			gate: $this->gate,
			validator: new McpArgumentValidator(),
			reactions: $this->reactions,
			acknowledgements: $this->acknowledgements
		);
	}//end tools()

	/**
	 * The summary of reactions is read for the caller after the uuid and action checks.
	 *
	 * @return void
	 */
	public function testGetReactionsReturnsTheSummaryForTheCaller(): void {
		$this->reactions->expects($this->once())->method('getReactionsSummary')->with(self::UUID, 'alice')->willReturn(['counts' => ['👍' => 2]]);

		$result = $this->tools()->getReactions(args: ['dashboardUuid' => self::UUID]);

		$this->assertSame(expected: ['counts' => ['👍' => 2]], actual: $result);
		$this->assertSame(expected: ['dashboard-reaction.get-reactions'], actual: $this->asked);
	}//end testGetReactionsReturnsTheSummaryForTheCaller()

	/**
	 * A bad uuid is refused before the action check; a service failure is reported as a refusal.
	 *
	 * @return void
	 */
	public function testGetReactionsRefusesABadUuidAndReportsAFailure(): void {
		$bad = $this->tools()->getReactions(args: ['dashboardUuid' => 'nope']);
		$this->assertSame(expected: 'Argument dashboardUuid must be a UUID.', actual: $bad['message']);
		$this->assertSame(expected: [], actual: $this->asked);

		$this->reactions->method('getReactionsSummary')->willThrowException(new RuntimeException('database down'));
		$failed = $this->tools()->getReactions(args: ['dashboardUuid' => self::UUID]);

		$this->assertSame(expected: ['isError' => true, 'error' => 'failed', 'message' => 'The operation failed.'], actual: $failed);
	}//end testGetReactionsRefusesABadUuidAndReportsAFailure()

	/**
	 * Pending acknowledgements are the caller's own.
	 *
	 * @return void
	 */
	public function testListPendingAcknowledgementsAsksForTheCaller(): void {
		$this->acknowledgements->expects($this->once())->method('getPending')->with('alice')->willReturn(['pending' => [['uuid' => self::UUID]]]);

		$result = $this->tools()->listPendingAcknowledgements(args: []);

		$this->assertSame(expected: ['pending' => [['uuid' => self::UUID]]], actual: $result);
	}//end testListPendingAcknowledgementsAsksForTheCaller()

	/**
	 * A signed-out caller is refused without the acknowledgements being read.
	 *
	 * @return void
	 */
	public function testListPendingAcknowledgementsRefusesASignedOutCaller(): void {
		$gate = $this->createMock(type: McpDashboardGate::class);
		$gate->method('requireUser')->willReturn(McpArgumentValidator::error(code: 'unauthenticated', message: 'no'));
		$this->acknowledgements->expects($this->never())->method('getPending');
		$tools = new McpEngagementTools(
			gate: $gate,
			validator: new McpArgumentValidator(),
			reactions: $this->reactions,
			acknowledgements: $this->acknowledgements
		);

		$this->assertSame(expected: 'unauthenticated', actual: $tools->listPendingAcknowledgements(args: [])['error']);
	}//end testListPendingAcknowledgementsRefusesASignedOutCaller()

	/**
	 * Adding a reaction needs a uuid and an emoji of 1 to 32 characters, then the add action.
	 *
	 * @return void
	 */
	public function testAddReactionChecksItsArguments(): void {
		$this->reactions->expects($this->never())->method('addReaction');

		$noEmoji  = $this->tools()->addReaction(args: ['dashboardUuid' => self::UUID, 'emoji' => '']);
		$longEmoji = $this->tools()->addReaction(args: ['dashboardUuid' => self::UUID, 'emoji' => str_repeat('x', 33)]);
		$badUuid  = $this->tools()->addReaction(args: ['dashboardUuid' => 'nope', 'emoji' => '👍']);

		$this->assertSame(expected: 'invalid_arguments', actual: $noEmoji['error']);
		$this->assertSame(expected: 'invalid_arguments', actual: $longEmoji['error']);
		$this->assertSame(expected: 'Argument dashboardUuid must be a UUID.', actual: $badUuid['message']);
		$this->assertSame(expected: [], actual: $this->asked);
	}//end testAddReactionChecksItsArguments()

	/**
	 * A permitted reaction is added as the caller and the service's answer returned.
	 *
	 * @return void
	 */
	public function testAddReactionAddsAsTheCaller(): void {
		$this->reactions->expects($this->once())->method('addReaction')->with(self::UUID, 'alice', '👍')->willReturn(['added' => true]);

		$result = $this->tools()->addReaction(args: ['dashboardUuid' => self::UUID, 'emoji' => '👍']);

		$this->assertSame(expected: ['added' => true], actual: $result);
		$this->assertSame(expected: ['dashboard-reaction.add-reaction'], actual: $this->asked);
	}//end testAddReactionAddsAsTheCaller()

	/**
	 * A switched-off reaction feature is a forbidden refusal carrying the service's message.
	 *
	 * @return void
	 */
	public function testAddReactionWhenReactionsAreOffIsForbidden(): void {
		$this->reactions->method('addReaction')->willThrowException(new ReactionsDisabledException('Reactions are switched off.'));

		$result = $this->tools()->addReaction(args: ['dashboardUuid' => self::UUID, 'emoji' => '👍']);

		$this->assertSame(expected: ['isError' => true, 'error' => 'forbidden', 'message' => 'Reactions are switched off.'], actual: $result);
	}//end testAddReactionWhenReactionsAreOffIsForbidden()

	/**
	 * Removing a reaction reports whether one was removed, and refuses before that on a bad emoji.
	 *
	 * @return void
	 */
	public function testRemoveReactionReportsWhatWasRemoved(): void {
		$this->reactions->expects($this->once())->method('removeReaction')->with(self::UUID, 'alice', '👍')->willReturn(true);

		$result  = $this->tools()->removeReaction(args: ['dashboardUuid' => self::UUID, 'emoji' => '👍']);
		$refused = $this->tools()->removeReaction(args: ['dashboardUuid' => self::UUID, 'emoji' => '']);

		$this->assertSame(expected: ['removed' => true], actual: $result);
		$this->assertSame(expected: 'invalid_arguments', actual: $refused['error']);
		$this->assertSame(expected: ['dashboard-reaction.remove-reaction'], actual: $this->asked);
	}//end testRemoveReactionReportsWhatWasRemoved()
}//end class

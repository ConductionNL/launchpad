<?php

/**
 * EmbedTokenAudit unit tests (task 40).
 *
 * @category  Test
 * @package   Unit\Service\Embed
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/embedded-analytics/tasks.md#task-40
 */

declare(strict_types=1);

namespace Unit\Service\Embed;

use OCA\LaunchPad\Service\Embed\EmbedTokenAudit;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A lifecycle step reaches the dispatcher as a critical action.
 */
#[CoversClass(EmbedTokenAudit::class)]
class EmbedTokenAuditTest extends TestCase {

	/**
	 * The message and its parameters are dispatched as one critical action event.
	 *
	 * @return void
	 */
	public function testAStepIsDispatchedAsACriticalAction(): void {
		$seen       = [];
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects($this->once())->method('dispatchTyped')->willReturnCallback(
			function (object $event) use (&$seen): void {
				$seen = [$event::class, $event->getLogMessage(), $event->getParameters()];
			}
		);

		(new EmbedTokenAudit($dispatcher))->record(message: 'token "%s" issued by %s', params: ['WOO', 'admin']);

		$this->assertSame([CriticalActionPerformedEvent::class, 'token "%s" issued by %s', ['WOO', 'admin']], $seen);
	}//end testAStepIsDispatchedAsACriticalAction()
}//end class

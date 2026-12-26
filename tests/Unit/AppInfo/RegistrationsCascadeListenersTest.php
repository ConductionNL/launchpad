<?php

/**
 * Registrations cascade listeners test
 *
 * Pins the group- and dashboard-deletion listener table Registrations
 * registers, so a refactor of the registration loop cannot drop or reorder one.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\AppInfo
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\AppInfo;

use OCA\LaunchPad\AppInfo\Registrations;
use OCA\LaunchPad\Event\DashboardAudienceChangedEvent;
use OCA\LaunchPad\Event\DashboardDeletedEvent;
use OCA\LaunchPad\Listener\DashboardDiscussionListener;
use OCA\LaunchPad\Listener\TreeListener;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * @covers \OCA\LaunchPad\AppInfo\Registrations
 */
class RegistrationsCascadeListenersTest extends TestCase {

	public function testEveryPairIsRegisteredInTableOrder(): void {
		$seen    = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener, int $priority = 0) use (&$seen): void {
				$seen[] = [$event, $listener];
			}
		);

		(new ReflectionClass(Registrations::class))
			->getMethod('registerCascadeListeners')
			->invoke(new Registrations(), $context);

		$this->assertSame(Registrations::cascadeListeners(), $seen);
	}//end testEveryPairIsRegisteredInTableOrder()

	public function testTheTableCarriesTheDocumentedCascade(): void {
		$pairs = Registrations::cascadeListeners();

		$this->assertCount(15, $pairs);
		$this->assertContains([DashboardDeletedEvent::class, TreeListener::class], $pairs);
		$this->assertContains([DashboardDeletedEvent::class, DashboardDiscussionListener::class], $pairs);
		$this->assertContains([DashboardAudienceChangedEvent::class, DashboardDiscussionListener::class], $pairs);
		foreach ($pairs as [$event, $listener]) {
			$this->assertTrue(class_exists($event), $event);
			$this->assertTrue(class_exists($listener), $listener);
		}
	}//end testTheTableCarriesTheDocumentedCascade()

}//end class

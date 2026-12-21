<?php

/**
 * AdminPageStateBuilder test
 *
 * Pins the admin page's own initial-state keys: the tabs the viewer may
 * open, the app version and the tab-pill counts (REQ-ADM-034, REQ-ASET-008).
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

use OCA\LaunchPad\Service\AdminPageStateBuilder;
use OCA\LaunchPad\Service\InitialState\Page;
use OCP\AppFramework\Services\IInitialState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Service\AdminPageStateBuilder::class)]
#[UsesClass(\OCA\LaunchPad\Service\InitialStateBuilder::class)]
class AdminPageStateBuilderTest extends TestCase {

	public function testTheAdminPageReceivesItsTabsVersionAndCounts(): void {
		$sink  = [];
		$state = $this->createMock(originalClassName: IInitialState::class);
		$state->method('provideInitialState')->willReturnCallback(
			static function (string $key, mixed $value) use (&$sink): void {
				$sink[$key] = $value;
			}
		);
		$builder = new AdminPageStateBuilder(initialState: $state, page: Page::ADMIN);

		$this->assertSame(expected: $builder, actual: $builder->setAdminPage(tabs: ['general', 'security'], version: '3.2.1'));
		$this->assertSame(expected: $builder, actual: $builder->setAdminTabCounts(counts: ['security' => 2]));
		$builder->setAllGroups([])
			->setConfiguredGroups([])
			->setWidgets([])
			->setAllowUserDashboards(true)
			->setLinkCreateFileExtensions([])
			->apply();

		$this->assertSame(expected: ['general', 'security'], actual: $sink['adminTabs']);
		$this->assertSame(expected: '3.2.1', actual: $sink['version']);
		$this->assertSame(expected: ['security' => 2], actual: $sink['adminTabCounts']);
	}//end testTheAdminPageReceivesItsTabsVersionAndCounts()
}//end class

<?php

/**
 * DemoSeedDashboardAppearanceTest
 *
 * Unit tests for DemoSeedDashboardAppearance: what a seed definition writes
 * onto a dashboard's look, hierarchies and create action.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Service\DemoSeedDashboardAppearance;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\LaunchPad\Service\DemoSeedDashboardAppearance::class)]
class DemoSeedDashboardAppearanceTest extends TestCase {

	/**
	 * A dashboard with a uuid, as the seed writer holds it.
	 *
	 * @return Dashboard
	 */
	private function dashboard(): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setUuid('11111111-2222-3333-4444-555555555555');
		return $dashboard;
	}//end dashboard()

	/**
	 * A definition without the appearance keys leaves the dashboard alone.
	 *
	 * @return void
	 */
	public function testADefinitionWithoutAppearanceKeysChangesNothing(): void {
		$dashboard = $this->dashboard();
		(new DemoSeedDashboardAppearance())->apply(dashboard: $dashboard, definition: ['key' => 'a']);

		$this->assertNull(actual: $dashboard->getThemeBackgroundColor());
		$this->assertNull(actual: $dashboard->getCustomCss());
	}//end testADefinitionWithoutAppearanceKeysChangesNothing()

	/**
	 * An explicit conversation switch is written as 0 or 1.
	 *
	 * @return void
	 */
	public function testTheConversationSwitchIsWrittenAsAnInteger(): void {
		$dashboard = $this->dashboard();
		(new DemoSeedDashboardAppearance())->apply(
			dashboard: $dashboard,
			definition: ['key' => 'a', 'conversationEnabled' => true]
		);

		$this->assertSame(expected: 1, actual: $dashboard->getConversationEnabled());
	}//end testTheConversationSwitchIsWrittenAsAnInteger()

	/**
	 * A blank custom CSS clears the stored value.
	 *
	 * @return void
	 */
	public function testBlankCustomCssIsStoredAsNull(): void {
		$dashboard = $this->dashboard();
		$dashboard->setCustomCss('.old { color: red; }');
		(new DemoSeedDashboardAppearance())->apply(
			dashboard: $dashboard,
			definition: ['key' => 'a', 'customCss' => '']
		);

		$this->assertNull(actual: $dashboard->getCustomCss());
	}//end testBlankCustomCssIsStoredAsNull()

	/**
	 * A bad background colour is refused with the field named.
	 *
	 * @return void
	 */
	public function testABadBackgroundColourIsRefused(): void {
		$this->expectException(exception: \InvalidArgumentException::class);
		(new DemoSeedDashboardAppearance())->apply(
			dashboard: $this->dashboard(),
			definition: ['key' => 'a', 'themeBackgroundColor' => 'not-a-colour']
		);
	}//end testABadBackgroundColourIsRefused()

	/**
	 * An invalid create action is reported with the seed key.
	 *
	 * @return void
	 */
	public function testAnInvalidCreateActionNamesTheSeedDashboard(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessageMatches(regularExpression: '/^Seed dashboard demo-x: /');
		(new DemoSeedDashboardAppearance())->apply(
			dashboard: $this->dashboard(),
			definition: ['key' => 'demo-x', 'createAction' => 'nonsense']
		);
	}//end testAnInvalidCreateActionNamesTheSeedDashboard()
}//end class

<?php

/**
 * SeededDashboardSettings unit tests (REQ-THM-003, REQ-CWF-011, REQ-DCA-002).
 *
 * @category  Test
 * @package   Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 */


declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Service\SeededDashboardSettings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A seed writes its look, hierarchies and create action only when it names them.
 */
#[CoversClass(SeededDashboardSettings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\LaunchPad\Service\CssDeclarationJudge::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\LaunchPad\Service\CssNestingScanner::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\LaunchPad\Service\CustomCssSanitiser::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\LaunchPad\Service\DashboardCreateAction::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\LaunchPad\Service\DashboardHierarchies::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\LaunchPad\Service\DashboardLook::class)]
class SeededDashboardSettingsTest extends TestCase {

	/**
	 * A dashboard with a uuid, as the seed writer hands it over.
	 *
	 * @return Dashboard
	 */
	private function dashboard(): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setUuid('seed-uuid');

		return $dashboard;
	}//end dashboard()

	/**
	 * The background colour, scoped css and conversation switch are written when named.
	 *
	 * @return void
	 */
	public function testTheLookIsWrittenWhenTheSeedNamesIt(): void {
		$dashboard = $this->dashboard();

		(new SeededDashboardSettings())->apply($dashboard, [
			'key'                  => 'start',
			'themeBackgroundColor' => '#efefef',
			'customCss'            => 'h2 { color: red; }',
			'conversationEnabled'  => true,
		]);

		$this->assertSame('#efefef', $dashboard->getThemeBackgroundColor());
		$this->assertStringContainsString('seed-uuid', (string)$dashboard->getCustomCss());
		$this->assertSame(1, (int)$dashboard->getConversationEnabled());
	}//end testTheLookIsWrittenWhenTheSeedNamesIt()

	/**
	 * A seed without the keys leaves what is stored.
	 *
	 * @return void
	 */
	public function testASeedWithoutTheKeysChangesNothing(): void {
		$dashboard = $this->dashboard();
		$dashboard->setCreateActionArray(['label' => 'Keep', 'href' => '/keep']);

		(new SeededDashboardSettings())->apply($dashboard, ['key' => 'start']);

		$this->assertNull($dashboard->getThemeBackgroundColor());
		$this->assertNull($dashboard->getCustomCss());
		$this->assertSame(['label' => 'Keep', 'href' => '/keep'], $dashboard->getCreateActionArray());
	}//end testASeedWithoutTheKeysChangesNothing()

	/**
	 * A null create action clears the stored one.
	 *
	 * @return void
	 */
	public function testANullCreateActionClearsTheStoredOne(): void {
		$dashboard = $this->dashboard();
		$dashboard->setCreateActionArray(['label' => 'Old', 'href' => '/old']);

		(new SeededDashboardSettings())->apply($dashboard, ['key' => 'start', 'createAction' => null]);

		$this->assertNull($dashboard->getCreateActionArray());
	}//end testANullCreateActionClearsTheStoredOne()

	/**
	 * Hierarchies that are not a list are refused, naming the seed.
	 *
	 * @return void
	 */
	public function testInvalidHierarchiesAreRefusedNamingTheSeed(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Seed dashboard start: hierarchies must be a list');

		(new SeededDashboardSettings())->apply($this->dashboard(), ['key' => 'start', 'hierarchies' => ['dimension' => 'x']]);
	}//end testInvalidHierarchiesAreRefusedNamingTheSeed()

	/**
	 * A create action that is not an object is refused, naming the seed.
	 *
	 * @return void
	 */
	public function testAnInvalidCreateActionIsRefusedNamingTheSeed(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Seed dashboard start: createAction must be an object');

		(new SeededDashboardSettings())->apply($this->dashboard(), ['key' => 'start', 'createAction' => 'nope']);
	}//end testAnInvalidCreateActionIsRefusedNamingTheSeed()
}//end class

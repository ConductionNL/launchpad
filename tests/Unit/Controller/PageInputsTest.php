<?php

/**
 * PageInputsTest
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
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

namespace OCA\LaunchPad\Tests\Unit\Controller;

use OCA\LaunchPad\Controller\PageInputs;
use OCA\LaunchPad\Db\Dashboard;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PageInputs::class)]
final class PageInputsTest extends TestCase {

	private function dashboard(string $uuid, string $name): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setUuid($uuid);
		$dashboard->setName($name);

		return $dashboard;
	}

	public function testDescriptorsSplitByUserAndKeepTheSourceOnTheRest(): void {
		$visible = [
			['dashboard' => $this->dashboard('u-1', 'Mine'), 'source' => Dashboard::SOURCE_USER],
			['dashboard' => $this->dashboard('g-2', 'Team'), 'source' => Dashboard::SOURCE_GROUP],
			['dashboard' => $this->dashboard('s-3', 'Shared'), 'source' => Dashboard::SOURCE_SHARED],
		];

		$this->assertSame([
			'group' => [
				['id' => 'g-2', 'name' => 'Team', 'icon' => '', 'source' => Dashboard::SOURCE_GROUP],
				['id' => 's-3', 'name' => 'Shared', 'icon' => '', 'source' => Dashboard::SOURCE_SHARED],
			],
			'user' => [
				['id' => 'u-1', 'name' => 'Mine', 'icon' => ''],
			],
		], PageInputs::splitDescriptors($visible));
	}

	public function testNoVisibleDashboardsGivesTwoEmptyLists(): void {
		$this->assertSame(['group' => [], 'user' => []], PageInputs::splitDescriptors([]));
	}

	public function testTheTimezoneComesFromTheUsersCoreSetting(): void {
		$config = $this->createMock(IConfig::class);
		$config->expects($this->once())->method('getUserValue')
			->with('alice', 'core', 'timezone', '')
			->willReturn('Europe/Amsterdam');

		$this->assertSame('Europe/Amsterdam', PageInputs::userTimezone($config, 'alice'));
	}

	public function testWithoutAUserOrConfigTheTimezoneIsEmpty(): void {
		$config = $this->createMock(IConfig::class);
		$config->expects($this->never())->method('getUserValue');

		$this->assertSame('', PageInputs::userTimezone($config, ''));
		$this->assertSame('', PageInputs::userTimezone(null, 'alice'));
	}
}

<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Tests\Unit\Controller;

use OCA\LaunchPad\Controller\VisibleDashboards;
use OCA\LaunchPad\Db\Dashboard;
use PHPUnit\Framework\TestCase;

/**
 * The visible list is read again only when it misses the opened dashboard.
 *
 * @spec openspec/specs/admin-templates/spec.md#requirement-req-tmpl-019-a-member-is-shown-their-template-on-the-first-visit
 */
final class VisibleDashboardsTest extends TestCase {

	/**
	 * A dashboard entry with the given uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return array{dashboard: Dashboard, source: string}
	 */
	private static function entry(string $uuid): array {
		$dashboard = new Dashboard();
		$dashboard->setUuid($uuid);
		return ['dashboard' => $dashboard, 'source' => Dashboard::SOURCE_USER];
	}//end entry()

	/**
	 * A list that holds the opened dashboard, or nothing opened, is kept.
	 *
	 * @return void
	 */
	public function testAListThatHoldsTheOpenedDashboardIsKept(): void {
		$visible = [self::entry(uuid: 'a'), self::entry(uuid: 'b')];
		$read = function (): array {
			$this->fail(message: 'read again');
		};

		$this->assertSame(expected: $visible, actual: VisibleDashboards::holding(visible: $visible, active: self::entry(uuid: 'b'), read: $read));
		$this->assertSame(expected: $visible, actual: VisibleDashboards::holding(visible: $visible, active: null, read: $read));
	}//end testAListThatHoldsTheOpenedDashboardIsKept()

	/**
	 * A list read before the opened dashboard existed is read again.
	 *
	 * @return void
	 */
	public function testAListWithoutTheOpenedDashboardIsReadAgain(): void {
		$again = [self::entry(uuid: 'copy')];

		$this->assertSame(
			expected: $again,
			actual: VisibleDashboards::holding(visible: [self::entry(uuid: 'a')], active: self::entry(uuid: 'copy'), read: static fn (): array => $again)
		);
	}//end testAListWithoutTheOpenedDashboardIsReadAgain()
}//end class

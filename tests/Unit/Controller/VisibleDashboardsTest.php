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
	/**
	 * A `dashboards/<id or uuid>` address gives the id of the visible dashboard it names.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/deep-link-address-in-first-load/tasks.md#task-1
	 */
	public function testADashboardAddressNamesAVisibleDashboard(): void {
		$entry = self::entry(uuid: 'uuid-8');
		$entry['dashboard']->setId(8);
		$read = function (): array {
			$this->fail(message: 'read again');
		};

		$this->assertSame(expected: 8, actual: VisibleDashboards::addressed(deepLink: 'dashboards/uuid-8', visible: [$entry], read: $read));
		$this->assertSame(expected: 8, actual: VisibleDashboards::addressed(deepLink: 'dashboards/8', visible: [$entry], read: $read));
		$this->assertNull(actual: VisibleDashboards::addressed(deepLink: 'dashboards/uuid-9', visible: [$entry], read: $read));
	}//end testADashboardAddressNamesAVisibleDashboard()

	/**
	 * Other paths are not addresses and never read the list.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/deep-link-address-in-first-load/tasks.md#task-1
	 */
	public function testOtherPathsAreNotAddresses(): void {
		$read = function (): array {
			$this->fail(message: 'read');
		};

		$this->assertNull(actual: VisibleDashboards::addressed(deepLink: 'team/ops', visible: null, read: $read));
		$this->assertNull(actual: VisibleDashboards::addressed(deepLink: 'dashboards/uuid-8/x', visible: null, read: $read));
		$this->assertNull(actual: VisibleDashboards::addressed(deepLink: 'dashboards', visible: null, read: $read));
	}//end testOtherPathsAreNotAddresses()

	/**
	 * Without a list given, an address reads the visible dashboards once.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/deep-link-address-in-first-load/tasks.md#task-1
	 */
	public function testAnAddressReadsTheListWhenNoneIsGiven(): void {
		$entry = self::entry(uuid: 'uuid-8');
		$entry['dashboard']->setId(8);
		$reads = 0;
		$read = function () use ($entry, &$reads): array {
			$reads++;
			return [$entry];
		};

		$this->assertSame(expected: 8, actual: VisibleDashboards::addressed(deepLink: 'dashboards/uuid-8', visible: null, read: $read));
		$this->assertSame(expected: 1, actual: $reads);
	}//end testAnAddressReadsTheListWhenNoneIsGiven()

	/**
	 * A visible dashboard with the given name.
	 *
	 * @param string $uuid   The uuid.
	 * @param string $name   The name.
	 * @param string $source The source of the entry.
	 *
	 * @return array{dashboard: Dashboard, source: string}
	 */
	private static function named(string $uuid, string $name, string $source): array {
		$entry = self::entry(uuid: $uuid);
		$entry['dashboard']->setName($name);
		$entry['source'] = $source;
		return $entry;
	}//end named()

	/**
	 * The descriptors split the user's own dashboards from the group and shared ones, and a user entry drops its source.
	 *
	 * @return void
	 */
	public function testDescriptorsSplitUserFromGroupDashboards(): void {
		$visible = [
			self::named(uuid: 'u-1', name: 'Mine', source: Dashboard::SOURCE_USER),
			self::named(uuid: 'g-2', name: 'Team', source: Dashboard::SOURCE_GROUP),
			self::named(uuid: 's-3', name: 'Shared', source: Dashboard::SOURCE_SHARED),
		];

		$this->assertSame(
			expected: [
				'group' => [
					['id' => 'g-2', 'name' => 'Team', 'icon' => '', 'source' => Dashboard::SOURCE_GROUP],
					['id' => 's-3', 'name' => 'Shared', 'icon' => '', 'source' => Dashboard::SOURCE_SHARED],
				],
				'user' => [
					['id' => 'u-1', 'name' => 'Mine', 'icon' => ''],
				],
			],
			actual: VisibleDashboards::descriptors(visible: $visible)
		);
	}//end testDescriptorsSplitUserFromGroupDashboards()

	/**
	 * Nothing visible gives two empty lists.
	 *
	 * @return void
	 */
	public function testNoVisibleDashboardsGiveEmptyDescriptorLists(): void {
		$this->assertSame(expected: ['group' => [], 'user' => []], actual: VisibleDashboards::descriptors(visible: []));
	}//end testNoVisibleDashboardsGiveEmptyDescriptorLists()
}//end class

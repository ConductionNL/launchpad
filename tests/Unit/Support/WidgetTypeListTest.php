<?php

/**
 * WidgetTypeList test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Support
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Support;

use OCA\LaunchPad\Support\WidgetTypeList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The shipped list reads, a broken one is loud.
 */
#[CoversClass(\OCA\LaunchPad\Support\WidgetTypeList::class)]
class WidgetTypeListTest extends TestCase {

	/**
	 * The shipped list holds LaunchPad's own types and nothing blank.
	 *
	 * @return void
	 */
	public function testTheShippedListReads(): void {
		$types = (new WidgetTypeList())->types();

		$this->assertContains(needle: 'text', haystack: $types);
		$this->assertContains(needle: 'calendar', haystack: $types);
		$this->assertNotContains(needle: '', haystack: $types);
		$this->assertSame(expected: array_values(array: array_unique(array: $types)), actual: $types);
	}//end testTheShippedListReads()

	/**
	 * The default rule allows the two Nextcloud widgets it always did, then every type.
	 *
	 * @return void
	 */
	public function testTheDefaultRuleAddsTheTypesToTheDashboardWidgets(): void {
		$list    = new WidgetTypeList();
		$allowed = $list->defaultRuleWidgets();

		$this->assertSame(expected: ['activity', 'recommendations'], actual: array_slice(array: $allowed, offset: 0, length: 2));
		$this->assertSame(expected: $list->types(), actual: array_slice(array: $allowed, offset: 2));
	}//end testTheDefaultRuleAddsTheTypesToTheDashboardWidgets()

	/**
	 * Non-string and empty entries are dropped, duplicates collapse.
	 *
	 * @return void
	 */
	public function testEntriesAreCleaned(): void {
		$path = tempnam(directory: sys_get_temp_dir(), prefix: 'wtl');
		file_put_contents(filename: $path, data: json_encode(value: ['types' => ['clock', '', 7, 'clock', 'text']]));

		try {
			$this->assertSame(expected: ['clock', 'text'], actual: (new WidgetTypeList(path: $path))->types());
		} finally {
			unlink(filename: $path);
		}
	}//end testEntriesAreCleaned()

	/**
	 * A missing or malformed list throws instead of answering with nothing.
	 *
	 * @return void
	 */
	public function testABrokenListThrows(): void {
		$path = tempnam(directory: sys_get_temp_dir(), prefix: 'wtl');
		file_put_contents(filename: $path, data: '{"kinds": []}');

		try {
			(new WidgetTypeList(path: $path))->types();
			$this->fail(message: 'a malformed list must throw');
		} catch (RuntimeException) {
			$this->addToAssertionCount(count: 1);
		} finally {
			unlink(filename: $path);
		}

		$this->expectException(exception: RuntimeException::class);
		(new WidgetTypeList(path: $path . '-missing'))->types();
	}//end testABrokenListThrows()
	/**
	 * The last shipped own-type list is the current one, so the repair steps
	 * recognise a rule this version seeds once a later one adds a type.
	 *
	 * @return void
	 */
	public function testTheLastShippedListIsTheCurrentList(): void {
		$list    = new WidgetTypeList();
		$shipped = $list->shippedLists();
		$last    = end($shipped);
		$current = $list->types();
		sort($last);
		sort($current);

		$this->assertGreaterThan(expected: 1, actual: count($shipped));
		$this->assertSame(
			expected: $current,
			actual: $last,
			message: 'Append the new list of lib/widget-types.json to lib/widget-types-shipped.json'
		);
	}//end testTheLastShippedListIsTheCurrentList()

	/**
	 * A rule holding its Nextcloud widgets plus nothing, an older shipped
	 * own-type list (with or without the Tabs grant) or the current list is
	 * untouched; a removed own type, an extra widget or another denial is an
	 * administrator's edit.
	 *
	 * @return void
	 */
	public function testAnUntouchedShippedRuleIsTold(): void {
		$list   = new WidgetTypeList();
		$oldest = $list->shippedLists()[0];
		$base   = ['activity', 'recommendations', 'notes', 'calendar', 'user_status'];
		$denied = ['system_monitor'];

		$untouched = fn (array $allowed, array $d=['system_monitor']): bool => $list->isUntouchedShippedRule(
			allowed: $allowed,
			denied: $d,
			shippedAllowed: $base,
			shippedDenied: $denied
		);

		$this->assertTrue(condition: $untouched(array_reverse($base)));
		$this->assertTrue(condition: $untouched(array_merge($oldest, $base)));
		$this->assertTrue(condition: $untouched($list->withOwnTypes(widgetIds: $base)));
		$this->assertContains(needle: 'container', haystack: $oldest);
		$this->assertNotContains(needle: 'tabs', haystack: $oldest);
		$this->assertTrue(condition: $untouched(array_merge($base, $oldest, ['tabs'])));

		$this->assertFalse(condition: $untouched(array_merge($base, array_diff($oldest, ['clock']))));
		$this->assertFalse(condition: $untouched(array_merge($base, $oldest, ['system_monitor'])));
		$this->assertFalse(condition: $untouched(array_merge($base, ['text'])));
		$this->assertFalse(condition: $untouched(array_merge($base, $oldest), []));
	}//end testAnUntouchedShippedRuleIsTold()

	/**
	 * A missing or malformed history throws instead of widening anything.
	 *
	 * @return void
	 */
	public function testABrokenHistoryThrows(): void {
		$path = tempnam(directory: sys_get_temp_dir(), prefix: 'wtl');
		file_put_contents(filename: $path, data: '{"lists": ["text"]}');

		try {
			(new WidgetTypeList(shippedPath: $path))->shippedLists();
			$this->fail(message: 'a malformed history must throw');
		} catch (RuntimeException) {
			$this->addToAssertionCount(count: 1);
		} finally {
			unlink(filename: $path);
		}

		$this->expectException(exception: RuntimeException::class);
		(new WidgetTypeList(shippedPath: $path . '-missing'))->isUntouchedShippedRule(allowed: [], denied: [], shippedAllowed: [], shippedDenied: []);
	}//end testABrokenHistoryThrows()
}//end class

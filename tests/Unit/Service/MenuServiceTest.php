<?php

/**
 * MenuService Test
 *
 * Covers REQ-MENU-002 — the server-side validator that gates `menu`
 * widget placements on the 3-level nesting cap and the closed enums for
 * `style`, `orientation`, and `activeItemHighlight`.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Service\MenuService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for {@see MenuService}.
 */
class MenuServiceTest extends TestCase {
	/**
	 * Three-level nesting passes silently (top + 2 child levels).
	 *
	 * @return void
	 */
	public function testThreeLevelNestingIsValid(): void {
		$svc = new MenuService();
		$items = [
			[
				'label' => 'L1',
				'children' => [
					[
						'label' => 'L2',
						'children' => [
							['label' => 'L3'],
						],
					],
				],
			],
		];

		$svc->validateMenuItems(items: $items);
		$this->assertTrue(true);
	}//end testThreeLevelNestingIsValid()

	/**
	 * Four-level nesting rejected with the exact error message.
	 *
	 * @return void
	 */
	public function testFourLevelNestingIsRejected(): void {
		$svc = new MenuService();
		$items = [
			[
				'label' => 'L1',
				'children' => [
					[
						'label' => 'L2',
						'children' => [
							[
								'label' => 'L3',
								'children' => [
									['label' => 'L4'],
								],
							],
						],
					],
				],
			],
		];

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Menu items can nest at most 3 levels deep');
		$svc->validateMenuItems(items: $items);
	}//end testFourLevelNestingIsRejected()

	/**
	 * Empty items array is trivially valid.
	 *
	 * @return void
	 */
	public function testEmptyItemsArrayIsValid(): void {
		$svc = new MenuService();
		$svc->validateMenuItems(items: []);
		$this->assertTrue(true);
	}//end testEmptyItemsArrayIsValid()

	/**
	 * `style` outside the closed enum rejected.
	 *
	 * @return void
	 */
	public function testInvalidStyleRejected(): void {
		$svc = new MenuService();
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Menu style must be one of: dropdown, megamenu, tree');
		$svc->validateMenuConfig(content: ['style' => 'carousel']);
	}//end testInvalidStyleRejected()

	/**
	 * `orientation` outside the closed enum rejected.
	 *
	 * @return void
	 */
	public function testInvalidOrientationRejected(): void {
		$svc = new MenuService();
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Menu orientation must be one of: horizontal, vertical');
		$svc->validateMenuConfig(content: ['orientation' => 'diagonal']);
	}//end testInvalidOrientationRejected()

	/**
	 * `activeItemHighlight` outside the closed enum rejected.
	 *
	 * @return void
	 */
	public function testInvalidHighlightRejected(): void {
		$svc = new MenuService();
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage(
			'Menu activeItemHighlight must be one of: background, underline, left-bar, none'
		);
		$svc->validateMenuConfig(content: ['activeItemHighlight' => 'glow']);
	}//end testInvalidHighlightRejected()

	/**
	 * All three enum values valid for the canonical defaults.
	 *
	 * @return void
	 */
	public function testCanonicalDefaultsAreValid(): void {
		$svc = new MenuService();
		$svc->validateMenuConfig(
			content: [
				'style' => 'dropdown',
				'orientation' => 'horizontal',
				'activeItemHighlight' => 'underline',
			]
		);
		$this->assertTrue(true);
	}//end testCanonicalDefaultsAreValid()

	/**
	 * Non-array item rejected as malformed.
	 *
	 * @return void
	 */
	public function testMalformedItemRejected(): void {
		$svc = new MenuService();
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Menu item must be an object');
		$svc->validateMenuItems(items: ['not-an-array']);
	}//end testMalformedItemRejected()
	/**
	 * The item fields of the board's shape pass at depth 3, with a title
	 * (REQ-MENU-001, menu-widget task 1).
	 *
	 * @return void
	 */
	public function testBoardItemFieldsAreValid(): void {
		$svc = new MenuService();
		$svc->validateMenuConfig(content: ['title' => 'Organisation menu', 'style' => 'tree']);
		$svc->validateMenuItems(
			items: [
				[
					'id' => 'a', 'label' => 'A', 'openInNewTab' => false, 'groupVisibility' => null,
					'children' => [
						[
							'id' => 'b', 'label' => 'B', 'groupVisibility' => ['kcc'],
							'children' => [['id' => 'c', 'label' => 'C', 'url' => 'https://example.com', 'openInNewTab' => true, 'groupVisibility' => []]],
						],
					],
				],
				['label' => 'Old item without the new fields'],
			]
		);
		$this->assertTrue(condition: true);
	}//end testBoardItemFieldsAreValid()

	/**
	 * Each wrong item field type is refused with its own message.
	 *
	 * @return array<string, array{0: array, 1: string}> Item and expected message.
	 */
	public static function badItems(): array {
		return [
			'empty id'           => [['id' => ' '], 'Menu item id must be a non-empty string'],
			'numeric id'         => [['id' => 5], 'Menu item id must be a non-empty string'],
			'openInNewTab text'  => [['openInNewTab' => 'yes'], 'Menu item openInNewTab must be true or false'],
			'groups as a string' => [['groupVisibility' => 'kcc'], 'Menu item groupVisibility must be null or a list of group ids'],
			'groups as a map'    => [['groupVisibility' => ['a' => 'kcc']], 'Menu item groupVisibility must be null or a list of group ids'],
			'empty group id'     => [['groupVisibility' => ['']], 'Menu item groupVisibility must be null or a list of group ids'],
		];
	}//end badItems()

	/**
	 * A wrong item field type is refused, also on a nested item.
	 *
	 * @param array  $item    The bad item.
	 * @param string $message The expected message.
	 *
	 * @return void
	 */
	#[DataProvider('badItems')]
	public function testBadItemFieldsAreRejected(array $item, string $message): void {
		$svc = new MenuService();
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: $message);
		$svc->validateMenuItems(items: [['label' => 'Parent', 'children' => [['label' => 'Child'] + $item]]]);
	}//end testBadItemFieldsAreRejected()

	/**
	 * A title that is not a string is refused.
	 *
	 * @return void
	 */
	public function testNonStringTitleRejected(): void {
		$svc = new MenuService();
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Menu title must be a string');
		$svc->validateMenuConfig(content: ['title' => ['nl' => 'Menu']]);
	}//end testNonStringTitleRejected()
}//end class

<?php

/**
 * Unit tests for MenuItemFilter, the server-side group filter of the menu
 * widget's items (REQ-MENU-012), and its hook in
 * ConditionalService::visiblePlacements().
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\ConditionalRuleMapper;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\ConditionalService;
use OCA\LaunchPad\Service\MenuItemFilter;
use OCA\LaunchPad\Service\RuleEvaluatorService;
use OCA\LaunchPad\Service\VisibilityChecker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Which menu items a reader, a visitor and an editor get.
 */
#[CoversClass(\OCA\LaunchPad\Service\MenuItemFilter::class)]
#[CoversClass(\OCA\LaunchPad\Service\ConditionalService::class)]
#[UsesClass(\OCA\LaunchPad\Service\VisibilityChecker::class)]
#[UsesClass(\OCA\LaunchPad\Service\RuleEvaluatorService::class)]
class MenuItemFilterTest extends TestCase {

	/**
	 * The filter under test: sanne is in KCC, piet in no group, gone has no account any more.
	 *
	 * @var MenuItemFilter
	 */
	private MenuItemFilter $filter;

	/**
	 * Set up the user and group doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$templates = $this->createMock(originalClassName: AdminTemplateService::class);
		$templates->method('getUserGroupIdsFor')->willReturnMap(valueMap: [['sanne', ['kcc']], ['piet', []], ['gone', []]]);

		$this->filter = new MenuItemFilter(templates: $templates);
	}//end setUp()

	/**
	 * The menu of the spec scenario: Werkinstructies for Dienstverlening and
	 * KCC with Klantcontact (KCC) and Woo-verzoeken (Team informatie), and a
	 * public Home link.
	 *
	 * @return array<int, array<string, mixed>> The item tree.
	 */
	private static function menu(): array {
		return [
			['id' => 'home', 'label' => 'Home', 'url' => '/home', 'groupVisibility' => null],
			[
				'id'              => 'werk',
				'label'           => 'Werkinstructies',
				'groupVisibility' => ['dienstverlening', 'kcc'],
				'children'        => [
					['id' => 'kc', 'label' => 'Klantcontact', 'url' => '/kc', 'groupVisibility' => ['kcc']],
					['id' => 'woo', 'label' => 'Woo-verzoeken', 'url' => '/woo', 'groupVisibility' => ['team-informatie']],
				],
			],
		];
	}//end menu()

	/**
	 * Sanne in KCC gets Werkinstructies with Klantcontact, without Woo-verzoeken.
	 *
	 * @return void
	 */
	public function testSanneSeesHerItems(): void {
		$items = $this->filter->forUser(items: self::menu(), userId: 'sanne');

		$this->assertSame(expected: ['home', 'werk'], actual: array_column(array: $items, column_key: 'id'));
		$this->assertSame(expected: ['kc'], actual: array_column(array: $items[1]['children'], column_key: 'id'));
		$this->assertStringNotContainsString(needle: 'Woo-verzoeken', haystack: (string) json_encode(value: $items));
	}//end testSanneSeesHerItems()

	/**
	 * A visitor without an account keeps only the items for everyone.
	 *
	 * @return void
	 */
	public function testAVisitorGetsOnlyPublicItems(): void {
		$this->assertSame(expected: ['home'], actual: array_column(array: $this->filter->forUser(items: self::menu(), userId: ''), column_key: 'id'));
		$this->assertSame(expected: ['home'], actual: array_column(array: $this->filter->forUser(items: self::menu(), userId: 'gone'), column_key: 'id'));
	}//end testAVisitorGetsOnlyPublicItems()

	/**
	 * A reader in no listed group loses the restricted branch with its children.
	 *
	 * @return void
	 */
	public function testARestrictedItemGoesWithItsChildren(): void {
		$this->assertSame(expected: ['home'], actual: array_column(array: $this->filter->forUser(items: self::menu(), userId: 'piet'), column_key: 'id'));
	}//end testARestrictedItemGoesWithItsChildren()

	/**
	 * A heading whose children were all dropped is dropped; a link with
	 * dropped children stays, and so does a heading that never had children.
	 *
	 * @return void
	 */
	public function testAnEmptiedHeadingIsDropped(): void {
		$items = [
			['id' => 'h', 'label' => 'Heading', 'children' => [['id' => 'x', 'label' => 'X', 'url' => '/x', 'groupVisibility' => ['other']]]],
			['id' => 'l', 'label' => 'Link', 'url' => '/l', 'children' => [['id' => 'y', 'label' => 'Y', 'url' => '/y', 'groupVisibility' => ['other']]]],
			['id' => 'e', 'label' => 'Empty heading'],
		];

		$kept = MenuItemFilter::filterItems(items: $items, groupIds: ['kcc']);

		$this->assertSame(expected: ['l', 'e'], actual: array_column(array: $kept, column_key: 'id'));
		$this->assertSame(expected: [], actual: $kept[0]['children']);
	}//end testAnEmptiedHeadingIsDropped()

	/**
	 * An empty group list means everyone, like null.
	 *
	 * @return void
	 */
	public function testAnEmptyGroupListMeansEveryone(): void {
		$items = [['id' => 'a', 'label' => 'A', 'url' => '/a', 'groupVisibility' => []]];

		$this->assertSame(expected: $items, actual: MenuItemFilter::filterItems(items: $items, groupIds: null));
		$this->assertFalse(condition: MenuItemFilter::hasGroupItems(items: $items));
		$this->assertTrue(condition: MenuItemFilter::hasGroupItems(items: self::menu()));
		$this->assertFalse(condition: MenuItemFilter::hasGroupItems(items: ['loose text', 42]));
		$this->assertTrue(condition: MenuItemFilter::hasGroupItems(items: ['loose text', ['id' => 'b', 'groupVisibility' => ['x']]]));
	}//end testAnEmptyGroupListMeansEveryone()

	/**
	 * Placements: only menu widgets are touched, a menu inside a container
	 * and inside a tab is filtered too, and the widget learns that the full
	 * tree had group items.
	 *
	 * @return void
	 */
	public function testPlacementsFilterMenusAtEveryLevel(): void {
		$menu       = ['widgetId' => 'menu', 'content' => ['title' => 'Menu', 'items' => self::menu()]];
		$placements = [
			['id' => 1, 'widgetId' => 'text', 'content' => ['items' => [['groupVisibility' => ['x']]]]],
			['id' => 2] + $menu,
			['id' => 3, 'widgetId' => 'container', 'content' => ['placements' => [$menu], 'tabs' => [['placements' => [$menu]]]]],
			['id' => 4, 'widgetId' => 'menu', 'content' => null],
		];

		$out = $this->filter->filterPlacements(placements: $placements, userId: '');

		$this->assertSame(expected: $placements[0], actual: $out[0]);
		$this->assertSame(expected: ['home'], actual: array_column(array: $out[1]['content']['items'], column_key: 'id'));
		$this->assertTrue(condition: $out[1]['content']['hasGroupItems']);
		$this->assertSame(expected: ['home'], actual: array_column(array: $out[2]['content']['placements'][0]['content']['items'], column_key: 'id'));
		$inTab = $out[2]['content']['tabs'][0]['placements'][0]['content']['items'];
		$this->assertSame(expected: ['home'], actual: array_column(array: $inTab, column_key: 'id'));
		$this->assertSame(expected: $placements[3], actual: $out[3]);
	}//end testPlacementsFilterMenusAtEveryLevel()

	/**
	 * The render hook: a viewer gets the filtered tree, an editor the whole tree.
	 *
	 * @return void
	 */
	public function testTheRenderPayloadFiltersForViewersOnly(): void {
		$rules = $this->createMock(originalClassName: ConditionalRuleMapper::class);
		$rules->method('findByPlacementIds')->willReturn([]);
		$evaluator = $this->createMock(originalClassName: RuleEvaluatorService::class);
		$service   = new ConditionalService(
			ruleMapper: $rules,
			ruleEvaluator: $evaluator,
			visibilityChecker: new VisibilityChecker(ruleEvaluator: $evaluator, menuFilter: $this->filter),
			placementMapper: $this->createMock(originalClassName: WidgetPlacementMapper::class),
			dashboardMapper: $this->createMock(originalClassName: DashboardMapper::class),
		);
		$placements = [['id' => 7, 'widgetId' => 'menu', 'content' => ['items' => self::menu()]]];

		$viewer = $service->visiblePlacements(placements: $placements, userId: 'sanne', canEdit: false);
		$editor = $service->visiblePlacements(placements: $placements, userId: 'sanne', canEdit: true);

		$this->assertSame(expected: ['kc'], actual: array_column(array: $viewer[0]['content']['items'][1]['children'], column_key: 'id'));
		$this->assertSame(expected: self::menu(), actual: $editor[0]['content']['items']);
	}//end testTheRenderPayloadFiltersForViewersOnly()
}//end class

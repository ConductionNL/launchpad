<?php

/**
 * OrgMenuMigration
 *
 * Turns each non-empty organisation menu tree into a Menu widget on a
 * dashboard, without losing anything (REQ-MENU-013). Run once on upgrade
 * and by `occ launchpad:migrate-org-menu`.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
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

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Controller\OrgNavigationSources;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Migrates the organisation menu into Menu widgets.
 *
 * Per non-empty `org-navigation/{lang}.json` one Menu widget: the tree
 * copied one to one, style `tree` for a left or right rail (and a hidden
 * one), `dropdown` for top, titled "Organisation menu" in that language
 * with the language name appended when two trees are migrated. Each file is
 * then kept as `{lang}.migrated.json`, and the dashboard and placements are
 * written to the app config key `org_navigation_migrated` and logged. A run
 * with no tree left does nothing and reports where the menu went.
 *
 * @spec openspec/specs/menu-widget/spec.md#requirement-req-menu-013-the-organisation-menu-becomes-a-menu-widget
 */
class OrgMenuMigration {
	/**
	 * App config key that records the migration.
	 *
	 * @var string
	 */
	public const CONFIG_KEY = 'org_navigation_migrated';

	/**
	 * The widget title per language.
	 *
	 * @var array<string, string>
	 */
	public const TITLES = ['nl' => 'Organisatiemenu', 'en' => 'Organisation menu'];

	/**
	 * The language name, in that language, appended when two trees migrate.
	 *
	 * @var array<string, string>
	 */
	public const LANGUAGE_NAMES = ['nl' => 'Nederlands', 'en' => 'English'];

	/**
	 * Constructor
	 *
	 * @param OrgNavigationSources $sources   The organisation menu trees and rail position.
	 * @param OrgMenuPlacer        $placer    Finds the dashboard and places the widget.
	 * @param IAppConfig           $appConfig Records the migration.
	 * @param LoggerInterface      $logger    Logs the outcome.
	 */
	public function __construct(
		private readonly OrgNavigationSources $sources,
		private readonly OrgMenuPlacer $placer,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Run the migration.
	 *
	 * @return array{migrated: bool, dashboardUuid: string, placementIds: int[]} What happened: `migrated` false
	 *         when there was nothing to move, with the dashboard of an earlier run ('' when there was none).
	 *
	 * @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-5
	 */
	public function run(): array {
		$trees = $this->nonEmptyTrees();
		if ($trees === []) {
			return ['migrated' => false] + $this->recorded();
		}

		$position  = $this->sources->position();
		$dashboard = $this->placer->target(position: $position);
		$ids       = [];
		// Placed last language first: each new widget takes the top and moves the earlier one down,
		// so the first language ends on top.
		foreach (array_reverse($trees, true) as $language => $tree) {
			$content = self::widgetContent(tree: $tree, language: $language, position: $position, named: count($trees) > 1);
			array_unshift($ids, (int) $this->placer->place(dashboard: $dashboard, content: $content, position: $position)->getId());
			$this->sources->service->archiveTree(language: $language);
		}

		$record = ['dashboardUuid' => (string) $dashboard->getUuid(), 'placementIds' => $ids];
		$this->appConfig->setValueString(app: 'launchpad', key: self::CONFIG_KEY, value: (string) json_encode(value: $record));
		$this->logger->info(
			message: 'The organisation menu became {count} Menu widget(s) on dashboard {uuid} (placements {ids}).',
			context: ['count' => count($ids), 'uuid' => $record['dashboardUuid'], 'ids' => implode(separator: ',', array: $ids)]
		);

		return ['migrated' => true] + $record;
	}//end run()

	/**
	 * The content of the Menu widget for one language's tree.
	 *
	 * @param array<int, mixed> $tree     The organisation menu tree.
	 * @param string            $language The tree's language.
	 * @param string            $position The former rail position.
	 * @param bool              $named    Whether to append the language name to the title.
	 *
	 * @return array<string, mixed> The widget content.
	 *
	 * @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-5
	 */
	public static function widgetContent(array $tree, string $language, string $position, bool $named): array {
		$title = (self::TITLES[$language] ?? self::TITLES['en']);
		if ($named === true) {
			$title .= ' (' . (self::LANGUAGE_NAMES[$language] ?? $language) . ')';
		}

		$style = 'tree';
		if ($position === 'top') {
			$style = 'dropdown';
		}

		return [
			'title'               => $title,
			'items'               => array_values($tree),
			'style'               => $style,
			'showIcons'           => true,
			'expandedByDefault'   => true,
			'activeItemHighlight' => 'background',
		];
	}//end widgetContent()

	/**
	 * The non-empty trees, keyed by language, in the supported order.
	 *
	 * @return array<string, array<int, mixed>> The trees.
	 */
	private function nonEmptyTrees(): array {
		$trees = [];
		foreach (OrgNavigationService::SUPPORTED_LANGUAGES as $language) {
			$tree = $this->sources->service->getTree(language: $language);
			if ($tree !== []) {
				$trees[$language] = $tree;
			}
		}

		return $trees;
	}//end nonEmptyTrees()

	/**
	 * What an earlier run recorded.
	 *
	 * @return array{dashboardUuid: string, placementIds: int[]} The recorded dashboard and placements.
	 *
	 * @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-6
	 */
	public function recorded(): array {
		$decoded = json_decode(json: $this->appConfig->getValueString(app: 'launchpad', key: self::CONFIG_KEY, default: ''), associative: true);
		if (is_array($decoded) === false) {
			return ['dashboardUuid' => '', 'placementIds' => []];
		}

		return [
			'dashboardUuid' => (string) ($decoded['dashboardUuid'] ?? ''),
			'placementIds'  => array_map(callback: 'intval', array: (array) ($decoded['placementIds'] ?? [])),
		];
	}//end recorded()
}//end class

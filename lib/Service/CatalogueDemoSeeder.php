<?php

/**
 * CatalogueDemoSeeder
 *
 * Gives an empty app catalogue the demo entries a municipality would
 * recognise.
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

/**
 * Seeds the demo entries of the app catalogue (design, "Seed data").
 *
 * @spec openspec/changes/archive/2026-11-19-launcher-app-catalogue/tasks.md#task-9
 */
class CatalogueDemoSeeder {
	/**
	 * The entries a demo install starts with (design, "Seed data").
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public const ENTRIES = [
		[
			'name' => 'Zaaksysteem',
			'description' => 'Cases and permits.',
			'icon' => 'icon-category-organization',
			'linkType' => 'url',
			'linkValue' => 'https://zaken.example.nl',
		],
		[
			'name' => 'Personeelsportaal',
			'description' => 'Leave, payslips and personal details.',
			'icon' => 'icon-user',
			'linkType' => 'url',
			'linkValue' => 'https://hr.example.nl',
		],
		[
			'name' => 'Bestanden',
			'description' => 'Your files and shared folders.',
			'icon' => 'icon-files-dark',
			'linkType' => 'app',
			'linkValue' => 'files',
		],
		[
			'name' => 'Agenda',
			'description' => 'Your calendar and meetings.',
			'icon' => 'icon-calendar-dark',
			'linkType' => 'app',
			'linkValue' => 'calendar',
		],
	];

	/**
	 * Constructor.
	 *
	 * @param CatalogueService $catalogue The catalogue the entries are created in.
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-app-catalogue/tasks.md#task-9
	 */
	public function __construct(
		private readonly CatalogueService $catalogue,
	) {
	}//end __construct()

	/**
	 * Give an empty catalogue the four demo entries. A catalogue that
	 * already holds entries is left alone.
	 *
	 * @return int How many entries were added.
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-app-catalogue/tasks.md#task-9
	 */
	public function seed(): int {
		if ($this->catalogue->listAll() !== []) {
			return 0;
		}

		foreach (self::ENTRIES as $position => $entry) {
			$this->catalogue->create(input: [...$entry, 'iconType' => 'class', 'sortOrder' => $position]);
		}

		return count(self::ENTRIES);
	}//end seed()
}//end class

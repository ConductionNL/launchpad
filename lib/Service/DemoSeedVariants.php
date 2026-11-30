<?php

/**
 * DemoSeedVariants
 *
 * The translation rows of a seeded dashboard: its name and description per
 * language, written the way the seed gives them.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 * @spec      openspec/changes/demo-seed-every-language/specs/demo-data-showcases/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use DateTime;
use OCA\LaunchPad\Db\DashboardTranslation;
use OCA\LaunchPad\Db\DashboardTranslationMapper;

/**
 * Write a seeded dashboard's translation rows.
 *
 * @spec openspec/changes/demo-seed-every-language/specs/demo-data-showcases/spec.md#requirement-req-demo-013-the-demo-seed-installs-every-language-it-ships
 */
class DemoSeedVariants {
	/**
	 * Constructor.
	 *
	 * @param DashboardTranslationMapper $mapper The dashboard translation rows.
	 */
	public function __construct(
		private readonly DashboardTranslationMapper $mapper,
	) {
	}//end __construct()

	/**
	 * Give the dashboard exactly one translation row per language: rows of
	 * other languages are removed, the others brought to the seeded values.
	 *
	 * @param string                                                                     $uuid     The dashboard UUID.
	 * @param array<string, array{name: string, description: string|null, isPrimary: bool}> $variants The translations by language.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/demo-seed-every-language/specs/demo-data-showcases/spec.md#requirement-req-demo-013-the-demo-seed-installs-every-language-it-ships
	 */
	public function write(string $uuid, array $variants): void {
		if ($variants === []) {
			return;
		}

		$existing = [];
		foreach ($this->mapper->findByDashboardUuid(dashboardUuid: $uuid) as $row) {
			$code = (string)$row->getLanguageCode();
			if (isset($variants[$code]) === false || isset($existing[$code]) === true) {
				$this->mapper->delete(entity: $row);
				continue;
			}

			$existing[$code] = $row;
		}

		$now = (new DateTime())->format(format: 'Y-m-d H:i:s');
		foreach ($variants as $code => $variant) {
			$row = $existing[$code] ?? null;
			// Entity setters resolve through __call, which reads $args[0].
			// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			if ($row === null) {
				$row = new DashboardTranslation();
				$row->setDashboardUuid($uuid);
				$row->setLanguageCode((string)$code);
				$row->setCreatedAt($now);
			}

			$row->setName($variant['name']);
			$row->setDescription($variant['description']);
			$row->setWidgetTreeJson(null);
			$row->setIsPrimary((int)$variant['isPrimary']);
			$row->setUpdatedAt($now);
			// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			if (isset($existing[$code]) === true) {
				$this->mapper->update(entity: $row);
				continue;
			}

			$this->mapper->insert(entity: $row);
		}
	}//end write()
}//end class

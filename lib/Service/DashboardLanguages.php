<?php

/**
 * DashboardLanguages: a dashboard's primary language and the languages it has.
 *
 * The primary language is the `languageCode` of the dashboard's primary
 * translation row (REQ-DASH-038); a plain string widget text means that
 * language's value (REQ-WTL-002).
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

use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardTranslationMapper;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Looks up the languages of a dashboard, once per dashboard per request.
 *
 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-primary-language-is-the-primary-variant-req-wtl-002
 */
class DashboardLanguages {
	/**
	 * The languages per dashboard id: primary first.
	 *
	 * @var array<int, array{primary: string, available: list<string>}>
	 */
	private array $cache = [];

	/**
	 * Constructor.
	 *
	 * @param DashboardMapper            $dashboardMapper   Reads the dashboard's uuid.
	 * @param DashboardTranslationMapper $translationMapper Reads its language rows.
	 */
	public function __construct(
		private readonly DashboardMapper $dashboardMapper,
		private readonly DashboardTranslationMapper $translationMapper,
	) {
	}//end __construct()

	/**
	 * The dashboard's primary language, '' when it has no language row.
	 *
	 * @param int $dashboardId The dashboard id.
	 *
	 * @return string The base language code.
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-primary-language-is-the-primary-variant-req-wtl-002
	 */
	public function primaryFor(int $dashboardId): string {
		return $this->languagesOf(dashboardId: $dashboardId)['primary'];
	}//end primaryFor()

	/**
	 * The dashboard's languages, the primary first.
	 *
	 * @param int $dashboardId The dashboard id.
	 *
	 * @return list<string> The base language codes.
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-primary-language-is-the-primary-variant-req-wtl-002
	 */
	public function availableFor(int $dashboardId): array {
		return $this->languagesOf(dashboardId: $dashboardId)['available'];
	}//end availableFor()

	/**
	 * Forget what was read, after a language was added, removed or promoted.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-primary-language-is-the-primary-variant-req-wtl-002
	 */
	public function forget(): void {
		$this->cache = [];
	}//end forget()

	/**
	 * The languages of a dashboard, read once.
	 *
	 * @param int $dashboardId The dashboard id.
	 *
	 * @return array{primary: string, available: list<string>}
	 */
	private function languagesOf(int $dashboardId): array {
		if (isset($this->cache[$dashboardId]) === true) {
			return $this->cache[$dashboardId];
		}

		$primary   = '';
		$available = [];
		try {
			$uuid = (string)$this->dashboardMapper->find(id: $dashboardId)->getUuid();
			foreach ($this->translationMapper->findByDashboardUuid(dashboardUuid: $uuid) as $row) {
				$code = strtolower((string)$row->getLanguageCode());
				if ($code === '' || in_array($code, $available, true) === true) {
					continue;
				}

				if ((int)$row->getIsPrimary() === 1) {
					$primary = $code;
					array_unshift($available, $code);
					continue;
				}

				$available[] = $code;
			}
		} catch (DoesNotExistException) {
			$available = [];
		}

		$this->cache[$dashboardId] = ['primary' => $primary, 'available' => $available];
		return $this->cache[$dashboardId];
	}//end languagesOf()
}//end class

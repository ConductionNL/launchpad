<?php

/**
 * NewsMetadataFilter
 *
 * Applies a news widget's metadata filter (REQ-NEWS-007): the dashboard's
 * metadata value for the filter's field must equal the filter's value. Split
 * out of NewsWidgetService.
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

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Db\DashboardMapper;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Compares a dashboard's metadata with a news widget's filter.
 *
 * @spec openspec/specs/news-widget/spec.md
 */
class NewsMetadataFilter {

	/**
	 * Constructor.
	 *
	 * @param MetadataService|null $metadata Reads a dashboard's metadata; without it a filter never matches.
	 * @param DashboardMapper|null $dashboards Resolves the dashboard to its uuid.
	 * @param LoggerInterface      $logger PSR logger.
	 */
	public function __construct(
		private readonly ?MetadataService $metadata,
		private readonly ?DashboardMapper $dashboards,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether the dashboard's metadata value for the filter's field equals
	 * the filter's value (REQ-NEWS-007). A field the dashboard has no value
	 * for is null and never matches; so does a dashboard that cannot be
	 * read, or a service built without the metadata store.
	 *
	 * @param integer $dashboardId The dashboard whose
	 *                             metadata to consult.
	 * @param array{fieldKey: string, value: string} $metadataFilter The filter to apply.
	 *
	 * @return boolean True when the filter passes (allow fetch); false otherwise.
	 *
	 * @spec openspec/specs/news-widget/spec.md
	 */
	public function passes(int $dashboardId, array $metadataFilter): bool {
		if ($this->metadata === null || $this->dashboards === null) {
			return false;
		}

		try {
			$uuid   = (string)$this->dashboards->find(id: $dashboardId)->getUuid();
			$values = $this->metadata->getMetadataForDashboard(dashboardUuid: $uuid);
		} catch (Throwable $exception) {
			$this->logger->warning(
				message: 'News widget: dashboard metadata unreadable, metadata filter fails',
				context: ['app' => Application::APP_ID, 'dashboardId' => $dashboardId, 'exception' => $exception->getMessage()]
			);
			return false;
		}

		$actual = ($values[$metadataFilter['fieldKey']] ?? null);
		return $actual !== null && (string)$actual === $metadataFilter['value'];
	}//end passes()
}//end class

<?php

/**
 * DashboardApiServices
 *
 * The dashboard service and the optional quota, translation and metadata services of the dashboard
 * API.
 *
 * @category  Controller
 * @package   OCA\LaunchPad\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboards/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use OCA\LaunchPad\Kernel\Contracts\QuotaServiceInterface;
use OCA\LaunchPad\Service\DashboardPublicationService;
use OCA\LaunchPad\Service\DashboardReaderNames;
use OCA\LaunchPad\Service\DashboardService;
use OCA\LaunchPad\Service\DashboardTranslationService;
use OCA\LaunchPad\Service\MetadataService;
use OCA\LaunchPad\Service\PlacementReader;
use OCP\L10N\IFactory;

/**
 * The dashboard service and the optional quota, translation and metadata services of the dashboard
 * API.
 *
 * @spec openspec/specs/dashboards/spec.md
 */
class DashboardApiServices {
	/**
	 * Constructor.
	 *
	 * @param DashboardService                 $dashboardService The dashboard service.
	 * @param QuotaServiceInterface|null                $quotaService The quota-enforcement service used to gate dashboard
	 *                                                       creation (dashboard-quota-limits).
	 * @param DashboardTranslationService|null $translationService Says whether a dashboard has more than one
	 *                                                             language.
	 * @param MetadataService|null             $metadataService Filters the visible list by detail fields.
	 * @param DashboardApiWidgets              $widgets The widget visibility, role filter and draft save.
	 * @param DashboardPublicationService|null $publication Describes the published, draft and scheduled version.
	 * @param PlacementReader|null             $reader      Gives a reader the published version's widgets.
	 * @param IFactory|null                    $l10nFactory The reader's Nextcloud language, which names the visible dashboards.
	 * @param DashboardReaderNames|null        $readerNames Names the visible dashboards in that language.
	 */
	public function __construct(
		public readonly DashboardService $dashboardService,
		public readonly ?QuotaServiceInterface $quotaService=null,
		public readonly ?DashboardTranslationService $translationService=null,
		public readonly ?MetadataService $metadataService=null,
		public readonly DashboardApiWidgets $widgets=new DashboardApiWidgets(),
		public readonly ?DashboardPublicationService $publication=null,
		public readonly ?PlacementReader $reader=null,
		public readonly ?IFactory $l10nFactory=null,
		public readonly ?DashboardReaderNames $readerNames=null,
	) {
	}//end __construct()
}//end class

<?php

/**
 * ShowcaseTools
 *
 * The demo showcase service, the logger and the reader's language of the showcase admin API.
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
 * @spec openspec/specs/demo-data-showcases/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use OCA\LaunchPad\Service\DemoShowcasesService;
use OCP\L10N\IFactory;
use Psr\Log\LoggerInterface;

/**
 * The demo showcase service and the logger of the showcase admin API.
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 */
class ShowcaseTools {
	/**
	 * Constructor.
	 *
	 * @param DemoShowcasesService $showcasesSvc Showcase service.
	 * @param LoggerInterface      $logger PSR-3 logger.
	 * @param IFactory|null        $l10nFactory Resolves the reader's language for the showcase names
	 *                                          and descriptions (REQ-DEMO-012); null lists the manifests' own.
	 */
	public function __construct(
		public readonly DemoShowcasesService $showcasesSvc,
		public readonly LoggerInterface $logger,
		public readonly ?IFactory $l10nFactory=null,
	) {
	}//end __construct()
}//end class

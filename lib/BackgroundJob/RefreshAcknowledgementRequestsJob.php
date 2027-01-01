<?php

/**
 * RefreshAcknowledgementRequestsJob
 *
 * Hourly background job that re-resolves the audience of every announcement that asks for
 * confirmation, so the acknowledgement requests kept in the register follow placement and
 * share changes even when nobody opens the report.
 *
 * @category  BackgroundJob
 * @package   OCA\LaunchPad\BackgroundJob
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

namespace OCA\LaunchPad\BackgroundJob;

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Kernel\Contracts\AcknowledgementServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Re-resolves the audience of each announcement version once an hour.
 *
 * Building the list of widgets that ask for confirmation builds every report, and a report
 * saves the audience it resolved, so one call refreshes every request.
 *
 * @spec openspec/changes/acknowledgements-report-template/proposal.md
 */
class RefreshAcknowledgementRequestsJob extends TimedJob {

	/**
	 * Run interval in seconds.
	 *
	 * @var integer
	 */
	public const INTERVAL_SECONDS = 3600;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory                    $time            Time factory (parent requirement).
	 * @param AcknowledgementServiceInterface $acknowledgements The acknowledgement service.
	 * @param LoggerInterface                 $logger          PSR-3 logger.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly AcknowledgementServiceInterface $acknowledgements,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: self::INTERVAL_SECONDS);
		$this->setTimeSensitivity(sensitivity: IJob::TIME_INSENSITIVE);
	}//end __construct()

	/**
	 * Refresh every request. Never throws, so one failing tick cannot poison the job list.
	 *
	 * @param mixed $argument Ignored, the job carries no arguments.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/acknowledgements-report-template/proposal.md
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The job framework fixes the signature of run().
	 */
	#[\Override]
	protected function run($argument): void {
		try {
			$announcements = $this->acknowledgements->listAcknowledged();
		} catch (Throwable $exception) {
			$this->logger->warning(
				message: 'launchpad.acknowledgements.refresh_failed',
				context: ['app' => Application::APP_ID, 'exception' => $exception->getMessage()]
			);
			return;
		}

		$this->logger->debug(
			message: sprintf('launchpad.acknowledgements.refresh_run announcements=%d', count($announcements))
		);
	}//end run()
}//end class

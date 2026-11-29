<?php

/**
 * StartAllowedSitesOnAllowAll
 *
 * A new install starts the allowed websites on Allow all (REQ-ASET-022).
 *
 * @category  Repair
 * @package   OCA\LaunchPad\Repair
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

namespace OCA\LaunchPad\Repair;

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Service\AllowedSitesService;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Install step only: stores the mode `all` when no mode is stored and no
 * host list holds anything. An install that comes back with an old list
 * (reinstalled over leftover settings) keeps reading Only this list, as an
 * upgrade does.
 *
 * @spec openspec/changes/archive/2026-11-29-allowed-websites-mode/specs/admin-settings/spec.md#requirement-the-allowed-websites-have-a-mode-req-aset-022
 */
class StartAllowedSitesOnAllowAll implements IRepairStep {

	/**
	 * Constructor.
	 *
	 * @param IAppConfig          $appConfig    Holds the lists.
	 * @param AllowedSitesService $allowedSites Reads and stores the mode.
	 * @param LoggerInterface     $logger       PSR-3 logger.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly AllowedSitesService $allowedSites,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Return the human-readable name of this repair step.
	 *
	 * @return string The step name.
	 *
	 * @spec openspec/changes/archive/2026-11-29-allowed-websites-mode/specs/admin-settings/spec.md#requirement-the-allowed-websites-have-a-mode-req-aset-022
	 */
	#[Override]
	public function getName(): string {
		return 'Start the allowed websites on Allow all';
	}//end getName()

	/**
	 * Store Allow all on a new install. A failure is a warning, never a failed
	 * install, and leaves the install on Only this list.
	 *
	 * @param IOutput $output Migration output stream.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-allowed-websites-mode/specs/admin-settings/spec.md#requirement-the-allowed-websites-have-a-mode-req-aset-022
	 */
	#[Override]
	public function run(IOutput $output): void {
		try {
			if ($this->allowedSites->hasStoredMode() === true || $this->hasAnyList() === true) {
				return;
			}

			$this->allowedSites->setMode(mode: AllowedSitesService::MODE_ALL);
			$output->info(message: 'Allowed websites start on Allow all.');
		} catch (Throwable $exception) {
			$this->logger->warning(
				message: 'launchpad: could not start the allowed websites on Allow all',
				context: ['app' => Application::APP_ID, 'exception' => $exception->getMessage()]
			);
		}
	}//end run()

	/**
	 * Whether the allowed websites or one of the per-feature lists holds a host.
	 *
	 * @return bool
	 */
	private function hasAnyList(): bool {
		if ($this->allowedSites->getSites() !== []) {
			return true;
		}

		foreach (array_keys(array: MergeAllowedSites::LEGACY_LISTS) as $key) {
			$decoded = json_decode(
				json: $this->appConfig->getValueString(app: Application::APP_ID, key: $key, default: ''),
				associative: true
			);
			if (is_array(value: $decoded) === true && $decoded !== []) {
				return true;
			}
		}

		return false;
	}//end hasAnyList()
}//end class

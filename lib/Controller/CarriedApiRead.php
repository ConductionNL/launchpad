<?php

/**
 * CarriedApiRead
 *
 * One API read a page answers while it renders, so the page carries the
 * answer in its initial state and the browser does not ask for it
 * (src/utils/carriedApiReads.js answers the first matching GET once).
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
 * @spec openspec/changes/archive/2026-11-27-workspace-api-reads-from-initial-state/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Makes one carried read through the controller action the browser would
 * call, and keeps it only when that action answered 200.
 *
 * @spec openspec/changes/archive/2026-11-27-workspace-api-reads-from-initial-state/tasks.md#task-1
 */
class CarriedApiRead {
	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logs a read that failed.
	 *
	 * @spec openspec/changes/archive/2026-11-27-workspace-api-reads-from-initial-state/tasks.md#task-1
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Make one read; keep it only when it answered 200, or a status the
	 * client takes as its answer (`$statuses`). A read that is refused, fails
	 * or answers anything else is left out, so the browser asks for it and
	 * meets the same answer. A status other than 200 travels with the read.
	 *
	 * @param array{path: string, params?: array<string, mixed>} $request  The endpoint below `/apps/launchpad` and the query the client sends.
	 * @param callable(): mixed                                   $read     Calls the controller action.
	 * @param list<int>                                           $statuses The statuses the client takes as its answer.
	 *
	 * @return array{path: string, params: array<string, mixed>, data: mixed, status?: int}|null The read, or null when left out.
	 *
	 * @spec openspec/changes/archive/2026-11-27-workspace-api-reads-from-initial-state/tasks.md#task-1
	 * @spec openspec/changes/archive/2026-12-12-admin-page-carries-its-first-reads/specs/admin-settings/spec.md
	 */
	public function read(array $request, callable $read, array $statuses=[Http::STATUS_OK]): ?array {
		try {
			$response = $read();
		} catch (Throwable $e) {
			$this->logger->warning(
				'LaunchPad: '.$request['path'].' left out of the page: '.$e->getMessage(),
				['app' => 'launchpad']
			);
			return null;
		}

		if (($response instanceof JSONResponse) === false || in_array($response->getStatus(), $statuses, true) === false) {
			return null;
		}

		$carried = ['path' => $request['path'], 'params' => $request['params'] ?? [], 'data' => $response->getData()];
		if ($response->getStatus() !== Http::STATUS_OK) {
			$carried['status'] = $response->getStatus();
		}

		return $carried;
	}//end read()
}//end class

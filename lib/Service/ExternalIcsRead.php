<?php

/**
 * ExternalIcsRead
 *
 * Reads an external ICS feed for the calendar widget and turns a refusal into
 * what the widget reports: a failure line, and a blocked entry when a redirect
 * pointed at an address the egress guard refuses (REQ-ASET-022, REQ-ASET-023).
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

use OCA\LaunchPad\Exception\BlockedSiteException;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * One external feed read, or why it could not be read.
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-the-server-never-fetches-private-loopback-or-link-local-addresses-req-aset-022
 */
final class ExternalIcsRead {
	/**
	 * Constructor.
	 *
	 * @param CalendarWidgetService $calendars The calendar service (fetch, URL checks).
	 * @param IAppConfig            $appConfig The app configuration (mode, escape hatch).
	 * @param LoggerInterface       $logger    The logger.
	 */
	public function __construct(
		private readonly CalendarWidgetService $calendars,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The ICS body of an external URL, or a failure line; `blocked` holds the
	 * refused redirect target, empty otherwise.
	 *
	 * @param string $url The external ICS URL, already allowed.
	 *
	 * @return array{body?: string, failure?: string, blocked: list<array{host: string, reason: string}>}
	 *
	 * @spec openspec/specs/admin-settings/spec.md#scenario-a-redirect-to-a-private-address
	 */
	public function bodyOrRefusal(string $url): array {
		try {
			return ['body' => $this->calendars->fetchIcsBody(url: $url), 'blocked' => []];
		} catch (BlockedSiteException $exception) {
			return [
				'failure' => 'external: redirect refused '.$url,
				'blocked' => [['host' => $exception->host, 'reason' => $exception->reason]],
			];
		} catch (Throwable $exception) {
			$this->logger->warning(
				message: 'Calendar widget fetch failed for '.$url.': '.$exception->getMessage()
			);
			return ['failure' => 'external: fetch failed '.$url, 'blocked' => []];
		}
	}//end bodyOrRefusal()

	/**
	 * The blocked entry for a redirect target the calendar would refuse, else null.
	 *
	 * @param string $target The redirect target.
	 *
	 * @return array{host: string, reason: string}|null
	 *
	 * @spec openspec/specs/admin-settings/spec.md#scenario-a-redirect-to-a-private-address
	 */
	public function reasonFor(string $target): ?array {
		$listPasses = $this->calendars->checkAllowList(url: $target);
		if ($this->calendars->validateUrl(url: $target) === true && $listPasses === true) {
			return null;
		}

		return (new BlockedSiteReason(appConfig: $this->appConfig))->reasonFor(url: $target, listPasses: $listPasses);
	}//end reasonFor()
}//end class

<?php

/**
 * LiveTileConnectorSource
 *
 * Reads the value of a connector-mode live tile through the optional
 * connector app's dashboard data-source service (REQ-LIVETILE-005). Split
 * from LiveTileService, which caches, fetches by URL and shapes the reading.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Support\FleetAppId;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The connector source of a live tile. Never throws: every failure reads
 * as "no value", so the tile falls back to a stale or empty reading.
 *
 * @spec openspec/specs/live-data-tile-widget/spec.md
 */
class LiveTileConnectorSource {
	/**
	 * Canonical name of the optional connector leaf. Never used as a literal
	 * app id: {@see FleetAppId} maps it onto whichever of `integriq` /
	 * `openconnector` this instance actually registered, so the probe works
	 * on a migrated instance and on one still running an older release.
	 *
	 * @var string
	 */
	private const CONNECTOR_APP = 'integriq';


	/**
	 * Class name of the connector's dashboard data-source resolver, RELATIVE
	 * to the app's PSR-4 root and referenced only as a string so this file
	 * never hard-requires the class to exist (REQ-LIVETILE-005 "No direct
	 * class dependency"). {@see FleetAppId::classCandidates()} prefixes it
	 * with `OCA\Integriq` and then `OCA\OpenConnector`.
	 *
	 * Verified against integriq `development` (2026-09-09): the class lives
	 * at `lib/Service/Datasource/DashboardDatasourceService.php` and shipped
	 * under `OCA\OpenConnector\Service\Datasource` before the rename. The
	 * previous value here named `Service\DashboardDataSourceService` — an
	 * extra namespace segment short and a capital `S` out — which has never
	 * existed under either name.
	 *
	 * @var string
	 */
	private const CONNECTOR_DATASOURCE_SERVICE_CLASS = 'Service\\Datasource\\DashboardDatasourceService';


	/**
	 * Method the connector's data-source resolver exposes:
	 * `resolve(string $sourceId, string $valueExpr, array $params = [], ?int $ttl = null): array{value: mixed, fetchedAt: string, stale: bool}`.
	 * Guarded with `method_exists()` before every call — a shape mismatch
	 * degrades to "source unavailable" rather than a fatal error.
	 *
	 * @var string
	 */
	private const CONNECTOR_DATASOURCE_METHOD = 'resolve';


	/**
	 * Constructor.
	 *
	 * @param ReadingSources  $sources The app manager and container the connector is found through.
	 * @param LoggerInterface $logger  Logs a failed probe or call.
	 */
	public function __construct(
		private readonly ReadingSources $sources,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether Integriq's `dashboard-http-datasource` capability is
	 * currently resolvable — app enabled AND the expected service present
	 * in the container. Never throws (REQ-LIVETILE-005).
	 *
	 * @return boolean
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FleetAppId is a stateless resolver.
	 *
	 * @spec openspec/specs/live-data-tile-widget/spec.md
	 */
	public function isAvailable(): bool {
		try {
			$enabled = FleetAppId::isEnabledForUser(
				appManager: $this->sources->appManager,
				canonical: self::CONNECTOR_APP
			);
			if ($enabled === false) {
				return false;
			}

			return FleetAppId::hasService(
				container: $this->sources->container,
				canonical: self::CONNECTOR_APP,
				relative: self::CONNECTOR_DATASOURCE_SERVICE_CLASS
			);
		} catch (Throwable $exception) {
			$this->logger->info(
				message: 'LiveTileService: connector capability probe failed, treating as absent',
				context: ['app' => Application::APP_ID, 'exception' => $exception->getMessage()]
			);
			return false;
		}
	}//end isAvailable()

	/**
	 * Resolve via Integriq's `dashboard-http-datasource` capability
	 * (REQ-LIVETILE-005). Returns `null` — never throws — when the
	 * capability probe fails, the service's expected method is absent, or
	 * the call itself fails; the caller then falls back to a stale cached
	 * value or the "unavailable" null/stale shape, which the widget
	 * renders as an informative state (REQ-LIVETILE-005 "existing
	 * connector-mode tiles MUST render an informative 'data source
	 * unavailable' state, not crash").
	 *
	 * @param array<string,mixed> $config The placement's resolved config (`sourceId`, `valueExpr`).
	 *
	 * @return array<string,mixed>|null `{rawValue: mixed}` or `null`.
	 *
	 * @spec openspec/specs/live-data-tile-widget/spec.md
	 */
	public function read(array $config): ?array {
		if ($this->isAvailable() === false) {
			return null;
		}

		$sourceId = (string)($config['sourceId'] ?? '');
		$valueExpr = (string)($config['valueExpr'] ?? '');
		if ($sourceId === '') {
			return null;
		}

		return $this->connectorReading(result: $this->callConnector(sourceId: $sourceId, valueExpr: $valueExpr));
	}//end read()


	/**
	 * The reading of a connector answer that carries a `value` key.
	 *
	 * @param mixed $result The connector's answer.
	 *
	 * @return array<string,mixed>|null `{rawValue: mixed}` or `null`.
	 */
	private function connectorReading(mixed $result): ?array {
		if (is_array(value: $result) === false || array_key_exists(key: 'value', array: $result) === false) {
			return null;
		}

		return ['rawValue' => $result['value']];
	}//end connectorReading()


	/**
	 * Call the connector's resolve method; null when the service or its
	 * method is absent, or the call fails (logged).
	 *
	 * @param string $sourceId  The connector source id.
	 * @param string $valueExpr The value expression.
	 *
	 * @return mixed The connector's answer, or null.
	 */
	private function callConnector(string $sourceId, string $valueExpr): mixed {
		try {
			$service = $this->connectorService();
			if ($service === null || method_exists(object_or_class: $service, method: self::CONNECTOR_DATASOURCE_METHOD) === false) {
				return null;
			}

			return $service->{self::CONNECTOR_DATASOURCE_METHOD}($sourceId, $valueExpr);
		} catch (Throwable $exception) {
			$this->logger->info(
				message: 'LiveTileService: connector resolve call failed',
				context: ['app' => Application::APP_ID, 'exception' => $exception->getMessage()]
			);
			return null;
		}
	}//end callConnector()


	/**
	 * The connector's datasource service, under whichever id the
	 * connector app is installed.
	 *
	 * @return object|null The service, or null when none resolves.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FleetAppId is a stateless resolver.
	 */
	private function connectorService(): ?object {
		return FleetAppId::getService(
			container: $this->sources->container,
			canonical: self::CONNECTOR_APP,
			relative: self::CONNECTOR_DATASOURCE_SERVICE_CLASS
		);
	}//end connectorService()

}//end class

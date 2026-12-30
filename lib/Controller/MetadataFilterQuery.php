<?php

/**
 * MetadataFilterQuery
 *
 * The metadata filters of a dashboard list request (REQ-MDFL-007, REQ-MDUI-003).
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
 * @spec openspec/specs/dashboard-metadata-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use OCP\IRequest;

/**
 * Reads `metadata[<key>]=` and `metadata.<key>=` filters from a request.
 *
 * @spec openspec/specs/dashboard-metadata-fields/spec.md
 */
class MetadataFilterQuery {

	/**
	 * The metadata filters of the request, sent as `metadata[<key>]=` or as
	 * `metadata.<key>=` (REQ-MDFL-007, REQ-MDUI-003).
	 *
	 * @param IRequest $request The request.
	 *
	 * @return array<string, mixed> The filters by field key, empty without any.
	 *
	 * @spec openspec/specs/dashboard-metadata-fields/spec.md
	 */
	public static function fromRequest(IRequest $request): array {
		$filters = $request->getParam('metadata');
		if (is_array($filters) === false) {
			$filters = [];
		}

		$query = (string)parse_url($request->getRequestUri(), PHP_URL_QUERY);

		return array_replace($filters, self::fromQueryString(query: $query));
	}//end fromRequest()

	/**
	 * The `metadata.<key>=` and `metadata.<key>.<bound>=` filters of a raw
	 * query string, in the shape MetadataService::filterDashboards() takes
	 * (REQ-MDFL-007).
	 *
	 * PHP rewrites the dots of query parameter names to underscores, so
	 * these cannot be read from the parsed parameters.
	 *
	 * @param string $query The query string, without the leading `?`.
	 *
	 * @return array<string, string|array<string, string>> The filters by field key.
	 *
	 * @spec openspec/specs/dashboard-metadata-fields/spec.md
	 */
	public static function fromQueryString(string $query): array {
		$filters = [];
		foreach (explode('&', $query) as $pair) {
			$parts = explode('=', $pair, 2);
			$name  = urldecode($parts[0]);
			if (count($parts) !== 2 || str_starts_with($name, 'metadata.') === false) {
				continue;
			}

			$path  = explode('.', substr($name, strlen('metadata.')));
			$value = urldecode($parts[1]);
			if ($path[0] === '' || count($path) > 2) {
				continue;
			}

			if (count($path) === 1) {
				$filters[$path[0]] = $value;
				continue;
			}

			$bounds = [];
			if (is_array($filters[$path[0]] ?? null) === true) {
				$bounds = $filters[$path[0]];
			}

			$bounds[$path[1]]   = $value;
			$filters[$path[0]] = $bounds;
		}//end foreach

		return $filters;
	}//end fromQueryString()
}//end class

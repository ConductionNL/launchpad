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
	public function fromRequest(IRequest $request): array {
		$filters = $request->getParam('metadata');
		if (is_array($filters) === false) {
			$filters = [];
		}

		$query = (string)parse_url($request->getRequestUri(), PHP_URL_QUERY);

		return array_replace($filters, $this->fromQueryString(query: $query));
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
	public function fromQueryString(string $query): array {
		$filters = [];
		foreach (explode('&', $query) as $pair) {
			$filter = $this->filterOf(pair: $pair);
			if ($filter === null) {
				continue;
			}

			[$key, $value] = $filter;
			if (is_array($value) === true) {
				$value = $this->withBound(current: ($filters[$key] ?? null), bound: $value);
			}

			$filters[$key] = $value;
		}

		return $filters;
	}//end fromQueryString()

	/**
	 * The field key and filter of one `metadata.<key>=<value>` or
	 * `metadata.<key>.<bound>=<value>` pair, or null when the pair is not
	 * such a filter. A bounded filter comes back as `[<bound> => <value>]`.
	 *
	 * @param string $pair One `name=value` pair of a raw query string.
	 *
	 * @return array{0: string, 1: string|array<string, string>}|null The key and the filter.
	 *
	 * @spec openspec/specs/dashboard-metadata-fields/spec.md
	 */
	private function filterOf(string $pair): ?array {
		$parts = explode('=', $pair, 2);
		$match = [];
		if (count($parts) !== 2
			|| preg_match('/^metadata\.([^.]+)(?:\.([^.]*))?\z/', urldecode($parts[0]), $match, PREG_UNMATCHED_AS_NULL) !== 1
		) {
			return null;
		}

		$value = urldecode($parts[1]);
		if ($match[2] !== null) {
			return [$match[1], [$match[2] => $value]];
		}

		return [$match[1], $value];
	}//end filterOf()

	/**
	 * A field's bounds with one more bound; a plain value already there is replaced.
	 *
	 * @param mixed                $current The field's filter so far, or null.
	 * @param array<string,string> $bound   The bound to add, by name.
	 *
	 * @return array<string, string> The bounds.
	 *
	 * @spec openspec/specs/dashboard-metadata-fields/spec.md
	 */
	private function withBound(mixed $current, array $bound): array {
		if (is_array($current) === false) {
			$current = [];
		}

		return array_replace($current, $bound);
	}//end withBound()
}//end class

<?php

/**
 * FilesWidgetMimeFilter
 *
 * The MIME type filter of a Files widget placement: normalising the
 * configured list, and matching a listed node or an upload against it.
 * Split from FilesWidgetService.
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

use OCP\Files\Node;

/**
 * Normalises and applies a Files widget placement's MIME type filter.
 *
 * @spec openspec/specs/files-widget/spec.md
 */
class FilesWidgetMimeFilter {
	/**
	 * Normalise the MIME filter array — drops non-strings and empty
	 * entries.
	 *
	 * @param mixed $filter Raw filter value from the placement config.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/files-widget/spec.md
	 */
	public function normaliseMimeFilter(mixed $filter): array {
		if (is_array($filter) === false) {
			return [];
		}

		$normalised = [];
		foreach ($filter as $entry) {
			if (is_string($entry) === false) {
				continue;
			}

			$token = strtolower(string: trim(string: $entry));
			if ($token === '') {
				continue;
			}

			$normalised[] = $token;
		}

		return $normalised;
	}//end normaliseMimeFilter()

	/**
	 * Test a node's MIME type against the configured filter list.
	 *
	 * @param Node $node The candidate node.
	 * @param list<string> $filter Normalised filter list.
	 *
	 * @return boolean
	 *
	 * @spec openspec/specs/files-widget/spec.md
	 */
	public function matchesMimeFilter(Node $node, array $filter): bool {
		if (count($filter) === 0) {
			return true;
		}

		return $this->mimeMatchesFilter(mime: strtolower(string: (string)$node->getMimetype()), filter: $filter);
	}//end matchesMimeFilter()

	/**
	 * Detect the MIME type of a local file path using PHP's finfo
	 * extension (falling back to 'application/octet-stream').
	 *
	 * Used by uploadFiles to enforce the placement's mimeTypeFilter
	 * on writes (M3).
	 *
	 * @param string $path Absolute path to the local file.
	 *
	 * @return string The detected MIME type (lowercase).
	 *
	 * @spec openspec/specs/files-widget/spec.md
	 */
	public function detectMimeType(string $path): string {
		if (function_exists('finfo_open') === true) {
			$finfo = finfo_open(flags: FILEINFO_MIME_TYPE);
			if ($finfo !== false) {
				$mime = finfo_file(finfo: $finfo, filename: $path);
				finfo_close(finfo: $finfo);
				if (is_string(value: $mime) === true && $mime !== '') {
					return strtolower(string: $mime);
				}
			}
		}

		return 'application/octet-stream';
	}//end detectMimeType()

	/**
	 * Test a raw MIME type string against a normalised filter list.
	 *
	 * Accepts both exact matches (`image/png`) and wildcard prefixes
	 * (`image/*`) — shared by the read-path `matchesMimeFilter` and the
	 * upload screening.
	 *
	 * @param string $mime The detected MIME type.
	 * @param list<string> $filter Normalised filter list.
	 *
	 * @return boolean True when the MIME passes the filter.
	 *
	 * @spec openspec/specs/files-widget/spec.md
	 */
	public function mimeMatchesFilter(string $mime, array $filter): bool {
		if (count($filter) === 0) {
			return true;
		}

		foreach ($filter as $pattern) {
			if (self::mimeMatchesPattern(mime: $mime, pattern: $pattern) === true) {
				return true;
			}
		}

		return false;
	}//end mimeMatchesFilter()

	/**
	 * Test a MIME type against one filter entry: an exact type, or a
	 * `type/*` wildcard prefix.
	 *
	 * @param string $mime    The MIME type.
	 * @param string $pattern One normalised filter entry.
	 *
	 * @return bool True on a match.
	 */
	private static function mimeMatchesPattern(string $mime, string $pattern): bool {
		if (str_ends_with(haystack: $pattern, needle: '/*') === true) {
			return str_starts_with(haystack: $mime, needle: substr(string: $pattern, offset: 0, length: -1));
		}

		return $pattern === $mime;
	}//end mimeMatchesPattern()
}//end class

<?php

/**
 * NewsWidgetConfigReader
 *
 * Reads the news configuration of a widget placement: its feed URLs,
 * layout, item limit, thumbnails, summary length, date format and metadata
 * filter, each clamped or defaulted. Split from NewsWidgetService, which
 * fetches, merges and sanitises the feeds.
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

use OCA\LaunchPad\Db\WidgetPlacement;

/**
 * The news configuration of one placement, normalised.
 *
 * @spec openspec/specs/news-widget/spec.md
 */
class NewsWidgetConfigReader {
	/**
	 * Default, lower bound and upper bound of each integer config field
	 * (REQ-NEWS-002).
	 *
	 * @var array<string, array{0: int, 1: int, 2: int}>
	 */
	private const INT_FIELD_RANGES = [
		'itemLimit' => [10, 1, 50],
		'summaryMaxChars' => [200, 0, 5000],
	];


	/**
	 * Default of each boolean config field (REQ-NEWS-002).
	 *
	 * @var array<string, bool>
	 */
	private const BOOL_FIELD_DEFAULTS = [
		'showThumbnails' => true,
		'showSummary' => true,
	];


	/**
	 * Parse the placement's persisted JSON content into the canonical
	 * news config shape, applying defaults where fields are missing or
	 * malformed (REQ-NEWS-002).
	 *
	 * @param WidgetPlacement $placement The placement whose
	 *                                   `styleConfig` JSON column carries
	 *                                   the news widget configuration.
	 *
	 * @return array{
	 *     feedUrls: array<int, string>,
	 *     layout: string,
	 *     itemLimit: int,
	 *     showThumbnails: bool,
	 *     showSummary: bool,
	 *     summaryMaxChars: int,
	 *     dateFormat: string,
	 *     metadataFilter: array{fieldKey: string, value: string}|null
	 * }
	 *
	 * @spec openspec/specs/news-widget/spec.md
	 */
	public function read(WidgetPlacement $placement): array {
		// The unified Add-Widget modal stores per-type config (feedUrls, …) in
		// the `content` column; `style_config` only carries chrome
		// (background/title). Read `content` first, falling back to
		// `style_config` for any legacy placement that stored config there.
		$decoded = $this->readConfigBlob(placement: $placement);

		return [
			'feedUrls' => $this->extractFeedUrls(decoded: $decoded),
			'layout' => $this->extractLayout(decoded: $decoded),
			'itemLimit' => $this->extractIntInRange(decoded: $decoded, key: 'itemLimit'),
			'showThumbnails' => $this->extractBool(decoded: $decoded, key: 'showThumbnails'),
			'showSummary' => $this->extractBool(decoded: $decoded, key: 'showSummary'),
			'summaryMaxChars' => $this->extractIntInRange(decoded: $decoded, key: 'summaryMaxChars'),
			'dateFormat' => $this->extractDateFormat(decoded: $decoded),
			'metadataFilter' => $this->extractMetadataFilter(decoded: $decoded),
		];
	}//end read()


	/**
	 * Decoded config of a placement: its `content` column, or its legacy
	 * `style_config` column when `content` holds no feed URLs and the
	 * legacy column is not empty.
	 *
	 * @param WidgetPlacement $placement The placement.
	 *
	 * @return array<string, mixed> Decoded content map (empty when invalid).
	 */
	private function readConfigBlob(WidgetPlacement $placement): array {
		$decoded = $this->decodeStyleConfigBlob(raw: $placement->getContent());
		if ($decoded !== [] && $this->extractFeedUrls(decoded: $decoded) !== []) {
			return $decoded;
		}

		$legacy = $this->decodeStyleConfigBlob(raw: $placement->getStyleConfig());
		if ($legacy !== []) {
			return $legacy;
		}

		return $decoded;
	}//end readConfigBlob()


	/**
	 * Parse the widget's persisted JSON blob and unwrap the outer
	 * `{type, content}` envelope when present so callers always get
	 * the flat content map.
	 *
	 * @param string|null $raw Raw JSON string from the placement.
	 *
	 * @return array<string, mixed> Decoded content map (empty when invalid).
	 */
	private function decodeStyleConfigBlob(?string $raw): array {
		if (is_string(value: $raw) === false || $raw === '') {
			return [];
		}

		$parsed = json_decode(json: $raw, associative: true);
		if (is_array(value: $parsed) === false) {
			return [];
		}

		if (isset($parsed['content']) === true && is_array(value: $parsed['content']) === true) {
			return $parsed['content'];
		}

		return $parsed;
	}//end decodeStyleConfigBlob()


	/**
	 * Extract the configured feed URL list, dropping non-HTTP(S) entries.
	 *
	 * @param array<string, mixed> $decoded Decoded config map.
	 *
	 * @return array<int, string>
	 */
	private function extractFeedUrls(array $decoded): array {
		$candidates = $decoded['feedUrls'] ?? null;
		if (is_array(value: $candidates) === false) {
			return [];
		}

		$out = [];
		foreach ($candidates as $candidate) {
			if (self::isHttpsUrl(candidate: $candidate) === true) {
				$out[] = $candidate;
			}
		}

		return $out;
	}//end extractFeedUrls()


	/**
	 * Whether a configured feed URL is a non-empty string starting with
	 * `https://` (any case).
	 *
	 * C1: accept HTTPS only — plain HTTP leaks feed content in transit and
	 * bypasses the SSRF guard's scheme check.
	 *
	 * @param mixed $candidate Configured entry.
	 *
	 * @return boolean
	 */
	private static function isHttpsUrl(mixed $candidate): bool {
		if (is_string(value: $candidate) === false || $candidate === '') {
			return false;
		}

		$lower = strtolower(string: $candidate);
		return str_starts_with(haystack: $lower, needle: 'https://');
	}//end isHttpsUrl()


	/**
	 * Extract the layout enum (`list` | `grid` | `carousel`).
	 *
	 * @param array<string, mixed> $decoded Decoded config map.
	 *
	 * @return string
	 */
	private function extractLayout(array $decoded): string {
		$value = $decoded['layout'] ?? null;
		if (is_string(value: $value) === true
			&& in_array(needle: $value, haystack: ['list', 'grid', 'carousel'], strict: true) === true
		) {
			return $value;
		}

		return 'list';
	}//end extractLayout()


	/**
	 * Extract a clamped int field; its default and range come from
	 * INT_FIELD_RANGES.
	 *
	 * @param array<string, mixed> $decoded Decoded config map.
	 * @param string $key Field key (a key of INT_FIELD_RANGES).
	 *
	 * @return integer
	 */
	private function extractIntInRange(array $decoded, string $key): int {
		[$default, $min, $max] = self::INT_FIELD_RANGES[$key];
		$value = $decoded[$key] ?? null;
		if (is_int(value: $value) === false) {
			return $default;
		}

		return max($min, min($max, $value));
	}//end extractIntInRange()


	/**
	 * Extract a boolean field; its default (used when the key is missing)
	 * comes from BOOL_FIELD_DEFAULTS.
	 *
	 * @param array<string, mixed> $decoded Decoded config map.
	 * @param string $key Field key (a key of BOOL_FIELD_DEFAULTS).
	 *
	 * @return boolean
	 */
	private function extractBool(array $decoded, string $key): bool {
		if (array_key_exists(key: $key, array: $decoded) === false) {
			return self::BOOL_FIELD_DEFAULTS[$key];
		}

		return $decoded[$key] === true;
	}//end extractBool()


	/**
	 * Extract the date-format enum, defaulting to `relative`.
	 *
	 * @param array<string, mixed> $decoded Decoded config map.
	 *
	 * @return string `relative` or `absolute`.
	 */
	private function extractDateFormat(array $decoded): string {
		if (($decoded['dateFormat'] ?? null) === 'absolute') {
			return 'absolute';
		}

		return 'relative';
	}//end extractDateFormat()


	/**
	 * Extract the optional metadata filter `{fieldKey, value}` shape.
	 *
	 * @param array<string, mixed> $decoded Decoded config map.
	 *
	 * @return array{fieldKey: string, value: string}|null
	 */
	private function extractMetadataFilter(array $decoded): ?array {
		$filter = $decoded['metadataFilter'] ?? null;
		if (is_array(value: $filter) === false) {
			return null;
		}

		$key = $filter['fieldKey'] ?? null;
		$val = $filter['value'] ?? null;
		if (is_string(value: $key) === false || $key === '' || is_string(value: $val) === false) {
			return null;
		}

		return ['fieldKey' => $key, 'value' => $val];
	}//end extractMetadataFilter()

}//end class

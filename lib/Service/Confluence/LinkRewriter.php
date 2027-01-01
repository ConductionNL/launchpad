<?php

/**
 * LinkRewriter
 *
 * Post-import pass that rewrites internal Confluence `<a href="…">`
 * page links to LaunchPad dashboard deep links. External URLs (any
 * scheme-prefixed `http(s):`, `mailto:`, etc.) are left untouched.
 * Implements REQ-CFLI-004.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service\Confluence
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service\Confluence;

/**
 * Rewrites internal Confluence links to LaunchPad deep links.
 */
class LinkRewriter {
	/**
	 * Rewrite Confluence page links inside an HTML fragment.
	 *
	 * @param string $html The HTML fragment.
	 * @param array<string, string> $pageIdToUuid Map of pageId → dashboard UUID.
	 *
	 * @return array{html:string, warnings:array<int,string>}
	 *                                                        The rewritten fragment plus any warnings (links whose target
	 *                                                        pageId did not appear in the import).
	 *
	 * @spec openspec/specs/confluence-html-import/spec.md
	 */
	public function rewrite(string $html, array $pageIdToUuid): array {
		if ($html === '') {
			return ['html' => '', 'warnings' => []];
		}

		$warnings = [];

		$callback = function (array $match) use ($pageIdToUuid, &$warnings): string {
			return $this->rewriteAnchor(match: $match, pageIdToUuid: $pageIdToUuid, warnings: $warnings);
		};

		$pattern = '/<a\b([^>]*?)href="([^"]+)"([^>]*)>/i';
		$result = preg_replace_callback(
			pattern: $pattern,
			callback: $callback,
			subject: $html
		);

		return [
			'html' => ($result ?? $html),
			'warnings' => $warnings,
		];
	}//end rewrite()

	/**
	 * Rewrite one anchor tag, or leave it as it is when it is external or its page did not import.
	 *
	 * @param array<int,string>   $match        The regex match: the tag, text before the href, the href, the rest.
	 * @param array<string,string> $pageIdToUuid Imported page ids to dashboard uuids.
	 * @param array<int,string>   $warnings     Collects a warning for each link to an unknown page.
	 *
	 * @return string The anchor tag.
	 */
	private function rewriteAnchor(array $match, array $pageIdToUuid, array &$warnings): string {
		$href = (string)($match[2] ?? '');
		$rest = (string)($match[3] ?? '');

		if ($this->isExternal(href: $href) === true) {
			return $match[0];
		}

		$baseKey = strtolower(string: pathinfo(path: $href, flags: PATHINFO_FILENAME));
		if ($baseKey === '' || isset($pageIdToUuid[$baseKey]) === false) {
			if ($baseKey !== '') {
				$warnings[] = 'Link to unknown Confluence page: ' . $href;
			}

			return $match[0];
		}

		return '<a href="/apps/launchpad/dashboard/' . $pageIdToUuid[$baseKey] . '"' . $rest . '>';
	}//end rewriteAnchor()

	/**
	 * Determine whether an `href` points outside the Confluence export.
	 *
	 * @param string $href The href value.
	 *
	 * @return bool True when the link MUST be preserved verbatim.
	 */
	private function isExternal(string $href): bool {
		$needle = ltrim(string: $href);
		if ($needle === '') {
			return true;
		}

		if (str_starts_with(haystack: $needle, needle: '#') === true) {
			return true;
		}

		if (str_starts_with(haystack: $needle, needle: '/') === true) {
			return true;
		}

		// Any scheme prefix (`http:`, `https:`, `mailto:`, `tel:`, …) is external.
		if (preg_match(pattern: '/^[a-z][a-z0-9+.\-]*:/i', subject: $needle) === 1) {
			return true;
		}

		// Confluence page links end in `.html`. Anything else falls
		// through unchanged.
		return (str_ends_with(haystack: strtolower(string: $needle), needle: '.html') === false);
	}//end isExternal()
}//end class

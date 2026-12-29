<?php

/**
 * NewsSummarySanitiser
 *
 * Cleans the summary HTML of a feed item before the News widget shows it:
 * only the allowed tags stay, and links are made safe. Split from
 * NewsWidgetService, which fetches and merges the feeds.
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

use DOMDocument;
use DOMNode;

/**
 * The safe summary HTML of one feed item (REQ-NEWS-004).
 *
 * @spec openspec/specs/news-widget/spec.md
 */
class NewsSummarySanitiser {
	/**
	 * HTML tags retained by the summary sanitiser (REQ-NEWS-005).
	 *
	 * @var array<int,string>
	 */
	private const ALLOWED_SUMMARY_TAGS = [
		'p',
		'a',
		'strong',
		'em',
		'br',
		'ul',
		'ol',
		'li',
	];


	/**
	 * Allow-list the small set of inline tags safe to render inside a
	 * feed item summary, strip everything else, and force `rel` on
	 * surviving anchor tags (REQ-NEWS-005).
	 *
	 * @param string $html Raw summary HTML from a feed item.
	 *
	 * @return string Sanitised summary HTML.
	 *
	 * @spec openspec/specs/news-widget/spec.md
	 */
	public function sanitise(string $html): string {
		if ($html === '') {
			return '';
		}

		$allowed = '<' . implode(separator: '><', array: self::ALLOWED_SUMMARY_TAGS) . '>';
		$stripped = strip_tags(string: $html, allowed_tags: $allowed);

		// After tag stripping, any `javascript:` href that survives must
		// be neutralised; reuse PHP's HTML parser via DOMDocument so we
		// can rewrite href attributes safely without false-positives on
		// body text containing the substring.
		$document = self::loadSummaryDocument(html: $stripped);
		self::neutraliseAnchors(document: $document);

		// Re-serialise just the wrapper's children so we don't leak
		// <html><body> from DOMDocument's auto-wrapping.
		$body = $document->getElementsByTagName(qualifiedName: 'div')->item(index: 0);
		if ($body === null) {
			return $stripped;
		}

		return self::serialiseChildren(document: $document, parent: $body);
	}//end sanitise()


	/**
	 * Parse stripped summary HTML inside a `<div>` wrapper, silencing
	 * libxml's warnings for the duration of the parse.
	 *
	 * C2: LIBXML_NOENT removed — resolves entities (XXE risk).
	 *
	 * @param string $html Tag-stripped summary HTML.
	 *
	 * @return DOMDocument
	 */
	private static function loadSummaryDocument(string $html): DOMDocument {
		$previousErrors = libxml_use_internal_errors(use_errors: true);
		$document = new DOMDocument();
		$document->loadHTML(
			source: '<?xml encoding="UTF-8"><div>' . $html . '</div>',
			options: LIBXML_NONET
		);
		libxml_clear_errors();
		libxml_use_internal_errors(use_errors: $previousErrors);

		return $document;
	}//end loadSummaryDocument()


	/**
	 * Point `javascript:` and `data:` anchors at `#` and force `rel` on
	 * every anchor.
	 *
	 * @param DOMDocument $document Parsed summary document.
	 *
	 * @return void
	 */
	private static function neutraliseAnchors(DOMDocument $document): void {
		$anchors = $document->getElementsByTagName(qualifiedName: 'a');
		foreach ($anchors as $anchor) {
			$href = $anchor->getAttribute(qualifiedName: 'href');
			$normalised = strtolower(string: trim(string: $href));
			if (str_starts_with(haystack: $normalised, needle: 'javascript:') === true
				|| str_starts_with(haystack: $normalised, needle: 'data:') === true
			) {
				$anchor->setAttribute(qualifiedName: 'href', value: '#');
			}

			$anchor->setAttribute(qualifiedName: 'rel', value: 'noopener noreferrer');
		}
	}//end neutraliseAnchors()


	/**
	 * Serialise the child nodes of a parent element as HTML.
	 *
	 * @param DOMDocument $document Document the parent belongs to.
	 * @param DOMNode $parent The wrapper element.
	 *
	 * @return string
	 */
	private static function serialiseChildren(DOMDocument $document, DOMNode $parent): string {
		$out = '';
		foreach ($parent->childNodes as $child) {
			$serialised = $document->saveHTML(node: $child);
			if (is_string(value: $serialised) === true) {
				$out .= $serialised;
			}
		}

		return $out;
	}//end serialiseChildren()

}//end class

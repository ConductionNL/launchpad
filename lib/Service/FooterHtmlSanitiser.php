<?php

/**
 * FooterHtmlSanitiser
 *
 * Reduces footer HTML to the closed tag and attribute allow-list of
 * {@see FooterService} (REQ-FTR-005, design D4): script elements go with
 * their content, tags outside the list are dropped, attributes outside the
 * per-tag list are dropped, and external links get `rel` and `target`.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/footer-customization/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

/**
 * Allow-list sanitiser for the footer HTML.
 *
 * @spec openspec/specs/footer-customization/spec.md
 */
class FooterHtmlSanitiser {
	/**
	 * Strip script elements and every tag or attribute outside the allow-list.
	 *
	 * @param string $html The raw HTML input, already within the size cap.
	 *
	 * @return string The sanitised HTML, empty when the input cannot be processed.
	 *
	 * @spec openspec/specs/footer-customization/spec.md
	 */
	public function clean(string $html): string {
		$stripped = $this->stripScriptElements(html: $html);
		if ($stripped === null) {
			return '';
		}

		return $this->sanitiseTags(html: $stripped);
	}//end clean()

	/**
	 * Strip <script>...</script> bodies entirely (content + tags).
	 *
	 * @param string $html The raw HTML input.
	 *
	 * @return string|null The HTML without script elements, NULL on a regex failure.
	 */
	private function stripScriptElements(string $html): ?string {
		return preg_replace(
			pattern: '#<script\b[^>]*>.*?</script>#is',
			replacement: '',
			subject: $html
		);
	}//end stripScriptElements()

	/**
	 * Replace any tag with a sanitised version or empty string. The
	 * callback inspects each match, validates the tag name, drops
	 * disallowed attributes, and force-tags external <a> elements
	 * with rel/target.
	 *
	 * @param string $html HTML without script elements.
	 *
	 * @return string The sanitised HTML, '' on a regex failure.
	 */
	private function sanitiseTags(string $html): string {
		$result = preg_replace_callback(
			pattern: '#<(/?)\s*([a-zA-Z0-9]+)\b([^>]*)>#s',
			callback: fn (array $matches): string => $this->sanitiseTag(matches: $matches),
			subject: $html
		);

		if ($result === null) {
			return '';
		}

		return $result;
	}//end sanitiseTags()

	/**
	 * Rebuild one matched tag in its sanitised form (REQ-FTR-002).
	 *
	 * A tag outside {@see FooterService::ALLOWED_TAGS} collapses to the empty
	 * string. A closing tag is re-emitted bare — it carries no attributes
	 * to sanitise. An opening tag is rebuilt from scratch out of the
	 * surviving attributes, so nothing from the raw source can leak
	 * through.
	 *
	 * @param array<int, string> $matches The regex match: [full, slash, tag, attrs].
	 *
	 * @return string The sanitised tag, or '' when the tag is disallowed.
	 */
	private function sanitiseTag(array $matches): string {
		$tag = strtolower(string: $matches[2]);

		if (in_array(needle: $tag, haystack: FooterService::ALLOWED_TAGS, strict: true) === false) {
			return '';
		}

		if ($matches[1] === '/') {
			return '</' . $tag . '>';
		}

		$kept = $this->sanitiseTagAttributes(tag: $tag, attrs: $matches[3]);

		return '<' . $tag . $this->renderAttributes(kept: $kept) . $this->externalLinkAttributes(tag: $tag, kept: $kept) . $this->tagEnd(tag: $tag);
	}//end sanitiseTag()

	/**
	 * Render kept attributes as ` name="value"` pairs.
	 *
	 * @param array<string, string> $kept The escaped name => value pairs.
	 *
	 * @return string The rendered attributes.
	 */
	private function renderAttributes(array $kept): string {
		$rendered = '';
		foreach ($kept as $name => $value) {
			$rendered .= ' ' . $name . '="' . $value . '"';
		}

		return $rendered;
	}//end renderAttributes()

	/**
	 * External <a> elements get rel + target automatically
	 * (REQ-FTR-002 external-link scenario).
	 *
	 * @param string                $tag  The lower-cased tag name.
	 * @param array<string, string> $kept The kept attributes.
	 *
	 * @return string The extra attributes, or ''.
	 */
	private function externalLinkAttributes(string $tag, array $kept): string {
		if ($tag === 'a'
			&& isset($kept['href']) === true
			&& preg_match(
				pattern: '#^https?://#i',
				subject: $kept['href']
			) === 1
		) {
			return ' rel="noopener noreferrer" target="_blank"';
		}

		return '';
	}//end externalLinkAttributes()

	/**
	 * The end of an opening tag: self-closing for void elements.
	 *
	 * @param string $tag The lower-cased tag name.
	 *
	 * @return string The tag end.
	 */
	private function tagEnd(string $tag): string {
		if (in_array(needle: $tag, haystack: ['br', 'img'], strict: true) === true) {
			return ' />';
		}

		return '>';
	}//end tagEnd()

	/**
	 * Extract the attributes of one opening tag that survive the
	 * allow-list (REQ-FTR-005).
	 *
	 * An attribute is kept only when its name is allow-listed for this
	 * tag AND its value does not carry a `javascript:` / `data:` /
	 * `vbscript:` scheme. Surviving values are HTML-escaped before they
	 * are handed back, so the caller can interpolate them directly.
	 *
	 * @param string $tag The lower-cased tag name.
	 * @param string $attrs The raw attribute blob from the source tag.
	 *
	 * @return array<string, string> The escaped name => value pairs to keep.
	 */
	private function sanitiseTagAttributes(string $tag, string $attrs): array {
		$allowedAttrs = $this->allowedAttributesFor(tag: $tag);
		$kept = [];
		if ($allowedAttrs === [] || trim(string: $attrs) === '') {
			return $kept;
		}

		foreach ($this->parseAttributes(attrs: $attrs) as $attr) {
			$value = $this->keptAttributeValue(attr: $attr, allowedAttrs: $allowedAttrs);
			if ($value !== null) {
				$kept[strtolower(string: $attr[1])] = $value;
			}
		}

		return $kept;
	}//end sanitiseTagAttributes()

	/**
	 * The attribute names allow-listed for a tag.
	 *
	 * @param string $tag The lower-cased tag name.
	 *
	 * @return array<int, string> The allowed attribute names.
	 */
	private function allowedAttributesFor(string $tag): array {
		return (FooterService::ALLOWED_ATTRIBUTES[$tag] ?? []);
	}//end allowedAttributesFor()

	/**
	 * Split a raw attribute blob into name/value matches.
	 *
	 * @param string $attrs The raw attribute blob from the source tag.
	 *
	 * @return array<int, array<int, string>> The matches, in source order.
	 */
	private function parseAttributes(string $attrs): array {
		$found = [];
		if (preg_match_all(
			pattern: '#([a-zA-Z][a-zA-Z0-9_-]*)\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))#',
			subject: $attrs,
			matches: $found,
			flags: PREG_SET_ORDER
		) > 0
		) {
			return $found;
		}

		return [];
	}//end parseAttributes()

	/**
	 * The escaped value of one attribute match, or NULL when the attribute
	 * is not allow-listed or carries a `javascript:` / `data:` /
	 * `vbscript:` scheme.
	 *
	 * @param array<int, string> $attr         One attribute match.
	 * @param array<int, string> $allowedAttrs The names allowed on this tag.
	 *
	 * @return string|null The escaped value, or NULL to drop it.
	 */
	private function keptAttributeValue(array $attr, array $allowedAttrs): ?string {
		if (in_array(needle: strtolower(string: $attr[1]), haystack: $allowedAttrs, strict: true) === false) {
			return null;
		}

		$value = $this->attributeValue(attr: $attr);
		// Reject data: / javascript: schemes on URL attributes (href / src).
		// The allow-list already restricted us to those names so a scheme
		// check is enough.
		if (preg_match(pattern: '#^\s*(javascript|data|vbscript):#i', subject: $value) === 1) {
			return null;
		}

		// Keep simple value escaping for HTML context.
		return htmlspecialchars(
			string: $value,
			flags: (ENT_QUOTES | ENT_HTML5),
			encoding: 'UTF-8'
		);
	}//end keptAttributeValue()

	/**
	 * The raw value of one attribute match, whichever quoting it used.
	 *
	 * @param array<int, string> $attr One attribute match.
	 *
	 * @return string The raw value.
	 */
	private function attributeValue(array $attr): string {
		$raw   = $attr[2];
		$quote = substr(string: $raw, offset: 0, length: 1);
		if ($quote === '"' || $quote === "'") {
			return substr(string: $raw, offset: 1, length: -1);
		}

		return $raw;
	}//end attributeValue()
}//end class

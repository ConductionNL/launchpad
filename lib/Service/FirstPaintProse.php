<?php

/**
 * FirstPaintProse
 *
 * The words of a text widget for the first-paint shell: the HTML of markdown
 * that is simple prose (paragraphs and `- ` lists, with `**strong**` and
 * `*emphasis*` inside), in the widget's default look, so the shell prints
 * them where the widget will draw them. On a start page such a text is often
 * the largest paint; as a placeholder it only appeared after the boot
 * (~1.2 s on LpVandaag). Anything else (links, headings, tables, code, HTML,
 * other emphasis, a custom font size or alignment) keeps the placeholder,
 * because the shell cannot draw it the way CnTextWidget does. The text is
 * escaped before the two inline tags are put in.
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

/**
 * Prints a text widget's simple prose for the first-paint shell.
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
 */
class FirstPaintProse {

	/**
	 * The HTML of a text widget whose markdown is simple prose.
	 *
	 * @param string               $widgetId The widget type.
	 * @param array<string, mixed> $content  The placement's content.
	 *
	 * @return string The HTML, or '' for the placeholder.
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
	 */
	public function html(string $widgetId, array $content): string {
		$text = $content['text'] ?? '';
		if ($widgetId !== 'text' || is_string($text) === false || self::hasDefaultLook(content: $content) === false) {
			return '';
		}

		// Any other character markdown or HTML gives a meaning.
		if (trim($text) === '' || preg_match('/[_`#\[\]<>|~\\\\&]/', $text) === 1) {
			return '';
		}

		$blocks = preg_split('/\n\s*\n/', trim($text));
		if ($blocks === false) {
			return '';
		}

		$html = '';
		foreach ($blocks as $block) {
			$part = self::blockHtml(block: $block);
			if ($part === null) {
				return '';
			}

			$html .= $part;
		}

		return $html;
	}//end html()

	/**
	 * Whether a text widget is markdown in the widget's own default look:
	 * 14 px, left aligned, no table, not monospace.
	 *
	 * @param array<string, mixed> $content The placement's content.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
	 */
	private static function hasDefaultLook(array $content): bool {
		return ($content['contentMode'] ?? '') === 'markdown'
			&& in_array((string) ($content['fontSize'] ?? ''), ['', '14px'], true) === true
			&& in_array((string) ($content['textAlign'] ?? ''), ['', 'left'], true) === true
			&& ($content['tableMode'] ?? false) !== true
			&& ($content['monospace'] ?? false) !== true;
	}//end hasDefaultLook()

	/**
	 * One block: a `- ` list when every line is an item, else a paragraph
	 * whose lines markdown joins with a space (breaks off). Null for a block
	 * the shell does not draw: a quote, heading or numbered list, or a list
	 * mixed with prose.
	 *
	 * @param string $block The block's markdown.
	 *
	 * @return string|null The HTML, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
	 */
	private static function blockHtml(string $block): ?string {
		$lines = array_values(array_filter(array_map('trim', explode("\n", $block)), static fn (string $line): bool => $line !== ''));
		$items = preg_grep('/^- \S/', $lines);
		if ($items !== false && count($items) === count($lines)) {
			return self::listHtml(lines: $lines);
		}

		if (preg_grep('/^([-+*>]|\d+[.)])(\s|$)/', $lines) !== []) {
			return null;
		}

		$inline = self::inlineHtml(text: implode(' ', $lines));
		if ($inline === null) {
			return null;
		}

		return '<p>'.$inline.'</p>';
	}//end blockHtml()

	/**
	 * A `- ` list, or null when an item holds a form the shell does not draw.
	 *
	 * @param list<string> $lines The items, each starting with `- `.
	 *
	 * @return string|null The HTML, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
	 */
	private static function listHtml(array $lines): ?string {
		$items = [];
		foreach ($lines as $line) {
			$item = self::inlineHtml(text: substr($line, 2));
			if ($item === null) {
				return null;
			}

			$items[] = '<li>'.$item.'</li>';
		}

		return '<ul>'.implode('', $items).'</ul>';
	}//end listHtml()

	/**
	 * Escaped text with `**strong**` and `*emphasis*` as tags; null when a
	 * star is left over (a form the shell does not draw).
	 *
	 * @param string $text The inline markdown.
	 *
	 * @return string|null The HTML, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
	 */
	private static function inlineHtml(string $text): ?string {
		$html = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$html = (string) preg_replace('/\*\*([^*\s][^*]*?)\*\*/', '<strong>$1</strong>', $html);
		$html = (string) preg_replace('/\*([^*\s][^*]*?)\*/', '<em>$1</em>', $html);
		if (str_contains($html, '*') === true) {
			return null;
		}

		return $html;
	}//end inlineHtml()
}//end class

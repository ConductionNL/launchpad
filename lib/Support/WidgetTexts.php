<?php

/**
 * WidgetTexts: the texts a reader sees in a widget, one value per dashboard language.
 *
 * A translatable text is a plain string (the primary language's value) or a
 * language map `['nl' => 'Welkom', 'en' => 'Welcome']`. Which content paths of
 * a widget type hold such a text is read from `lib/widget-text-paths.json`
 * (dot paths, `[]` for every item of an array). The same shape and the same
 * fallback order as nextcloud-vue's `resolveWidgetText`.
 *
 * @category  Support
 * @package   OCA\LaunchPad\Support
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

namespace OCA\LaunchPad\Support;

/**
 * Value shape, path walking and resolution of translatable widget texts.
 *
 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-a-widget-text-is-stored-per-language-in-the-one-tree-req-wtl-001
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods) One place for the text value shape and the path walking every reader of it uses.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The same: the value shape and its path walking stay together.
 */
final class WidgetTexts {
	/**
	 * Where the path list lives.
	 *
	 * @var string
	 */
	public const PATH = __DIR__ . '/../widget-text-paths.json';

	/**
	 * The placement columns that hold a reader's text on every widget type.
	 *
	 * @var list<string>
	 */
	public const COLUMN_FIELDS = ['customTitle', 'tileTitle', 'acknowledgementPrompt'];

	/**
	 * A language map key: a base code, optionally with a region.
	 *
	 * @var string
	 */
	private const LANGUAGE_KEY = '/^[a-z]{2}([_-][A-Za-z]{2,4})?$/';

	/**
	 * Two-letter content keys that are not languages; an object made of only
	 * these is never taken for a stray language map. The comparison
	 * operators of a source filter belong here too: `{"lt": "@now"}` is a
	 * filter on a date, not a Lithuanian text (cloud's Klanttickets stat,
	 * 20 Dec 2026, was refused with HTTP 400 on its `slaDeadline` filter).
	 *
	 * @var list<string>
	 */
	private const NOT_LANGUAGES = ['id', 'to', 'at', 'by', 'on', 'or', 'if', 'is', 'as', 'up', 'x', 'y', 'lt', 'gt', 'le', 'ge', 'eq', 'ne', 'in'];

	/**
	 * The decoded path list, per file.
	 *
	 * @var array<string, array<string, list<string>>>
	 */
	private static array $cache = [];

	/**
	 * Constructor.
	 *
	 * @param string $path The path list to read; the shipped one by default.
	 */
	public function __construct(
		private readonly string $path=self::PATH,
	) {
	}//end __construct()

	/**
	 * The translatable content paths of a widget type, [] for an unknown type.
	 *
	 * @param string $type The widget type.
	 *
	 * @return list<string> The paths.
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-launchpads-own-widgets-declare-their-translatable-fields-req-wtl-008
	 */
	public function paths(string $type): array {
		return $this->all()[$type] ?? [];
	}//end paths()

	/**
	 * Every declared type with its paths.
	 *
	 * @return array<string, list<string>> The paths per type.
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-launchpads-own-widgets-declare-their-translatable-fields-req-wtl-008
	 */
	public function all(): array {
		if (isset(self::$cache[$this->path]) === true) {
			return self::$cache[$this->path];
		}

		$decoded = null;
		if (is_readable(filename: $this->path) === true) {
			$decoded = json_decode(json: (string)file_get_contents(filename: $this->path), associative: true);
		}

		$declared = [];
		if (is_array($decoded['paths'] ?? null) === true) {
			$declared = $decoded['paths'];
		}

		$paths = [];
		foreach ($declared as $type => $list) {
			if (is_string($type) === true && is_array($list) === true) {
				$paths[$type] = array_values(array_filter($list, static fn (mixed $path): bool => is_string($path) === true && $path !== ''));
			}
		}

		self::$cache[$this->path] = $paths;
		return $paths;
	}//end all()

	/**
	 * One serialised placement with its texts resolved, children of a well
	 * or a tabs widget included.
	 *
	 * @param array<string, mixed> $placement The serialised placement.
	 * @param string               $language  The reader's language.
	 * @param string               $primary   The primary language.
	 *
	 * @return array<string, mixed> The placement.
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-every-render-path-shows-the-readers-language-with-the-primary-as-fallback-req-wtl-003
	 */
	public function resolvePlacement(array $placement, string $language, string $primary): array {
		foreach (self::COLUMN_FIELDS as $field) {
			if (array_key_exists($field, $placement) === true && is_array($placement[$field]) === true) {
				$placement[$field] = self::resolve(value: $placement[$field], language: $language, primary: $primary);
			}
		}

		if (is_array($placement['content'] ?? null) === false) {
			return $placement;
		}

		$content = self::resolveContent(
			content: $placement['content'],
			paths: $this->paths(type: (string)($placement['widgetId'] ?? $placement['type'] ?? '')),
			language: $language,
			primary: $primary
		);
		$placement['content'] = $this->children(content: $content, language: $language, primary: $primary);
		return $placement;
	}//end resolvePlacement()

	/**
	 * The child placements of a well (`placements`) or of each tab
	 * (`tabs[].placements`), resolved.
	 *
	 * @param array<string, mixed> $content  The resolved content.
	 * @param string               $language The reader's language.
	 * @param string               $primary  The primary language.
	 *
	 * @return array<string, mixed> The content.
	 */
	private function children(array $content, string $language, string $primary): array {
		if (is_array($content['placements'] ?? null) === true) {
			$content['placements'] = $this->childList(list: $content['placements'], language: $language, primary: $primary);
		}

		if (is_array($content['tabs'] ?? null) === true) {
			foreach ($content['tabs'] as $index => $tab) {
				if (is_array($tab) === true && is_array($tab['placements'] ?? null) === true) {
					$content['tabs'][$index]['placements'] = $this->childList(list: $tab['placements'], language: $language, primary: $primary);
				}
			}
		}

		return $content;
	}//end children()

	/**
	 * A list of child placements, resolved.
	 *
	 * @param array<array-key, mixed> $list     The children.
	 * @param string                  $language The reader's language.
	 * @param string                  $primary  The primary language.
	 *
	 * @return array<array-key, mixed> The children.
	 */
	private function childList(array $list, string $language, string $primary): array {
		foreach ($list as $index => $child) {
			if (is_array($child) === true) {
				$list[$index] = $this->resolvePlacement(placement: $child, language: $language, primary: $primary);
			}
		}

		return $list;
	}//end childList()

	/**
	 * Every leaf the paths reach, keyed by its concrete dot path with array
	 * indexes (`links.0.label`).
	 *
	 * @param array<string, mixed> $content The content.
	 * @param list<string>         $paths   The declared paths.
	 *
	 * @return array<string, mixed> The leaves by concrete path.
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-per-language-tree-copies-are-folded-into-the-one-tree-req-wtl-004
	 */
	public static function concreteLeaves(array $content, array $paths): array {
		$out = [];
		foreach ($paths as $path) {
			self::collectConcrete(node: $content, segments: self::segments(path: $path), prefix: '', out: $out);
		}

		return $out;
	}//end concreteLeaves()

	/**
	 * Whether a concrete path exists in the content.
	 *
	 * @param array<string, mixed> $content The content.
	 * @param string               $path    The concrete dot path.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-per-language-tree-copies-are-folded-into-the-one-tree-req-wtl-004
	 */
	public static function hasPath(array $content, string $path): bool {
		$node = $content;
		foreach (explode('.', $path) as $key) {
			if (is_array($node) === false || array_key_exists($key, $node) === false) {
				return false;
			}

			$node = $node[$key];
		}

		return true;
	}//end hasPath()

	/**
	 * The value at a concrete path, null when it is not there.
	 *
	 * @param array<string, mixed> $content The content.
	 * @param string               $path    The concrete dot path.
	 *
	 * @return mixed
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-per-language-tree-copies-are-folded-into-the-one-tree-req-wtl-004
	 */
	public static function valueAt(array $content, string $path): mixed {
		$node = $content;
		foreach (explode('.', $path) as $key) {
			if (is_array($node) === false || array_key_exists($key, $node) === false) {
				return null;
			}

			$node = $node[$key];
		}

		return $node;
	}//end valueAt()

	/**
	 * The content with the value at a concrete path replaced.
	 *
	 * @param array<string, mixed> $content The content.
	 * @param string               $path    The concrete dot path.
	 * @param mixed                $value   The value.
	 *
	 * @return array<string, mixed> The content.
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-per-language-tree-copies-are-folded-into-the-one-tree-req-wtl-004
	 */
	public static function setAt(array $content, string $path, mixed $value): array {
		$keys = explode('.', $path);
		$head = array_shift($keys);
		if ($keys === []) {
			$content[$head] = $value;
			return $content;
		}

		$child = $content[$head] ?? [];
		if (is_array($child) === false) {
			$child = [];
		}

		$content[$head] = self::setAt(content: $child, path: implode('.', $keys), value: $value);
		return $content;
	}//end setAt()

	/**
	 * Collect the leaves under a node with their concrete paths.
	 *
	 * @param mixed                                $node     The node.
	 * @param list<array{key: string, each: bool}> $segments The remaining segments.
	 * @param string                               $prefix   The node's concrete path.
	 * @param array<string, mixed>                 $out      The leaves so far.
	 *
	 * @return void
	 */
	private static function collectConcrete(mixed $node, array $segments, string $prefix, array &$out): void {
		if ($segments === []) {
			$out[$prefix] = $node;
			return;
		}

		if (is_array($node) === false || array_key_exists($segments[0]['key'], $node) === false) {
			return;
		}

		$head = array_shift($segments);
		$path = ltrim($prefix . '.' . $head['key'], '.');
		$next = $node[$head['key']];
		if ($head['each'] === false) {
			self::collectConcrete(node: $next, segments: $segments, prefix: $path, out: $out);
			return;
		}

		if (is_array($next) === true && array_is_list($next) === true) {
			foreach ($next as $index => $item) {
				self::collectConcrete(node: $item, segments: $segments, prefix: $path . '.' . $index, out: $out);
			}
		}
	}//end collectConcrete()

	/**
	 * The language maps of a placement's column texts, from their JSON.
	 *
	 * @param string|null $json The stored `text_translations`.
	 *
	 * @return array<string, array<string, string>> The maps by field.
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-a-widget-text-is-stored-per-language-in-the-one-tree-req-wtl-001
	 */
	public static function decodeColumnMaps(?string $json): array {
		$decoded = null;
		if ($json !== null && $json !== '') {
			$decoded = json_decode(json: $json, associative: true);
		}

		$maps = [];
		foreach ((array)$decoded as $field => $map) {
			if (in_array($field, self::COLUMN_FIELDS, true) === true && is_array($map) === true && self::normaliseMap(map: $map) !== []) {
				$maps[$field] = self::normaliseMap(map: $map);
			}
		}

		return $maps;
	}//end decodeColumnMaps()

	/**
	 * The JSON of a placement's column text maps, null when there is none.
	 *
	 * @param array<string, array<string, string>> $maps The maps by field.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-a-widget-text-is-stored-per-language-in-the-one-tree-req-wtl-001
	 */
	public static function encodeColumnMaps(array $maps): ?string {
		if ($maps === []) {
			return null;
		}

		return (string)json_encode($maps);
	}//end encodeColumnMaps()

	/**
	 * A column text as stored: the column value (the primary's, else the
	 * first filled) and the map to keep, null when the text has only the
	 * primary value or is a plain string.
	 *
	 * @param mixed  $value   A plain string, a language map or null.
	 * @param string $primary The primary language, '' when unknown.
	 *
	 * @return array{0: string|null, 1: array<string, string>|null}
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-a-widget-text-is-stored-per-language-in-the-one-tree-req-wtl-001
	 */
	public static function splitColumnText(mixed $value, string $primary): array {
		if (is_array($value) === false) {
			if ($value === null) {
				return [null, null];
			}

			return [(string)$value, null];
		}

		$map    = self::normaliseMap(map: $value);
		$column = self::resolve(value: $map, language: $primary, primary: $primary);
		if (count($map) > 1 || ($map !== [] && isset($map[self::baseLanguage(code: $primary)]) === false)) {
			return [$column, $map];
		}

		return [$column, null];
	}//end splitColumnText()

	/**
	 * The base language of a code: `nl_NL` and `nl-BE` become `nl`.
	 *
	 * @param mixed $code A language code.
	 *
	 * @return string The lower-case base code, or ''.
	 */
	public static function baseLanguage(mixed $code): string {
		if (is_string($code) === false || trim($code) === '') {
			return '';
		}

		return strtolower(preg_split('/[-_]/', trim($code))[0]);
	}//end baseLanguage()

	/**
	 * The base language of a code, for callers that hold an instance.
	 *
	 * @param mixed $code A language code.
	 *
	 * @return string The lower-case base code, or ''.
	 *
	 * @spec openspec/changes/template-texts-per-language/specs/admin-templates/spec.md#requirement-req-tmpl-030-a-shipped-template-installs-its-texts-in-every-language-it-ships
	 */
	public function languageOf(mixed $code): string {
		return self::baseLanguage(code: $code);
	}//end languageOf()

	/**
	 * Whether a value is a language map: a non-empty associative array whose
	 * keys are language codes and whose values are strings.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	public static function isMap(mixed $value): bool {
		if (is_array($value) === false || $value === [] || array_is_list($value) === true) {
			return false;
		}

		foreach ($value as $key => $entry) {
			if (is_string($key) === false || preg_match(self::LANGUAGE_KEY, $key) !== 1 || (is_string($entry) === false && $entry !== null)) {
				return false;
			}
		}

		return true;
	}//end isMap()

	/**
	 * A language map with base-code keys and only filled entries.
	 *
	 * @param array<string, mixed> $map The map.
	 *
	 * @return array<string, string> The normalised map.
	 */
	public static function normaliseMap(array $map): array {
		$out = [];
		foreach ($map as $key => $entry) {
			$base = self::baseLanguage(code: $key);
			if ($base !== '' && is_string($entry) === true && $entry !== '' && isset($out[$base]) === false) {
				$out[$base] = $entry;
			}
		}

		return $out;
	}//end normaliseMap()

	/**
	 * The text a reader sees: the reader's language, else the primary, else
	 * the first filled entry, else ''. A plain string is returned as it is.
	 *
	 * @param mixed  $value    A plain string or a language map.
	 * @param string $language The reader's language.
	 * @param string $primary  The primary language.
	 *
	 * @return string The text.
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-every-render-path-shows-the-readers-language-with-the-primary-as-fallback-req-wtl-003
	 */
	public static function resolve(mixed $value, string $language, string $primary): string {
		if (is_string($value) === true) {
			return $value;
		}

		if (self::isMap(value: $value) === false) {
			return '';
		}

		$map = self::normaliseMap(map: $value);
		return $map[self::baseLanguage(code: $language)] ?? $map[self::baseLanguage(code: $primary)] ?? (string)(array_values($map)[0] ?? '');
	}//end resolve()

	/**
	 * The value of one language only, without fallback. A plain string is the
	 * primary's value.
	 *
	 * @param mixed  $value    A plain string or a language map.
	 * @param string $language The language.
	 * @param string $primary  The primary language.
	 *
	 * @return string The text, or ''.
	 */
	public static function textIn(mixed $value, string $language, string $primary): string {
		$lang = self::baseLanguage(code: $language);
		if (is_string($value) === true) {
			if ($lang === self::baseLanguage(code: $primary)) {
				return $value;
			}

			return '';
		}

		if (self::isMap(value: $value) === false) {
			return '';
		}

		return self::normaliseMap(map: $value)[$lang] ?? '';
	}//end textIn()

	/**
	 * Every leaf the paths reach in a content blob.
	 *
	 * @param array<string, mixed> $content The content.
	 * @param list<string>         $paths   The paths.
	 *
	 * @return list<mixed> The leaves.
	 */
	public static function leaves(array $content, array $paths): array {
		$out = [];
		foreach ($paths as $path) {
			self::collect(node: $content, segments: self::segments(path: $path), out: $out);
		}

		return $out;
	}//end leaves()

	/**
	 * The content with every leaf at the paths replaced by `$transform(leaf)`.
	 *
	 * @param array<string, mixed>   $content The content.
	 * @param list<string>           $paths   The paths.
	 * @param callable(mixed): mixed $transform      The leaf transform.
	 *
	 * @return array<string, mixed> The content.
	 */
	public static function mapLeaves(array $content, array $paths, callable $transform): array {
		foreach ($paths as $path) {
			$content = self::mapNode(node: $content, segments: self::segments(path: $path), transform: $transform);
		}

		return $content;
	}//end mapLeaves()

	/**
	 * The content with every language map at the paths resolved for a reader.
	 *
	 * @param array<string, mixed> $content  The content.
	 * @param list<string>         $paths    The paths.
	 * @param string               $language The reader's language.
	 * @param string               $primary  The primary language.
	 *
	 * @return array<string, mixed> The content with plain strings.
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-every-render-path-shows-the-readers-language-with-the-primary-as-fallback-req-wtl-003
	 */
	public static function resolveContent(array $content, array $paths, string $language, string $primary): array {
		return self::mapLeaves(
			content: $content,
			paths: $paths,
			transform: static function (mixed $leaf) use ($language, $primary): mixed {
				if (self::isMap(value: $leaf) === true) {
					return self::resolve(value: $leaf, language: $language, primary: $primary);
				}

				return $leaf;
			}
		);
	}//end resolveContent()

	/**
	 * The dot path of the first language map outside the declared paths, or
	 * null when every map sits on a translatable path.
	 *
	 * @param array<string, mixed> $content The content.
	 * @param list<string>         $paths   The declared paths.
	 *
	 * @return string|null The offending path.
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-a-widget-text-is-stored-per-language-in-the-one-tree-req-wtl-001
	 */
	public static function strayMapPath(array $content, array $paths): ?string {
		$allowed = array_map(static fn (string $path): string => str_replace('[]', '', $path), $paths);
		return self::findStray(node: $content, prefix: '', allowed: $allowed);
	}//end strayMapPath()

	/**
	 * Walk a node for a map outside the allowed paths.
	 *
	 * @param mixed        $node    The node.
	 * @param string       $prefix  The node's path, array indexes left out.
	 * @param list<string> $allowed The allowed paths without `[]`.
	 *
	 * @return string|null The offending path.
	 */
	private static function findStray(mixed $node, string $prefix, array $allowed): ?string {
		if (is_array($node) === false) {
			return null;
		}

		if (self::isLanguageMap(node: $node, prefix: $prefix) === true) {
			return self::strayPath(prefix: $prefix, allowed: $allowed);
		}

		foreach ((new TextPaths())->ofChildren(node: $node, prefix: $prefix) as $key => $childPath) {
			$found = self::findStray(node: $node[$key], prefix: $childPath, allowed: $allowed);
			if ($found !== null) {
				return $found;
			}
		}

		return null;
	}//end findStray()

	/**
	 * Whether a node below the root is a language map (keys beyond the
	 * non-language ones).
	 *
	 * @param array<mixed> $node   The node.
	 * @param string       $prefix The node's path.
	 *
	 * @return bool
	 */
	private static function isLanguageMap(array $node, string $prefix): bool {
		return $prefix !== '' && self::isMap(value: $node) === true
			&& array_diff(array_keys($node), self::NOT_LANGUAGES) !== [];
	}//end isLanguageMap()

	/**
	 * The path of a language map when it is not an allowed one, else null.
	 *
	 * @param string       $prefix  The map's path.
	 * @param list<string> $allowed The allowed paths without `[]`.
	 *
	 * @return string|null
	 */
	private static function strayPath(string $prefix, array $allowed): ?string {
		if (in_array($prefix, $allowed, true) === true) {
			return null;
		}

		return $prefix;
	}//end strayPath()

	/**
	 * Split a path into segments.
	 *
	 * @param string $path The dot path.
	 *
	 * @return list<array{key: string, each: bool}> The segments.
	 */
	private static function segments(string $path): array {
		$segments = [];
		foreach (explode('.', $path) as $part) {
			if ($part === '') {
				continue;
			}

			$each = str_ends_with($part, '[]');
			$key  = $part;
			if ($each === true) {
				$key = substr($part, 0, -2);
			}

			$segments[] = ['key' => $key, 'each' => $each];
		}

		return $segments;
	}//end segments()

	/**
	 * Collect the leaves under a node.
	 *
	 * @param mixed                                 $node     The node.
	 * @param list<array{key: string, each: bool}>  $segments The remaining segments.
	 * @param list<mixed>                           $out      The leaves so far.
	 *
	 * @return void
	 */
	private static function collect(mixed $node, array $segments, array &$out): void {
		if ($segments === []) {
			$out[] = $node;
			return;
		}

		if (is_array($node) === false || array_key_exists($segments[0]['key'], $node) === false) {
			return;
		}

		$head = array_shift($segments);
		$next = $node[$head['key']];
		if ($head['each'] === false) {
			self::collect(node: $next, segments: $segments, out: $out);
			return;
		}

		if (is_array($next) === true && array_is_list($next) === true) {
			foreach ($next as $item) {
				self::collect(node: $item, segments: $segments, out: $out);
			}
		}
	}//end collect()

	/**
	 * Transform the leaves under a node.
	 *
	 * @param mixed                                $node     The node.
	 * @param list<array{key: string, each: bool}> $segments The remaining segments.
	 * @param callable(mixed): mixed               $transform       The leaf transform.
	 *
	 * @return mixed The node.
	 */
	private static function mapNode(mixed $node, array $segments, callable $transform): mixed {
		if ($segments === []) {
			return $transform($node);
		}

		if (is_array($node) === false || array_key_exists($segments[0]['key'], $node) === false) {
			return $node;
		}

		$head = array_shift($segments);
		$next = $node[$head['key']];
		if ($head['each'] === false) {
			$node[$head['key']] = self::mapNode(node: $next, segments: $segments, transform: $transform);
			return $node;
		}

		if (is_array($next) === true && array_is_list($next) === true) {
			foreach ($next as $index => $item) {
				$next[$index] = self::mapNode(node: $item, segments: $segments, transform: $transform);
			}

			$node[$head['key']] = $next;
		}

		return $node;
	}//end mapNode()
}//end class

<?php

/**
 * CustomCssSanitiser
 *
 * Cleans administrator CSS for LaunchPad and for one dashboard, and scopes it
 * so it cannot restyle Nextcloud outside LaunchPad (REQ-THM-003).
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-administrators-add-custom-css-cleaned-and-scoped-req-thm-003
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Db\Dashboard;

/**
 * Reads CSS as a list of plain rules (and `@media` groups of them) and rebuilds
 * only what it can read and judge safe. It works as an allow-list: anything it
 * cannot read is dropped, never passed through. Every at-rule except `@media`
 * is dropped, so `@import` and `@font-face` never survive. A declaration is
 * dropped when it holds an escape, markup, `expression(`, a script address, a
 * `behavior` or `-moz-binding` property, or a `url()` that is not one of
 * LaunchPad's own resources. Every selector is prefixed with the scope. The
 * result lists what was dropped, so the administrator can see it.
 *
 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-administrators-add-custom-css-cleaned-and-scoped-req-thm-003
 *
 * @SuppressWarnings(PHPMD.StaticAccess) DashboardLook::isResourceName is a pure function of its argument.
 */
final class CustomCssSanitiser {

	/**
	 * The largest CSS accepted and stored, in bytes.
	 */
	public const MAX_BYTES = 20480;

	/**
	 * The scope of the CSS for all of LaunchPad.
	 */
	public const GLOBAL_SCOPE = '.launchpad-workspace';

	/**
	 * What the running {@see self::sanitise()} call dropped, as labels.
	 *
	 * @var list<string>
	 */
	private array $removed = [];

	/**
	 * Finds positions and splits text outside strings and brackets.
	 *
	 * @var CssNestingScanner
	 */
	private readonly CssNestingScanner $scanner;

	/**
	 * Says why a declaration is refused.
	 *
	 * @var CssDeclarationJudge
	 */
	private readonly CssDeclarationJudge $judge;

	/**
	 * @param CssNestingScanner|null   $scanner The text scanner; one is made when none is given.
	 * @param CssDeclarationJudge|null $judge   The declaration judge; one is made when none is given.
	 */
	public function __construct(?CssNestingScanner $scanner=null, ?CssDeclarationJudge $judge=null) {
		$this->scanner = ($scanner ?? new CssNestingScanner());
		$this->judge   = ($judge ?? new CssDeclarationJudge());
	}//end __construct()

	/**
	 * The scope of the CSS for one dashboard: its region on the page.
	 *
	 * @param string $uuid The dashboard's UUID.
	 *
	 * @return string The selector of that dashboard's region.
	 *
	 * @throws InvalidArgumentException When the UUID could break out of the selector.
	 *
	 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-administrators-add-custom-css-cleaned-and-scoped-req-thm-003
	 */
	public function dashboardScope(string $uuid): string {
		if (preg_match('/^[A-Za-z0-9-]{1,64}$/', $uuid) !== 1) {
			throw new InvalidArgumentException('The dashboard has no usable identifier.');
		}

		return '.launchpad-dashboard[data-dashboard-uuid="' . $uuid . '"]';
	}//end dashboardScope()

	/**
	 * Clean CSS, scope it to one dashboard's region and set it on that
	 * dashboard; CSS that cleans to nothing clears it. The dashboard is not saved.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 * @param string    $css       The CSS as entered.
	 *
	 * @return array{css: string, removed: list<string>} The stored CSS and what was dropped.
	 *
	 * @throws InvalidArgumentException When the CSS is larger than 20 KB or the dashboard has no usable identifier.
	 *
	 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-administrators-add-custom-css-cleaned-and-scoped-req-thm-003
	 */
	public function applyToDashboard(Dashboard $dashboard, string $css): array {
		$result = $this->sanitise(css: $css, scope: $this->dashboardScope(uuid: (string)$dashboard->getUuid()));
		$stored = null;
		if ($result['css'] !== '') {
			$stored = $result['css'];
		}

		$dashboard->setCustomCss($stored);

		return $result;
	}//end applyToDashboard()

	/**
	 * Clean and scope CSS.
	 *
	 * @param string $css   The CSS as the administrator entered it.
	 * @param string $scope The selector every rule is scoped to.
	 *
	 * @return array{css: string, removed: list<string>} The CSS to store and what was dropped.
	 *
	 * @throws InvalidArgumentException When the CSS, or its scoped form, is larger than 20 KB.
	 *
	 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-administrators-add-custom-css-cleaned-and-scoped-req-thm-003
	 */
	public function sanitise(string $css, string $scope): array {
		if (strlen($css) > self::MAX_BYTES) {
			throw new InvalidArgumentException('Custom CSS may be at most 20 KB.');
		}

		$this->removed = [];
		$source  = (string)preg_replace('~/\*.*?(?:\*/|$)~s', '', $css);
		$rules   = $this->readRules(css: $source, scope: $scope, inGroup: false);
		$output  = implode("\n\n", $rules);

		if (strlen($output) > self::MAX_BYTES) {
			throw new InvalidArgumentException('Custom CSS may be at most 20 KB, also after scoping it to Launchpad.');
		}

		return ['css' => $output, 'removed' => array_values(array_unique($this->removed))];
	}//end sanitise()

	/**
	 * Read a list of rules and rebuild the safe ones.
	 *
	 * @param string       $css     The CSS, without comments.
	 * @param string       $scope   The selector every rule is scoped to.
	 * @param bool         $inGroup Whether this list sits inside an `@media` group.
	 *
	 * @return list<string> The rebuilt rules.
	 */
	private function readRules(string $css, string $scope, bool $inGroup): array {
		$rules  = [];
		$length = strlen($css);
		$pos    = 0;
		while (true) {
			$pos = $this->skipSpace(css: $css, pos: $pos);
			if ($pos >= $length) {
				break;
			}

			$end = $this->scanner->findTopLevel(css: $css, from: $pos, stops: '{;}');
			if ($end >= $length || $css[$end] !== '{') {
				$pos = $this->dropStatement(css: $css, from: $pos, end: $end);
				continue;
			}

			$close = $this->scanner->matchingBrace(css: $css, open: $end);
			if ($close >= $length) {
				$this->removed[] = 'unreadable CSS';
				break;
			}

			$prelude = trim(substr($css, $pos, ($end - $pos)));
			$body    = substr($css, ($end + 1), ($close - $end - 1));
			$pos     = ($close + 1);

			$rule = $this->readRule(prelude: $prelude, body: $body, scope: $scope, inGroup: $inGroup);
			if ($rule !== null) {
				$rules[] = $rule;
			}
		}//end while

		return $rules;
	}//end readRules()

	/**
	 * Drop a statement without a block (`@import ...;`) or text that is no rule, and say what was removed.
	 *
	 * @param string $css  The CSS.
	 * @param int    $from Where the statement starts.
	 * @param int    $end  Where it ends.
	 *
	 * @return int The position after it.
	 */
	private function dropStatement(string $css, int $from, int $end): int {
		$this->removed[] = $this->label(prelude: substr($css, $from, ($end - $from)));

		return ($end + 1);
	}//end dropStatement()

	/**
	 * The position of the first character at or after a position that is not whitespace.
	 *
	 * @param string $css The CSS.
	 * @param int    $pos The position to start from.
	 *
	 * @return int The position, the length of the CSS when only whitespace is left.
	 */
	private function skipSpace(string $css, int $pos): int {
		$length = strlen($css);
		while ($pos < $length && ctype_space($css[$pos]) === true) {
			$pos++;
		}

		return $pos;
	}//end skipSpace()

	/**
	 * Rebuild one rule or `@media` group, or null when nothing of it is kept.
	 *
	 * @param string       $prelude The selector list or at-rule prelude.
	 * @param string       $body    What is between the braces.
	 * @param string       $scope   The selector every rule is scoped to.
	 * @param bool         $inGroup Whether the rule sits inside an `@media` group.
	 *
	 * @return string|null The rebuilt rule.
	 */
	private function readRule(string $prelude, string $body, string $scope, bool $inGroup): ?string {
		if (str_starts_with($prelude, '@') === true) {
			$isMedia = preg_match('/^@media\s+([a-zA-Z0-9\s(),:.\-]+)$/i', $prelude, $match) === 1;
			if ($isMedia === false || $inGroup === true) {
				$this->removed[] = $this->label(prelude: $prelude);
				return null;
			}

			$inner = $this->readRules(css: $body, scope: $scope, inGroup: true);
			if ($inner === []) {
				return null;
			}

			$query = (string)preg_replace('/\s+/', ' ', trim($match[1]));
			return '@media ' . $query . " {\n" . implode("\n\n", $inner) . "\n}";
		}

		if ($this->scanner->findTopLevel(css: $body, from: 0, stops: '{') < strlen($body)) {
			$this->removed[] = 'nested rules';
			return null;
		}

		$selectors = $this->scopeSelectors(prelude: $prelude, scope: $scope);
		if ($selectors === null) {
			$this->removed[] = 'unsafe selector';
			return null;
		}

		$declarations = $this->readDeclarations(body: $body);
		if ($declarations === []) {
			return null;
		}

		return $selectors . " {\n  " . implode(";\n  ", $declarations) . ";\n}";
	}//end readRule()

	/**
	 * Prefix every selector of a list with the scope, or null when one cannot be judged.
	 *
	 * @param string $prelude The selector list.
	 * @param string $scope   The scope.
	 *
	 * @return string|null The scoped list.
	 */
	private function scopeSelectors(string $prelude, string $scope): ?string {
		if ($prelude === '' || preg_match('/[<\\\\@;{}]|url\(/i', $prelude) === 1) {
			return null;
		}

		$scoped = [];
		foreach ($this->scanner->splitTopLevel(text: $prelude, separator: ',') as $selector) {
			$selector = (string)preg_replace('/\s+/', ' ', trim($selector));
			if ($selector === '') {
				return null;
			}

			$scoped[] = $this->scopeOne(selector: $selector, scope: $scope);
		}

		return implode(', ', $scoped);
	}//end scopeSelectors()

	/**
	 * Prefix one selector with the scope, unless it already starts at the scope
	 * itself and stays inside it. A sibling combinator (`+`, `~`) right after the
	 * scope's compound reaches the region's siblings, outside the scope, so such
	 * a selector is prefixed as well.
	 *
	 * @param string $selector The selector.
	 * @param string $scope    The scope.
	 *
	 * @return string The scoped selector.
	 *
	 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-administrators-add-custom-css-cleaned-and-scoped-req-thm-003
	 */
	private function scopeOne(string $selector, string $scope): string {
		if (str_starts_with($selector, $scope) === true) {
			$rest = substr($selector, strlen($scope));
			if (($rest === '' || preg_match('/^[A-Za-z0-9_-]/', $rest) !== 1)
				&& $this->scanner->leavesTheCompoundBySibling(rest: $rest) === false
			) {
				return $selector;
			}
		}

		return $scope . ' ' . $selector;
	}//end scopeOne()

	/**
	 * Read the declarations of a rule and keep the safe ones.
	 *
	 * @param string       $body    What is between the braces.
	 *
	 * @return list<string> The kept declarations, as `property: value`.
	 */
	private function readDeclarations(string $body): array {
		$kept = [];
		foreach ($this->scanner->splitTopLevel(text: $body, separator: ';') as $declaration) {
			$declaration = trim($declaration);
			if ($declaration === '') {
				continue;
			}

			$colon = strpos($declaration, ':');
			if ($colon === false) {
				$this->removed[] = 'unreadable CSS';
				continue;
			}

			$property = strtolower(trim(substr($declaration, 0, $colon)));
			$value    = (string)preg_replace('/\s+/', ' ', trim(substr($declaration, ($colon + 1))));
			$problem  = $this->judge->problem(property: $property, value: $value);
			if ($problem !== null) {
				$this->removed[] = $problem;
				continue;
			}

			$kept[] = $property . ': ' . $value;
		}//end foreach

		return $kept;
	}//end readDeclarations()

	/**
	 * What the administrator is told about a dropped at-rule or unreadable text.
	 *
	 * @param string $prelude The text that was dropped.
	 *
	 * @return string The label.
	 */
	private function label(string $prelude): string {
		if (preg_match('/^\s*(@[A-Za-z-]+)/', $prelude, $match) === 1) {
			return strtolower($match[1]);
		}

		return 'unreadable CSS';
	}//end label()
}//end class

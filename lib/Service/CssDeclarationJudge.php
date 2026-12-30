<?php

/**
 * CssDeclarationJudge
 *
 * Judges one CSS declaration of administrator CSS and says why it is refused,
 * or that it is kept. Used by the custom CSS sanitiser.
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

/**
 * Refuses a declaration that holds an escape, markup, `expression(`, a script
 * address, a `behavior` or `-moz-binding` property, or a `url()` that is not
 * one of LaunchPad's own resources.
 *
 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-administrators-add-custom-css-cleaned-and-scoped-req-thm-003
 */
final class CssDeclarationJudge {

	/**
	 * Properties that run code in old browsers.
	 */
	private const SCRIPT_PROPERTIES = ['behavior', '-moz-binding'];

	/**
	 * Value fragments that run code or reach an address.
	 *
	 * @var array<string, string> Fragment => what the administrator is told.
	 */
	private const UNSAFE_VALUES = [
		'expression('  => 'expression()',
		'javascript:'  => 'javascript:',
		'vbscript:'    => 'javascript:',
		'image-set('   => 'url() to another site',
		'image('       => 'url() to another site',
		'cross-fade('  => 'url() to another site',
		'element('     => 'url() to another site',
		'src('         => 'url() to another site',
	];

	/**
	 * Why a declaration is dropped, or null when it is kept.
	 *
	 * @param string $property The property, lower case.
	 * @param string $value    The value.
	 *
	 * @return string|null What the administrator is told.
	 *
	 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-administrators-add-custom-css-cleaned-and-scoped-req-thm-003
	 */
	public function problem(string $property, string $value): ?string {
		return $this->propertyProblem(property: $property, value: $value)
			?? $this->valueProblem(value: $value)
			?? $this->urlProblem(value: $value);
	}//end problem()

	/**
	 * Why the property itself is refused: an unreadable name, an empty value or a script property.
	 *
	 * @param string $property The property, lower case.
	 * @param string $value    The value.
	 *
	 * @return string|null What the administrator is told.
	 */
	private function propertyProblem(string $property, string $value): ?string {
		if (preg_match('/^-{0,2}[a-z][a-z0-9-]*$/', $property) !== 1 || $value === '') {
			return 'unreadable CSS';
		}

		if (in_array($property, self::SCRIPT_PROPERTIES, true) === true) {
			return $property;
		}

		return null;
	}//end propertyProblem()

	/**
	 * Why the value is refused: an escape, markup, or a fragment that runs code or reaches an address.
	 *
	 * @param string $value The value.
	 *
	 * @return string|null What the administrator is told.
	 */
	private function valueProblem(string $value): ?string {
		if (str_contains($value, '\\') === true) {
			return 'escapes';
		}

		if (str_contains($value, '<') === true) {
			return 'markup';
		}

		$lower = strtolower($value);
		foreach (self::UNSAFE_VALUES as $fragment => $label) {
			if (str_contains($lower, $fragment) === true) {
				return $label;
			}
		}

		return null;
	}//end valueProblem()

	/**
	 * Why the `url()` references of a value are refused, or null when every one is a LaunchPad resource.
	 *
	 * @param string $value The value.
	 *
	 * @return string|null What the administrator is told.
	 */
	private function urlProblem(string $value): ?string {
		$calls = substr_count(strtolower($value), 'url(');
		if ($calls === 0) {
			return null;
		}

		$found = preg_match_all('~url\(\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'()]*))\s*\)~i', $value, $matches, PREG_SET_ORDER);
		if ($found !== $calls) {
			return 'url() to another site';
		}

		foreach ($matches as $match) {
			$target = (($match[1] ?? '') . ($match[2] ?? '') . ($match[3] ?? ''));
			if ($this->isOwnResource(target: $target) === false) {
				return 'url() to another site';
			}
		}

		return null;
	}//end urlProblem()

	/**
	 * Whether an address is one of LaunchPad's own uploaded resources, on this server.
	 *
	 * @param string $target The address inside `url()`.
	 *
	 * @return bool
	 */
	private function isOwnResource(string $target): bool {
		if (str_contains($target, '..') === true) {
			return false;
		}

		$isOwnPath = preg_match('~^(?:/[A-Za-z0-9_][A-Za-z0-9._-]*)*/apps/launchpad/resource/([^/?#]+)$~', $target, $match) === 1;

		return $isOwnPath === true && (new DashboardLook())->isResourceName(name: $match[1]) === true;
	}//end isOwnResource()
}//end class

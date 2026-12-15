<?php

/**
 * ShippedTemplateRegisters
 *
 * Names the OpenRegister registers the widgets of a shipped template read.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-022
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

/**
 * The registers a shipped template's widgets read.
 *
 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-022
 */
class ShippedTemplateRegisters {

	/**
	 * Widgets that name their register under `source`.
	 *
	 * @var array<int, string>
	 */
	private const SOURCE_WIDGETS = ['stat', 'object-table', 'gauge'];

	/**
	 * The registers the template's lists read, in the order they first
	 * appear. LaunchPad does not know which of them are on this instance:
	 * a list that asked to be hidden when its register is not here hides
	 * itself on the page (REQ-TMPL-022). The administrator reads the
	 * names and knows which apps the template expects.
	 *
	 * @param array<int, mixed> $widgets The definition's widgets.
	 *
	 * @return array<int, string> Register slugs, each once.
	 *
	 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-022
	 */
	public function find(array $widgets): array {
		$registers = [];
		foreach ($widgets as $widget) {
			if (is_array($widget) === true) {
				array_push($registers, ...$this->fromWidget(widget: $widget));
			}
		}

		return array_values(array: array_unique(array: array_filter($registers)));
	}//end find()

	/**
	 * The register names one widget reads.
	 *
	 * A list names its register at the top of its content, a number (the app
	 * tiles of Mijn werkdag 4), a meter and an object table under `source`.
	 * The commercial board's meter sums segments, each with its own source;
	 * its chart reads a `dataSource` and further bucket sources.
	 *
	 * @param array<mixed> $widget One widget of the definition.
	 *
	 * @return array<int, string> Register names, possibly empty strings.
	 */
	private function fromWidget(array $widget): array {
		$kind    = ($widget['widgetId'] ?? '');
		$content = (array)($widget['content'] ?? []);
		$found   = [];

		if ($kind === 'object-list') {
			$found[] = (string)($content['register'] ?? '');
		}

		if (in_array(needle: $kind, haystack: self::SOURCE_WIDGETS, strict: true) === true) {
			$found[] = (string)(((array)($content['source'] ?? []))['register'] ?? '');
		}

		foreach ((array)($content['segments'] ?? []) as $segment) {
			$found[] = (string)(((array)(((array)$segment)['source'] ?? []))['register'] ?? '');
		}

		if ($kind === 'chart') {
			array_push($found, ...$this->fromChart(content: $content));
		}

		return $found;
	}//end fromWidget()

	/**
	 * The register names a chart reads.
	 *
	 * @param array<mixed> $content The chart widget's content.
	 *
	 * @return array<int, string> Register names, possibly empty strings.
	 */
	private function fromChart(array $content): array {
		$dataSource = (array)($content['dataSource'] ?? []);
		$found      = [(string)($dataSource['register'] ?? '')];
		foreach ((array)(((array)($dataSource['bucket'] ?? []))['sources'] ?? []) as $extra) {
			$found[] = (string)(((array)$extra)['register'] ?? '');
		}

		return $found;
	}//end fromChart()
}//end class

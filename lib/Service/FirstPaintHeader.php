<?php

/**
 * FirstPaintHeader
 *
 * The page header the first-paint shell draws as text: the title widget when
 * the dashboard has one, else the greeting row of a grounded header
 * placement, else the dashboard's name and line.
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
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-the-page-header-as-text-req-fps-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

/**
 * Picks the first-paint page header from the dashboard and its shown placements.
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-the-page-header-as-text-req-fps-001
 */
final class FirstPaintHeader {

	/**
	 * The page header: the title widget when the dashboard has one
	 * (REQ-TTL-007; the header row then holds the actions only), else the
	 * greeting row when a header placement sets `content.ground` (LpToday),
	 * else the dashboard's name and line.
	 *
	 * @param array<string, mixed>       $dashboard  The dashboard.
	 * @param list<array<string, mixed>> $placements The shown placements.
	 *
	 * @return array{mode: string, name: string, description: string, groundId: string, title: string, content: array<string, mixed>, height: int}
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-the-page-header-as-text-req-fps-001
	 */
	public function forPage(array $dashboard, array $placements): array {
		$header = [
			'mode'        => 'page',
			'name'        => (string) ($dashboard['name'] ?? ''),
			'description' => (string) ($dashboard['description'] ?? ''),
			'groundId'    => '',
			'title'       => '',
			'content'     => [],
			'height'      => TitlePlacementService::HEIGHT,
		];
		foreach ($placements as $placement) {
			if (($placement['widgetId'] ?? '') === TitlePlacementService::WIDGET_ID) {
				return $this->titleHeader(header: $header, placement: $placement);
			}
		}

		foreach ($placements as $placement) {
			if (($placement['widgetId'] ?? '') === 'header' && ($placement['content']['ground'] ?? false) === true) {
				$header['mode']     = 'greeting';
				$header['groundId'] = (string) ($placement['id'] ?? '');
				$header['content']  = (array) $placement['content'];
				$header['title']    = trim((string) ($placement['content']['title'] ?? ''));
				if ($header['title'] === '') {
					$header['title'] = $header['name'];
				}

				break;
			}
		}

		return $header;
	}//end forPage()

	/**
	 * The page header of a dashboard with its title widget: mode `title`, the
	 * widget's frame id, the dashboard's name, the subline's content and the
	 * widget's height (one row shows the title only).
	 *
	 * @param array<string, mixed> $header    The page header so far.
	 * @param array<string, mixed> $placement The title placement.
	 *
	 * @return array{mode: string, name: string, description: string, groundId: string, title: string, content: array<string, mixed>, height: int}
	 */
	private function titleHeader(array $header, array $placement): array {
		$content = (array) $placement['content'];

		return [
			'mode'     => 'title',
			'groundId' => (string) ($placement['id'] ?? ''),
			'title'    => $header['name'],
			'content'  => [
				'subline'  => (string) ($content['subline'] ?? TitlePlacementService::SUBLINE_GREETING),
				'greeting' => ($content['greeting'] ?? true) !== false,
				'showDate' => ($content['showDate'] ?? true) !== false,
				'showWeek' => ($content['showWeek'] ?? true) !== false,
			] + array_intersect_key($content, array_flip(FirstPaintShell::GREETING_HEADING_KEYS)),
			'height'   => (int) ($placement['gridHeight'] ?? TitlePlacementService::HEIGHT),
		] + $header;
	}//end titleHeader()
}//end class

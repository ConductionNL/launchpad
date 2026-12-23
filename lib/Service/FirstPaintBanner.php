<?php

/**
 * FirstPaintBanner
 *
 * The welcome banner (a header placement with `content.banner`, REQ-DWB-008)
 * as text for the first-paint shell: the organisation as its kicker, the
 * greeting as its heading and the date and week as its line, as
 * welcomeBannerContent (src/utils/welcomeBanner.js) hands them to the header
 * widget. Without it the banner's frame waits as a skeleton and its heading
 * paints at mount, so the page's first useful content is the mount and not
 * the shell (first-paint-shell REQ-FPS-007).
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
 * @spec openspec/specs/first-paint-shell/spec.md#requirement-the-server-renders-the-page-header-as-text-req-fps-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use DateTimeImmutable;
use OCP\IL10N;

/**
 * Writes the welcome banner's kicker, heading and line for the shell.
 *
 * @spec openspec/specs/first-paint-shell/spec.md#requirement-the-server-renders-the-page-header-as-text-req-fps-001
 */
class FirstPaintBanner {

	/**
	 * Whether a placement is a welcome banner (isWelcomeBanner in welcomeBanner.js).
	 *
	 * @param string               $widgetId The placement's widget type.
	 * @param array<string, mixed> $content  The placement's content.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/first-paint-shell/spec.md#requirement-the-server-renders-the-page-header-as-text-req-fps-001
	 */
	public function applies(string $widgetId, array $content): bool {
		return $widgetId === 'header' && ($content['banner'] ?? false) === true;
	}//end applies()

	/**
	 * The banner's texts, or null when the placement is no welcome banner.
	 *
	 * @param IL10N                $l     The app's translations, in the reader's language.
	 * @param array<string, mixed> $input `widgetId`, `content` (the placement's), `name` (the reader's display name),
	 *                                    `timezone`, `locale`, `organisation` (the theme's name) and `now`.
	 *
	 * @return array{kicker: string, heading: string, line: string, plain: bool}|null
	 *
	 * @spec openspec/specs/first-paint-shell/spec.md#requirement-the-server-renders-the-page-header-as-text-req-fps-001
	 */
	public function texts(IL10N $l, array $input): ?array {
		$content = (array) ($input['content'] ?? []);
		if ($this->applies(widgetId: (string) ($input['widgetId'] ?? ''), content: $content) === false) {
			return null;
		}

		$kicker = (string) ($content['kicker'] ?? '');
		if ($kicker === '') {
			$kicker = trim((string) ($input['organisation'] ?? ''));
		}

		$now = $input['now'] ?? null;
		if (($now instanceof DateTimeImmutable) === false) {
			$now = new DateTimeImmutable();
		}

		$words   = new FirstPaintGreeting();
		$local   = $now->setTimezone($words->zone(timezone: (string) ($input['timezone'] ?? '')));
		$heading = $words->greeting(
			l: $l,
			input: ['content' => $content, 'name' => (string) ($input['name'] ?? ''), 'hour' => (int) $local->format('G')]
		);
		if ($heading === '') {
			$heading = trim((string) ($content['title'] ?? ''));
		}

		$line = (string) ($content['subtitle'] ?? '');
		if (trim($line) === '') {
			$line = $this->dateLine(l: $l, content: $content, input: ['now' => $local, 'locale' => (string) ($input['locale'] ?? '')]);
		}

		return [
			'kicker'  => $kicker,
			'heading' => $heading,
			'line'    => $line,
			'plain'   => ($content['bannerLook'] ?? '') === 'plain',
		];
	}//end texts()

	/**
	 * The date written out and the week, each when the content asks for it,
	 * joined by " · " (dateLine in welcomeBanner.js).
	 *
	 * @param IL10N                $l       The translations.
	 * @param array<string, mixed> $content The banner content (showDate, showWeek).
	 * @param array<string, mixed> $input   `now` (in the reader's zone) and `locale`.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/first-paint-shell/spec.md#requirement-the-server-renders-the-page-header-as-text-req-fps-001
	 */
	private function dateLine(IL10N $l, array $content, array $input): string {
		$week = ($content['showWeek'] ?? false) === true;
		if (($content['showDate'] ?? false) === true) {
			return (new FirstPaintGreeting())->heading(
				l: $l,
				input: [
					'content'  => ['showDate' => true, 'dateLineWeek' => $week],
					'now'      => $input['now'],
					'timezone' => $input['now']->getTimezone()->getName(),
					'locale'   => $input['locale'],
				]
			)['date'];
		}

		if ($week === true) {
			return strtr($l->t('week {number}'), ['{number}' => (string) (int) $input['now']->format('W')]);
		}

		return '';
	}//end dateLine()
}//end class

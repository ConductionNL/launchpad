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

		$local = $this->localNow(input: $input);

		return [
			'kicker'  => $this->kicker(content: $content, organisation: (string) ($input['organisation'] ?? '')),
			'heading' => $this->heading(l: $l, content: $content, name: (string) ($input['name'] ?? ''), local: $local),
			'line'    => $this->line(l: $l, content: $content, local: $local, locale: (string) ($input['locale'] ?? '')),
			'plain'   => ($content['bannerLook'] ?? '') === 'plain',
		];
	}//end texts()

	/**
	 * The moment of the request (`now`, else the current time) in the reader's zone (`timezone`).
	 *
	 * @param array<string, mixed> $input With `now` and `timezone`.
	 *
	 * @return DateTimeImmutable
	 */
	private function localNow(array $input): DateTimeImmutable {
		$now = $input['now'] ?? null;
		if (($now instanceof DateTimeImmutable) === false) {
			$now = new DateTimeImmutable();
		}

		return $now->setTimezone((new FirstPaintGreeting())->zone(timezone: (string) ($input['timezone'] ?? '')));
	}//end localNow()

	/**
	 * The kicker: `content.kicker`, else the organisation's name.
	 *
	 * @param array<string, mixed> $content      The banner content.
	 * @param string               $organisation The theme's name.
	 *
	 * @return string
	 */
	private function kicker(array $content, string $organisation): string {
		$kicker = (string) ($content['kicker'] ?? '');
		if ($kicker === '') {
			return trim($organisation);
		}

		return $kicker;
	}//end kicker()

	/**
	 * The heading: the greeting by the reader's hour, else `content.title`.
	 *
	 * @param IL10N                $l       The translations.
	 * @param array<string, mixed> $content The banner content.
	 * @param string               $name    The reader's display name.
	 * @param DateTimeImmutable    $local   The moment, in the reader's zone.
	 *
	 * @return string
	 */
	private function heading(IL10N $l, array $content, string $name, DateTimeImmutable $local): string {
		$input   = ['content' => $content, 'name' => $name, 'hour' => (int) $local->format('G')];
		$heading = (new FirstPaintGreeting())->greeting(l: $l, input: $input);
		if ($heading === '') {
			return trim((string) ($content['title'] ?? ''));
		}

		return $heading;
	}//end heading()

	/**
	 * The line under the heading: `content.subtitle`, else the date line.
	 *
	 * @param IL10N                $l       The translations.
	 * @param array<string, mixed> $content The banner content.
	 * @param DateTimeImmutable    $local   The moment, in the reader's zone.
	 * @param string               $locale  The reader's locale.
	 *
	 * @return string
	 */
	private function line(IL10N $l, array $content, DateTimeImmutable $local, string $locale): string {
		$line = (string) ($content['subtitle'] ?? '');
		if (trim($line) !== '') {
			return $line;
		}

		return $this->dateLine(l: $l, content: $content, local: $local, locale: $locale);
	}//end line()

	/**
	 * The date written out and the week, each when the content asks for it,
	 * joined by " · " (dateLine in welcomeBanner.js).
	 *
	 * @param IL10N                $l       The translations.
	 * @param array<string, mixed> $content The banner content (showDate, showWeek).
	 * @param DateTimeImmutable    $local   The moment, in the reader's zone.
	 * @param string               $locale  The reader's locale.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/first-paint-shell/spec.md#requirement-the-server-renders-the-page-header-as-text-req-fps-001
	 */
	private function dateLine(IL10N $l, array $content, DateTimeImmutable $local, string $locale): string {
		$week = ($content['showWeek'] ?? false) === true;
		if (($content['showDate'] ?? false) === true) {
			$zone  = $local->getTimezone()->getName();
			$input = ['content' => ['showDate' => true, 'dateLineWeek' => $week], 'now' => $local, 'timezone' => $zone, 'locale' => $locale];
			return (new FirstPaintGreeting())->heading(l: $l, input: $input)['date'];
		}

		if ($week === true) {
			return strtr($l->t('week {number}'), ['{number}' => (string) (int) $local->format('W')]);
		}

		return '';
	}//end dateLine()
}//end class

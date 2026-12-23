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
use LogicException;
use OCP\IL10N;

/**
 * Writes the welcome banner's kicker, heading and line for the shell.
 *
 * @spec openspec/specs/first-paint-shell/spec.md#requirement-the-server-renders-the-page-header-as-text-req-fps-001
 */
class FirstPaintBanner {

	/**
	 * The app's translations, in the reader's language (set by texts()).
	 *
	 * @var IL10N|null
	 */
	private ?IL10N $l = null;

	/**
	 * The moment of the request in the reader's zone (set by texts()).
	 *
	 * @var DateTimeImmutable|null
	 */
	private ?DateTimeImmutable $local = null;

	/**
	 * The reader's locale (set by texts()).
	 *
	 * @var string
	 */
	private string $locale = '';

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

		$this->l      = $l;
		$this->local  = $this->localNow(input: $input);
		$this->locale = (string) ($input['locale'] ?? '');

		return [
			'kicker'  => $this->kicker(content: $content, organisation: (string) ($input['organisation'] ?? '')),
			'heading' => $this->heading(content: $content, name: (string) ($input['name'] ?? '')),
			'line'    => $this->line(content: $content),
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
	 * @param array<string, mixed> $content The banner content.
	 * @param string               $name    The reader's display name.
	 *
	 * @return string
	 */
	private function heading(array $content, string $name): string {
		$input   = ['content' => $content, 'name' => $name, 'hour' => (int) $this->moment()->format('G')];
		$heading = (new FirstPaintGreeting())->greeting(l: $this->translations(), input: $input);
		if ($heading === '') {
			return trim((string) ($content['title'] ?? ''));
		}

		return $heading;
	}//end heading()

	/**
	 * The line under the heading: `content.subtitle`, else the date line.
	 *
	 * @param array<string, mixed> $content The banner content.
	 *
	 * @return string
	 */
	private function line(array $content): string {
		$line = (string) ($content['subtitle'] ?? '');
		if (trim($line) !== '') {
			return $line;
		}

		return $this->dateLine(content: $content);
	}//end line()

	/**
	 * The date written out and the week, each when the content asks for it,
	 * joined by " · " (dateLine in welcomeBanner.js).
	 *
	 * @param array<string, mixed> $content The banner content (showDate, showWeek).
	 *
	 * @return string
	 *
	 * @spec openspec/specs/first-paint-shell/spec.md#requirement-the-server-renders-the-page-header-as-text-req-fps-001
	 */
	private function dateLine(array $content): string {
		$l     = $this->translations();
		$local = $this->moment();
		$week  = ($content['showWeek'] ?? false) === true;
		if (($content['showDate'] ?? false) === true) {
			$zone  = $local->getTimezone()->getName();
			$input = ['content' => ['showDate' => true, 'dateLineWeek' => $week], 'now' => $local, 'timezone' => $zone, 'locale' => $this->locale];
			return (new FirstPaintGreeting())->heading(l: $l, input: $input)['date'];
		}

		if ($week === true) {
			return strtr($l->t('week {number}'), ['{number}' => (string) (int) $local->format('W')]);
		}

		return '';
	}//end dateLine()

	/**
	 * The translations texts() was given.
	 *
	 * @return IL10N
	 */
	private function translations(): IL10N {
		if ($this->l === null) {
			throw new LogicException('FirstPaintBanner: texts() sets the translations first.');
		}

		return $this->l;
	}//end translations()

	/**
	 * The moment texts() works out, the current time before it.
	 *
	 * @return DateTimeImmutable
	 */
	private function moment(): DateTimeImmutable {
		return $this->local ?? new DateTimeImmutable();
	}//end moment()
}//end class

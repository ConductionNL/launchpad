<?php

/**
 * ReaderTexts: the widget texts of a dashboard in the reader's language.
 *
 * A public, kiosk or embed reader gets plain strings resolved on the server
 * (the reader's language, else the primary, else the first filled value), so
 * an anonymous reader never receives every language (REQ-WTL-003). The
 * signed-in workspace keeps the maps so the owner can edit them, and gets the
 * dashboard's languages beside them (REQ-WTL-002).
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
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Support\WidgetTexts;
use Throwable;

/**
 * Picks the reader's language and resolves serialised placements for it.
 *
 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-every-render-path-shows-the-readers-language-with-the-primary-as-fallback-req-wtl-003
 *
 * @SuppressWarnings(PHPMD.StaticAccess) WidgetTexts is a stateless helper of pure functions over the text value shape.
 */
class ReaderTexts {
	/**
	 * The languages per dashboard id a reader gets, read once.
	 *
	 * @var array<int, array{primary: string, available: list<string>}>
	 */
	private array $languagesById = [];

	/**
	 * Constructor.
	 *
	 * @param DashboardLanguages   $languages  The dashboard's languages.
	 * @param WidgetTexts          $texts      The translatable paths per type.
	 * @param PlacementReader|null $reader     The published version's languages (publication-is-a-version REQ-PUB-003).
	 * @param DashboardMapper|null $dashboards Finds the dashboard for the published version.
	 */
	public function __construct(
		private readonly DashboardLanguages $languages,
		private readonly WidgetTexts $texts=new WidgetTexts(),
		private readonly ?PlacementReader $reader=null,
		private readonly ?DashboardMapper $dashboards=null,
	) {
	}//end __construct()

	/**
	 * The languages a reader of the dashboard gets: the published version's,
	 * else the dashboard's own.
	 *
	 * @param int $dashboardId The dashboard id.
	 *
	 * @return array{primary: string, available: list<string>}
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-readers-always-get-the-published-version-req-pub-003
	 */
	private function languagesOf(int $dashboardId): array {
		if (isset($this->languagesById[$dashboardId]) === false) {
			$this->languagesById[$dashboardId] = $this->publishedLanguagesOf(dashboardId: $dashboardId) ?? [
				'primary'   => $this->languages->primaryFor(dashboardId: $dashboardId),
				'available' => $this->languages->availableFor(dashboardId: $dashboardId),
			];
		}

		return $this->languagesById[$dashboardId];
	}//end languagesOf()

	/**
	 * The published version's languages, null when there are none to read.
	 *
	 * @param int $dashboardId The dashboard id.
	 *
	 * @return array{primary: string, available: list<string>}|null
	 */
	private function publishedLanguagesOf(int $dashboardId): ?array {
		if ($this->reader === null || $this->dashboards === null) {
			return null;
		}

		try {
			return $this->reader->languagesForViewer(dashboard: $this->dashboards->find(id: $dashboardId), mayChange: false);
		} catch (Throwable) {
			return null;
		}
	}//end publishedLanguagesOf()

	/**
	 * The language a reader reads a dashboard in: the first requested
	 * language the dashboard has (`?lang=`, then each `Accept-Language`
	 * entry in order), else the primary.
	 *
	 * @param int         $dashboardId    The dashboard id.
	 * @param string|null $requested      A `?lang=` value or a user's language.
	 * @param string|null $acceptLanguage An `Accept-Language` header.
	 *
	 * @return string The base language code, '' when the dashboard has none.
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-every-render-path-shows-the-readers-language-with-the-primary-as-fallback-req-wtl-003
	 */
	public function readerLanguage(int $dashboardId, ?string $requested, ?string $acceptLanguage=null): string {
		$available = $this->languagesOf(dashboardId: $dashboardId)['available'];
		foreach (self::candidates(requested: $requested, acceptLanguage: $acceptLanguage) as $candidate) {
			if (in_array($candidate, $available, true) === true) {
				return $candidate;
			}
		}

		return $this->languagesOf(dashboardId: $dashboardId)['primary'];
	}//end readerLanguage()

	/**
	 * A render payload with `placements` resolved for the reader and the
	 * dashboard's `languages` beside them.
	 *
	 * @param array<string, mixed> $payload        The payload; `placements` is a list of serialised placements.
	 * @param int                  $dashboardId    The dashboard id.
	 * @param string|null          $requested      A `?lang=` value or a user's language.
	 * @param string|null          $acceptLanguage An `Accept-Language` header.
	 *
	 * @return array<string, mixed> The payload.
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-every-render-path-shows-the-readers-language-with-the-primary-as-fallback-req-wtl-003
	 */
	public function resolvePayload(array $payload, int $dashboardId, ?string $requested, ?string $acceptLanguage=null): array {
		$language = $this->readerLanguage(dashboardId: $dashboardId, requested: $requested, acceptLanguage: $acceptLanguage);
		if (is_array($payload['placements'] ?? null) === true) {
			$payload['placements'] = $this->placements(placements: array_values($payload['placements']), dashboardId: $dashboardId, language: $language);
		}

		$wanted = (string)(self::candidates(requested: $requested, acceptLanguage: $acceptLanguage)[0] ?? '');
		$payload['languages'] = $this->payloadLanguages(dashboardId: $dashboardId, language: $wanted);
		return $payload;
	}//end resolvePayload()

	/**
	 * The language fields of a dashboard payload.
	 *
	 * @param int    $dashboardId The dashboard id.
	 * @param string $language    The reader's language, as asked (not yet matched).
	 *
	 * @return array{primaryLanguage: string, availableLanguages: list<string>, currentLanguage: string, isFallback: bool}
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-primary-language-is-the-primary-variant-req-wtl-002
	 */
	public function payloadLanguages(int $dashboardId, string $language): array {
		$available = $this->languagesOf(dashboardId: $dashboardId)['available'];
		$primary   = $this->languagesOf(dashboardId: $dashboardId)['primary'];
		$asked     = WidgetTexts::baseLanguage(code: $language);
		$current   = $primary;
		if (in_array($asked, $available, true) === true) {
			$current = $asked;
		}

		return [
			'primaryLanguage'    => $primary,
			'availableLanguages' => $available,
			'currentLanguage'    => $current,
			'isFallback'         => $asked !== '' && $current !== $asked,
		];
	}//end payloadLanguages()

	/**
	 * Serialised placements with every text resolved for the reader.
	 *
	 * @param list<array<string, mixed>> $placements  The serialised placements.
	 * @param int                        $dashboardId The dashboard id.
	 * @param string                     $language    The reader's language.
	 *
	 * @return list<array<string, mixed>> The placements with plain strings.
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-every-render-path-shows-the-readers-language-with-the-primary-as-fallback-req-wtl-003
	 */
	public function placements(array $placements, int $dashboardId, string $language): array {
		$primary = $this->languagesOf(dashboardId: $dashboardId)['primary'];
		return array_map(
			fn (array $placement): array => $this->placement(placement: $placement, language: $language, primary: $primary),
			$placements
		);
	}//end placements()

	/**
	 * One serialised placement with its texts resolved, children included.
	 *
	 * @param array<string, mixed> $placement The serialised placement.
	 * @param string               $language  The reader's language.
	 * @param string               $primary   The primary language.
	 *
	 * @return array<string, mixed> The placement.
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-every-render-path-shows-the-readers-language-with-the-primary-as-fallback-req-wtl-003
	 */
	public function placement(array $placement, string $language, string $primary): array {
		return $this->texts->resolvePlacement(placement: $placement, language: $language, primary: $primary);
	}//end placement()

	/**
	 * The base language codes a reader asks for, in order.
	 *
	 * @param string|null $requested      A `?lang=` value or a user's language.
	 * @param string|null $acceptLanguage An `Accept-Language` header.
	 *
	 * @return list<string> The codes.
	 */
	private static function candidates(?string $requested, ?string $acceptLanguage): array {
		$codes = [WidgetTexts::baseLanguage(code: $requested)];
		foreach (explode(',', (string)$acceptLanguage) as $part) {
			$codes[] = WidgetTexts::baseLanguage(code: explode(';', $part)[0]);
		}

		return array_values(array_unique(array_filter($codes, static fn (string $code): bool => $code !== '' && $code !== '*')));
	}//end candidates()
}//end class

<?php

/**
 * TranslationVariantResolver
 *
 * Picks the translation variant a dashboard is read in: the language the
 * caller asked for (strict), or the reader's own locale with the legacy
 * variant as the fallback (REQ-DASH-039). The read half of
 * DashboardTranslationApiController.
 *
 * @category  Controller
 * @package   OCA\LaunchPad\Controller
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

namespace OCA\LaunchPad\Controller;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardTranslationMapper;

/**
 * Resolves the variant and the available languages of a dashboard.
 */
class TranslationVariantResolver {

	/**
	 * Constructor.
	 *
	 * @param TranslationSources $translations The translation sources.
	 * @param ActionCaller       $caller       The caller, for the reader's language.
	 */
	public function __construct(
		private readonly TranslationSources $translations,
		private readonly ActionCaller $caller,
	) {
	}//end __construct()

	/**
	 * Resolve the translation variant this request should render.
	 *
	 * A usable `?lang=` query parameter selects the strict exact-match
	 * path (which may report "no such language" by returning null); its
	 * absence — or a blank / non-string value — selects the viewer's own
	 * locale, which always yields a variant. REQ-DASH-039.
	 *
	 * @param string $uuid The dashboard UUID.
	 * @param Dashboard $dashboard The dashboard entity (legacy source).
	 * @param mixed $explicitLang The raw `lang` query parameter.
	 *
	 * @return array{translation: mixed, isFallback: bool}|null The variant,
	 *                                                          or null.
	 *
	 * @spec openspec/specs/dashboard-language-content/spec.md
	 */
	public function resolveVariant(
		string $uuid,
		Dashboard $dashboard,
		mixed $explicitLang,
	): ?array {
		if (is_string($explicitLang) === false || $explicitLang === '') {
			return $this->resolveLocaleVariant(uuid: $uuid, dashboard: $dashboard);
		}

		return $this->resolveExactVariant(uuid: $uuid, explicitLang: $explicitLang);
	}//end resolveVariant()

	/**
	 * Resolve a variant that matches the requested code exactly.
	 *
	 * Strict mode for the explicit `?lang=` parameter — when no exact
	 * match exists for the requested code the caller must return 404
	 * instead of the primary-fallback envelope, so a near-miss (the
	 * service's own fallback) is reported as "no match" here.
	 * REQ-DASH-039 strict scenario.
	 *
	 * @param string $uuid The dashboard UUID.
	 * @param string $explicitLang The requested language code.
	 *
	 * @return array{translation: mixed, isFallback: bool}|null The exact
	 *                                                          match, or
	 *                                                          null.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DashboardTranslationMapper::normaliseLanguageCode is a pure string function the mapper shares.
	 */
	private function resolveExactVariant(string $uuid, string $explicitLang): ?array {
		$variant = $this->translations->translationService->resolveForLocale(
			dashboardUuid: $uuid,
			preferredLanguage: $explicitLang
		);

		$requested = DashboardTranslationMapper::normaliseLanguageCode(
			raw: $explicitLang
		);
		$matched = null;
		if ($variant !== null) {
			$matched = (string)$variant['translation']->getLanguageCode();
		}

		if ($matched !== $requested) {
			return null;
		}

		return $variant;
	}//end resolveExactVariant()

	/**
	 * Resolve the variant for the viewer's own Nextcloud language.
	 *
	 * Legacy fallback — dashboards predating REQ-DASH-038 may have no
	 * translation rows yet. Materialise an in-memory variant from the
	 * dashboard's own fields so the response envelope shape stays
	 * uniform. REQ-DASH-044.
	 *
	 * @param string $uuid The dashboard UUID.
	 * @param Dashboard $dashboard The dashboard entity (legacy source).
	 *
	 * @return array{translation: mixed, isFallback: bool} The variant.
	 */
	private function resolveLocaleVariant(string $uuid, Dashboard $dashboard): array {
		$variant = $this->translations->translationService->resolveForLocale(
			dashboardUuid: $uuid,
			preferredLanguage: $this->readerLanguage()
		);

		if ($variant !== null) {
			return $variant;
		}

		return [
			'translation' => $this->translations->translationService
				->materialiseLegacyVariant(dashboard: $dashboard),
			'isFallback' => true,
		];
	}//end resolveLocaleVariant()

	/**
	 * The reader's Nextcloud language (REQ-DASH-039); '' when unknown.
	 *
	 * @return string The language code, e.g. `nl` or `de_DE`.
	 *
	 * @spec openspec/specs/dashboard-language-content/spec.md
	 */
	private function readerLanguage(): string {
		$user = $this->caller->userSession->getUser();
		if ($user === null || $this->translations->l10nFactory === null) {
			return '';
		}

		return $this->translations->l10nFactory->getUserLanguage($user);
	}//end readerLanguage()

	/**
	 * List the language codes offered for this dashboard.
	 *
	 * A dashboard with no stored translation rows still advertises the
	 * one code the resolved variant carries, so the language switcher is
	 * never empty when content is being shown.
	 *
	 * @param string $uuid The dashboard UUID.
	 * @param array{translation: mixed, isFallback: bool} $variant The resolved variant.
	 *
	 * @return array<int, string> The available codes.
	 *
	 * @spec openspec/specs/dashboard-language-content/spec.md
	 */
	public function resolveAvailableLanguages(string $uuid, array $variant): array {
		$available = $this->translations->translationService->listAvailableLanguages(
			dashboardUuid: $uuid
		);
		if (count($available) > 0) {
			return $available;
		}

		$code = (string)$variant['translation']->getLanguageCode();
		if ($code === '') {
			return $available;
		}

		return [$code];
	}//end resolveAvailableLanguages()
}//end class

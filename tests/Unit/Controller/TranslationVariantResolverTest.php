<?php

/**
 * TranslationVariantResolverTest
 *
 * The variant a dashboard is read in: the strict language of the request or
 * the reader's locale with the legacy variant as fallback (REQ-DASH-039).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard-language-content/spec.md
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\ActionCaller;
use OCA\LaunchPad\Controller\TranslationSources;
use OCA\LaunchPad\Controller\TranslationVariantResolver;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardTranslation;
use OCA\LaunchPad\Db\DashboardTranslationMapper;
use OCA\LaunchPad\Service\ActionAuthService;
use OCA\LaunchPad\Service\DashboardTranslationService;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for TranslationVariantResolver.
 * @uses \OCA\LaunchPad\Controller\ActionCaller
 * @uses \OCA\LaunchPad\Controller\TranslationSources
 * @uses \OCA\LaunchPad\Db\Dashboard
 * @uses \OCA\LaunchPad\Db\DashboardTranslation
 * @uses \OCA\LaunchPad\Db\DashboardTranslationMapper
 */
#[CoversClass(\OCA\LaunchPad\Controller\TranslationVariantResolver::class)]
#[UsesClass(\OCA\LaunchPad\Controller\ActionCaller::class)]
#[UsesClass(\OCA\LaunchPad\Controller\TranslationSources::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Db\DashboardTranslation::class)]
#[UsesClass(\OCA\LaunchPad\Db\DashboardTranslationMapper::class)]
class TranslationVariantResolverTest extends TestCase {

	/**
	 * The translation service double.
	 *
	 * @var DashboardTranslationService&MockObject
	 */
	private DashboardTranslationService $service;

	/**
	 * The resolver under test.
	 *
	 * @var TranslationVariantResolver
	 */
	private TranslationVariantResolver $resolver;

	/**
	 * Build the resolver on doubles; no signed-in user, so the reader language is empty.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->service = $this->createMock(DashboardTranslationService::class);
		$session       = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$this->resolver = new TranslationVariantResolver(
			translations: new TranslationSources(
				dashboardMapper: $this->createMock(DashboardMapper::class),
				translationService: $this->service
			),
			caller: new ActionCaller(actionAuth: $this->createMock(ActionAuthService::class), userSession: $session)
		);
	}//end setUp()

	/**
	 * A translation row with a language code.
	 *
	 * @param string $code The language code.
	 *
	 * @return DashboardTranslation
	 */
	private function translation(string $code): DashboardTranslation {
		$translation = new DashboardTranslation();
		$translation->setLanguageCode($code);

		return $translation;
	}//end translation()

	/**
	 * A requested language that resolves to itself is returned.
	 *
	 * @return void
	 */
	public function testAnExplicitLanguageThatMatchesIsReturned(): void {
		$variant = ['translation' => $this->translation('nl'), 'isFallback' => false];
		$this->service->method('resolveForLocale')->willReturn($variant);

		$this->assertSame(expected: $variant, actual: $this->resolver->resolveVariant(uuid: 'u', dashboard: new Dashboard(), explicitLang: 'nl'));
	}//end testAnExplicitLanguageThatMatchesIsReturned()

	/**
	 * A requested language that only resolves to another one is not available.
	 *
	 * @return void
	 */
	public function testAnExplicitLanguageThatFallsBackIsNotAvailable(): void {
		$this->service->method('resolveForLocale')->willReturn(['translation' => $this->translation('en'), 'isFallback' => true]);
		$this->assertNull(actual: $this->resolver->resolveVariant(uuid: 'u', dashboard: new Dashboard(), explicitLang: 'nl'));

		$none = $this->createMock(DashboardTranslationService::class);
		$none->method('resolveForLocale')->willReturn(null);
		$resolver = new TranslationVariantResolver(
			translations: new TranslationSources(dashboardMapper: $this->createMock(DashboardMapper::class), translationService: $none),
			caller: new ActionCaller(actionAuth: $this->createMock(ActionAuthService::class), userSession: $this->createMock(IUserSession::class))
		);
		$this->assertNull(actual: $resolver->resolveVariant(uuid: 'u', dashboard: new Dashboard(), explicitLang: 'nl'));
	}//end testAnExplicitLanguageThatFallsBackIsNotAvailable()

	/**
	 * Without a usable lang parameter the reader's locale is used, and the
	 * legacy variant stands in when nothing matches.
	 *
	 * @return void
	 */
	public function testWithoutALanguageTheLocaleOrTheLegacyVariantIsUsed(): void {
		$dashboard = new Dashboard();
		$legacy    = $this->translation('en');
		$this->service->method('resolveForLocale')->willReturn(null);
		$this->service->expects($this->exactly(2))->method('materialiseLegacyVariant')->willReturn($legacy);

		foreach ([null, ''] as $explicit) {
			$variant = $this->resolver->resolveVariant(uuid: 'u', dashboard: $dashboard, explicitLang: $explicit);
			$this->assertSame(expected: $legacy, actual: $variant['translation']);
			$this->assertTrue(condition: $variant['isFallback']);
		}
	}//end testWithoutALanguageTheLocaleOrTheLegacyVariantIsUsed()

	/**
	 * The available languages are the stored ones, or the variant's own code when none are stored.
	 *
	 * @return void
	 */
	public function testAvailableLanguagesFallBackToTheVariantsOwnCode(): void {
		$variant = ['translation' => $this->translation('fr'), 'isFallback' => true];
		$this->service->method('listAvailableLanguages')->willReturnOnConsecutiveCalls(['nl', 'en'], [], []);

		$this->assertSame(expected: ['nl', 'en'], actual: $this->resolver->resolveAvailableLanguages(uuid: 'u', variant: $variant));
		$this->assertSame(expected: ['fr'], actual: $this->resolver->resolveAvailableLanguages(uuid: 'u', variant: $variant));
		$this->assertSame(
			expected: [],
			actual: $this->resolver->resolveAvailableLanguages(uuid: 'u', variant: ['translation' => $this->translation(''), 'isFallback' => true])
		);
	}//end testAvailableLanguagesFallBackToTheVariantsOwnCode()
}//end class

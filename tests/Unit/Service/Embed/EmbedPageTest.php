<?php

/**
 * EmbedPageTest
 *
 * The page that frames an embed.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service\Embed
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

namespace Unit\Service\Embed;

use OCA\LaunchPad\Entity\EmbedToken;
use OCA\LaunchPad\Entity\TenantTheme;
use OCA\LaunchPad\Service\Embed\EmbedPage;
use OCA\LaunchPad\Service\Embed\TenantThemeService;
use OCA\LaunchPad\Service\ImageHostService;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\TemplateResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

#[CoversClass(EmbedPage::class)]
#[UsesClass(EmbedToken::class)]
#[UsesClass(TenantTheme::class)]
class EmbedPageTest extends TestCase {

	private TenantThemeService&MockObject $themes;

	protected function setUp(): void {
		$this->themes = $this->createMock(TenantThemeService::class);
		$this->themes->method('rootCss')->willReturnCallback(
			static fn (?string $themeId): string => ($themeId === 'theme-zeist' ? ':root{--c-primary:#004f9f;}' : '')
		);
	}//end setUp()

	public function testThePageIsFramedOnlyByTheHostOriginsAndCarriesTheTheme(): void {
		$response = $this->page()->build(subject: ['subjectType' => 'widget', 'subjectId' => '42'], token: self::token());

		$this->assertInstanceOf(TemplateResponse::class, $response);
		$this->assertSame('embed', $response->getTemplateName());
		$this->assertSame(TemplateResponse::RENDER_AS_BASE, $response->getRenderAs());
		$this->assertSame(
			['subjectType' => 'widget', 'subjectId' => '42', 'themeCss' => ':root{--c-primary:#004f9f;}', 'themeLogo' => null],
			$response->getParams()
		);
		$this->assertStringContainsString(
			"frame-ancestors 'self' https://intranet.zeist.nl https://www.zeist.nl",
			$response->getContentSecurityPolicy()->buildPolicy()
		);

		$headers = (new ReflectionProperty(Response::class, 'headers'))->getValue($response);
		$this->assertSame('SAMEORIGIN', $headers['X-Frame-Options']);
		$this->assertSame('nosniff', $headers['X-Content-Type-Options']);
	}//end testThePageIsFramedOnlyByTheHostOriginsAndCarriesTheTheme()

	/**
	 * The page URL can hold the token, so its requests send only its origin as Referer.
	 *
	 * @return void
	 */
	public function testThePageNeverSendsItsTokenUrlAsReferer(): void {
		$response = $this->page()->build(subject: ['subjectType' => 'widget', 'subjectId' => '42'], token: self::token());

		$headers = (new ReflectionProperty(Response::class, 'headers'))->getValue($response);
		$this->assertSame(expected: 'strict-origin', actual: $headers['Referrer-Policy']);
	}//end testThePageNeverSendsItsTokenUrlAsReferer()

	public function testThePageCarriesTheImageSites(): void {
		$imageHosts = $this->createMock(ImageHostService::class);
		$imageHosts->expects($this->once())->method('provideImageSites');
		$service = new EmbedPage(themes: $this->themes, imageHosts: $imageHosts);

		$service->build(subject: ['subjectType' => 'widget', 'subjectId' => '42'], token: self::token());
	}//end testThePageCarriesTheImageSites()

	/**
	 * A theme with a logo heads the page with it, named after the theme, and
	 * the image CSP admits the logo's origin (embedded-analytics 5.5).
	 *
	 * @return void
	 */
	public function testAThemeLogoHeadsThePage(): void {
		$this->themes->method('getTheme')->willReturnCallback(
			static fn (string $id): ?TenantTheme => ($id === 'theme-zeist' ? new TenantTheme(
				id: 'theme-zeist',
				name: 'Gemeente Zeist',
				cssVariables: [],
				logoUrl: 'https://www.zeist.nl/logo.svg',
				customCss: '',
				createdBy: 'admin',
				createdAt: '2026-05-01T00:00:00Z'
			) : null)
		);

		$response = $this->page()->build(subject: ['subjectType' => 'widget', 'subjectId' => '42'], token: self::token());

		$this->assertSame(
			expected: ['url' => 'https://www.zeist.nl/logo.svg', 'name' => 'Gemeente Zeist', 'origin' => 'https://www.zeist.nl'],
			actual: $response->getParams()['themeLogo']
		);
		$this->assertMatchesRegularExpression(
			'/img-src [^;]*https:\/\/www\.zeist\.nl/',
			$response->getContentSecurityPolicy()->buildPolicy()
		);

		$none = $this->page()->build(subject: ['subjectType' => 'widget', 'subjectId' => '42'], token: self::token(theme: null));
		$this->assertNull($none->getParams()['themeLogo']);
	}//end testAThemeLogoHeadsThePage()

	/**
	 * The page builder over the mocked themes.
	 *
	 * @return EmbedPage
	 */
	private function page(): EmbedPage {
		return new EmbedPage($this->themes);
	}//end page()

	/**
	 * @param array<string, mixed> $subject
	 * @param array<string, mixed> $scope
	 * @param string|null          $theme
	 *
	 * @return EmbedToken
	 */
	private static function token(
		array $subject=['type' => 'widget', 'id' => '42'],
		array $scope=['mode' => 'read-with-interactions', 'allowedActions' => ['drillDown'], 'allowedFilters' => ['status']],
		?string $theme='theme-zeist',
	): EmbedToken {
		return EmbedToken::fromObject([
			'id' => 'token-1',
			'subject' => $subject,
			'scope' => $scope,
			'hostOrigins' => ['https://intranet.zeist.nl', 'https://www.zeist.nl'],
			'tenantThemeId' => $theme,
		]);
	}//end token()
}//end class

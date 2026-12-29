<?php

/**
 * EmbedRenderService unit tests (REQ-EMB-002/003/005, task 10).
 *
 * @category  Test
 * @package   Unit\Service\Embed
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

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Entity\EmbedToken;
use OCA\LaunchPad\Entity\EmbedTokenLimits;
use OCA\LaunchPad\Entity\EmbedTokenRevocation;
use OCA\LaunchPad\Entity\EmbedTokenStamps;
use OCA\LaunchPad\Entity\TenantTheme;
use OCA\LaunchPad\Kernel\Contracts\ConditionalServiceInterface;
use OCA\LaunchPad\Service\Embed\EmbedRenderService;
use OCA\LaunchPad\Service\Embed\ScopeEnforcementService;
use OCA\LaunchPad\Service\Embed\TenantThemeService;
use OCA\LaunchPad\Service\ImageHostService;
use OCA\LaunchPad\Service\ReaderTexts;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\TemplateResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

#[CoversClass(EmbedRenderService::class)]
#[UsesClass(EmbedTokenLimits::class)]
#[UsesClass(EmbedTokenRevocation::class)]
#[UsesClass(EmbedTokenStamps::class)]
#[UsesClass(EmbedToken::class)]
#[UsesClass(\OCA\LaunchPad\Db\ContainerChildKeys::class)]
#[UsesClass(ScopeEnforcementService::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Entity\TenantTheme::class)]
class EmbedRenderServiceTest extends TestCase {

	private DashboardMapper&MockObject $dashboards;

	private WidgetPlacementMapper&MockObject $widgets;

	private TenantThemeService&MockObject $themes;

	protected function setUp(): void {
		$this->dashboards = $this->createMock(DashboardMapper::class);
		$this->widgets    = $this->createMock(WidgetPlacementMapper::class);
		$this->themes     = $this->createMock(TenantThemeService::class);
		$this->themes->method('rootCss')->willReturnCallback(
			static fn (?string $themeId): string => ($themeId === 'theme-zeist' ? ':root{--c-primary:#004f9f;}' : '')
		);
	}//end setUp()

	public function testAWidgetComesWithItsScopeFiltersAndTheme(): void {
		$placement = $this->createMock(WidgetPlacement::class);
		$placement->method('jsonSerialize')->willReturn(['id' => 42, 'widgetType' => 'chart']);
		$this->widgets->expects($this->once())->method('find')->with(42)->willReturn($placement);

		$payload = $this->service()->render(
			subjectType: 'widget',
			subjectId: '42',
			token: self::token(subject: ['type' => 'widget', 'id' => '42', 'filterContext' => ['gemeente' => 'Amsterdam']]),
			requestFilters: ['status' => 'open', 'periode' => '2026', 'gemeente' => 'Rotterdam']
		);

		$this->assertSame([
			'scope' => ['mode' => 'read-with-interactions', 'allowedActions' => ['drillDown'], 'allowedFilters' => ['status']],
			'filters' => ['status' => 'open', 'gemeente' => 'Amsterdam'],
			'themeCss' => ':root{--c-primary:#004f9f;}',
			'subjectType' => 'widget',
			'placements' => [['id' => 42, 'widgetType' => 'chart']],
		], $payload);
	}//end testAWidgetComesWithItsScopeFiltersAndTheme()

	public function testADashboardComesWithItsWidgets(): void {
		$dashboard = $this->getMockBuilder(Dashboard::class)->onlyMethods(['jsonSerialize'])->getMock();
		$dashboard->setId(7);
		$dashboard->method('jsonSerialize')->willReturn(['uuid' => 'dash-uuid', 'name' => 'Woo']);
		$this->dashboards->expects($this->once())->method('findByUuid')->with('dash-uuid')->willReturn($dashboard);
		$first = $this->createMock(WidgetPlacement::class);
		$first->method('jsonSerialize')->willReturn(['id' => 1]);
		$second = $this->createMock(WidgetPlacement::class);
		$second->method('jsonSerialize')->willReturn(['id' => 2]);
		$this->widgets->expects($this->once())->method('findByDashboardId')->with(7)->willReturn([$first, $second]);

		$payload = $this->service()->renderDashboard(
			dashboardId: 'dash-uuid',
			token: self::token(subject: ['type' => 'dashboard', 'id' => 'dash-uuid'], scope: ['mode' => 'read'], theme: null)
		);

		$this->assertSame('dashboard', $payload['subjectType'] ?? null);
		$this->assertSame(['uuid' => 'dash-uuid', 'name' => 'Woo'], $payload['dashboard'] ?? null);
		$this->assertSame([['id' => 1], ['id' => 2]], $payload['placements'] ?? null);
		$this->assertSame(['mode' => 'read', 'allowedActions' => [], 'allowedFilters' => []], $payload['scope'] ?? null);
		$this->assertSame([], $payload['filters'] ?? null);
		$this->assertSame('', $payload['themeCss'] ?? null);
	}//end testADashboardComesWithItsWidgets()

	public function testAMissingOrUnknownSubjectIsNull(): void {
		$this->widgets->method('find')->willThrowException(new DoesNotExistException('gone'));
		$this->dashboards->method('findByUuid')->willThrowException(new DoesNotExistException('gone'));
		$service = $this->service();
		$token   = self::token();

		$this->assertNull($service->render(subjectType: 'widget', subjectId: '43', token: $token));
		$this->assertNull($service->render(subjectType: 'dashboard', subjectId: 'gone-uuid', token: $token));
		$this->assertNull($service->render(subjectType: 'report', subjectId: '42', token: $token));
		$this->assertNull($service->renderWidget(widgetId: '42 OR 1=1', token: $token));
	}//end testAMissingOrUnknownSubjectIsNull()

	/**
	 * A widget inside a well, or inside a tab of a widget in it, is drawn as a
	 * widget of its own.
	 *
	 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/widgets/spec.md#requirement-the-widget-action-menu-follows-the-mode-req-wdg-050
	 *
	 * @return void
	 */
	public function testAWidgetInsideAWellIsDrawnAsAWidgetOfItsOwn(): void {
		$well = $this->createMock(WidgetPlacement::class);
		$well->method('jsonSerialize')->willReturn(
			['id' => 12, 'dashboardId' => 7, 'widgetId' => 'container', 'customTitle' => 'Apps', 'styleConfig' => ['backgroundColor' => '#eee'], 'gridX' => 0]
		);
		$clock = ['type' => 'clock', 'uuid' => 'cd34', 'content' => ['zone' => 'Europe/Amsterdam'], 'customTitle' => 'Klok'];
		$well->method('getContentArray')->willReturn(
			[
				'placements' => [
					['type' => 'text', 'uuid' => '12-0', 'content' => ['text' => 'Eerste']],
					['type' => 'tabs', 'uuid' => 'ab12', 'content' => ['tabs' => [['id' => 't1', 'placements' => [$clock]]]]],
				],
			]
		);
		$this->widgets->expects($this->exactly(count: 2))->method('find')->with(12)->willReturn($well);
		$service = $this->service();

		$first = $service->render(subjectType: 'widget', subjectId: '12.12-0', token: self::token(subject: ['type' => 'widget', 'id' => '12.12-0']));
		$this->assertSame(expected: 'widget', actual: $first['subjectType'] ?? null);
		$this->assertEquals(
			expected: [
				[
					'id'          => 12,
					'dashboardId' => 7,
					'widgetId'    => 'text',
					'customTitle' => null,
					'styleConfig' => (object)[],
					'gridX'       => 0,
					'content'     => ['text' => 'Eerste'],
					'childKey'    => '12-0',
				],
			],
			actual: $first['placements'] ?? null
		);

		$nested = $service->render(subjectType: 'widget', subjectId: '12.cd34', token: self::token());
		$this->assertSame(expected: 'clock', actual: $nested['placements'][0]['widgetId'] ?? null);
		$this->assertSame(expected: 'Klok', actual: $nested['placements'][0]['customTitle'] ?? null);
		$this->assertSame(expected: ['zone' => 'Europe/Amsterdam'], actual: $nested['placements'][0]['content'] ?? null);
	}//end testAWidgetInsideAWellIsDrawnAsAWidgetOfItsOwn()

	/**
	 * A missing child or well is null, and a hidden well hides its child.
	 *
	 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/widgets/spec.md#requirement-the-widget-action-menu-follows-the-mode-req-wdg-050
	 *
	 * @return void
	 */
	public function testAMissingChildOrWellIsNullAndAHiddenWellHidesItsChild(): void {
		$well = $this->createMock(WidgetPlacement::class);
		$well->method('jsonSerialize')->willReturn(['id' => 12]);
		$well->method('getContentArray')->willReturn(['placements' => [['type' => 'text', 'uuid' => 'aa'], ['uuid' => 'notype']]]);
		$this->widgets->method('find')->willReturnCallback(
			static function (int $id) use ($well): WidgetPlacement {
				if ($id === 12) {
					return $well;
				}

				throw new DoesNotExistException(msg: 'gone');
			}
		);
		$token = self::token();

		$this->assertNull(actual: $this->service()->renderWidget(widgetId: '12.bb', token: $token));
		$this->assertNull(actual: $this->service()->renderWidget(widgetId: '12.notype', token: $token));
		$this->assertNull(actual: $this->service()->renderWidget(widgetId: '13.aa', token: $token));
		$this->assertNull(actual: $this->service()->renderWidget(widgetId: '12.a/b', token: $token));

		$visibility = $this->createMock(ConditionalServiceInterface::class);
		$visibility->method('visiblePlacements')->willReturn([]);
		$hidden = new EmbedRenderService(
			dashboards: $this->dashboards,
			widgets: $this->widgets,
			themes: $this->themes,
			scopes: new ScopeEnforcementService(),
			visibility: $visibility
		);
		$this->assertSame(expected: [], actual: $hidden->renderWidget(widgetId: '12.aa', token: $token)['placements'] ?? null);
	}//end testAMissingChildOrWellIsNullAndAHiddenWellHidesItsChild()

	public function testThePageIsFramedOnlyByTheHostOriginsAndCarriesTheTheme(): void {
		$response = $this->service()->page(subjectType: 'widget', subjectId: '42', token: self::token());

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
		$response = $this->service()->page(subjectType: 'widget', subjectId: '42', token: self::token());

		$headers = (new ReflectionProperty(Response::class, 'headers'))->getValue($response);
		$this->assertSame(expected: 'strict-origin', actual: $headers['Referrer-Policy']);
	}//end testThePageNeverSendsItsTokenUrlAsReferer()

	public function testThePageCarriesTheImageSites(): void {
		$imageHosts = $this->createMock(ImageHostService::class);
		$imageHosts->expects($this->once())->method('provideImageSites');
		$service = new EmbedRenderService(
			dashboards: $this->dashboards,
			widgets: $this->widgets,
			themes: $this->themes,
			scopes: new ScopeEnforcementService(),
			imageHosts: $imageHosts
		);

		$service->page(subjectType: 'widget', subjectId: '42', token: self::token());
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

		$response = $this->service()->page(subjectType: 'widget', subjectId: '42', token: self::token());

		$this->assertSame(
			expected: ['url' => 'https://www.zeist.nl/logo.svg', 'name' => 'Gemeente Zeist', 'origin' => 'https://www.zeist.nl'],
			actual: $response->getParams()['themeLogo']
		);
		$this->assertMatchesRegularExpression(
			'/img-src [^;]*https:\/\/www\.zeist\.nl/',
			$response->getContentSecurityPolicy()->buildPolicy()
		);

		$none = $this->service()->page(subjectType: 'widget', subjectId: '42', token: self::token(theme: null));
		$this->assertNull($none->getParams()['themeLogo']);
	}//end testAThemeLogoHeadsThePage()

	private function service(): EmbedRenderService {
		return new EmbedRenderService($this->dashboards, $this->widgets, $this->themes, new ScopeEnforcementService());
	}//end service()

	/**
	 * @param array<string, mixed> $subject
	 * @param array<string, mixed> $scope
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

	/**
	 * An embed has no viewer who can edit: its placements go through the
	 * visibility rules for a visitor without an account (REQ-VIS-013).
	 *
	 * @return void
	 */
	public function testAnEmbedAppliesTheVisibilityRulesForAVisitor(): void {
		$dashboard = $this->getMockBuilder(Dashboard::class)->onlyMethods(['jsonSerialize'])->getMock();
		$dashboard->setId(7);
		$dashboard->method('jsonSerialize')->willReturn(['uuid' => 'dash-uuid']);
		$this->dashboards->method('findByUuid')->willReturn($dashboard);
		$placement = $this->createMock(WidgetPlacement::class);
		$placement->method('jsonSerialize')->willReturn(['id' => 1]);
		$this->widgets->method('findByDashboardId')->willReturn([$placement]);
		$visibility = $this->createMock(ConditionalServiceInterface::class);
		$visibility->expects($this->once())->method('visiblePlacements')->with([['id' => 1]], '', false)->willReturn([]);
		$service = new EmbedRenderService($this->dashboards, $this->widgets, $this->themes, new ScopeEnforcementService(), $visibility);

		$payload = $service->renderDashboard(
			dashboardId: 'dash-uuid',
			token: self::token(subject: ['type' => 'dashboard', 'id' => 'dash-uuid'], scope: ['mode' => 'read'], theme: null)
		);

		$this->assertSame(expected: [], actual: $payload['placements'] ?? null);
	}//end testAnEmbedAppliesTheVisibilityRulesForAVisitor()

	/**
	 * A pinned filter context that is not a map pins nothing.
	 *
	 * @return void
	 */
	public function testAFilterContextThatIsNotAMapPinsNothing(): void {
		$placement = $this->createMock(WidgetPlacement::class);
		$placement->method('jsonSerialize')->willReturn(['id' => 42]);
		$this->widgets->method('find')->willReturn($placement);

		$payload = $this->service()->render(
			subjectType: 'widget',
			subjectId: '42',
			token: self::token(subject: ['type' => 'widget', 'id' => '42', 'filterContext' => 'gemeente=Amsterdam']),
			requestFilters: ['status' => 'open', 'gemeente' => 'Rotterdam']
		);

		$this->assertSame(['status' => 'open'], $payload['filters'] ?? null);
	}//end testAFilterContextThatIsNotAMapPinsNothing()

	/**
	 * The reader's language resolves the payload of the dashboard, found on
	 * the dashboard or else on its first placement.
	 *
	 * @return void
	 */
	public function testInReaderLanguageResolvesForTheDashboard(): void {
		$texts = $this->createMock(ReaderTexts::class);
		$texts->expects($this->exactly(2))
			->method('resolvePayload')
			->willReturnCallback(
				static fn (array $payload, int $dashboardId, ?string $requested): array => ['resolved' => $dashboardId, 'lang' => $requested]
			);
		$service = new EmbedRenderService($this->dashboards, $this->widgets, $this->themes, new ScopeEnforcementService(), readerTexts: $texts);

		$this->assertSame(
			['resolved' => 7, 'lang' => 'de'],
			$service->inReaderLanguage(payload: ['dashboard' => ['id' => 7], 'placements' => [['dashboardId' => 9]]], language: 'de')
		);
		$this->assertSame(
			['resolved' => 9, 'lang' => ''],
			$service->inReaderLanguage(payload: ['placements' => [5 => ['dashboardId' => 9]]], language: '')
		);
	}//end testInReaderLanguageResolvesForTheDashboard()

	/**
	 * Without reader texts, or without a dashboard to resolve for, the payload is returned as it is.
	 *
	 * @return void
	 */
	public function testInReaderLanguageLeavesThePayloadWithoutADashboardOrTexts(): void {
		$texts = $this->createMock(ReaderTexts::class);
		$texts->expects($this->never())->method('resolvePayload');
		$service = new EmbedRenderService($this->dashboards, $this->widgets, $this->themes, new ScopeEnforcementService(), readerTexts: $texts);

		$this->assertSame(['placements' => 'none'], $service->inReaderLanguage(payload: ['placements' => 'none'], language: 'de'));
		$this->assertSame(['placements' => []], $service->inReaderLanguage(payload: ['placements' => []], language: 'de'));
		$this->assertSame(
			['dashboard' => ['id' => 7]],
			$this->service()->inReaderLanguage(payload: ['dashboard' => ['id' => 7]], language: 'de')
		);
	}//end testInReaderLanguageLeavesThePayloadWithoutADashboardOrTexts()
}//end class

<?php

/**
 * FirstPaintTemplateTest
 *
 * The workspace template with the first-paint shell (first-paint-skeleton
 * task 3): the global custom CSS in the `launchpad-custom-css` element outside
 * the shell, the dashboard's own look on the shell's region, and a dashboard
 * that fills the height drawn as a grid of the library's row tracks with
 * each frame at its own cell.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/tasks.md#task-3
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\FirstPaintPage;
use OCA\LaunchPad\Service\FirstPaintLook;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/fixtures/template-functions.php';

/**
 * Tests for the shell's look, custom CSS and fill height.
 */
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintBanner::class)]
#[CoversClass(\OCA\LaunchPad\Controller\FirstPaintPage::class)]
#[CoversClass(\OCA\LaunchPad\Service\FirstPaintLook::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintShell::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintProse::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintLayout::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintGridEngine::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintPlaceholder::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintFill::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintNotices::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardLook::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintMeta::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintGreeting::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintTitleHeading::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintAnnouncement::class)]
#[UsesClass(\OCA\LaunchPad\Support\WidgetTexts::class)]
#[UsesClass(\OCA\LaunchPad\Service\UnavailableNcWidgets::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintPhoneNotice::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintRowShare::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintContentRules::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintHeader::class)]
class FirstPaintTemplateTest extends TestCase {

	/**
	 * The page values of an opened dashboard.
	 *
	 * @param array<string, mixed> $dashboard  More dashboard fields.
	 * @param list<array>          $placements The placements.
	 *
	 * @return array<string, mixed>
	 */
	private static function page(array $dashboard, array $placements): array {
		return [
			'firstLoad'         => [
				'visible' => [],
				'active'  => ['dashboard' => $dashboard + ['uuid' => 'u-1', 'name' => 'Team', 'gridColumns' => 12], 'placements' => $placements],
			],
			'activeDashboardId' => 'u-1',
			'dashboardSource'   => 'group',
			'widgets'           => [['id' => 'calendar', 'title' => 'Agenda']],
		];
	}//end page()

	/**
	 * Render the template with these parameters.
	 *
	 * @param array<string, mixed> $params The template parameters.
	 *
	 * @return string The HTML.
	 */
	private function render(array $params): string {
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnArgument(0);
		$l->method('getLocaleCode')->willReturn('en');
		// The template's own names: Nextcloud hands the parameters over as $_ and the translator as $l.
		$_ = $params; // phpcs:ignore Squiz.NamingConventions.ValidVariableName.NotCamelCaps
		ob_start();
		include __DIR__.'/../../../templates/index.php';

		return (string) ob_get_clean();
	}//end render()

	/**
	 * The look draws on the region as dashboardLook.js does; a dashboard that
	 * follows the theme gets no style; nothing but checked values goes in.
	 *
	 * @return void
	 */
	public function testTheLook(): void {
		$look = new FirstPaintLook();
		$this->assertSame(
			expected: '--color-primary-element:#1f5c3a;--color-primary-element-text:#ffffff;background-color:#ffeedd;color:#000000;--color-main-text:#000000;'
				.'background-image:url("/apps/launchpad/resource/hero-1.png");background-size:cover;background-position:center;',
			actual: $look->style(
				dashboard: ['themeAccent' => '#1F5C3A', 'themeBackgroundColor' => '#fed', 'themeBackgroundResource' => 'hero-1.png'],
				resourceUrl: '/apps/launchpad/resource/'
			)
		);
		$this->assertSame(expected: '', actual: $look->style(dashboard: [], resourceUrl: '/r/'));
		$this->assertSame(
			expected: '',
			actual: $look->style(
				dashboard: ['themeAccent' => 'red;x:y', 'themeBackgroundColor' => null, 'themeBackgroundResource' => '../etc/passwd.png'],
				resourceUrl: '/r/'
			)
		);
	}//end testTheLook()

	/**
	 * The custom CSS is printed outside the shell with the id applyCustomCss
	 * reuses, and cannot close its element; the look is on the region.
	 *
	 * @return void
	 */
	public function testCustomCssAndLookArePrinted(): void {
		$calendar = ['id' => 7, 'widgetId' => 'calendar', 'gridX' => 0, 'gridY' => 0, 'gridWidth' => 6, 'gridHeight' => 4];
		$params   = FirstPaintPage::params(
			page: self::page(dashboard: ['themeBackgroundColor' => '#000000'], placements: [$calendar]),
			context: ['customCss' => '.launchpad-workspace a{color:red}</style><b>', 'resourceUrl' => '/r/', 'reloadUrl' => '/apps/launchpad/team']
		);
		$html   = $this->render(params: $params);

		$this->assertSame(expected: 1, actual: substr_count($html, '<style id="launchpad-custom-css">'));
		$this->assertStringContainsString(needle: '.launchpad-workspace a{color:red}\3c /style>\3c b></style>', haystack: $html);
		$this->assertLessThan(maximum: strpos($html, 'id="launchpad-first-paint"'), actual: strpos($html, 'id="launchpad-custom-css"'));
		$region = '<div class="lp-fp__c app-content" style="background-color:#000000;color:#ffffff;--color-main-text:#ffffff;">';
		$this->assertStringContainsString(needle: $region, haystack: $html);

		// REQ-FPS-008, board LpLoadingFailed: one notice under the title, before the grid, with
		// its help line and the Reload link as a button; an alert shown by CSS after 15 s.
		$this->assertMatchesRegularExpression(
			pattern: '#<div class="lp-fp__x" role="alert">\s*<div class="lp-fp__xa">\s*<svg class="lp-fp__xi"[^>]*aria-hidden="true">.*?</svg>\s*'
				.'<p><b>The page could not load</b><br>Check your connection and reload the page\.</p>\s*'
				.'<a class="lp-fp__xb" href="/apps/launchpad/team"><svg[^>]*aria-hidden="true">.*?</svg>Reload</a>#s',
			string: $html
		);
		$this->assertLessThan(maximum: strpos($html, 'class="lp-fp__g'), actual: strpos($html, 'class="lp-fp__x"'));
		$this->assertGreaterThan(minimum: strpos($html, 'class="lp-fp__c app-content"'), actual: strpos($html, 'class="lp-fp__x"'));

		$plain = $this->render(params: FirstPaintPage::params(page: self::page(dashboard: [], placements: []), context: []));
		$this->assertStringNotContainsString(needle: 'launchpad-custom-css', haystack: $plain);
		$this->assertStringContainsString(needle: '<div class="lp-fp__c app-content">', haystack: $plain);
	}//end testCustomCssAndLookArePrinted()

	/**
	 * A filling dashboard: the grid carries the tracks, each frame its cell,
	 * and fit-row frames keep their rows' height; a plain one has none of it.
	 *
	 * @return void
	 */
	public function testAFillingDashboardIsAGridOfTracks(): void {
		$placements = [
			[
				'id'      => 1, 'widgetId' => 'text', 'gridX' => 0, 'gridY' => 0, 'gridWidth' => 12, 'gridHeight' => 2,
				'content' => ['fillHeight' => true, 'fitRows' => true],
			],
			['id' => 2, 'widgetId' => 'calendar', 'gridX' => 4, 'gridY' => 2, 'gridWidth' => 8, 'gridHeight' => 3],
		];
		$html       = $this->render(params: FirstPaintPage::params(page: self::page(dashboard: [], placements: $placements), context: []));

		$this->assertStringContainsString(needle: 'class="lp-fp__g lp-fp__g--fill"', haystack: $html);
		$this->assertStringContainsString(needle: '--fr:auto auto minmax(0,1fr) minmax(0,1fr) minmax(0,1fr);', haystack: $html);
		$this->assertStringContainsString(needle: '--fc:5/span 8;--fw:3/span 3;--fh:3;', haystack: $html);
		$this->assertStringContainsString(needle: 'lp-fp__f lp-fp__f--lines lp-fp__f--fit', haystack: $html);

		unset($placements[0]['content']);
		$plain = $this->render(params: FirstPaintPage::params(page: self::page(dashboard: [], placements: $placements), context: []));
		$this->assertStringNotContainsString(needle: 'lp-fp__g--fill"', haystack: $plain);
		$this->assertStringNotContainsString(needle: '--fc:', haystack: $plain);
	}//end testAFillingDashboardIsAGridOfTracks()

	/**
	 * A text widget of plain prose is printed in its frame, escaped, in place
	 * of the lines placeholder; one with markdown syntax keeps the placeholder.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
	 */
	public function testAPlainProseTextIsPrintedInItsFrame(): void {
		$cell       = ['widgetId' => 'text', 'gridY' => 0, 'gridWidth' => 6, 'gridHeight' => 2];
		$placements = [
			['id' => 1, 'gridX' => 0, 'content' => ['contentMode' => 'markdown', 'text' => "Vanaf 1 november: 'balie' en \"tel\"."]] + $cell,
			['id' => 2, 'gridX' => 6, 'content' => ['contentMode' => 'markdown', 'text' => '**Vet** [link](x)']] + $cell,
		];
		$page       = self::page(dashboard: [], placements: $placements);
		$html       = $this->render(params: FirstPaintPage::params(page: $page, context: []));

		$printed = '<div class="lp-fp__pr"><p>Vanaf 1 november: &#039;balie&#039; en &quot;tel&quot;.</p></div>';
		$this->assertStringContainsString(needle: $printed, haystack: $html);
		$this->assertSame(expected: 1, actual: substr_count($html, 'class="lp-fp__pr"'));
		$this->assertStringNotContainsString(needle: 'Vet', haystack: $html);
	}//end testAPlainProseTextIsPrintedInItsFrame()

	/**
	 * The notice banners from the page's reads stand above the dashboard in
	 * the shell, escaped, a warning in its own colours.
	 *
	 * @return void
	 */
	public function testNoticeBannersArePrinted(): void {
		$page = self::page(dashboard: [], placements: []) + [
			'apiReads' => [
				[
					'path' => '/api/announcements',
					'data' => ['announcements' => [['uuid' => 'n', 'kind' => 'notice', 'title' => '<i>Down</i>', 'body' => 'Sat', 'level' => 'warning']]],
				],
			],
		];
		$html = $this->render(params: FirstPaintPage::params(page: $page, context: []));

		$this->assertStringContainsString(needle: '<div class="lp-fp__n lp-fp__n--w">', haystack: $html);
		$this->assertStringContainsString(needle: '<b>&lt;i&gt;Down&lt;/i&gt;</b>', haystack: $html);
		$this->assertLessThan(maximum: strpos($html, 'class="lp-fp__c app-content"'), actual: strpos($html, 'class="lp-fp__n'));

		$none = $this->render(params: FirstPaintPage::params(page: self::page(dashboard: [], placements: []), context: []));
		$this->assertStringNotContainsString(needle: 'class="lp-fp__n', haystack: $none);
	}//end testNoticeBannersArePrinted()
	/**
	 * The meta line carries the rights and the last change after the
	 * description, as the page header prints them, joined to it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-the-page-header-as-text-req-fps-001
	 */
	public function testTheMetaLineCarriesTheRightsAndTheLastChange(): void {
		$page = self::page(dashboard: ['description' => 'Ons team', 'updatedAt' => '2026-01-02 10:00:00'], placements: []);
		$page['firstLoad']['active']['permissionLevel'] = 'view_only';

		$html = $this->render(params: FirstPaintPage::params(page: $page, context: []));

		$this->assertStringContainsString(
			needle: '<span class="lp-fp__mr lp-fp__mr--j"> · view only · Last changed January 2</span>',
			haystack: $html
		);

		$full = $this->render(params: FirstPaintPage::params(page: self::page(dashboard: [], placements: []), context: []));
		$this->assertStringNotContainsString(needle: 'class="lp-fp__mr', haystack: $full);
	}//end testTheMetaLineCarriesTheRightsAndTheLastChange()

	/**
	 * The title widget prints as the page's one h1 in its frame, escaped,
	 * with the kind chip and its subline, and More at its right; there is no
	 * row above the grid.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/dashboard-title-widget/specs/first-paint-shell/spec.md
	 * @spec openspec/changes/archive/2026-11-29-title-widget-holds-more/specs/dashboard-title-widget/spec.md#requirement-every-route-renders-the-title-widget-the-same-req-ttl-007
	 */
	public function testTheTitleWidgetIsTheOnlyH1(): void {
		$title = ['id' => 5, 'widgetId' => 'title', 'gridX' => 0, 'gridY' => 0, 'gridWidth' => 12, 'gridHeight' => 2, 'isVisible' => 1, 'showTitle' => 0,
			'content' => ['subline' => 'description']];
		$page  = self::page(dashboard: ['name' => 'Team <b>', 'description' => 'Ons team'], placements: [$title]);
		$page['dashboardSource'] = 'user';

		$html = $this->render(params: FirstPaintPage::params(page: $page, context: []));

		$this->assertSame(expected: 1, actual: substr_count($html, '<h1'));
		$this->assertStringContainsString(needle: '<h1>Team &lt;b&gt;</h1>', haystack: $html);
		$this->assertStringContainsString(needle: 'lp-fp__f--tt', haystack: $html);
		$this->assertMatchesRegularExpression(pattern: '#<p class="lp-fp__tx">\s*<span class="lp-fp__k">.*?Personal dashboard</span>\s*<span class="lp-fp__tl">Ons team#s', string: $html);
		$this->assertStringNotContainsString(needle: 'class="lp-fp__m"', haystack: $html);
		$this->assertStringNotContainsString(needle: 'class="lp-fp__h"', haystack: $html);
		$frame = substr($html, (int) strpos($html, 'lp-fp__f--tt'));
		$this->assertStringContainsString(needle: 'class="lp-fp__a"', haystack: $frame);
	}//end testTheTitleWidgetIsTheOnlyH1()

	/**
	 * A title widget with the greeting as its heading prints the date line and the greeting (the only h1, clipping
	 * itself as the mounted one does), not the dashboard's name; with figures below, their row is reserved at its
	 * height (a note line adds to it) and the page's padding follows the placement; without controls the status
	 * line stays for a screen reader and the More box is not drawn.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/first-paint-shell/spec.md#requirement-the-page-takes-over-without-a-layout-shift-req-fps-003
	 */
	public function testAGreetingHeadingIsPrintedAsTheMountedTitleWidget(): void {
		$content = ['heading' => 'greeting', 'subline' => 'none', 'showDate' => true, 'dateLineContext' => 'kantoor Utrecht', 'figuresBelow' => true,
			'showControls' => false, 'inlineInset' => 16, 'blockOffset' => -6, 'figures' => [['caption' => 'zaken'], ['caption' => 'afspraken']]];
		$title   = ['id' => 5, 'widgetId' => 'title', 'gridX' => 0, 'gridY' => 0, 'gridWidth' => 12, 'gridHeight' => 4, 'isVisible' => 1, 'showTitle' => 0,
			'content' => $content];
		$page    = self::page(dashboard: ['name' => 'Vandaag'], placements: [$title]);
		$context = ['user' => null, 'timezone' => 'Europe/Amsterdam'];

		$html  = $this->render(params: FirstPaintPage::params(page: $page, context: $context));
		$frame = substr($html, (int) strpos($html, 'lp-fp__f lp-fp__f--'));

		$this->assertSame(expected: 1, actual: substr_count($html, '<h1'));
		$this->assertMatchesRegularExpression(
			pattern: '#<p class="lp-fp__ghd">[^<]+ · kantoor Utrecht</p>\s*<h1 class="lp-fp__ghh">Good (morning|afternoon|evening)</h1>#',
			string: $html
		);
		$this->assertStringNotContainsString(needle: '>Vandaag</h1>', haystack: $html);
		$this->assertMatchesRegularExpression(pattern: '#^lp-fp__f [^"]*lp-fp__f--gh lp-fp__f--ghb lp-fp__f--ghn"#', string: $frame);
		$this->assertMatchesRegularExpression(pattern: '#style="[^"]*--gi:8px;--ge:12px;"#', string: $frame);
		$this->assertStringContainsString(needle: '<div class="lp-fp__ghf" style="height:74.8px" aria-hidden="true">', haystack: $frame);
		$this->assertStringContainsString(needle: 'class="lp-fp__s" role="status"', haystack: $frame);
		$this->assertMatchesRegularExpression(pattern: '#\.lp-fp__ghh\{overflow:hidden;#', string: $html);

		// A note under a caption adds a line to the row: 12 px notes, as kvk/LpTeamLead.
		$title['content'] = ['figureNoteSize' => 12, 'figures' => [['caption' => 'open zaken', 'note' => '+3 sinds vrijdag']]] + $content;
		$html             = $this->renderPage(name: 'Mijn team', title: $title, context: $context);
		$this->assertStringContainsString(needle: 'class="lp-fp__ghf" style="height:91.8px"', haystack: $html);

		// No figures below and controls on: no reserved row, the page's actions in their place, no padding.
		$title['content'] = ['heading' => 'greeting', 'subline' => 'none', 'figures' => [['caption' => 'zaken']]];
		$html             = $this->renderPage(name: 'Dashboard', title: $title, context: $context);
		$frame            = substr($html, (int) strpos($html, 'lp-fp__f lp-fp__f--'));
		$this->assertStringNotContainsString(needle: 'lp-fp__ghf', haystack: $frame);
		$this->assertStringNotContainsString(needle: 'lp-fp__f--ghb', haystack: $frame);
		$this->assertStringNotContainsString(needle: '--gi:', haystack: $frame);
		$this->assertStringContainsString(needle: 'class="lp-fp__a"', haystack: $frame);

		// A title by name prints no greeting rules: they come only with a greeting heading.
		$title['content'] = ['subline' => 'none'];
		$html             = $this->renderPage(name: 'Dashboard', title: $title, context: $context);
		$this->assertStringNotContainsString(needle: '.lp-fp__ghh{', haystack: $html);
		$this->assertStringContainsString(needle: '>Dashboard</h1>', haystack: $html);
	}//end testAGreetingHeadingIsPrintedAsTheMountedTitleWidget()

	/**
	 * A welcome banner is printed as text in its frame: the kicker, the
	 * greeting as an h2 that wraps and the date line, with its rules only on
	 * such a page; the plain look gets its own class.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/first-paint-shell/spec.md#requirement-the-server-renders-the-page-header-as-text-req-fps-001
	 */
	public function testAWelcomeBannerIsPrintedAsText(): void {
		$banner  = ['id' => 7, 'widgetId' => 'header', 'gridX' => 0, 'gridY' => 0, 'gridWidth' => 6, 'gridHeight' => 3, 'isVisible' => 1,
			'content' => ['title' => 'Today', 'banner' => true, 'greeting' => true, 'showDate' => true, 'showWeek' => true, 'kicker' => 'Intranet']];
		$context = ['user' => null, 'timezone' => 'Europe/Amsterdam'];

		$html  = $this->render(
			params: FirstPaintPage::params(page: self::page(dashboard: ['name' => 'Vandaag'], placements: [$banner]), context: $context)
		);
		$frame = substr($html, (int) strpos($html, 'lp-fp__f lp-fp__f--'));

		$this->assertMatchesRegularExpression(pattern: '#^lp-fp__f [^"]*lp-fp__f--bn"#', string: $frame);
		$this->assertMatchesRegularExpression(
			pattern: '#<p class="lp-fp__bk">Intranet</p>\s*<h2 class="lp-fp__bh">Good (morning|afternoon|evening)</h2>\s*'
				.'<p class="lp-fp__bs">[^<]+ · week \d+</p>#',
			string: $frame
		);
		$this->assertStringNotContainsString(needle: 'class="lp-fp__ft"', haystack: $frame);
		$this->assertMatchesRegularExpression(pattern: '#\.lp-fp__bh\{margin:0;font-size:30px;#', string: $html);

		$banner['content']['bannerLook'] = 'plain';
		$html = $this->render(
			params: FirstPaintPage::params(page: self::page(dashboard: ['name' => 'Vandaag'], placements: [$banner]), context: $context)
		);
		$this->assertStringContainsString(needle: 'lp-fp__f--bn lp-fp__f--bnp', haystack: $html);

		// A header without the banner flag prints no banner rules and keeps its skeleton.
		unset($banner['content']['banner']);
		$html = $this->render(
			params: FirstPaintPage::params(page: self::page(dashboard: ['name' => 'Vandaag'], placements: [$banner]), context: $context)
		);
		$this->assertStringNotContainsString(needle: '.lp-fp__bh{', haystack: $html);
		$this->assertStringNotContainsString(needle: 'lp-fp__f--bn', haystack: $html);
	}//end testAWelcomeBannerIsPrintedAsText()

	/**
	 * Render a dashboard of this name with one title placement.
	 *
	 * @param string               $name    The dashboard's name.
	 * @param array<string, mixed> $title   The title placement.
	 * @param array<string, mixed> $context The page context.
	 *
	 * @return string The HTML.
	 */
	private function renderPage(string $name, array $title, array $context): string {
		return $this->render(params: FirstPaintPage::params(page: self::page(dashboard: ['name' => $name], placements: [$title]), context: $context));
	}//end renderPage()

	/**
	 * The meta line holds the boxes DashboardPageHeader prints at mount: the
	 * kind chip with its icon, no empty description box, and no line at all
	 * when there is nothing to say; a launcher tile is a frame without card
	 * chrome that waits as one block.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-page-takes-over-without-a-layout-shift-req-fps-003
	 */
	public function testTheMetaLineAndTheTilesMatchTheMountedPage(): void {
		$tile = ['id' => 9, 'widgetId' => 'tile', 'gridX' => 0, 'gridY' => 0, 'gridWidth' => 4, 'gridHeight' => 3];
		$page = self::page(dashboard: ['updatedAt' => '2026-01-02 10:00:00'], placements: [$tile]);
		$page['dashboardSource'] = 'user';

		$html = $this->render(params: FirstPaintPage::params(page: $page, context: []));

		$this->assertMatchesRegularExpression(
			pattern: '#<span class="lp-fp__k"><svg class="lp-fp__ki" width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">'
				.'<path\s+d="M12,4A4,4[^"]*"/></svg>Personal dashboard</span>#',
			string: $html
		);
		$this->assertStringNotContainsString(needle: "<span>\u{00a0}</span>", haystack: $html);
		$this->assertStringContainsString(needle: '<span class="lp-fp__mr">Last changed January 2</span>', haystack: $html);
		$this->assertStringContainsString(needle: 'class="lp-fp__f lp-fp__f--block lp-fp__f--tile" data-placement-id="9"', haystack: $html);
		$this->assertStringContainsString(needle: '.lp-fp__f--tile .lp-fp__d{padding:0;border:0}', haystack: $html);

		$bare = self::page(dashboard: [], placements: []);
		$bare['dashboardSource'] = 'default';
		$this->assertStringNotContainsString(
			needle: 'class="lp-fp__m"',
			haystack: $this->render(params: FirstPaintPage::params(page: $bare, context: []))
		);
	}//end testTheMetaLineAndTheTilesMatchTheMountedPage()

	/**
	 * The phone's install offer has its place between the header and the
	 * grid, with the banner's own text, hidden from screen readers, and a
	 * nonce'd script that drops it within 30 days of "Not now"; the kiosk
	 * view has no box.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-page-takes-over-without-a-layout-shift-req-fps-003
	 */
	public function testThePhoneInstallOfferHasItsPlace(): void {
		$params = FirstPaintPage::params(page: self::page(dashboard: [], placements: []), context: []);
		$html   = $this->render(params: $params + ['cspNonce' => 'n0nce']);

		$this->assertStringContainsString(
			needle: '<div class="lp-fp__ib" aria-hidden="true"><b>Put Launchpad on your home screen</b>'
				.'Then your workplace opens with one tap, like an app<i></i></div>',
			haystack: $html
		);
		$this->assertStringContainsString(needle: '<script nonce="n0nce">', haystack: $html);
		$this->assertStringContainsString(needle: "localStorage.getItem('launchpad.installBanner.notNowAt')", haystack: $html);
		$this->assertStringContainsString(needle: 'Date.now()-t<2592e6', haystack: $html);
		$this->assertLessThan(maximum: strpos($html, 'class="lp-fp__g'), actual: strpos($html, 'class="lp-fp__ib"'));
		$this->assertGreaterThan(minimum: strpos($html, 'class="lp-fp__h"'), actual: strpos($html, 'class="lp-fp__ib"'));
		$this->assertStringContainsString(needle: '@media (max-width:767.98px) and (display-mode:browser){.lp-fp__ib{display:block}}', haystack: $html);

		$kiosk = $this->render(params: FirstPaintPage::params(page: self::page(dashboard: [], placements: []), context: ['kiosk' => true]));
		$this->assertStringNotContainsString(needle: 'class="lp-fp__ib"', haystack: $kiosk);
		$this->assertStringNotContainsString(needle: 'notNowAt', haystack: $kiosk);
	}//end testThePhoneInstallOfferHasItsPlace()

	/**
	 * Board LpMobile: with a title widget the offer is in the title's frame, after its card, the frames under the
	 * title on the phone's four columns move with it, and the script that fits the title's frame follows the grid.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-12-first-paint-phone-notices-in-title/specs/first-paint-shell/spec.md
	 */
	public function testWithATitleWidgetThePhoneOfferIsInTheTitleFrame(): void {
		$title = ['id' => 5, 'widgetId' => 'title', 'gridX' => 0, 'gridY' => 0, 'gridWidth' => 12, 'gridHeight' => 2, 'isVisible' => 1, 'showTitle' => 0];
		$card  = ['id' => 6, 'widgetId' => 'calendar', 'gridX' => 0, 'gridY' => 2, 'gridWidth' => 12, 'gridHeight' => 3, 'isVisible' => 1];
		$html  = $this->render(
			params: FirstPaintPage::params(page: self::page(dashboard: [], placements: [$title, $card]), context: []) + ['cspNonce' => 'n0nce']
		);

		$frame = strpos($html, 'data-placement-id="5"');
		$offer = strpos($html, 'class="lp-fp__ib"');
		$next  = strpos($html, 'data-placement-id="6"');
		$this->assertSame(expected: 1, actual: substr_count($html, 'class="lp-fp__ib"'));
		$this->assertGreaterThan(minimum: $frame, actual: $offer);
		$this->assertLessThan(maximum: $next, actual: $offer);
		$this->assertMatchesRegularExpression(pattern: '#class="lp-fp__f lp-fp__f--[a-z]+ lp-fp__f--bt"[^>]*data-placement-id="6"#', string: $html);
		$this->assertStringContainsString(needle: FirstPaintPage::TITLE_FIT_SCRIPT, haystack: $html);
		$this->assertGreaterThan(minimum: $next, actual: strpos($html, FirstPaintPage::TITLE_FIT_SCRIPT));
	}//end testWithATitleWidgetThePhoneOfferIsInTheTitleFrame()

	/**
	 * A new user without a dashboard, to whom no template applies, gets a page
	 * whose HTML holds no widget frames and no "Loading widgets" status line:
	 * only the workspace element the app mounts its empty state into.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/first-paint-shell/spec.md#requirement-no-dashboard-no-shell-req-fps-006
	 */
	public function testANewUserWithoutADashboardGetsNoFramesAndNoStatusLine(): void {
		$page = [
			'firstLoad'         => ['visible' => [], 'active' => null],
			'activeDashboardId' => '',
			'dashboardSource'   => 'none',
			'widgets'           => [['id' => 'calendar', 'title' => 'Agenda']],
		];
		$html = $this->render(params: FirstPaintPage::params(page: $page, context: ['user' => null, 'deepLink' => '']));

		$this->assertStringContainsString(needle: '<div id="app-workspace" class="launchpad-workspace">', haystack: $html);
		$this->assertStringNotContainsString(needle: 'launchpad-first-paint', haystack: $html);
		$this->assertStringNotContainsString(needle: 'lp-fp__f', haystack: $html);
		$this->assertStringNotContainsString(needle: 'data-placement-id', haystack: $html);
		$this->assertStringNotContainsString(needle: 'role="status"', haystack: $html);
		$this->assertStringNotContainsString(needle: 'Loading widgets', haystack: $html);
	}//end testANewUserWithoutADashboardGetsNoFramesAndNoStatusLine()
}//end class

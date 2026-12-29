<?php

/**
 * DashboardPayloads Test
 *
 * The visible list and the active envelope, built once for the API and for
 * the main page's initial state, and the first load the page carries.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-25-dashboard-first-load-from-initial-state/tasks.md#task-4
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\DashboardApiServices;
use OCA\LaunchPad\Controller\DashboardPayloads;
use OCA\LaunchPad\Controller\RequestActor;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardTranslation;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Kernel\Contracts\QuotaServiceInterface;
use OCA\LaunchPad\Service\ActionAuthService;
use OCA\LaunchPad\Service\DashboardReaderNames;
use OCA\LaunchPad\Service\DashboardService;
use OCA\LaunchPad\Service\DashboardTranslationService;
use OCA\LaunchPad\Service\HideableSourceAnswers;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IUser;
use OCP\L10N\IFactory;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for DashboardPayloads.
 *
 * @spec openspec/changes/archive/2026-11-25-dashboard-first-load-from-initial-state/tasks.md#task-4
 */
class DashboardPayloadsTest extends TestCase {
	private const START_DESCRIPTION = 'The dashboard everyone starts on. Edit it to change what your whole organisation sees.';

	/** @var DashboardService&MockObject */
	private $dashboardService;

	/** @var ActionAuthService&MockObject */
	private $actionAuth;

	/** @var IUserSession&MockObject */
	private $userSession;

	/**
	 * Fresh doubles for every test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->dashboardService = $this->createMock(DashboardService::class);
		$this->actionAuth = $this->createMock(ActionAuthService::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->userSession->method('getUser')->willReturn($this->createMock(IUser::class));
	}//end setUp()

	/**
	 * The organisation's start page as the app creates it.
	 *
	 * @param string $uuid The UUID.
	 * @param string $name Its name.
	 *
	 * @return Dashboard The entity.
	 */
	private function startPage(string $uuid, string $name): Dashboard {
		$dashboard = $this->dashboard(uuid: $uuid, userId: null);
		$dashboard->setName($name);
		$dashboard->setDescription(self::START_DESCRIPTION);
		$dashboard->setSlug('start');
		$dashboard->setGroupId(Dashboard::DEFAULT_GROUP_ID);
		return $dashboard;
	}//end startPage()

	/**
	 * A publication service under which the caller may not publish, so a
	 * view-only caller is a reader.
	 *
	 * @return \OCA\LaunchPad\Service\DashboardPublicationService The service.
	 */
	private function readerOnly(): \OCA\LaunchPad\Service\DashboardPublicationService {
		$publication = $this->createMock(\OCA\LaunchPad\Service\DashboardPublicationService::class);
		$groups      = $this->createMock(\OCP\IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);
		$reflection = new \ReflectionProperty(\OCA\LaunchPad\Service\DashboardPublicationService::class, 'guard');
		$reflection->setValue($publication, new \OCA\LaunchPad\Service\DashboardPublicationGuard(groupManager: $groups));
		return $publication;
	}//end readerOnly()

	/**
	 * A Dutch reader's language: `findLanguage` says nl and the app's
	 * catalogue translates the start page's texts.
	 *
	 * @return IFactory The factory.
	 */
	private function dutch(): IFactory {
		$l10n = $this->createMock(\OCP\IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => [
			'Today'                  => 'Vandaag',
			self::START_DESCRIPTION  => 'Het dashboard waarmee iedereen begint. Pas het aan om te veranderen wat de hele organisatie ziet.',
			'The dashboard everyone starts on.' => 'Het dashboard waarmee iedereen begint.',
			'First thing today'      => 'Vandaag eerst',
			'Calendar and where you left off' => 'Agenda en waar je gebleven was',
			'Find a colleague'       => 'Vind een collega',
		][$text] ?? $text);
		$factory = $this->createMock(IFactory::class);
		$factory->method('findLanguage')->willReturn('nl');
		$factory->method('get')->willReturn($l10n);
		return $factory;
	}//end dutch()

	/**
	 * Alice's own dashboard with the given name.
	 *
	 * @param string $uuid The UUID.
	 * @param string $name Its name.
	 *
	 * @return Dashboard The entity.
	 */
	private function named(string $uuid, string $name): Dashboard {
		$dashboard = $this->dashboard(uuid: $uuid, userId: 'alice');
		$dashboard->setName($name);
		return $dashboard;
	}//end named()

	/**
	 * A dashboard entity with the given uuid and owner.
	 *
	 * @param string      $uuid   The UUID.
	 * @param string|null $userId The owner, null for a group dashboard.
	 *
	 * @return Dashboard The entity.
	 */
	private function dashboard(string $uuid, ?string $userId): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setUuid($uuid);
		$dashboard->setName('Team');
		$dashboard->setUserId($userId);
		return $dashboard;
	}//end dashboard()

	/**
	 * The payloads under test.
	 *
	 * @param QuotaServiceInterface|null $quota The quota service, if any.
	 * @param bool                       $withActor Whether the action check is there.
	 *
	 * @return DashboardPayloads The builder.
	 */
	private function payloads(?QuotaServiceInterface $quota=null, bool $withActor=true): DashboardPayloads {
		$actor = null;
		if ($withActor === true) {
			$actor = new RequestActor(userSession: $this->userSession, actionAuth: $this->actionAuth);
		}

		return new DashboardPayloads(
			services: new DashboardApiServices(dashboardService: $this->dashboardService, quotaService: $quota),
			actor: $actor
		);
	}//end payloads()

	/**
	 * Without the quota service the list is bare, each row tagged with its
	 * source and the caller's ownership.
	 *
	 * @return void
	 */
	public function testVisibleListWithoutQuotaIsTheBareList(): void {
		$list = $this->payloads()->visibleList(
			userId: 'alice',
			items: [
				['dashboard' => $this->dashboard(uuid: 'a', userId: 'alice'), 'source' => 'user'],
				['dashboard' => $this->dashboard(uuid: 'b', userId: null), 'source' => 'group'],
			]
		);

		self::assertCount(expectedCount: 2, haystack: $list);
		self::assertSame(expected: 'user', actual: $list[0]['source']);
		self::assertTrue(condition: $list[0]['isOwner']);
		self::assertSame(expected: 'group', actual: $list[1]['source']);
		self::assertFalse(condition: $list[1]['isOwner']);
	}//end testVisibleListWithoutQuotaIsTheBareList()

	/**
	 * Each dashboard in the list is named in the reader's language; one
	 * without that language keeps its own (primary) name (REQ-DASH-045).
	 *
	 * @return void
	 */
	public function testVisibleListNamesDashboardsInTheReadersLanguage(): void {
		$names = $this->createMock(DashboardReaderNames::class);
		$names->expects($this->once())->method('namesInLanguage')
			->with(['a', 'b'], 'nl')
			->willReturn(['a' => 'Vandaag']);
		$l10n = $this->createMock(IFactory::class);
		$l10n->method('findLanguage')->willReturn('nl');

		$payloads = new DashboardPayloads(
			services: new DashboardApiServices(dashboardService: $this->dashboardService, l10nFactory: $l10n, readerNames: $names)
		);
		$list = $payloads->visibleList(
			userId: 'alice',
			items: [
				['dashboard' => $this->dashboard(uuid: 'a', userId: 'alice'), 'source' => 'user'],
				['dashboard' => $this->dashboard(uuid: 'b', userId: null), 'source' => 'group'],
			]
		);

		self::assertSame(expected: ['Vandaag', 'Team'], actual: array_column(array: $list, column_key: 'name'));
	}//end testVisibleListNamesDashboardsInTheReadersLanguage()

	/**
	 * The organisation's start page, which the app names once in the
	 * instance's language, is listed in the reader's language while it keeps
	 * that name; a name an administrator chose, or another dashboard called
	 * "Today", stays as it is (REQ-DASH-045).
	 *
	 * @return void
	 */
	public function testVisibleListNamesTheStartPageInTheReadersLanguage(): void {
		$names = $this->createMock(DashboardReaderNames::class);
		$names->method('namesInLanguage')->willReturn([]);
		$payloads = new DashboardPayloads(
			services: new DashboardApiServices(dashboardService: $this->dashboardService, l10nFactory: $this->dutch(), readerNames: $names)
		);

		$list = $payloads->visibleList(
			userId: 'alice',
			items: [
				['dashboard' => $this->startPage(uuid: 's', name: 'Today'), 'source' => 'default'],
				['dashboard' => $this->startPage(uuid: 'r', name: 'Our start'), 'source' => 'default'],
				['dashboard' => $this->named(uuid: 'a', name: 'Today'), 'source' => 'user'],
			]
		);

		self::assertSame(expected: ['Vandaag', 'Our start', 'Today'], actual: array_column(array: $list, column_key: 'name'));
	}//end testVisibleListNamesTheStartPageInTheReadersLanguage()

	/**
	 * A reader of the start page gets its name and description in their
	 * language; someone who may change it gets the stored texts, so a save
	 * does not write the translation over them.
	 *
	 * @return void
	 */
	public function testAReaderOfTheStartPageGetsItsTextsInTheirLanguage(): void {
		$payloads = new DashboardPayloads(
			services: new DashboardApiServices(dashboardService: $this->dashboardService, l10nFactory: $this->dutch(), publication: $this->readerOnly())
		);

		$texts = [];
		foreach ([Dashboard::PERMISSION_VIEW_ONLY, 'full'] as $level) {
			$envelope = $payloads->active(userId: 'alice', opening: [
				'dashboard' => $this->startPage(uuid: 's', name: 'Today'),
				'placements' => [],
				'permissionLevel' => $level,
			]);
			$texts[]  = [$envelope['dashboard']['name'], $envelope['dashboard']['description']];
			$fields   = $payloads->forCaller(
				dashboard: $this->startPage(uuid: 's', name: 'Today'),
				placements: [],
				permissionLevel: $level,
				userId: 'alice'
			)['fields'];
			$texts[]  = [$fields['name'] ?? 'Today', $fields['description'] ?? self::START_DESCRIPTION];
		}

		self::assertSame(
			expected: [
				['Vandaag', 'Het dashboard waarmee iedereen begint.'],
				['Vandaag', 'Het dashboard waarmee iedereen begint.'],
				['Today', self::START_DESCRIPTION],
				['Today', self::START_DESCRIPTION],
			],
			actual: $texts
		);
	}//end testAReaderOfTheStartPageGetsItsTextsInTheirLanguage()

	/**
	 * The serialised placements as the dashboard's address gives them to the
	 * caller: forCaller() says whether they may change it, the start page's
	 * reader texts follow from that.
	 *
	 * @param DashboardPayloads          $payloads   The builder.
	 * @param Dashboard                  $dashboard  The dashboard.
	 * @param list<array<string, mixed>> $placements The serialised placements.
	 * @param string                     $level      The caller's permission level.
	 *
	 * @return list<array<string, mixed>> The placements.
	 */
	private function forReaderOf(DashboardPayloads $payloads, Dashboard $dashboard, array $placements, string $level): array {
		$this->dashboardService->method('withReaderLayer')->willReturnArgument(0);
		$mayChange = $payloads->forCaller(dashboard: $dashboard, placements: [], permissionLevel: $level, userId: 'alice')['mayChange'];
		return $payloads->startPage()->placementsForReader(dashboard: $dashboard, placements: $placements, mayChange: $mayChange);
	}//end forReaderOf()

	/**
	 * The start page's seeded widget texts in a placement payload.
	 *
	 * @param string $heading   The heading's stored title.
	 * @param string $colleague The people widget's stored title.
	 *
	 * @return list<array<string, mixed>> Two serialised placements.
	 */
	private static function seededPlacements(string $heading, string $colleague): array {
		return [
			['id' => 1, 'widgetId' => 'section-heading', 'customTitle' => null, 'content' => ['title' => $heading, 'description' => 'Calendar and where you left off']],
			['id' => 2, 'widgetId' => 'people', 'customTitle' => $colleague, 'content' => ['title' => $colleague, 'layout' => 'list']],
		];
	}//end seededPlacements()

	/**
	 * A reader of the start page gets the widget texts the app seeded in
	 * their language; who may change it gets them as stored; a title an
	 * administrator wrote and any other dashboard stay as they are.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard-language-content/spec.md#requirement-req-dash-045-the-dashboard-list-names-each-dashboard-in-the-readers-language
	 */
	public function testAReaderOfTheStartPageGetsItsSeededWidgetTextsInTheirLanguage(): void {
		$payloads = new DashboardPayloads(
			services: new DashboardApiServices(dashboardService: $this->dashboardService, l10nFactory: $this->dutch(), publication: $this->readerOnly())
		);
		$seeded   = self::seededPlacements(heading: 'First thing today', colleague: 'Find a colleague');

		$reader = $this->forReaderOf(payloads: $payloads, dashboard: $this->startPage(uuid: 's', name: 'Today'), placements: $seeded, level: Dashboard::PERMISSION_VIEW_ONLY);
		self::assertSame(
			expected: [
				['id' => 1, 'widgetId' => 'section-heading', 'customTitle' => null, 'content' => ['title' => 'Vandaag eerst', 'description' => 'Agenda en waar je gebleven was']],
				['id' => 2, 'widgetId' => 'people', 'customTitle' => 'Vind een collega', 'content' => ['title' => 'Vind een collega', 'layout' => 'list']],
			],
			actual: $reader
		);

		$own = self::seededPlacements(heading: 'Our week', colleague: 'Find a colleague');
		self::assertSame(
			expected: 'Our week',
			actual: $this->forReaderOf(payloads: $payloads, dashboard: $this->startPage(uuid: 's', name: 'Today'), placements: $own, level: Dashboard::PERMISSION_VIEW_ONLY)[0]['content']['title']
		);
		self::assertSame(
			expected: $seeded,
			actual: $this->forReaderOf(payloads: $payloads, dashboard: $this->startPage(uuid: 's', name: 'Today'), placements: $seeded, level: 'full')
		);
		self::assertSame(
			expected: $seeded,
			actual: $this->forReaderOf(payloads: $payloads, dashboard: $this->dashboard(uuid: 'o', userId: 'bob'), placements: $seeded, level: Dashboard::PERMISSION_VIEW_ONLY)
		);
	}//end testAReaderOfTheStartPageGetsItsSeededWidgetTextsInTheirLanguage()

	/**
	 * A start page seeded in the instance language (Dutch) gives an English
	 * reader the English texts.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard-language-content/spec.md#requirement-req-dash-045-the-dashboard-list-names-each-dashboard-in-the-readers-language
	 */
	public function testAStartPageSeededInTheInstanceLanguageReadsInEnglish(): void {
		$dutch   = $this->dutch()->get(app: 'launchpad');
		$english = $this->createMock(\OCP\IL10N::class);
		$english->method('t')->willReturnArgument(0);
		$factory = $this->createMock(IFactory::class);
		$factory->method('findLanguage')->willReturn('en');
		$factory->method('findGenericLanguage')->willReturn('nl');
		$factory->method('get')->willReturnCallback(static fn (string $app, ?string $lang=null): \OCP\IL10N => $lang === 'nl' ? $dutch : $english);
		$payloads = new DashboardPayloads(
			services: new DashboardApiServices(dashboardService: $this->dashboardService, l10nFactory: $factory, publication: $this->readerOnly())
		);

		$placements = $this->forReaderOf(
			payloads: $payloads,
			dashboard: $this->startPage(uuid: 's', name: 'Vandaag'),
			placements: self::seededPlacements(heading: 'Vandaag eerst', colleague: 'Vind een collega'),
			level: Dashboard::PERMISSION_VIEW_ONLY
		);

		self::assertSame(expected: ['First thing today', 'Find a colleague'], actual: [$placements[0]['content']['title'], $placements[1]['customTitle']]);
	}//end testAStartPageSeededInTheInstanceLanguageReadsInEnglish()

	/**
	 * Who sets up the start page opens it editable; a reader keeps view
	 * only (#3445). Any other view-only dashboard is left as it is.
	 *
	 * @return void
	 */
	public function testTheStartPageOpensEditableForItsEditors(): void {
		$this->dashboardService->method('mayEditStartPage')->willReturnCallback(static fn (string $userId): bool => $userId === 'admin');
		$payloads = new DashboardPayloads(services: new DashboardApiServices(dashboardService: $this->dashboardService));

		$levels = [];
		foreach (['admin', 'alice'] as $userId) {
			foreach ([$this->startPage(uuid: 's', name: 'Today'), $this->dashboard(uuid: 'o', userId: 'bob')] as $dashboard) {
				$levels[] = $payloads->active(userId: $userId, opening: [
					'dashboard' => $dashboard,
					'placements' => [],
					'permissionLevel' => Dashboard::PERMISSION_VIEW_ONLY,
				])['permissionLevel'];
			}
		}

		self::assertSame(
			expected: [Dashboard::PERMISSION_FULL, Dashboard::PERMISSION_VIEW_ONLY, Dashboard::PERMISSION_VIEW_ONLY, Dashboard::PERMISSION_VIEW_ONLY],
			actual: $levels
		);
	}//end testTheStartPageOpensEditableForItsEditors()

	/**
	 * With the quota service the list sits in `{items, quota}`.
	 *
	 * @return void
	 */
	public function testVisibleListWithQuotaCarriesTheEnvelope(): void {
		$quota = $this->createMock(QuotaServiceInterface::class);
		$quota->method('getQuotaStatus')->with('alice')->willReturn(['maxDashboards' => 5]);

		$list = $this->payloads(quota: $quota)->visibleList(
			userId: 'alice',
			items: [['dashboard' => $this->dashboard(uuid: 'a', userId: 'alice'), 'source' => 'user']]
		);

		self::assertSame(expected: ['maxDashboards' => 5], actual: $list['quota']);
		self::assertCount(expectedCount: 1, haystack: $list['items']);
	}//end testVisibleListWithQuotaCarriesTheEnvelope()

	/**
	 * Without an effective dashboard there is no envelope.
	 *
	 * @return void
	 */
	public function testActiveIsNullWithoutADashboard(): void {
		$this->dashboardService->method('getEffectiveDashboard')->willReturn(null);

		self::assertNull(actual: $this->payloads()->active(userId: 'alice'));
	}//end testActiveIsNullWithoutADashboard()

	/**
	 * A group dashboard the caller does not own is tagged as such, with its
	 * serialised placements and permission level.
	 *
	 * @return void
	 */
	public function testActiveEnvelopeTagsOwnershipAndPlacements(): void {
		$placement = $this->createMock(WidgetPlacement::class);
		$placement->method('jsonSerialize')->willReturn(['id' => 7]);
		$this->dashboardService->method('getEffectiveDashboard')->with('alice')->willReturn([
			'dashboard' => $this->dashboard(uuid: 'g', userId: 'bob'),
			'placements' => [$placement],
			'permissionLevel' => Dashboard::PERMISSION_VIEW_ONLY,
		]);

		$envelope = $this->payloads()->active(userId: 'alice');

		self::assertSame(expected: 'g', actual: $envelope['dashboard']['uuid']);
		self::assertSame(expected: [['id' => 7]], actual: $envelope['placements']);
		self::assertSame(expected: Dashboard::PERMISSION_VIEW_ONLY, actual: $envelope['permissionLevel']);
		self::assertFalse(condition: $envelope['isOwner']);
		self::assertSame(expected: 'bob', actual: $envelope['sharedBy']);
		self::assertFalse(condition: $envelope['hasVariants']);
	}//end testActiveEnvelopeTagsOwnershipAndPlacements()

	/**
	 * A dashboard the caller owns is tagged as theirs, shared by nobody.
	 *
	 * @return void
	 */
	public function testActiveEnvelopeOfAnOwnDashboardIsSharedByNobody(): void {
		$this->dashboardService->method('getEffectiveDashboard')->with('alice')->willReturn([
			'dashboard' => $this->dashboard(uuid: 'own', userId: 'alice'),
			'placements' => [],
			'permissionLevel' => Dashboard::PERMISSION_FULL,
		]);

		$envelope = $this->payloads()->active(userId: 'alice');

		self::assertSame(expected: 'own', actual: $envelope['dashboard']['uuid']);
		self::assertTrue(condition: $envelope['isOwner']);
		self::assertNull(actual: $envelope['sharedBy']);
		self::assertSame(expected: [], actual: $envelope['placements']);
	}//end testActiveEnvelopeOfAnOwnDashboardIsSharedByNobody()

	/**
	 * The languages and the has-variants flag come from one read of the
	 * dashboard's language versions, the primary first.
	 *
	 * @return void
	 */
	public function testTheLanguageVersionsAreReadOnce(): void {
		$variants = [];
		foreach (['en' => 0, 'nl' => 1] as $code => $primary) {
			$variant = new DashboardTranslation();
			// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$variant->setLanguageCode($code);
			$variant->setIsPrimary($primary);
			// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$variants[] = $variant;
		}

		$translations = $this->createMock(DashboardTranslationService::class);
		$translations->expects($this->once())->method('listVariants')->with('g')->willReturn($variants);
		$this->dashboardService->method('getEffectiveDashboard')->willReturn([
			'dashboard' => $this->dashboard(uuid: 'g', userId: 'alice'),
			'placements' => [],
			'permissionLevel' => Dashboard::PERMISSION_FULL,
		]);
		$payloads = new DashboardPayloads(
			services: new DashboardApiServices(dashboardService: $this->dashboardService, translationService: $translations),
			actor: null
		);

		$envelope = $payloads->active(userId: 'alice');

		self::assertTrue(condition: $envelope['hasVariants']);
		self::assertSame(expected: ['primaryLanguage' => 'nl', 'availableLanguages' => ['nl', 'en']], actual: $envelope['languages']);
	}//end testTheLanguageVersionsAreReadOnce()

	/**
	 * A page opened on a dashboard's address carries that dashboard as the
	 * active one, without asking for the effective (start) dashboard.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-27-start-page-stays-vandaag/specs/dashboards/spec.md
	 */
	public function testFirstLoadCarriesTheDashboardTheAddressNames(): void {
		$placement = $this->createMock(WidgetPlacement::class);
		$placement->method('jsonSerialize')->willReturn(['id' => 9]);
		$this->dashboardService->expects($this->never())->method('getEffectiveDashboard');
		$opening = [
			'dashboard' => $this->dashboard(uuid: 'team', userId: 'marieke'),
			'placements' => [$placement],
			'permissionLevel' => Dashboard::PERMISSION_VIEW_ONLY,
			'linked' => true,
		];

		$firstLoad = $this->payloads()->firstLoad(userId: 'alice', visible: [], opening: $opening);

		self::assertSame(expected: 'team', actual: $firstLoad['active']['dashboard']['uuid']);
		self::assertSame(expected: [['id' => 9]], actual: $firstLoad['active']['placements']);
		self::assertSame(expected: 'marieke', actual: $firstLoad['active']['sharedBy']);
	}//end testFirstLoadCarriesTheDashboardTheAddressNames()

	/**
	 * Without a usable opening dashboard the effective dashboard is carried.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-27-start-page-stays-vandaag/specs/dashboards/spec.md
	 */
	public function testActiveFallsBackToTheEffectiveDashboard(): void {
		$this->dashboardService->expects($this->exactly(count: 2))->method('getEffectiveDashboard')->with('alice')->willReturn([
			'dashboard' => $this->dashboard(uuid: 'vandaag', userId: null),
			'placements' => [],
			'permissionLevel' => Dashboard::PERMISSION_VIEW_ONLY,
		]);

		self::assertSame(expected: 'vandaag', actual: $this->payloads()->active(userId: 'alice', opening: null)['dashboard']['uuid']);
		self::assertSame(expected: 'vandaag', actual: $this->payloads()->active(userId: 'alice', opening: ['dashboard' => 'not one'])['dashboard']['uuid']);
	}//end testActiveFallsBackToTheEffectiveDashboard()

	/**
	 * The first load carries both payloads when the caller may read them.
	 *
	 * @return void
	 */
	public function testFirstLoadCarriesBothPayloads(): void {
		$this->dashboardService->method('getEffectiveDashboard')->willReturn(null);

		$firstLoad = $this->payloads()->firstLoad(
			userId: 'alice',
			visible: [['dashboard' => $this->dashboard(uuid: 'a', userId: 'alice'), 'source' => 'user']]
		);

		self::assertCount(expectedCount: 1, haystack: $firstLoad['visible']);
		self::assertNull(actual: $firstLoad['active']);
	}//end testFirstLoadCarriesBothPayloads()

	/**
	 * The first load carries the opened dashboard's hideable sources whose
	 * register is not here, and leaves the key out when there is none.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-templates/spec.md#requirement-req-tmpl-022c-the-page-answers-a-source-whose-register-does-not-exist
	 */
	public function testFirstLoadCarriesTheAbsentSourceAnswers(): void {
		$placement = $this->createMock(WidgetPlacement::class);
		$placement->method('jsonSerialize')->willReturn(['id' => 7, 'widgetId' => 'object-list']);
		$this->dashboardService->method('getEffectiveDashboard')->willReturn([
			'dashboard' => $this->dashboard(uuid: 'g', userId: 'alice'),
			'placements' => [$placement],
			'permissionLevel' => Dashboard::PERMISSION_FULL,
		]);
		$answers = $this->createMock(HideableSourceAnswers::class);
		$answers->expects(self::exactly(count: 2))->method('absent')
			->with([['id' => 7, 'widgetId' => 'object-list']])
			->willReturnOnConsecutiveCalls(['decidiq/decision' => false], []);
		$payloads = new DashboardPayloads(
			services: new DashboardApiServices(dashboardService: $this->dashboardService),
			actor: new RequestActor(userSession: $this->userSession, actionAuth: $this->actionAuth),
			sourceAnswers: $answers
		);

		self::assertSame(expected: ['decidiq/decision' => false], actual: $payloads->firstLoad(userId: 'alice', visible: [])['sourceAnswers']);
		self::assertArrayNotHasKey(key: 'sourceAnswers', array: $payloads->firstLoad(userId: 'alice', visible: []));
	}//end testFirstLoadCarriesTheAbsentSourceAnswers()

	/**
	 * The first load hands its visible list to the effective-dashboard
	 * resolution, which then reads the visible dashboards no second time.
	 *
	 * @return void
	 */
	public function testFirstLoadResolvesTheEffectiveDashboardFromItsVisibleList(): void {
		$visible = [['dashboard' => $this->dashboard(uuid: 'a', userId: 'alice'), 'source' => 'user']];
		$this->dashboardService->expects($this->once())
			->method('getEffectiveDashboard')
			->with('alice', $visible)
			->willReturn(null);

		$this->payloads()->firstLoad(userId: 'alice', visible: $visible);
	}//end testFirstLoadResolvesTheEffectiveDashboardFromItsVisibleList()

	/**
	 * A caller the action matrix refuses gets no first load, so the store
	 * asks the API and meets the same refusal there.
	 *
	 * @return void
	 */
	public function testFirstLoadIsNullWhenTheActionIsRefused(): void {
		$this->actionAuth->method('requireAction')->willThrowException(new OCSForbiddenException());
		$this->dashboardService->expects(self::never())->method('getEffectiveDashboard');

		self::assertNull(actual: $this->payloads()->firstLoad(userId: 'alice', visible: []));
	}//end testFirstLoadIsNullWhenTheActionIsRefused()

	/**
	 * Without the action check, or without a user, there is no first load.
	 *
	 * @return void
	 */
	public function testFirstLoadIsNullWithoutActorOrUser(): void {
		self::assertNull(actual: $this->payloads(withActor: false)->firstLoad(userId: 'alice', visible: []));
		self::assertNull(actual: $this->payloads()->firstLoad(userId: '', visible: []));
	}//end testFirstLoadIsNullWithoutActorOrUser()

	/**
	 * REQ-PUB-003: a colleague with view rights gets the published version's widgets
	 * and name; someone who may change it gets the working copy.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-readers-always-get-the-published-version-req-pub-003
	 */
	public function testAReaderGetsThePublishedVersion(): void {
		$working = $this->createMock(WidgetPlacement::class);
		$working->method('jsonSerialize')->willReturn(['id' => 7, 'widgetId' => 'draft']);
		$published = $this->createMock(WidgetPlacement::class);
		$published->method('jsonSerialize')->willReturn(['id' => 7, 'widgetId' => 'live']);
		$reader = $this->createMock(\OCA\LaunchPad\Service\PlacementReader::class);
		$reader->method('forViewer')->willReturn([$published]);
		$this->dashboardService->method('withReaderLayer')->willReturnArgument(0);
		$reader->method('dashboardFieldsForViewer')->willReturn(['name' => 'Published name']);
		$publication = $this->createMock(\OCA\LaunchPad\Service\DashboardPublicationService::class);
		$publication->method('describe')->willReturn([]);
		$guardGroups = $this->createMock(\OCP\IGroupManager::class);
		$guardGroups->method('isAdmin')->willReturn(false);
		$reflection = new \ReflectionProperty(\OCA\LaunchPad\Service\DashboardPublicationService::class, 'guard');
		$reflection->setValue($publication, new \OCA\LaunchPad\Service\DashboardPublicationGuard(groupManager: $guardGroups));
		$payloads = new DashboardPayloads(
			services: new DashboardApiServices(dashboardService: $this->dashboardService, publication: $publication, reader: $reader),
			actor: new RequestActor(userSession: $this->userSession, actionAuth: $this->actionAuth)
		);

		foreach ([[Dashboard::PERMISSION_VIEW_ONLY, 'live', 'Published name'], ['full', 'draft', null]] as [$level, $widget, $name]) {
			$envelope = $payloads->active(userId: 'alice', opening: [
				'dashboard' => $this->dashboard(uuid: 'g', userId: 'bob'),
				'placements' => [$working],
				'permissionLevel' => $level,
			]);
			self::assertSame(expected: $widget, actual: $envelope['placements'][0]['widgetId']);
			if ($name !== null) {
				self::assertSame(expected: $name, actual: $envelope['dashboard']['name']);
			}
		}
	}//end testAReaderGetsThePublishedVersion()

	/**
	 * REQ-PUB-003: opening a dashboard by its id gives a reader the published
	 * version and someone who may change it the working copy.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-readers-always-get-the-published-version-req-pub-003
	 */
	public function testForCallerGivesAReaderThePublishedVersion(): void {
		$working   = $this->createMock(WidgetPlacement::class);
		$published = $this->createMock(WidgetPlacement::class);
		$reader    = $this->createMock(\OCA\LaunchPad\Service\PlacementReader::class);
		$reader->method('forViewer')->willReturn([$published]);
		$reader->method('dashboardFieldsForViewer')->willReturn(['name' => 'Published name']);
		$publication = $this->createMock(\OCA\LaunchPad\Service\DashboardPublicationService::class);
		$guardGroups = $this->createMock(\OCP\IGroupManager::class);
		$guardGroups->method('isAdmin')->willReturn(false);
		$reflection = new \ReflectionProperty(\OCA\LaunchPad\Service\DashboardPublicationService::class, 'guard');
		$reflection->setValue($publication, new \OCA\LaunchPad\Service\DashboardPublicationGuard(groupManager: $guardGroups));
		$payloads = new DashboardPayloads(
			services: new DashboardApiServices(dashboardService: $this->dashboardService, publication: $publication, reader: $reader),
			actor: new RequestActor(userSession: $this->userSession, actionAuth: $this->actionAuth)
		);
		$dashboard = $this->dashboard(uuid: 'g', userId: 'bob');
		$this->dashboardService->method('withReaderLayer')->willReturnArgument(0);

		$asReader = $payloads->forCaller(dashboard: $dashboard, placements: [$working], permissionLevel: Dashboard::PERMISSION_VIEW_ONLY, userId: 'alice');
		self::assertSame(expected: [$published], actual: $asReader['placements']);
		self::assertSame(expected: ['name' => 'Published name'], actual: $asReader['fields']);

		$asEditor = $payloads->forCaller(dashboard: $dashboard, placements: [$working], permissionLevel: 'full', userId: 'alice');
		self::assertSame(expected: [$working], actual: $asEditor['placements']);
		self::assertSame(expected: [], actual: $asEditor['fields']);
	}//end testForCallerGivesAReaderThePublishedVersion()

	/**
	 * A reader's own layer ("Hide for me") lies over the published version,
	 * not only over the working copy (REQ-PERSUI-001).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function testForCallerLaysTheReadersLayerOverThePublishedVersion(): void {
		$published = $this->createMock(WidgetPlacement::class);
		$hidden    = $this->createMock(WidgetPlacement::class);
		$reader    = $this->createMock(\OCA\LaunchPad\Service\PlacementReader::class);
		$reader->method('forViewer')->willReturn([$published, $hidden]);
		$reader->method('dashboardFieldsForViewer')->willReturn([]);
		$publication = $this->createMock(\OCA\LaunchPad\Service\DashboardPublicationService::class);
		$guardGroups = $this->createMock(\OCP\IGroupManager::class);
		$guardGroups->method('isAdmin')->willReturn(false);
		$reflection = new \ReflectionProperty(\OCA\LaunchPad\Service\DashboardPublicationService::class, 'guard');
		$reflection->setValue($publication, new \OCA\LaunchPad\Service\DashboardPublicationGuard(groupManager: $guardGroups));
		$dashboard = $this->dashboard(uuid: 'g', userId: 'bob');
		$this->dashboardService->expects($this->once())->method('withReaderLayer')
			->with([$published, $hidden], $dashboard, 'alice')
			->willReturn([$published]);
		$payloads = new DashboardPayloads(
			services: new DashboardApiServices(dashboardService: $this->dashboardService, publication: $publication, reader: $reader),
			actor: new RequestActor(userSession: $this->userSession, actionAuth: $this->actionAuth)
		);

		$asReader = $payloads->forCaller(dashboard: $dashboard, placements: [], permissionLevel: Dashboard::PERMISSION_VIEW_ONLY, userId: 'alice');

		self::assertSame(expected: [$published], actual: $asReader['placements']);
	}//end testForCallerLaysTheReadersLayerOverThePublishedVersion()

	/**
	 * A reader gets the published version's languages, not the working copy's.
	 *
	 * @return void
	 */
	public function testAReaderGetsThePublishedLanguages(): void {
		$reader = $this->createMock(\OCA\LaunchPad\Service\PlacementReader::class);
		$reader->method('forViewer')->willReturn([]);
		$reader->method('dashboardFieldsForViewer')->willReturn([]);
		$reader->expects($this->once())->method('languagesForViewer')->willReturn(['primary' => 'nl', 'available' => ['nl', 'en']]);
		$this->dashboardService->method('withReaderLayer')->willReturnArgument(0);
		$payloads = new DashboardPayloads(
			services: new DashboardApiServices(dashboardService: $this->dashboardService, publication: $this->readerOnly(), reader: $reader),
			actor: new RequestActor(userSession: $this->userSession, actionAuth: $this->actionAuth)
		);

		$envelope = $payloads->active(userId: 'alice', opening: [
			'dashboard' => $this->dashboard(uuid: 'g', userId: 'bob'),
			'placements' => [],
			'permissionLevel' => Dashboard::PERMISSION_VIEW_ONLY,
		]);

		self::assertSame(expected: ['primaryLanguage' => 'nl', 'availableLanguages' => ['nl', 'en']], actual: $envelope['languages']);
		self::assertTrue(condition: $envelope['hasVariants']);
	}//end testAReaderGetsThePublishedLanguages()

	/**
	 * The rendered placements pass the role filter, then the visibility rules,
	 * which are told whether the caller may edit.
	 *
	 * @return void
	 */
	public function testRenderedPlacementsApplyTheRoleFilterThenTheVisibilityRules(): void {
		$placement = $this->createMock(WidgetPlacement::class);
		$placement->method('jsonSerialize')->willReturn(['id' => 1, 'widgetId' => 'a']);
		$roles = $this->createMock(\OCA\LaunchPad\Service\RoleFeaturePermissionService::class);
		$roles->expects($this->exactly(2))
			->method('hideUnpermittedPlacements')
			->with([['id' => 1, 'widgetId' => 'a']], 'alice')
			->willReturn([['id' => 1, 'widgetId' => 'a', 'isVisible' => 0]]);
		$visibility = $this->createMock(\OCA\LaunchPad\Kernel\Contracts\ConditionalServiceInterface::class);
		$visibility->expects($this->exactly(2))
			->method('visiblePlacements')
			->willReturnCallback(static fn (array $placements, string $userId, bool $canEdit): array => [['canEdit' => $canEdit, 'from' => $placements]]);
		$payloads = new DashboardPayloads(
			services: new DashboardApiServices(
				dashboardService: $this->dashboardService,
				widgets: new \OCA\LaunchPad\Controller\DashboardApiWidgets(visibility: $visibility, roleWidgets: $roles)
			)
		);

		$filtered = [['id' => 1, 'widgetId' => 'a', 'isVisible' => 0]];
		self::assertSame(
			expected: [['canEdit' => false, 'from' => $filtered]],
			actual: $payloads->renderedPlacements(placements: [$placement], permissionLevel: Dashboard::PERMISSION_VIEW_ONLY, userId: 'alice')
		);
		self::assertSame(
			expected: [['canEdit' => true, 'from' => $filtered]],
			actual: $payloads->renderedPlacements(placements: [$placement], permissionLevel: 'full', userId: 'alice')
		);
	}//end testRenderedPlacementsApplyTheRoleFilterThenTheVisibilityRules()
}//end class

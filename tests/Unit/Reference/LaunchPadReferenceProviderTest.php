<?php

/**
 * LaunchPadReferenceProviderTest
 *
 * Unit coverage for Launchpad's reference provider: both link forms
 * resolve to a card, a hidden and a missing dashboard give the same
 * "No access" card, public resolution only for public dashboards, and
 * the cache prefix and keys.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Reference
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2027 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
 */

declare(strict_types=1);

namespace Unit\Reference;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\PublicShare;
use OCA\LaunchPad\Db\PublicShareMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Reference\DashboardLinkParser;
use OCA\LaunchPad\Reference\DashboardReferenceAccess;
use OCA\LaunchPad\Reference\DashboardReferenceCards;
use OCA\LaunchPad\Reference\LaunchPadReferenceProvider;
use OCA\LaunchPad\Search\DashboardSubline;
use OCA\LaunchPad\Service\DashboardService;
use OCA\LaunchPad\Service\PermissionService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\L10N\IFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for {@see LaunchPadReferenceProvider}.
 */
class LaunchPadReferenceProviderTest extends TestCase {
	private const ROOT = 'https://cloud.example.nl/';

	private const UUID = '0b5c1f8e-2a4d-4c6e-9f10-1234567890ab';

	/** @var DashboardMapper&MockObject */
	private DashboardMapper $mapper;

	/** @var DashboardService&MockObject */
	private DashboardService $visibility;

	/** @var PermissionService&MockObject */
	private PermissionService $permissions;

	/** @var PublicShareMapper&MockObject */
	private PublicShareMapper $publicShares;

	/** @var IUserSession&MockObject */
	private IUserSession $userSession;

	/** @var IGroupManager&MockObject */
	private IGroupManager $groupManager;

	private LaunchPadReferenceProvider $provider;

	protected function setUp(): void {
		$this->mapper = $this->createMock(DashboardMapper::class);
		$this->visibility = $this->createMock(DashboardService::class);
		$this->permissions = $this->createMock(PermissionService::class);
		$this->publicShares = $this->createMock(PublicShareMapper::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);

		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturnCallback(
			static fn (string $url): string => rtrim(self::ROOT, '/') . $url
		);
		$urls->method('imagePath')->willReturn('/apps/launchpad/img/app.svg');

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters)
		);
		$l10nFactory = $this->createMock(IFactory::class);
		$l10nFactory->method('get')->willReturn($l10n);

		$users = $this->createMock(IUserManager::class);
		$users->method('getDisplayName')->willReturnMap([['alice', 'Alice Jansen']]);

		$this->provider = new LaunchPadReferenceProvider(
			links: new DashboardLinkParser(urlGenerator: $urls),
			access: new DashboardReferenceAccess(
				dashboards: $this->mapper,
				visibility: $this->visibility,
				permissions: $this->permissions,
				publicShares: $this->publicShares
			),
			cards: new DashboardReferenceCards(
				urlGenerator: $urls,
				l10nFactory: $l10nFactory,
				userManager: $users,
				subline: new DashboardSubline(
					userManager: $users,
					groupManager: $this->groupManager,
					placementMapper: $this->createStub(WidgetPlacementMapper::class)
				)
			),
			userSession: $this->userSession,
			l10nFactory: $l10nFactory
		);
	}//end setUp()

	/**
	 * A dashboard owned by alice, named "Incidents".
	 *
	 * @return Dashboard The dashboard.
	 */
	private function incidents(): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setId(7);
		$dashboard->setUuid(self::UUID);
		$dashboard->setName('Incidents');
		$dashboard->setUserId('alice');

		return $dashboard;
	}//end incidents()

	/**
	 * Sign in a user.
	 *
	 * @param string $uid The user id.
	 *
	 * @return void
	 */
	private function signIn(string $uid): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);
	}//end signIn()

	/**
	 * Both link forms, with and without index.php, match; other links do not.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
	 */
	public function testMatchesBothLinkForms(): void {
		foreach ([
			'apps/launchpad/#dashboard/' . self::UUID,
			'apps/launchpad#dashboard/' . self::UUID,
			'apps/launchpad/#dashboard/' . self::UUID . ';widget=42',
			'index.php/apps/launchpad/#dashboard/' . self::UUID,
			'apps/launchpad/dashboards/' . self::UUID,
			'index.php/apps/launchpad/dashboards/' . self::UUID,
			'apps/launchpad/dashboards/12',
		] as $path) {
			$this->assertTrue($this->provider->matchReference(self::ROOT . $path), $path);
		}

		foreach ([
			'https://elsewhere.example.nl/apps/launchpad/#dashboard/' . self::UUID,
			self::ROOT . 'apps/decidiq/#dashboard/' . self::UUID,
			self::ROOT . 'apps/launchpad/flows/' . self::UUID,
			self::ROOT . 'apps/launchpad/',
			self::ROOT . 'apps/launchpad/dashboards/' . self::UUID . '/edit',
		] as $link) {
			$this->assertFalse($this->provider->matchReference($link), $link);
			$this->assertNull($this->provider->resolveReference($link), $link);
		}
	}//end testMatchesBothLinkForms()

	/**
	 * A dashboard the user may see resolves to its card, from every link form.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
	 */
	public function testAVisibleDashboardResolvesToItsCard(): void {
		$this->signIn('bob');
		$this->mapper->expects($this->exactly(2))->method('findByUuid')->with(self::UUID)->willReturn($this->incidents());
		$this->mapper->expects($this->once())->method('find')->with(7)->willReturn($this->incidents());
		$this->visibility->method('passesVisibilityFilters')->willReturn(true);
		$this->permissions->method('resolveAccessLevel')->willReturn(Dashboard::PERMISSION_VIEW_ONLY);

		foreach ([
			self::ROOT . 'apps/launchpad/#dashboard/' . self::UUID . ';widget=3',
			self::ROOT . 'index.php/apps/launchpad/dashboards/' . self::UUID,
			self::ROOT . 'apps/launchpad/dashboards/7',
		] as $link) {
			$reference = $this->provider->resolveReference($link);

			$this->assertNotNull($reference);
			$this->assertSame('Incidents', $reference->getTitle());
			$this->assertSame('Dashboard of Alice Jansen', $reference->getDescription());
			$this->assertSame(self::ROOT . 'apps/launchpad/img/app.svg', $reference->getImageUrl());
			$this->assertSame($link, $reference->getUrl());
			$this->assertSame(DashboardReferenceCards::DASHBOARD_TYPE, $reference->getRichObjectType());
			$this->assertSame(self::UUID, $reference->getRichObject()['id']);
		}
	}//end testAVisibleDashboardResolvesToItsCard()

	/**
	 * A group dashboard's line names the group.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-001-a-dashboard-link-resolves-to-a-reference-card
	 */
	public function testAGroupDashboardNamesItsGroup(): void {
		$this->signIn('bob');
		$dashboard = $this->incidents();
		$dashboard->setType(Dashboard::TYPE_GROUP_SHARED);
		$dashboard->setGroupId('finance');
		$group = $this->createMock(IGroup::class);
		$group->method('getDisplayName')->willReturn('Finance');
		$this->groupManager->method('get')->with('finance')->willReturn($group);
		$this->mapper->method('findByUuid')->willReturn($dashboard);
		$this->visibility->method('passesVisibilityFilters')->willReturn(true);
		$this->permissions->method('resolveAccessLevel')->willReturn(Dashboard::PERMISSION_VIEW_ONLY);

		$reference = $this->provider->resolveReference(self::ROOT . 'apps/launchpad/#dashboard/' . self::UUID);

		$this->assertSame('Group dashboard of Finance', $reference?->getDescription());
	}//end testAGroupDashboardNamesItsGroup()

	/**
	 * A dashboard the user may not see and one that does not exist give the
	 * same "No access" card, which carries nothing about the dashboard.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-002-a-dashboard-the-viewer-may-not-see-gets-the-no-access-card
	 */
	public function testHiddenAndMissingGiveTheSameNoAccessCard(): void {
		$this->signIn('outsider');
		$missing = '11111111-2222-4333-8444-555555555555';
		$this->mapper->method('findByUuid')->willReturnCallback(
			fn (string $uuid): Dashboard => $uuid === self::UUID
				? $this->incidents()
				: throw new DoesNotExistException('none')
		);
		$this->visibility->method('passesVisibilityFilters')->willReturn(true);
		$this->permissions->method('resolveAccessLevel')->willReturn(null);

		$hidden = $this->provider->resolveReference(self::ROOT . 'apps/launchpad/#dashboard/' . self::UUID);
		$absent = $this->provider->resolveReference(self::ROOT . 'apps/launchpad/#dashboard/' . $missing);

		foreach ([$hidden, $absent] as $reference) {
			$this->assertNotNull($reference);
			$this->assertSame('No access', $reference->getTitle());
			$this->assertNull($reference->getDescription());
			$this->assertNull($reference->getImageUrl());
			$this->assertSame(DashboardReferenceCards::NO_ACCESS_TYPE, $reference->getRichObjectType());
			$this->assertSame(['app' => 'launchpad'], $reference->getRichObject());
		}

		$hiddenCard = $hidden->jsonSerialize();
		$absentCard = $absent->jsonSerialize();
		unset($hiddenCard['openGraphObject']['id'], $hiddenCard['openGraphObject']['link'], $absentCard['openGraphObject']['id'], $absentCard['openGraphObject']['link']);
		$this->assertSame($hiddenCard, $absentCard);
	}//end testHiddenAndMissingGiveTheSameNoAccessCard()

	/**
	 * A draft the filters hide is "No access" even when a share would grant it.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-002-a-dashboard-the-viewer-may-not-see-gets-the-no-access-card
	 */
	public function testADashboardTheFiltersHideIsNoAccess(): void {
		$this->signIn('bob');
		$this->mapper->method('findByUuid')->willReturn($this->incidents());
		$this->visibility->method('passesVisibilityFilters')->willReturn(false);
		$this->permissions->method('resolveAccessLevel')->willReturn(Dashboard::PERMISSION_FULL);

		$reference = $this->provider->resolveReference(self::ROOT . 'apps/launchpad/#dashboard/' . self::UUID);

		$this->assertSame(DashboardReferenceCards::NO_ACCESS_TYPE, $reference?->getRichObjectType());
	}//end testADashboardTheFiltersHideIsNoAccess()

	/**
	 * Without a signed-in user the private resolution reads nothing.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-002-a-dashboard-the-viewer-may-not-see-gets-the-no-access-card
	 */
	public function testNobodySignedInIsNoAccess(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->mapper->expects($this->never())->method('findByUuid');

		$reference = $this->provider->resolveReference(self::ROOT . 'apps/launchpad/#dashboard/' . self::UUID);

		$this->assertSame(DashboardReferenceCards::NO_ACCESS_TYPE, $reference?->getRichObjectType());
	}//end testNobodySignedInIsNoAccess()

	/**
	 * Public resolution shows the card only for a dashboard with an active
	 * public link without a password, and then names no owner.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-003-public-pages-resolve-only-public-dashboards
	 */
	public function testPublicResolutionOnlyForPublicDashboards(): void {
		$link = self::ROOT . 'apps/launchpad/#dashboard/' . self::UUID;
		$this->mapper->method('findByUuid')->willReturn($this->incidents());
		$open = new PublicShare();
		$locked = new PublicShare();
		$locked->setPasswordHash('hash');
		$this->publicShares->method('findActiveByDashboardUuid')->with(self::UUID)
			->willReturnOnConsecutiveCalls([$open], [$locked], []);

		$public = $this->provider->resolveReferencePublic($link, 'text-share-token');
		$this->assertSame('Incidents', $public?->getTitle());
		$this->assertSame('Launchpad dashboard', $public?->getDescription());

		foreach (['password protected', 'not shared'] as $case) {
			$this->assertSame(
				DashboardReferenceCards::NO_ACCESS_TYPE,
				$this->provider->resolveReferencePublic($link, 'text-share-token')?->getRichObjectType(),
				$case
			);
		}
	}//end testPublicResolutionOnlyForPublicDashboards()

	/**
	 * Cards are cached under one prefix per dashboard, per user, and per
	 * share token in public.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-005-cards-are-cached-per-viewer-and-dropped-on-change
	 */
	public function testCachePrefixAndKeys(): void {
		$this->signIn('bob');

		$this->assertSame(
			'launchpad/dashboard/' . self::UUID,
			$this->provider->getCachePrefix(self::ROOT . 'apps/launchpad/#dashboard/' . self::UUID . ';widget=3')
		);
		$this->assertSame(
			'launchpad/dashboard/' . self::UUID,
			$this->provider->getCachePrefix(self::ROOT . 'index.php/apps/launchpad/dashboards/' . self::UUID)
		);
		$this->assertSame('bob', $this->provider->getCacheKey(self::ROOT . 'apps/launchpad/#dashboard/' . self::UUID));
		$this->assertSame('token', $this->provider->getCacheKeyPublic(self::ROOT . 'apps/launchpad/#dashboard/' . self::UUID, 'token'));
	}//end testCachePrefixAndKeys()

	/**
	 * The Smart Picker entry is "Launchpad" and searches Launchpad's own
	 * unified search provider.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-004-the-smart-picker-offers-launchpad-dashboards
	 */
	public function testSmartPickerEntry(): void {
		$json = $this->provider->jsonSerialize();

		$this->assertSame(LaunchPadReferenceProvider::PROVIDER_ID, $json['id']);
		$this->assertSame('Launchpad', $json['title']);
		$this->assertSame(['launchpad'], $json['search_providers_ids']);
		$this->assertSame(self::ROOT . 'apps/launchpad/img/app.svg', $json['icon_url']);
	}//end testSmartPickerEntry()
}//end class

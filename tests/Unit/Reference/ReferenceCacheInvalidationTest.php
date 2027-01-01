<?php

/**
 * ReferenceCacheInvalidationTest
 *
 * Unit coverage for dropping a dashboard's cached reference cards when it
 * is saved, deleted, or its audience or public links change.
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
 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-005-cards-are-cached-per-viewer-and-dropped-on-change
 */

declare(strict_types=1);

namespace Unit\Reference;

use DateTimeImmutable;
use OCA\LaunchPad\Db\AdminSettingMapper;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\PublicShare;
use OCA\LaunchPad\Db\PublicShareMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Event\DashboardAudienceChangedEvent;
use OCA\LaunchPad\Event\DashboardChangedEvent;
use OCA\LaunchPad\Event\DashboardDeletedEvent;
use OCA\LaunchPad\Listener\ReferenceCacheListener;
use OCA\LaunchPad\Reference\DashboardReferenceCache;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\DashboardBuilders;
use OCA\LaunchPad\Service\DashboardFactory;
use OCA\LaunchPad\Service\DashboardOutlets;
use OCA\LaunchPad\Service\DashboardPlatform;
use OCA\LaunchPad\Service\DashboardResolver;
use OCA\LaunchPad\Service\DashboardService;
use OCA\LaunchPad\Service\DashboardStores;
use OCA\LaunchPad\Service\DashboardStructure;
use OCA\LaunchPad\Service\DashboardTreeService;
use OCA\LaunchPad\Service\FooterService;
use OCA\LaunchPad\Service\PersonalLayerService;
use OCA\LaunchPad\Service\PublicShareService;
use OCA\LaunchPad\Service\TemplateService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Collaboration\Reference\IReferenceManager;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\L10N\IFactory;
use OCP\Security\Bruteforce\IThrottler;
use OCP\Security\IHasher;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for {@see DashboardReferenceCache} and {@see ReferenceCacheListener},
 * and for the events the dashboard and public-share services dispatch.
 */
class ReferenceCacheInvalidationTest extends TestCase {
	private const UUID = '0b5c1f8e-2a4d-4c6e-9f10-1234567890ab';

	/** @var IReferenceManager&MockObject */
	private IReferenceManager $references;

	/** @var DashboardMapper&MockObject */
	private DashboardMapper $mapper;

	/** @var string[] The prefixes invalidated, in order. */
	private array $dropped = [];

	private ReferenceCacheListener $listener;

	protected function setUp(): void {
		$this->references = $this->createMock(IReferenceManager::class);
		$this->references->method('invalidateCache')->willReturnCallback(
			function (string $cachePrefix, ?string $cacheKey = null): void {
				$this->dropped[] = $cachePrefix;
			}
		);
		$this->mapper = $this->createMock(DashboardMapper::class);
		$this->listener = new ReferenceCacheListener(
			cache: new DashboardReferenceCache(references: $this->references, dashboards: $this->mapper)
		);
	}//end setUp()

	/**
	 * A dashboard named "Incidents".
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
	 * The listener, as the event dispatcher it is registered on.
	 *
	 * @return IEventDispatcher The dispatcher.
	 */
	private function dispatcher(): IEventDispatcher {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			fn (Event $event) => $this->listener->handle($event)
		);

		return $dispatcher;
	}//end dispatcher()

	/**
	 * Deleting a dashboard drops its cards under uuid and id.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-005-cards-are-cached-per-viewer-and-dropped-on-change
	 */
	public function testDeleteDropsTheCards(): void {
		$this->listener->handle(
			new DashboardDeletedEvent(
				dashboardUuid: self::UUID,
				ownerUserId: 'alice',
				type: Dashboard::TYPE_USER,
				deletedAt: new DateTimeImmutable(),
				dashboardId: 7
			)
		);

		$this->assertSame(['launchpad/dashboard/' . self::UUID, 'launchpad/dashboard/7'], $this->dropped);
	}//end testDeleteDropsTheCards()

	/**
	 * A share change names the dashboard by id; its uuid is read once.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-005-cards-are-cached-per-viewer-and-dropped-on-change
	 */
	public function testAudienceChangeDropsTheCards(): void {
		$this->mapper->expects($this->once())->method('find')->with(7)->willReturn($this->incidents());

		$this->listener->handle(new DashboardAudienceChangedEvent(dashboardId: 7));

		$this->assertSame(['launchpad/dashboard/' . self::UUID, 'launchpad/dashboard/7'], $this->dropped);
	}//end testAudienceChangeDropsTheCards()

	/**
	 * An audience change of a dashboard that is gone drops the id-keyed cards.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-005-cards-are-cached-per-viewer-and-dropped-on-change
	 */
	public function testAudienceChangeOfAGoneDashboardDropsTheIdCards(): void {
		$this->mapper->method('find')->willThrowException(new DoesNotExistException('gone'));

		$this->listener->handle(new DashboardAudienceChangedEvent(dashboardId: 7));

		$this->assertSame(['launchpad/dashboard/7'], $this->dropped);
	}//end testAudienceChangeOfAGoneDashboardDropsTheIdCards()

	/**
	 * Renaming a dashboard drops its cards, so the next resolution shows the
	 * new title.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-005-cards-are-cached-per-viewer-and-dropped-on-change
	 */
	public function testRenamingDropsTheCards(): void {
		$dashboard = $this->incidents();
		$this->mapper->method('find')->willReturn($dashboard);
		$this->mapper->method('update')->willReturnArgument(0);
		$service = new DashboardService(
			stores: new DashboardStores(
				dashboardMapper: $this->mapper,
				placementMapper: $this->createMock(WidgetPlacementMapper::class),
				settingMapper: $this->createMock(AdminSettingMapper::class)
			),
			builders: new DashboardBuilders(
				templateService: $this->createMock(TemplateService::class),
				dashboardFactory: new DashboardFactory(),
				dashResolver: $this->createMock(DashboardResolver::class),
				adminTemplateService: $this->createMock(AdminTemplateService::class)
			),
			structure: new DashboardStructure(
				treeService: $this->createMock(DashboardTreeService::class),
				personalLayers: $this->createMock(PersonalLayerService::class),
				footerService: $this->createMock(FooterService::class)
			),
			platform: new DashboardPlatform(
				groupManager: $this->createMock(IGroupManager::class),
				db: $this->createMock(IDBConnection::class),
				config: $this->createMock(IConfig::class),
				l10nFactory: $this->createMock(IFactory::class)
			),
			outlets: new DashboardOutlets(
				logger: $this->createMock(LoggerInterface::class),
				eventDispatcher: $this->dispatcher()
			)
		);

		$saved = $service->updateDashboard(dashboardId: 7, userId: 'alice', data: ['name' => 'Major incidents']);

		$this->assertSame('Major incidents', $saved->getName());
		$this->assertSame(['launchpad/dashboard/' . self::UUID, 'launchpad/dashboard/7'], $this->dropped);
	}//end testRenamingDropsTheCards()

	/**
	 * Creating and revoking a public link drops the cards, so public
	 * resolution follows the link's state.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-005-cards-are-cached-per-viewer-and-dropped-on-change
	 */
	public function testPublicLinkChangesDropTheCards(): void {
		$this->mapper->method('findByUuid')->willReturn($this->incidents());
		$shares = $this->createMock(PublicShareMapper::class);
		$share = new PublicShare();
		$share->setId(3);
		$shares->method('insert')->willReturnArgument(0);
		$shares->method('findByDashboardUuid')->willReturn([$share]);
		$random = $this->createMock(ISecureRandom::class);
		$random->method('generate')->willReturn(str_repeat('a', 64));
		$service = new PublicShareService(
			shareMapper: $shares,
			dashMapper: $this->mapper,
			groupManager: $this->createMock(IGroupManager::class),
			hasher: $this->createMock(IHasher::class),
			secureRandom: $random,
			throttler: $this->createMock(IThrottler::class),
			logger: $this->createMock(LoggerInterface::class),
			placementMapper: $this->createMock(WidgetPlacementMapper::class),
			events: $this->dispatcher()
		);

		$service->createPublicShare(dashboardUuid: self::UUID, callerId: 'alice');
		$service->revokeShare(dashboardUuid: self::UUID, shareId: 3, callerId: 'alice');

		$this->assertSame(
			[
				'launchpad/dashboard/' . self::UUID,
				'launchpad/dashboard/7',
				'launchpad/dashboard/' . self::UUID,
				'launchpad/dashboard/7',
			],
			$this->dropped
		);
	}//end testPublicLinkChangesDropTheCards()

	/**
	 * A changed-event without an id drops the uuid-keyed cards only.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-005-cards-are-cached-per-viewer-and-dropped-on-change
	 */
	public function testAChangeWithoutAnIdDropsTheUuidCards(): void {
		$this->listener->handle(new DashboardChangedEvent(dashboardUuid: self::UUID));

		$this->assertSame(['launchpad/dashboard/' . self::UUID], $this->dropped);
	}//end testAChangeWithoutAnIdDropsTheUuidCards()
}//end class

<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * PublicWidgetReadService: a live widget's data on a public link or a kiosk
 * screen, only for a placement on a dashboard the token shows (REQ-PSHR-011).
 *
 * @spec openspec/changes/archive/2026-11-24-public-live-widgets/specs/dashboard-public-share/spec.md#requirement-live-widgets-on-a-public-link-and-a-kiosk-screen-req-pshr-011
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Tests\Unit\Service;

use OCA\LaunchPad\Db\Announcement;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Kernel\Contracts\AnnouncementServiceInterface;
use OCA\LaunchPad\Kernel\Contracts\ConditionalServiceInterface;
use OCA\LaunchPad\Kernel\Contracts\WeatherServiceInterface;
use OCA\LaunchPad\Service\LiveTileService;
use OCA\LaunchPad\Service\PublicWidgetReadService;
use OCA\LaunchPad\Service\PublicWidgetSources;
use OCA\LaunchPad\Service\ReaderTexts;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Service\PublicWidgetReadService::class)]
#[CoversClass(\OCA\LaunchPad\Service\PublicWidgetSources::class)]
#[UsesClass(\OCA\LaunchPad\Db\Announcement::class)]
#[UsesClass(\OCA\LaunchPad\Db\ContainerChildKeys::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[UsesClass(\OCA\LaunchPad\Support\AnnouncementTexts::class)]
#[UsesClass(\OCA\LaunchPad\Support\WidgetTexts::class)]
#[UsesClass(\OCA\LaunchPad\Support\AnnouncementCategoryTexts::class)]
class PublicWidgetReadServiceTest extends TestCase {

	/**
	 * The id of the shared dashboard "Today in Zuiddrecht".
	 */
	private const SHARED_ID = 7;

	/** @var WidgetPlacementMapper&MockObject */
	private $placementMapper;

	/** @var WeatherServiceInterface&MockObject */
	private $weather;

	/** @var LiveTileService&MockObject */
	private $liveData;

	/** @var AnnouncementServiceInterface&MockObject */
	private $announcements;

	/**
	 * The placements by id.
	 *
	 * @var array<int, WidgetPlacement>
	 */
	private array $placements = [];

	/**
	 * A placement mapper over the stored placements; the shared dashboard has id 7.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->placementMapper = $this->createMock(originalClassName: WidgetPlacementMapper::class);
		$this->placementMapper->method('find')->willReturnCallback(function (int $id): WidgetPlacement {
			if (isset($this->placements[$id]) === false) {
				throw new DoesNotExistException(msg: 'none');
			}
			return $this->placements[$id];
		});

		$this->weather = $this->createMock(originalClassName: WeatherServiceInterface::class);
		$this->liveData = $this->createMock(originalClassName: LiveTileService::class);
		$this->announcements = $this->createMock(originalClassName: AnnouncementServiceInterface::class);
	}//end setUp()

	/**
	 * The service, with or without visibility rules.
	 *
	 * @param ConditionalServiceInterface|null $visibility  The rules.
	 * @param ReaderTexts|null                 $readerTexts The language the dashboard is read in.
	 *
	 * @return PublicWidgetReadService
	 */
	private function service(?ConditionalServiceInterface $visibility = null, ?ReaderTexts $readerTexts = null): PublicWidgetReadService {
		return new PublicWidgetReadService(
			placementMapper: $this->placementMapper,
			sources: new PublicWidgetSources(weather: $this->weather, liveData: $this->liveData, announcements: $this->announcements),
			visibility: $visibility,
			readerTexts: $readerTexts,
		);
	}//end service()

	/**
	 * Store a placement.
	 *
	 * @param integer              $id          The id.
	 * @param string               $widgetId    The widget type.
	 * @param integer              $dashboardId The dashboard it is on.
	 * @param array<string, mixed> $content     Its content.
	 *
	 * @return void
	 */
	private function place(int $id, string $widgetId, int $dashboardId = self::SHARED_ID, array $content = []): void {
		$placement = new WidgetPlacement();
		$placement->setId($id);
		$placement->setWidgetId($widgetId);
		$placement->setDashboardId($dashboardId);
		$placement->setContentArray(content: $content);
		$this->placements[$id] = $placement;
	}//end place()

	/**
	 * A published announcement for everyone.
	 *
	 * @param string      $title    The title.
	 * @param string      $kind     news or notice.
	 * @param string|null $category The category.
	 *
	 * @return Announcement
	 */
	private function announcement(string $title, string $kind = 'news', ?string $category = null): Announcement {
		$item = new Announcement();
		$item->setUuid('uuid-' . $title);
		$item->setKind($kind);
		$item->setTitle($title);
		$item->setCategory($category);
		$item->setStatus('published');
		$item->setAuthorId('karin');
		$item->setTargetGroupList(groups: []);
		return $item;
	}//end announcement()

	/**
	 * A placement on another dashboard is refused, and nothing is fetched for it.
	 *
	 * @return void
	 */
	public function testAPlacementNotOnTheSharedDashboardIsRefused(): void {
		$this->place(id: 1, widgetId: 'weather', dashboardId: 99);
		$this->weather->expects($this->never())->method('resolveForPlacement');

		$this->expectException(exception: DoesNotExistException::class);

		$this->service()->read(dashboardIds: [self::SHARED_ID], placementId: 1);
	}//end testAPlacementNotOnTheSharedDashboardIsRefused()

	/**
	 * A token that shows no dashboard shares no placement.
	 *
	 * @return void
	 */
	public function testATokenWithoutDashboardsSharesNothing(): void {
		$this->place(id: 1, widgetId: 'weather');

		$this->expectException(exception: DoesNotExistException::class);

		$this->service()->read(dashboardIds: [], placementId: 1);
	}//end testATokenWithoutDashboardsSharesNothing()

	/**
	 * An unknown placement is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownPlacementIsRefused(): void {
		$this->expectException(exception: DoesNotExistException::class);

		$this->service()->read(dashboardIds: [self::SHARED_ID], placementId: 404);
	}//end testAnUnknownPlacementIsRefused()

	/**
	 * A widget that is not a news, weather or live data widget reads nothing.
	 *
	 * @return void
	 */
	public function testAWidgetThatIsNotLiveIsRefused(): void {
		$this->place(id: 2, widgetId: 'files');

		$this->expectException(exception: DoesNotExistException::class);

		$this->service()->read(dashboardIds: [self::SHARED_ID], placementId: 2);
	}//end testAWidgetThatIsNotLiveIsRefused()

	/**
	 * A widget the visibility rules hide from a visitor is refused.
	 *
	 * @return void
	 */
	public function testAWidgetTheRulesHideIsRefused(): void {
		$this->place(id: 3, widgetId: 'weather');
		$visibility = $this->createMock(originalClassName: ConditionalServiceInterface::class);
		$visibility->expects($this->once())->method('visiblePlacements')
			->with($this->anything(), '', false)
			->willReturn(value: []);
		$this->weather->expects($this->never())->method('resolveForPlacement');

		$this->expectException(exception: DoesNotExistException::class);

		$this->service(visibility: $visibility)->read(dashboardIds: [self::SHARED_ID], placementId: 3);
	}//end testAWidgetTheRulesHideIsRefused()

	/**
	 * The weather reads for the shared placement, without a viewing user.
	 *
	 * @return void
	 */
	public function testTheWeatherReadsForTheSharedPlacement(): void {
		$this->place(id: 4, widgetId: 'weather');
		$visibility = $this->createMock(originalClassName: ConditionalServiceInterface::class);
		$visibility->method('visiblePlacements')->willReturnArgument(argumentIndex: 0);
		$this->weather->expects($this->once())->method('resolveForPlacement')
			->with(4, '')
			->willReturn(value: ['location' => 'Zuiddrecht', 'tempValue' => 12]);

		$result = $this->service(visibility: $visibility)->read(dashboardIds: [3, self::SHARED_ID], placementId: 4);

		$this->assertSame(expected: ['widget' => 'weather', 'data' => ['location' => 'Zuiddrecht', 'tempValue' => 12]], actual: $result);
	}//end testTheWeatherReadsForTheSharedPlacement()

	/**
	 * The live data value reads for the shared placement.
	 *
	 * @return void
	 */
	public function testTheLiveDataValueReadsForTheSharedPlacement(): void {
		$this->place(id: 5, widgetId: 'livetile');
		$this->liveData->expects($this->once())->method('resolveForPlacement')
			->with(5)
			->willReturn(value: ['value' => '12 min']);

		$result = $this->service()->read(dashboardIds: [self::SHARED_ID], placementId: 5);

		$this->assertSame(expected: ['widget' => 'livetile', 'data' => ['value' => '12 min']], actual: $result);
	}//end testTheLiveDataValueReadsForTheSharedPlacement()

	/**
	 * The news lists the announcements for everyone, never one for a group nor a notice, without author.
	 *
	 * @return void
	 */
	public function testTheNewsListsOnlyTheAnnouncementsForEveryoneAndNoNotices(): void {
		$this->place(id: 6, widgetId: 'announcements');
		$forGroup = $this->announcement(title: 'Inloopspreekuur privacy');
		$forGroup->setTargetGroupList(groups: ['Medewerkers']);
		$this->announcements->expects($this->once())->method('visibleTo')->with('')
			->willReturn(value: [$this->announcement(title: 'Stadskantoor open'), $this->announcement(title: 'Storing', kind: 'notice'), $forGroup]);

		$result = $this->service()->read(dashboardIds: [self::SHARED_ID], placementId: 6);

		$this->assertSame(expected: 'announcements', actual: $result['widget']);
		$this->assertSame(expected: ['Stadskantoor open'], actual: array_column($result['data']['announcements'], 'title'));
		$this->assertArrayNotHasKey(key: 'authorId', array: $result['data']['announcements'][0]);
		$this->assertArrayNotHasKey(key: 'targetGroups', array: $result['data']['announcements'][0]);
	}//end testTheNewsListsOnlyTheAnnouncementsForEveryoneAndNoNotices()

	/**
	 * REQ-ATL-004: a public share asks for German; the dashboard is read in
	 * its primary, so the news shows in English and holds no Dutch.
	 *
	 * @return void
	 */
	public function testTheNewsIsInTheLanguageTheDashboardIsReadIn(): void {
		$this->place(id: 6, widgetId: 'announcements');
		$item = $this->announcement(title: 'Town hall open');
		$item->setLanguage('en');
		$item->setTextTranslations((string)json_encode(['title' => ['en' => 'Town hall open', 'nl' => 'Stadskantoor open']]));
		$this->announcements->method('visibleTo')->willReturn(value: [$item]);
		$texts = $this->createMock(originalClassName: ReaderTexts::class);
		$texts->method('readerLanguage')->willReturnCallback(
			static fn (int $dashboardId, ?string $requested, ?string $acceptLanguage): string => [null => 'en', 'nl' => 'nl'][$requested] ?? 'en'
		);
		$service = $this->service(readerTexts: $texts);

		$german = $service->read(dashboardIds: [self::SHARED_ID], placementId: 6, requested: null, acceptLanguage: 'de');
		$dutch  = $service->read(dashboardIds: [self::SHARED_ID], placementId: 6, requested: 'nl');

		$this->assertSame(expected: 'Town hall open', actual: $german['data']['announcements'][0]['title']);
		$this->assertStringNotContainsString(needle: 'Stadskantoor', haystack: (string)json_encode($german));
		$this->assertSame(expected: 'Stadskantoor open', actual: $dutch['data']['announcements'][0]['title']);
	}//end testTheNewsIsInTheLanguageTheDashboardIsReadIn()

	/**
	 * The news keeps to the widget's category and limit.
	 *
	 * @return void
	 */
	public function testTheNewsKeepsToTheWidgetsCategoryAndLimit(): void {
		$this->place(id: 7, widgetId: 'announcements', content: ['category' => 'Gemeente', 'limit' => 2]);
		$this->announcements->method('visibleTo')->willReturn(value: [
			$this->announcement(title: 'Een', category: 'Gemeente'),
			$this->announcement(title: 'Anders', category: 'Sport'),
			$this->announcement(title: 'Twee', category: 'Gemeente'),
			$this->announcement(title: 'Drie', category: 'Gemeente'),
		]);

		$result = $this->service()->read(dashboardIds: [self::SHARED_ID], placementId: 7);

		$this->assertSame(expected: ['Een', 'Twee'], actual: array_column($result['data']['announcements'], 'title'));
	}//end testTheNewsKeepsToTheWidgetsCategoryAndLimit()
}//end class

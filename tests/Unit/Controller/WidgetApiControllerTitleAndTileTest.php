<?php

/**
 * WidgetApiController title-widget refusals, tile content and calendar content shapes
 *
 * A refused change to the title widget answers 409 on create and on remove
 * (REQ-TTL-002, REQ-TTL-003); a tile created with a `content` object carries
 * it to the service (launcher-tile-launch-types); a calendar placement whose
 * serialised content is a JSON string is read like a decoded one.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\ActorResponses;
use OCA\LaunchPad\Controller\RequestActor;
use OCA\LaunchPad\Controller\ResponseHelper;
use OCA\LaunchPad\Controller\UserResponses;
use OCA\LaunchPad\Controller\WidgetApiAccess;
use OCA\LaunchPad\Controller\WidgetApiController;
use OCA\LaunchPad\Controller\WidgetApiPolicy;
use OCA\LaunchPad\Controller\WidgetApiSources;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Exception\InvalidWidgetContentException;
use OCA\LaunchPad\Exception\TitleWidgetException;
use OCA\LaunchPad\Service\ActionAuthService;
use OCA\LaunchPad\Service\CalculatedFieldService;
use OCA\LaunchPad\Service\CalendarWidgetService;
use OCA\LaunchPad\Service\NewsWidgetService;
use OCA\LaunchPad\Service\PermissionService;
use OCA\LaunchPad\Service\RoleFeaturePermissionService;
use OCA\LaunchPad\Service\WidgetPlacementService;
use OCA\LaunchPad\Service\WidgetService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\LaunchPad\Controller\WidgetApiController::class)]
#[UsesClass(\OCA\LaunchPad\Controller\PlacementRemovalEndpoint::class)]
#[UsesClass(\OCA\LaunchPad\Controller\WidgetDataEndpoints::class)]
#[UsesClass(\OCA\LaunchPad\Controller\ActorResponses::class)]
#[UsesClass(\OCA\LaunchPad\Controller\RequestActor::class)]
#[UsesClass(\OCA\LaunchPad\Controller\ResponseHelper::class)]
#[UsesClass(\OCA\LaunchPad\Controller\UserResponses::class)]
#[UsesClass(\OCA\LaunchPad\Controller\WidgetApiAccess::class)]
#[UsesClass(\OCA\LaunchPad\Controller\WidgetApiPolicy::class)]
#[UsesClass(\OCA\LaunchPad\Controller\WidgetApiSources::class)]
#[UsesClass(\OCA\LaunchPad\Controller\RequestDataExtractor::class)]
#[UsesTrait(\OCA\LaunchPad\Controller\RespondsWithErrors::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[UsesClass(\OCA\LaunchPad\Support\WidgetTexts::class)]
class WidgetApiControllerTitleAndTileTest extends TestCase {

	/**
	 * @var IRequest&MockObject
	 */
	private $request;

	/**
	 * @var WidgetService&MockObject
	 */
	private $widgetService;

	/**
	 * @var PermissionService&MockObject
	 */
	private $permissionService;

	/**
	 * @var CalendarWidgetService&MockObject
	 */
	private $calendarService;

	/**
	 * @var CalculatedFieldService&MockObject
	 */
	private $calculatedFields;

	/**
	 * Request parameters the request mock answers.
	 *
	 * @var array<string, mixed>
	 */
	private array $params = [];

	protected function setUp(): void {
		$this->params  = [];
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getParam')->willReturnCallback(
			fn (string $key, mixed $default = null): mixed => $this->params[$key] ?? $default
		);
		$this->widgetService     = $this->createMock(WidgetService::class);
		$this->permissionService = $this->createMock(PermissionService::class);
		$this->calendarService   = $this->createMock(CalendarWidgetService::class);
		$this->calculatedFields  = $this->createMock(CalculatedFieldService::class);
	}//end setUp()

	/**
	 * Build the controller for alice.
	 *
	 * @return WidgetApiController
	 */
	private function controller(): WidgetApiController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$roles = $this->createMock(RoleFeaturePermissionService::class);
		$roles->method('isWidgetAllowed')->willReturn(true);

		return new WidgetApiController(
			request: $this->request,
			sources: new WidgetApiSources(
				widgetService: $this->widgetService,
				newsWidgetService: $this->createMock(NewsWidgetService::class),
				calendarService: $this->calendarService,
				placementService: $this->createMock(WidgetPlacementService::class),
				calculatedFields: $this->calculatedFields
			),
			access: new WidgetApiAccess(
				permissionService: $this->permissionService,
				policy: new WidgetApiPolicy(roleFeaturePerm: $roles, logger: new NullLogger())
			),
			context: new ActorResponses(
				actor: new RequestActor(userSession: $session, actionAuth: $this->createMock(ActionAuthService::class)),
				responses: new UserResponses(userId: 'alice', responseHelper: new ResponseHelper(logger: new NullLogger()))
			)
		);
	}//end controller()

	/**
	 * A second title widget is refused with 409 and the reason.
	 *
	 * @return void
	 */
	public function testAddingASecondTitleWidgetAnswers409(): void {
		$this->permissionService->method('canAddWidget')->willReturn(true);
		$this->widgetService->expects($this->once())
			->method('addWidget')
			->willThrowException(new TitleWidgetException('A dashboard has one title widget'));

		$response = $this->controller()->addWidget(dashboardId: 3, widgetId: 'title');

		$this->assertSame(expected: Http::STATUS_CONFLICT, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'A dashboard has one title widget'], actual: $response->getData());
	}//end testAddingASecondTitleWidgetAnswers409()

	/**
	 * Removing the title widget is refused with 409 and the reason.
	 *
	 * @return void
	 */
	public function testRemovingTheTitleWidgetAnswers409(): void {
		$this->permissionService->method('canRemoveWidget')->willReturn(true);
		$this->widgetService->method('getPlacement')->willReturn(new WidgetPlacement());
		$this->calculatedFields->method('hasServerFields')->willReturn(false);
		$this->widgetService->expects($this->once())
			->method('removePlacement')
			->with(11)
			->willThrowException(new TitleWidgetException('The title widget cannot be removed'));

		$response = $this->controller()->removePlacement(placementId: 11);

		$this->assertSame(expected: Http::STATUS_CONFLICT, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'The title widget cannot be removed'], actual: $response->getData());
	}//end testRemovingTheTitleWidgetAnswers409()

	/**
	 * A tile's `content` object reaches the service with the tile fields.
	 *
	 * @return void
	 */
	public function testATilesContentReachesTheService(): void {
		$this->params = ['title' => 'Remote desk', 'content' => ['program' => 'rdp', 'host' => 'desk.example']];
		$this->permissionService->method('canAddWidget')->willReturn(true);
		$created = new WidgetPlacement();
		$created->setWidgetId('tile');
		$seen = null;
		$this->widgetService->expects($this->once())
			->method('addTileFromArray')
			->willReturnCallback(
				static function (int $dashboardId, array $tileData) use (&$seen, $created): WidgetPlacement {
					$seen = [$dashboardId, $tileData];
					return $created;
				}
			);

		$response = $this->controller()->addTile(dashboardId: 3);

		$this->assertSame(expected: Http::STATUS_CREATED, actual: $response->getStatus());
		$this->assertSame(expected: 3, actual: $seen[0]);
		$this->assertSame(expected: ['program' => 'rdp', 'host' => 'desk.example'], actual: $seen[1]['content']);
	}//end testATilesContentReachesTheService()

	/**
	 * A link tile the service refuses for its missing web address (#3486)
	 * answers 400 with the reason.
	 *
	 * @return void
	 */
	public function testALinkTileWithoutAnAddressIsRefused(): void {
		$this->permissionService->method('canAddWidget')->willReturn(true);
		$this->widgetService->method('addTileFromArray')->willThrowException(new InvalidWidgetContentException(message: 'A link tile needs a web address.'));

		$this->params = ['title' => 'Wiki', 'linkType' => 'url', 'linkValue' => ''];
		$response     = $this->controller()->addTile(dashboardId: 3);

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'A link tile needs a web address.'], actual: $response->getData());
	}//end testALinkTileWithoutAnAddressIsRefused()

	/**
	 * A tile without a `content` object carries none.
	 *
	 * @return void
	 */
	public function testATileWithoutContentCarriesNone(): void {
		$this->params = ['title' => 'Docs', 'content' => 'not an object'];
		$this->permissionService->method('canAddWidget')->willReturn(true);
		$seen = null;
		$this->widgetService->method('addTileFromArray')->willReturnCallback(
			static function (int $dashboardId, array $tileData) use (&$seen): WidgetPlacement {
				$seen = $tileData;
				return new WidgetPlacement();
			}
		);

		$this->controller()->addTile(dashboardId: 3);

		$this->assertArrayNotHasKey(key: 'content', array: $seen);
	}//end testATileWithoutContentCarriesNone()

	/**
	 * Calendar content serialised as a JSON string is decoded; an
	 * undecodable string reads as no content.
	 *
	 * @return void
	 */
	public function testCalendarContentSerialisedAsAStringIsDecoded(): void {
		$placement = static fn (string $content): object => new class($content) {
			/**
			 * Constructor.
			 *
			 * @param string $content The serialised content.
			 */
			public function __construct(private string $content) {
			}//end __construct()

			/**
			 * The serialised placement.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['widgetContent' => $this->content];
			}//end jsonSerialize()
		};
		$extract    = new \ReflectionMethod(\OCA\LaunchPad\Controller\WidgetDataEndpoints::class, 'extractCalendarConfig');
		$controller = (new \ReflectionClass(\OCA\LaunchPad\Controller\WidgetDataEndpoints::class))->newInstanceWithoutConstructor();

		$this->assertSame(
			expected: ['internalCalendars' => ['team'], 'externalIcsUrls' => [], 'viewMode' => 'week', 'daysAhead' => 7, 'colorByCalendar' => true],
			actual: $extract->invoke($controller, $placement('{"internalCalendars":["team"],"viewMode":"week","daysAhead":7}'))
		);
		$this->assertSame(
			expected: ['internalCalendars' => [], 'externalIcsUrls' => [], 'viewMode' => 'agenda', 'daysAhead' => 14, 'colorByCalendar' => true],
			actual: $extract->invoke($controller, $placement('{broken'))
		);
	}//end testCalendarContentSerialisedAsAStringIsDecoded()
}//end class

<?php

/**
 * DashboardTranslationApiControllerGuardsTest
 *
 * Golden matrix of the caller, action and ownership guards in front of
 * every translation endpoint: who is refused with which status, which
 * action is asked for, and whether the service is reached at all.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Controller;

use Exception;
use OCA\LaunchPad\Controller\ActionCaller;
use OCA\LaunchPad\Controller\DashboardTranslationApiController;
use OCA\LaunchPad\Controller\TranslationSources;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardTranslation;
use OCA\LaunchPad\Service\ActionAuthService;
use OCA\LaunchPad\Service\DashboardTranslationService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use OCA\LaunchPad\Controller\ResponseHelper;
use Psr\Log\NullLogger;
use OCA\LaunchPad\Controller\UserResponses;

/**
 * Allowed and refused outcomes of every translation endpoint.
 */
class DashboardTranslationApiControllerGuardsTest extends TestCase {

	private const ENDPOINTS = ['list', 'create', 'createBlankLanguage', 'update', 'destroy', 'setPrimary', 'resolved'];

	private const SCENARIOS = ['anonymous', 'no session user', 'action denied', 'unknown dashboard', 'not the owner', 'owner'];

	/**
	 * Every endpoint × scenario gives the recorded status, action and service reach.
	 *
	 * @return void
	 */
	public function testGuardMatrix(): void {
		$actual = [];
		foreach (self::ENDPOINTS as $endpoint) {
			foreach (self::SCENARIOS as $scenario) {
				$actual[$endpoint.' / '.$scenario] = $this->callEndpoint($endpoint, $scenario);
			}
		}

		$expected = json_decode((string) file_get_contents(__DIR__.'/fixtures/translation-guards.json'), true);
		if (getenv('LAUNCHPAD_RECORD_GOLDEN') === '1') {
			file_put_contents(__DIR__.'/fixtures/translation-guards.json', json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
			$this->markTestIncomplete('Fixture recorded.');
		}

		$this->assertSame($expected, $actual);
	}//end testGuardMatrix()

	/**
	 * A failed delete maps the service message to an error code.
	 *
	 * @return void
	 */
	public function testDestroyFailureCodes(): void {
		$codes = [];
		foreach ([DashboardTranslationService::ERR_LAST_VARIANT, DashboardTranslationService::ERR_DELETE_PRIMARY, 'something else'] as $message) {
			$response = $this->controller(userId: 'alice', sessionUser: true, failWith: new Exception($message))
				->destroy('uuid-a', 'nl');
			$codes[] = [$response->getStatus(), $response->getData()];
		}

		$this->assertSame(
			[
				[400, ['status' => 'error', 'error' => 'last_variant', 'message' => DashboardTranslationService::ERR_LAST_VARIANT]],
				[400, ['status' => 'error', 'error' => 'primary_variant', 'message' => DashboardTranslationService::ERR_DELETE_PRIMARY]],
				[400, ['status' => 'error', 'error' => 'invalid_state', 'message' => 'something else']],
			],
			$codes
		);
	}//end testDestroyFailureCodes()

	/**
	 * One endpoint call in one scenario.
	 *
	 * @param string $endpoint The controller method.
	 * @param string $scenario The caller situation.
	 *
	 * @return array<string, mixed> Status, body, asked action and service calls.
	 */
	private function callEndpoint(string $endpoint, string $scenario): array {
		$this->asked   = [];
		$this->reached = [];
		$controller    = $this->controller(
			userId: ($scenario === 'anonymous') ? null : (($scenario === 'not the owner') ? 'mallory' : 'alice'),
			sessionUser: ($scenario !== 'no session user'),
			denied: ($scenario === 'action denied'),
			missing: ($scenario === 'unknown dashboard')
		);

		$response = match ($endpoint) {
			'list' => $controller->list('uuid-a'),
			'create' => $controller->create('uuid-a', 'de', 'Name', null, null, null),
			'createBlankLanguage' => $controller->create('uuid-a', ' ', 'Name', null, null, null),
			'update' => $controller->update('uuid-a', 'nl', 'Name', null, null),
			'destroy' => $controller->destroy('uuid-a', 'nl'),
			'setPrimary' => $controller->setPrimary('uuid-a', 'nl'),
			'resolved' => $controller->resolved('uuid-a'),
		};

		return ['status' => $response->getStatus(), 'body' => $response->getData(), 'asked' => $this->asked, 'reached' => $this->reached];
	}//end callEndpoint()

	/**
	 * Actions asked of the action guard.
	 *
	 * @var string[]
	 */
	private array $asked = [];

	/**
	 * Service methods reached.
	 *
	 * @var string[]
	 */
	private array $reached = [];

	/**
	 * The arguments of the last call of each service method.
	 *
	 * @var array<string, array<mixed>>
	 */
	private array $arguments = [];

	/**
	 * The controller wired for one scenario.
	 *
	 * @param string|null    $userId      The controller's user id.
	 * @param bool           $sessionUser Whether the session has a user.
	 * @param bool           $denied      Whether the action guard refuses.
	 * @param bool           $missing     Whether the dashboard is unknown.
	 * @param Exception|null $failWith    What every service write throws.
	 *
	 * @return DashboardTranslationApiController
	 */
	private function controller(?string $userId, bool $sessionUser, bool $denied = false, bool $missing = false, ?Exception $failWith = null): DashboardTranslationApiController {
		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($sessionUser === true) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn((string) $userId);
		}
		$session->method('getUser')->willReturn($user);

		$auth = $this->createMock(ActionAuthService::class);
		$auth->method('requireAction')->willReturnCallback(
			function (IUser $user, string $action) use ($denied): void {
				$this->asked[] = $action;
				if ($denied === true) {
					throw new OCSForbiddenException('denied');
				}
			}
		);

		$mapper = $this->createMock(DashboardMapper::class);
		$mapper->method('findByUuid')->willReturnCallback(
			static function (string $uuid) use ($missing): Dashboard {
				if ($missing === true) {
					throw new DoesNotExistException('nope');
				}
				$dashboard = new Dashboard();
				$dashboard->setId(7);
				$dashboard->setUuid($uuid);
				$dashboard->setUserId('alice');
				$dashboard->setName('Board');
				return $dashboard;
			}
		);

		$variant = new DashboardTranslation();
		$variant->setLanguageCode('nl');
		$service = $this->createMock(DashboardTranslationService::class);
		foreach (['listVariants', 'listVariantsWithCompleteness', 'createVariant', 'updateVariant', 'deleteVariant', 'promoteVariantToPrimary'] as $method) {
			$service->method($method)->willReturnCallback(
				function (mixed ...$args) use ($method, $variant, $failWith) {
					$this->reached[] = $method;
					$this->arguments[$method] = $args;
					if ($failWith !== null) {
						throw $failWith;
					}
					return match ($method) {
						'listVariants' => [$variant],
						// The list answers each language with its widget text counts (REQ-WTL-006).
						'listVariantsWithCompleteness' => [$variant->jsonSerialize() + ['textsFilled' => 0, 'textsTotal' => 0]],
						default => $variant,
					};
				}
			);
		}

		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturn('nl');
		$service->method('resolveForLocale')->willReturn(['translation' => $variant, 'isFallback' => false]);
		$service->method('listAvailableLanguages')->willReturn(['nl']);

		return new DashboardTranslationApiController(
			request: $request,
			translations: new TranslationSources(dashboardMapper: $mapper, translationService: $service),
			caller: new ActionCaller(actionAuth: $auth, userSession: $session),
			context: new UserResponses(userId: $userId, responseHelper: new ResponseHelper(logger: new NullLogger()))
		);
	}//end controller()

	/**
	 * Create and update failures other than a taken language are a generic 400; an unknown language on delete is a 404.
	 *
	 * @return void
	 */
	public function testGenericFailuresAndUnknownLanguage(): void {
		$created = $this->controller(userId: 'alice', sessionUser: true, failWith: new Exception('disk full'))
			->create('uuid-a', 'de', 'Name', null, null, null);
		$this->assertSame([400, ['error' => 'Operation failed']], [$created->getStatus(), $created->getData()]);

		$updated = $this->controller(userId: 'alice', sessionUser: true, failWith: new Exception('disk full'))
			->update('uuid-a', 'nl', 'Name', null, null);
		$this->assertSame([400, ['error' => 'Operation failed']], [$updated->getStatus(), $updated->getData()]);

		$gone = $this->controller(userId: 'alice', sessionUser: true, failWith: new DoesNotExistException('no nl'))
			->destroy('uuid-a', 'nl');
		$this->assertSame(404, $gone->getStatus());
		$this->assertSame('not_found', $gone->getData()['error']);
	}//end testGenericFailuresAndUnknownLanguage()

	/**
	 * An update passes only the given fields: a description without a name patches the description alone.
	 *
	 * @return void
	 */
	public function testUpdatePatchesOnlyTheGivenFields(): void {
		$response = $this->controller(userId: 'alice', sessionUser: true)
			->update('uuid-a', 'nl', null, 'Intro', null);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['uuid-a', 'nl', ['description' => 'Intro']], $this->arguments['updateVariant']);
	}//end testUpdatePatchesOnlyTheGivenFields()
	/**
	 * A write with a widget tree answers 410 and reaches no service write (REQ-WTL-005).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/widget-texts-per-language/spec.md#requirement-widgettreejson-is-retired-with-a-compatibility-window-req-wtl-005
	 */
	public function testAWidgetTreeIsRetired(): void {
		$updated = $this->controller(userId: 'alice', sessionUser: true)->update('uuid-a', 'nl', 'Name', null, '{"a":1}');
		$created = $this->controller(userId: 'alice', sessionUser: true)->create('uuid-a', 'de', 'Name', null, '{"a":1}', null);

		$this->assertSame(expected: [410, 410], actual: [$updated->getStatus(), $created->getStatus()]);
		$this->assertSame(expected: [], actual: array_intersect(['createVariant', 'updateVariant'], $this->reached));
	}//end testAWidgetTreeIsRetired()
}//end class

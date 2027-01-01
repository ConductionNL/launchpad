<?php

/**
 * TranslationVariantResponsesTest
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard-language-content/spec.md
 */

declare(strict_types=1);

namespace Unit\Controller;

use InvalidArgumentException;
use OCA\LaunchPad\Controller\ActionCaller;
use OCA\LaunchPad\Controller\ResponseHelper;
use OCA\LaunchPad\Controller\TranslationSources;
use OCA\LaunchPad\Controller\TranslationVariantDraft;
use OCA\LaunchPad\Controller\TranslationVariantResponses;
use OCA\LaunchPad\Controller\UserResponses;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardTranslation;
use OCA\LaunchPad\Service\ActionAuthService;
use OCA\LaunchPad\Service\DashboardTranslationService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(TranslationVariantResponses::class)]
#[UsesClass(ActionCaller::class)]
#[UsesClass(ResponseHelper::class)]
#[UsesClass(TranslationSources::class)]
#[UsesClass(TranslationVariantDraft::class)]
#[UsesClass(UserResponses::class)]
#[UsesTrait(\OCA\LaunchPad\Controller\RespondsWithErrors::class)]
#[UsesClass(\OCA\LaunchPad\Db\DashboardTranslation::class)]
class TranslationVariantResponsesTest extends TestCase {

	/**
	 * The responses over a translation service that behaves as given.
	 *
	 * @param callable $createVariant What the service's createVariant does.
	 *
	 * @return TranslationVariantResponses
	 */
	private function responses(callable $createVariant): TranslationVariantResponses {
		$service = $this->createMock(DashboardTranslationService::class);
		$service->method('createVariant')->willReturnCallback($createVariant);

		return new TranslationVariantResponses(
			translations: new TranslationSources(
				dashboardMapper: $this->createMock(DashboardMapper::class),
				translationService: $service
			),
			caller: new ActionCaller(
				actionAuth: $this->createMock(ActionAuthService::class),
				userSession: $this->createMock(IUserSession::class)
			),
			context: new UserResponses(userId: 'alice', responseHelper: new ResponseHelper(logger: new NullLogger()))
		);
	}//end responses()

	/**
	 * A created variant answers 201 with the variant, and the service gets the content as given.
	 *
	 * @return void
	 */
	public function testACreatedVariantAnswers201WithTheVariant(): void {
		$seen    = [];
		$variant = new DashboardTranslation();
		$variant->setLanguageCode('fr');

		$response = $this->responses(
			createVariant: function (string $dashboardUuid, string $languageCode, array $content) use (&$seen, $variant): DashboardTranslation {
				$seen = [$dashboardUuid, $languageCode, $content];
				return $variant;
			}
		)->created(uuid: 'uuid-1', draft: new TranslationVariantDraft(languageCode: 'fr', content: ['name' => 'Naam']));

		$this->assertSame(201, $response->getStatus());
		$this->assertSame('fr', $response->getData()['translation']['languageCode']);
		$this->assertSame(['uuid-1', 'fr', ['name' => 'Naam']], $seen);
	}//end testACreatedVariantAnswers201WithTheVariant()

	/**
	 * A language that already exists answers 409 with its own error code.
	 *
	 * @return void
	 */
	public function testADuplicateLanguageAnswers409(): void {
		$response = $this->responses(
			createVariant: static function (): never {
				throw new RuntimeException(DashboardTranslationService::ERR_LANGUAGE_EXISTS);
			}
		)->created(uuid: 'uuid-1', draft: new TranslationVariantDraft(languageCode: 'en', content: []));

		$this->assertSame(409, $response->getStatus());
		$this->assertSame('language_exists', $response->getData()['error']);
	}//end testADuplicateLanguageAnswers409()

	/**
	 * A refused argument answers 400 invalid_argument with the service's message.
	 *
	 * @return void
	 */
	public function testAnInvalidLanguageAnswers400(): void {
		$response = $this->responses(
			createVariant: static function (): never {
				throw new InvalidArgumentException('bad language');
			}
		)->created(uuid: 'uuid-1', draft: new TranslationVariantDraft(languageCode: '__', content: []));

		$this->assertSame(400, $response->getStatus());
		$this->assertSame('invalid_argument', $response->getData()['error']);
		$this->assertSame('bad language', $response->getData()['message']);
	}//end testAnInvalidLanguageAnswers400()

	/**
	 * Any other failure falls through to the generic error envelope, not a 409.
	 *
	 * @return void
	 */
	public function testAnyOtherFailureIsTheGenericEnvelope(): void {
		$response = $this->responses(
			createVariant: static function (): never {
				throw new RuntimeException('disk full');
			}
		)->created(uuid: 'uuid-1', draft: new TranslationVariantDraft(languageCode: 'fr', content: []));

		$this->assertSame(400, $response->getStatus());
		$this->assertNotSame('language_exists', $response->getData()['error'] ?? null);
	}//end testAnyOtherFailureIsTheGenericEnvelope()

	/**
	 * The responses over a translation service the caller has already stubbed.
	 *
	 * @param DashboardTranslationService $service The stubbed service.
	 *
	 * @return TranslationVariantResponses
	 */
	private function responsesOver(DashboardTranslationService $service): TranslationVariantResponses {
		return new TranslationVariantResponses(
			translations: new TranslationSources(
				dashboardMapper: $this->createMock(DashboardMapper::class),
				translationService: $service
			),
			caller: new ActionCaller(
				actionAuth: $this->createMock(ActionAuthService::class),
				userSession: $this->createMock(IUserSession::class)
			),
			context: new UserResponses(userId: 'alice', responseHelper: new ResponseHelper(logger: new NullLogger()))
		);
	}//end responsesOver()

	/**
	 * A deleted variant answers ok and the service is asked for that dashboard and language.
	 *
	 * @return void
	 */
	public function testADeletedVariantAnswersOk(): void {
		$service = $this->createMock(DashboardTranslationService::class);
		$service->expects($this->once())->method('deleteVariant')->with('uuid-1', 'fr');

		$response = $this->responsesOver($service)->deleted(uuid: 'uuid-1', lang: 'fr');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('ok', $response->getData()['data']['status'] ?? $response->getData()['status'] ?? null);
	}//end testADeletedVariantAnswersOk()

	/**
	 * Deleting a variant that is not there answers 404.
	 *
	 * @return void
	 */
	public function testDeletingAnUnknownVariantAnswers404(): void {
		$service = $this->createMock(DashboardTranslationService::class);
		$service->method('deleteVariant')->willThrowException(new DoesNotExistException('gone'));

		$this->assertSame(404, $this->responsesOver($service)->deleted(uuid: 'uuid-1', lang: 'fr')->getStatus());
	}//end testDeletingAnUnknownVariantAnswers404()

	/**
	 * The two delete guards answer 400 with their own code, any other refusal with invalid_state.
	 *
	 * @return void
	 */
	public function testARefusedDeleteAnswers400WithItsCode(): void {
		$expected = [
			DashboardTranslationService::ERR_LAST_VARIANT => 'last_variant',
			DashboardTranslationService::ERR_DELETE_PRIMARY => 'primary_variant',
			'something else' => 'invalid_state',
		];

		foreach ($expected as $message => $code) {
			$service = $this->createMock(DashboardTranslationService::class);
			$service->method('deleteVariant')->willThrowException(new RuntimeException((string)$message));

			$response = $this->responsesOver($service)->deleted(uuid: 'uuid-1', lang: 'fr');

			$this->assertSame(400, $response->getStatus());
			$this->assertSame($code, $response->getData()['error']);
			$this->assertSame((string)$message, $response->getData()['message']);
		}
	}//end testARefusedDeleteAnswers400WithItsCode()

	/**
	 * A variant operation answers with the variant it returns, 404 when it is unknown, the generic envelope otherwise.
	 *
	 * @return void
	 */
	public function testAVariantOperationAnswersWithTheVariantOr404OrTheGenericEnvelope(): void {
		$variant = new DashboardTranslation();
		$variant->setLanguageCode('de');
		$responses = $this->responsesOver($this->createMock(DashboardTranslationService::class));

		$ok = $responses->variantOf(operation: static fn (): DashboardTranslation => $variant);
		$this->assertSame(200, $ok->getStatus());

		$missing = $responses->variantOf(operation: static function (): never {
			throw new DoesNotExistException('gone');
		});
		$this->assertSame(404, $missing->getStatus());

		$failed = $responses->variantOf(operation: static function (): never {
			throw new RuntimeException('disk full');
		});
		$this->assertSame(400, $failed->getStatus());
	}//end testAVariantOperationAnswersWithTheVariantOr404OrTheGenericEnvelope()
}//end class

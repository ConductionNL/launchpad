<?php

/**
 * TranslationVariantResponses
 *
 * The responses of the two translation endpoints that build a payload from
 * several collaborators: creating a variant (REQ-DASH-040) and reading the
 * resolved dashboard (REQ-DASH-039). Split from
 * DashboardTranslationApiController so the controller stays within the
 * coupling threshold.
 *
 * @category  Controller
 * @package   OCA\LaunchPad\Controller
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

namespace OCA\LaunchPad\Controller;

use Exception;
use InvalidArgumentException;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Service\DashboardTranslationService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Builds the create and resolved responses of the translation endpoints.
 *
 * @spec openspec/specs/dashboard-language-content/spec.md
 */
class TranslationVariantResponses {
	use RespondsWithErrors;

	/**
	 * Constructor.
	 *
	 * @param TranslationSources $translations The dashboard lookup and translation service.
	 * @param ActionCaller       $caller       The session and the action check.
	 * @param UserResponses      $context      Holds the userId and responseHelper.
	 */
	public function __construct(
		private readonly TranslationSources $translations,
		private readonly ActionCaller $caller,
		private readonly UserResponses $context,
	) {
	}//end __construct()

	/**
	 * Create the variant and answer 201, or map the failure.
	 *
	 * A duplicate language is the one domain failure with a dedicated
	 * status (HTTP 409); everything else falls through to the generic error
	 * envelope. REQ-DASH-040.
	 *
	 * @param string               $uuid         The dashboard UUID.
	 * @param string               $languageCode The language to create.
	 * @param array<string, mixed> $content      The name, description and copy source.
	 *
	 * @return JSONResponse The created variant or the error envelope.
	 *
	 * @spec openspec/specs/dashboard-language-content/spec.md
	 */
	public function created(string $uuid, string $languageCode, array $content): JSONResponse {
		try {
			$variant = $this->translations->translationService->createVariant(
				dashboardUuid: $uuid,
				languageCode: $languageCode,
				content: $content
			);

			return new JSONResponse(
				data: ['translation' => $variant->jsonSerialize()],
				statusCode: Http::STATUS_CREATED
			);
		} catch (InvalidArgumentException $e) {
			return $this->context->responseHelper->invalidArgument(message: $e->getMessage());
		} catch (Exception $e) {
			return $this->createFailure(exception: $e);
		}//end try
	}//end created()

	/**
	 * Map a create-variant failure onto its HTTP envelope.
	 *
	 * @param Exception $exception The failure thrown by the service.
	 *
	 * @return JSONResponse The mapped response.
	 *
	 * @spec openspec/specs/dashboard-language-content/spec.md
	 */
	private function createFailure(Exception $exception): JSONResponse {
		if ($exception->getMessage() === DashboardTranslationService::ERR_LANGUAGE_EXISTS) {
			return new JSONResponse(
				data: [
					'status' => 'error',
					'error' => 'language_exists',
					'message' => $exception->getMessage(),
				],
				statusCode: Http::STATUS_CONFLICT
			);
		}

		return $this->context->responseHelper->error(exception: $exception);
	}//end createFailure()

	/**
	 * The resolved payload for the requested language, 404 when a strict `?lang=` has no variant.
	 *
	 * @param string      $uuid      The dashboard UUID.
	 * @param Dashboard   $dashboard The dashboard entity.
	 * @param string|null $lang      The explicit `?lang=` value, null for the reader's locale.
	 *
	 * @return JSONResponse The resolved payload or the error envelope.
	 *
	 * @spec openspec/specs/dashboard-language-content/spec.md
	 */
	public function resolved(string $uuid, Dashboard $dashboard, ?string $lang): JSONResponse {
		$resolver = new TranslationVariantResolver(translations: $this->translations, caller: $this->caller);
		$variant = $resolver->resolveVariant(uuid: $uuid, dashboard: $dashboard, explicitLang: $lang);

		// Only the strict explicit-lang path yields null; the locale path
		// always materialises a variant. REQ-DASH-039 strict scenario.
		if ($variant === null) {
			return $this->errorCode(code: 'language_not_available', statusCode: Http::STATUS_NOT_FOUND);
		}

		return $this->context->responseHelper->success(
			data: [
				'dashboard' => $dashboard->jsonSerialize(),
				'translation' => $variant['translation']->jsonSerialize(),
				'availableLanguages' => $resolver->resolveAvailableLanguages(uuid: $uuid, variant: $variant),
				'currentLanguage' => $variant['translation']->getLanguageCode(),
				'isFallback' => $variant['isFallback'],
			]
		);
	}//end resolved()
}//end class

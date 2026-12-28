<?php

/**
 * DashboardTranslationApiController
 *
 * Controller for the per-language dashboard content variant endpoints —
 * create, update, delete, promote-primary, plus the read-side resolver
 * exposed via `GET /api/dashboards/{uuid}` with optional `?lang=` query
 * parameter. REQ-DASH-038..044 (dashboard-language-content).
 *
 * @category  Controller
 * @package   OCA\LaunchPad\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use Exception;
use InvalidArgumentException;
use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardTranslationMapper;
use OCA\LaunchPad\Service\DashboardTranslationService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IRequest;

/**
 * Controller for dashboard translation endpoints (REQ-DASH-038..044).
 *
 * @spec openspec/specs/dashboard-language-content/spec.md
 */
class DashboardTranslationApiController extends Controller {
	use RespondsWithErrors;

	/**
	 * Error code per refused-delete message; anything else is `invalid_state`.
	 *
	 * @var array<string, string>
	 */
	private const DELETE_FAILURE_CODES = [
		DashboardTranslationService::ERR_LAST_VARIANT => 'last_variant',
		DashboardTranslationService::ERR_DELETE_PRIMARY => 'primary_variant',
	];

	/**
	 * Constructor
	 *
	 * @param IRequest           $request The request.
	 * @param TranslationSources $translations The dashboard lookup and translation service.
	 * @param ActionCaller       $caller The session and the action check.
	 * @param UserResponses $context Holds the userId and responseHelper.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	public function __construct(
		IRequest $request,
		private readonly TranslationSources $translations,
		private readonly ActionCaller $caller,
		private readonly UserResponses $context,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * GET /api/dashboards/{uuid}/translations — list every translation
	 * variant for a dashboard. Returns 403 when the dashboard belongs
	 * to another user. REQ-DASH-038.
	 *
	 * @param string $uuid The dashboard UUID.
	 *
	 * @return JSONResponse The list payload.
	 *
	 * @spec openspec/specs/dashboard-language-content/spec.md
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	#[NoAdminRequired]
	public function list(string $uuid): JSONResponse {
		$denied = $this->actionRefusal(action: 'dashboard-translation.list') ?? $this->assertOwner(uuid: $uuid);
		if ($denied !== null) {
			return $denied;
		}

		// REQ-WTL-006: each language says how many widget texts it has.
		$serialized = $this->translations->translationService->listVariantsWithCompleteness(dashboardUuid: $uuid);

		return $this->context->responseHelper->success(
			data: ['translations' => $serialized]
		);
	}//end list()

	/**
	 * POST /api/dashboards/{uuid}/translations — create a new variant.
	 *
	 * Body: `{languageCode, name?, description?, widgetTreeJson?, copyFrom?}`.
	 * Returns 201 with the created entity. Maps duplicate-language
	 * conflicts to HTTP 409. REQ-DASH-040.
	 *
	 * @param string $uuid The dashboard UUID.
	 * @param string|null $languageCode The language code from the body.
	 * @param string|null $name The optional name.
	 * @param string|null $description The optional description.
	 * @param string|null $widgetTreeJson The optional widget tree JSON.
	 * @param string|null $copyFrom Optional source language.
	 *
	 * @return JSONResponse The created variant.
	 *
	 * @spec openspec/specs/dashboard-language-content/spec.md
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	#[NoAdminRequired]
	public function create(
		string $uuid,
		?string $languageCode = null,
		?string $name = null,
		?string $description = null,
		?string $widgetTreeJson = null,
		?string $copyFrom = null,
	): JSONResponse {
		$denied = $this->actionRefusal(action: 'dashboard-translation.create')
			?? $this->assertOwner(uuid: $uuid)
			?? $this->treeRetired(widgetTreeJson: $widgetTreeJson);
		if ($denied !== null) {
			return $denied;
		}

		if ($this->isBlank(value: $languageCode) === true) {
			return $this->context->responseHelper->invalidArgument(
				message: DashboardTranslationService::ERR_INVALID_LANGUAGE
			);
		}

		return $this->createVariantResponse(
			uuid: $uuid,
			draft: new TranslationVariantDraft(
				languageCode: (string)$languageCode,
				content: [
					'name'             => $name,
					'description'      => $description,
					'copyFromLanguage' => $copyFrom,
				]
			)
		);
	}//end create()

	/**
	 * Create the variant and answer 201, or map the failure.
	 *
	 * @param string                  $uuid  The dashboard UUID.
	 * @param TranslationVariantDraft $draft The variant to create.
	 *
	 * @return JSONResponse The created variant or the error envelope.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function createVariantResponse(string $uuid, TranslationVariantDraft $draft): JSONResponse {
		try {
			$variant = $this->translations->translationService->createVariant(
				dashboardUuid: $uuid,
				languageCode: $draft->languageCode,
				content: $draft->content
			);

			return new JSONResponse(
				data: ['translation' => $variant->jsonSerialize()],
				statusCode: Http::STATUS_CREATED
			);
		} catch (InvalidArgumentException $e) {
			return $this->context->responseHelper->invalidArgument(message: $e->getMessage());
		} catch (Exception $e) {
			return $this->mapCreateFailure(exception: $e);
		}//end try
	}//end createVariantResponse()

	/**
	 * Test whether an optional string parameter carries no value.
	 *
	 * A missing body key arrives as `null` and an explicitly blank one as
	 * `''`; both are rejected identically by the create endpoint.
	 *
	 * @param string|null $value The parameter value.
	 *
	 * @return bool True when the parameter carries no value.
	 */
	private function isBlank(?string $value): bool {
		return ($value === null || $value === '');
	}//end isBlank()

	/**
	 * Map a create-variant failure onto its HTTP envelope.
	 *
	 * A duplicate-language collision is the one domain failure with a
	 * dedicated status (HTTP 409); everything else falls through to the
	 * generic error envelope. REQ-DASH-040.
	 *
	 * @param Exception $exception The failure thrown by the service.
	 *
	 * @return JSONResponse The mapped response.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function mapCreateFailure(Exception $exception): JSONResponse {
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
	}//end mapCreateFailure()

	/**
	 * PUT /api/dashboards/{uuid}/translations/{lang} — update a variant.
	 *
	 * Body: `{name?, description?, widgetTreeJson?}`. Returns 200 with
	 * the updated entity. REQ-DASH-041.
	 *
	 * @param string $uuid The dashboard UUID.
	 * @param string $lang The language code from the URL.
	 * @param string|null $name Optional new name.
	 * @param string|null $description Optional new description.
	 * @param string|null $widgetTreeJson Optional new widget tree JSON.
	 *
	 * @return JSONResponse The updated variant.
	 *
	 * @spec openspec/specs/dashboard-language-content/spec.md
	 */
	#[NoAdminRequired]
	public function update(
		string $uuid,
		string $lang,
		?string $name = null,
		?string $description = null,
		?string $widgetTreeJson = null,
	): JSONResponse {
		$denied = $this->actionRefusal(action: 'dashboard-translation.update')
			?? $this->assertOwner(uuid: $uuid)
			?? $this->treeRetired(widgetTreeJson: $widgetTreeJson);
		if ($denied !== null) {
			return $denied;
		}

		$patch = $this->buildPatch(
			name: $name,
			description: $description,
			widgetTreeJson: $widgetTreeJson
		);

		return $this->respondWithVariant(
			operation: fn () => $this->translations->translationService->updateVariant(
				dashboardUuid: $uuid,
				languageCode: $lang,
				patch: $patch
			)
		);
	}//end update()

	/**
	 * DELETE /api/dashboards/{uuid}/translations/{lang} — delete a
	 * variant. Maps last-variant / primary-variant guards to HTTP 400.
	 * REQ-DASH-042.
	 *
	 * @param string $uuid The dashboard UUID.
	 * @param string $lang The language code from the URL.
	 *
	 * @return JSONResponse The status payload.
	 *
	 * @spec openspec/specs/dashboard-language-content/spec.md
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	#[NoAdminRequired]
	public function destroy(string $uuid, string $lang): JSONResponse {
		$denied = $this->actionRefusal(action: 'dashboard-translation.destroy') ?? $this->assertOwner(uuid: $uuid);
		if ($denied !== null) {
			return $denied;
		}

		try {
			$this->translations->translationService->deleteVariant(
				dashboardUuid: $uuid,
				languageCode: $lang
			);

			return $this->context->responseHelper->success(data: ['status' => 'ok']);
		} catch (DoesNotExistException) {
			return $this->errorCode(code: 'not_found', statusCode: Http::STATUS_NOT_FOUND);
		} catch (Exception $e) {
			return $this->mapDeleteFailure(exception: $e);
		}//end try
	}//end destroy()

	/**
	 * Map a refused delete to HTTP 400 with its error code.
	 *
	 * @param Exception $exception The service refusal.
	 *
	 * @return JSONResponse The error envelope.
	 */
	private function mapDeleteFailure(Exception $exception): JSONResponse {
		return new JSONResponse(
			data: [
				'status' => 'error',
				'error' => (self::DELETE_FAILURE_CODES[$exception->getMessage()] ?? 'invalid_state'),
				'message' => $exception->getMessage(),
			],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end mapDeleteFailure()

	/**
	 * POST /api/dashboards/{uuid}/translations/{lang}/set-primary —
	 * promote a variant to primary. Idempotent. REQ-DASH-043.
	 *
	 * @param string $uuid The dashboard UUID.
	 * @param string $lang The language code from the URL.
	 *
	 * @return JSONResponse The promoted variant.
	 *
	 * @spec openspec/specs/dashboard-language-content/spec.md
	 */
	#[NoAdminRequired]
	public function setPrimary(string $uuid, string $lang): JSONResponse {
		$denied = $this->actionRefusal(action: 'dashboard-translation.set-primary') ?? $this->assertOwner(uuid: $uuid);
		if ($denied !== null) {
			return $denied;
		}

		return $this->respondWithVariant(
			operation: fn () => $this->translations->translationService->promoteVariantToPrimary(
				dashboardUuid: $uuid,
				languageCode: $lang
			)
		);
	}//end setPrimary()

	/**
	 * Run a variant operation and answer with the variant, 404 when it is unknown.
	 *
	 * @param \Closure $operation Returns the changed variant.
	 *
	 * @return JSONResponse The variant or the error envelope.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function respondWithVariant(\Closure $operation): JSONResponse {
		try {
			$variant = $operation();

			return $this->context->responseHelper->success(
				data: ['translation' => $variant->jsonSerialize()]
			);
		} catch (DoesNotExistException) {
			return $this->errorCode(code: 'not_found', statusCode: Http::STATUS_NOT_FOUND);
		} catch (Exception $e) {
			return $this->context->responseHelper->error(exception: $e);
		}//end try
	}//end respondWithVariant()

	/**
	 * GET /api/dashboards/{uuid}/resolved — resolve the dashboard's
	 * content for the viewer's locale. Optional `?lang=<code>` query
	 * parameter overrides the user's Nextcloud locale; in strict mode
	 * an unknown explicit lang returns 404 instead of falling back.
	 * REQ-DASH-039.
	 *
	 * Response shape:
	 *  - `dashboard`: the dashboard entity payload
	 *  - `translation`: the matched translation row
	 *  - `availableLanguages`: sorted list of codes
	 *  - `currentLanguage`: the matched code
	 *  - `isFallback`: true when the primary fallback was used
	 *
	 * @param string $uuid The dashboard UUID.
	 *
	 * @return JSONResponse The resolved payload.
	 *
	 * @spec openspec/specs/dashboard-language-content/spec.md
	 */
	#[NoAdminRequired]
	public function resolved(string $uuid): JSONResponse {
		$denied = $this->actionRefusal(action: 'dashboard-translation.resolved');
		if ($denied !== null) {
			return $denied;
		}

		try {
			$dashboard = $this->translations->dashboardMapper->findByUuid(uuid: $uuid);
		} catch (DoesNotExistException) {
			return $this->errorCode(code: 'not_found', statusCode: Http::STATUS_NOT_FOUND);
		}

		return $this->resolvedResponse(uuid: $uuid, dashboard: $dashboard);
	}//end resolved()

	/**
	 * The resolved payload for the request's language, 404 when a strict `?lang=` has no variant.
	 *
	 * @param string    $uuid      The dashboard UUID.
	 * @param Dashboard $dashboard The dashboard entity.
	 *
	 * @return JSONResponse The resolved payload or the error envelope.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function resolvedResponse(string $uuid, Dashboard $dashboard): JSONResponse {
		$variant = $this->resolveVariant(
			uuid: $uuid,
			dashboard: $dashboard,
			explicitLang: $this->request->getParam(key: 'lang')
		);

		// Only the strict explicit-lang path yields null; the locale path
		// always materialises a variant. REQ-DASH-039 strict scenario.
		if ($variant === null) {
			return $this->errorCode(code: 'language_not_available', statusCode: Http::STATUS_NOT_FOUND);
		}

		return $this->context->responseHelper->success(
			data: [
				'dashboard' => $dashboard->jsonSerialize(),
				'translation' => $variant['translation']->jsonSerialize(),
				'availableLanguages' => $this->resolveAvailableLanguages(
					uuid: $uuid,
					variant: $variant
				),
				'currentLanguage' => $variant['translation']->getLanguageCode(),
				'isFallback' => $variant['isFallback'],
			]
		);
	}//end resolvedResponse()

	/**
	 * Resolve the translation variant this request should render.
	 *
	 * A usable `?lang=` query parameter selects the strict exact-match
	 * path (which may report "no such language" by returning null); its
	 * absence — or a blank / non-string value — selects the viewer's own
	 * locale, which always yields a variant. REQ-DASH-039.
	 *
	 * @param string $uuid The dashboard UUID.
	 * @param Dashboard $dashboard The dashboard entity (legacy source).
	 * @param mixed $explicitLang The raw `lang` query parameter.
	 *
	 * @return array{translation: mixed, isFallback: bool}|null The variant,
	 *                                                          or null.
	 */
	private function resolveVariant(
		string $uuid,
		Dashboard $dashboard,
		mixed $explicitLang,
	): ?array {
		if (is_string($explicitLang) === false || $explicitLang === '') {
			return $this->resolveLocaleVariant(uuid: $uuid, dashboard: $dashboard);
		}

		return $this->resolveExactVariant(uuid: $uuid, explicitLang: $explicitLang);
	}//end resolveVariant()

	/**
	 * Resolve a variant that matches the requested code exactly.
	 *
	 * Strict mode for the explicit `?lang=` parameter — when no exact
	 * match exists for the requested code the caller must return 404
	 * instead of the primary-fallback envelope, so a near-miss (the
	 * service's own fallback) is reported as "no match" here.
	 * REQ-DASH-039 strict scenario.
	 *
	 * @param string $uuid The dashboard UUID.
	 * @param string $explicitLang The requested language code.
	 *
	 * @return array{translation: mixed, isFallback: bool}|null The exact
	 *                                                          match, or
	 *                                                          null.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DashboardTranslationMapper::normaliseLanguageCode is a pure string function the mapper shares.
	 */
	private function resolveExactVariant(string $uuid, string $explicitLang): ?array {
		$variant = $this->translations->translationService->resolveForLocale(
			dashboardUuid: $uuid,
			preferredLanguage: $explicitLang
		);

		$requested = DashboardTranslationMapper::normaliseLanguageCode(
			raw: $explicitLang
		);
		$matched = null;
		if ($variant !== null) {
			$matched = (string)$variant['translation']->getLanguageCode();
		}

		if ($matched !== $requested) {
			return null;
		}

		return $variant;
	}//end resolveExactVariant()

	/**
	 * Resolve the variant for the viewer's own Nextcloud language.
	 *
	 * Legacy fallback — dashboards predating REQ-DASH-038 may have no
	 * translation rows yet. Materialise an in-memory variant from the
	 * dashboard's own fields so the response envelope shape stays
	 * uniform. REQ-DASH-044.
	 *
	 * @param string $uuid The dashboard UUID.
	 * @param Dashboard $dashboard The dashboard entity (legacy source).
	 *
	 * @return array{translation: mixed, isFallback: bool} The variant.
	 */
	private function resolveLocaleVariant(string $uuid, Dashboard $dashboard): array {
		$variant = $this->translations->translationService->resolveForLocale(
			dashboardUuid: $uuid,
			preferredLanguage: $this->readerLanguage()
		);

		if ($variant !== null) {
			return $variant;
		}

		return [
			'translation' => $this->translations->translationService
				->materialiseLegacyVariant(dashboard: $dashboard),
			'isFallback' => true,
		];
	}//end resolveLocaleVariant()

	/**
	 * The reader's Nextcloud language (REQ-DASH-039); '' when unknown.
	 *
	 * @return string The language code, e.g. `nl` or `de_DE`.
	 *
	 * @spec openspec/specs/dashboard-language-content/spec.md
	 */
	private function readerLanguage(): string {
		$user = $this->caller->userSession->getUser();
		if ($user === null || $this->translations->l10nFactory === null) {
			return '';
		}

		return $this->translations->l10nFactory->getUserLanguage($user);
	}//end readerLanguage()

	/**
	 * List the language codes offered for this dashboard.
	 *
	 * A dashboard with no stored translation rows still advertises the
	 * one code the resolved variant carries, so the language switcher is
	 * never empty when content is being shown.
	 *
	 * @param string $uuid The dashboard UUID.
	 * @param array{translation: mixed, isFallback: bool} $variant The resolved variant.
	 *
	 * @return array<int, string> The available codes.
	 */
	private function resolveAvailableLanguages(string $uuid, array $variant): array {
		$available = $this->translations->translationService->listAvailableLanguages(
			dashboardUuid: $uuid
		);
		if (count($available) > 0) {
			return $available;
		}

		$code = (string)$variant['translation']->getLanguageCode();
		if ($code === '') {
			return $available;
		}

		return [$code];
	}//end resolveAvailableLanguages()

	/**
	 * Look up the dashboard and verify the current user is the owner.
	 *
	 * Returns null when the check passes; an HTTP 403 / 404 envelope
	 * when it fails. Group-shared dashboards are not addressable via
	 * the personal-scope translation endpoints — they short-circuit to
	 * 403 (the group-scoped translation flow lives separately).
	 *
	 * @param string $uuid The dashboard UUID.
	 *
	 * @return JSONResponse|null The error envelope or null on success.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function assertOwner(string $uuid): ?JSONResponse {
		try {
			$dashboard = $this->translations->dashboardMapper->findByUuid(uuid: $uuid);
		} catch (DoesNotExistException) {
			return $this->errorCode(code: 'not_found', statusCode: Http::STATUS_NOT_FOUND);
		}

		if ($dashboard->getUserId() !== $this->context->userId) {
			return $this->context->responseHelper->forbidden();
		}

		return null;
	}//end assertOwner()

	/**
	 * Refuse an anonymous caller (401) or one the action guard denies (403).
	 *
	 * @param string $action The action identifier to require.
	 *
	 * @return JSONResponse|null The refusal, or null when the caller may proceed.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function actionRefusal(string $action): ?JSONResponse {
		$user = $this->caller->userSession->getUser();
		if ($this->context->userId === null || $user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$this->caller->actionAuth->requireAction($user, $action);
		} catch (OCSForbiddenException) {
			return new JSONResponse(['error' => 'Forbidden'], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end actionRefusal()

	/**
	 * Build the patch payload from individual nullable parameters.
	 *
	 * `null` means "not in payload" (skip the key); anything else (incl.
	 * the empty string) means "set it explicitly". The service then
	 * inspects key presence with `array_key_exists`.
	 *
	 * @param string|null $name The new name.
	 * @param string|null $description The new description.
	 * @param string|null $widgetTreeJson The new widget tree JSON.
	 *
	 * @return array The patch payload.
	 */
	private function buildPatch(
		?string $name,
		?string $description,
		?string $widgetTreeJson,
	): array {
		$patch = [];
		if ($name !== null) {
			$patch['name'] = $name;
		}

		if ($description !== null) {
			$patch['description'] = $description;
		}

		if ($widgetTreeJson !== null) {
			$patch['widgetTreeJson'] = $widgetTreeJson;
		}

		return $patch;
	}//end buildPatch()

	/**
	 * A language no longer holds a widget tree: its widget texts are edited
	 * per language in the widget window, so a write with a tree answers 410
	 * and changes nothing (REQ-WTL-005).
	 *
	 * @param string|null $widgetTreeJson The tree a client sent, null for none.
	 *
	 * @return JSONResponse|null The 410, or null when no tree was sent.
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-widgettreejson-is-retired-with-a-compatibility-window-req-wtl-005
	 */
	private function treeRetired(?string $widgetTreeJson): ?JSONResponse {
		if ($widgetTreeJson === null) {
			return null;
		}

		return new JSONResponse(
			data: ['error' => 'A language has no widget tree of its own any more: widget texts are edited per language in the widget window.'],
			statusCode: Http::STATUS_GONE
		);
	}//end treeRetired()
}//end class

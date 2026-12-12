<?php

/**
 * PublicShareController
 *
 * Controller for the 5 public-share endpoints (3 owner-only, 2 public).
 * Brute-force protection on both public endpoints per design decisions D1/D2.
 *
 * @category  Controller
 * @package   OCA\LaunchPad\Controller
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/dashboard-public-share/tasks.md#task-6
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use Exception;
use InvalidArgumentException;
use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Exception\ShareNotFoundException;
use OCA\LaunchPad\Exception\SharePasswordRequiredException;
use OCA\LaunchPad\ResponseDefinitions;
use OCA\LaunchPad\Service\PublicShareContext;
use OCA\LaunchPad\Service\PublicShareService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IRequest;
use OCP\Security\Bruteforce\MaxDelayReached;
use Psr\Log\LoggerInterface;

/**
 * Controller for public-share CRUD and anonymous render endpoints.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 *      Constructor wiring only: IRequest, PublicShareService,
 *      PublicShareContext, a logger and the session user id. The rest of the
 *      count is the framework surface an anonymous, brute-force-protected
 *      endpoint must name — DataResponse, OCSForbiddenException,
 *      MaxDelayReached and the PublicPage / NoCSRFRequired attributes.
 *
 * @spec openspec/changes/dashboard-public-share/tasks.md#task-6
 *
 * @psalm-import-type LaunchPadPublicShare from ResponseDefinitions
 */
class PublicShareController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The incoming request.
	 * @param PublicShareService $shareService The public-share service.
	 * @param PublicShareContext $shareContext Request-scoped bearer marker (Task 7).
	 * @param LoggerInterface $logger PSR-3 logger.
	 * @param string|null $userId Authenticated user ID (null for public endpoints).
	 * @param PublicShareRules|null $rules The widget visibility rules and the public-link policy (REQ-SHARE-015).
	 */
	public function __construct(
		IRequest $request,
		private readonly PublicShareService $shareService,
		private readonly PublicShareContext $shareContext,
		private readonly LoggerInterface $logger,
		private readonly ?string $userId,
		private readonly ?PublicShareRules $rules = null,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Create a new public share for a dashboard.
	 *
	 * Owner-or-admin only (REQ-PSHR-001).
	 *
	 * @param string $uuid Dashboard UUID.
	 * @param string|null $password Optional plaintext password.
	 * @param string|null $expiresAt Optional ISO 8601 expiry.
	 *
	 * @return DataResponse HTTP 201 with share payload or 403/404 on failure.
	 *
	 * @psalm-return DataResponse<Http::STATUS_CREATED, LaunchPadPublicShare, array<string, mixed>>|
	 *     DataResponse<Http::STATUS_*, array<string, mixed>, array<string, mixed>>
	 * @openapi-stability public
	 * @spec openspec/specs/rest-api-reference/spec.md
	 * @spec openspec/changes/dashboard-public-share/tasks.md#task-6
	 * @spec openspec/changes/archive/2026-11-25-sharing-policy-board-sync/specs/dashboard-sharing/spec.md#requirement-administrators-can-stop-sharing-and-limit-public-links-req-share-015
	 */
	#[NoAdminRequired]
	public function create(
		string $uuid,
		#[\SensitiveParameter]
		?string $password = null,
		?string $expiresAt = null,
	): DataResponse {
		if ($this->userId === null) {
			return $this->notLoggedIn();
		}

		$callerId = $this->userId;

		return $this->respond(
			operation: function () use ($uuid, $callerId, $password, $expiresAt): DataResponse {
				// REQ-SHARE-015: public links off or a caller who may not share is
				// refused with 403, a link without an expiry date with 400.
				$this->rules?->limits?->assertMayCreatePublicLink(callerId: $callerId, expiresAt: $expiresAt);

				return new DataResponse(
					data: $this->shareService->createPublicShare(
						dashboardUuid: $uuid,
						callerId: $callerId,
						password: $password,
						expiresAt: $expiresAt
					)->jsonSerialize(),
					statusCode: Http::STATUS_CREATED
				);
			},
			notFound: 'Dashboard not found'
		);
	}//end create()

	/**
	 * List active public shares for a dashboard.
	 *
	 * Owner-or-admin only (REQ-PSHR-002).
	 *
	 * @param string $uuid Dashboard UUID.
	 *
	 * @return DataResponse HTTP 200 array of active shares or 403/404.
	 *
	 * @psalm-return DataResponse<Http::STATUS_OK, list<LaunchPadPublicShare>, array<string, mixed>>|
	 *     DataResponse<Http::STATUS_*, array<string, mixed>, array<string, mixed>>
	 * @openapi-stability public
	 * @spec openspec/specs/rest-api-reference/spec.md
	 * @spec openspec/changes/dashboard-public-share/tasks.md#task-6
	 */
	#[NoAdminRequired]
	public function index(string $uuid): DataResponse {
		if ($this->userId === null) {
			return $this->notLoggedIn();
		}

		return $this->respond(
			operation: fn (): DataResponse => new DataResponse(
				data: array_map(
					callback: static fn ($share) => $share->jsonSerialize(),
					array: $this->shareService->listActiveShares(
						dashboardUuid: $uuid,
						callerId: $this->userId
					)
				)
			),
			notFound: 'Dashboard not found'
		);
	}//end index()

	/**
	 * Soft-revoke a public share.
	 *
	 * Owner-or-admin only (REQ-PSHR-003). Idempotent — revoking an already-revoked
	 * share returns 204.
	 *
	 * @param string $uuid Dashboard UUID.
	 * @param int $id Share ID.
	 *
	 * @return DataResponse HTTP 204 or 403/404.
	 *
	 * @psalm-return DataResponse<Http::STATUS_NO_CONTENT, array{}, array<string, mixed>>|
	 *     DataResponse<Http::STATUS_*, array<string, mixed>, array<string, mixed>>
	 * @openapi-stability public
	 * @spec openspec/specs/rest-api-reference/spec.md
	 * @spec openspec/changes/dashboard-public-share/tasks.md#task-6
	 */
	#[NoAdminRequired]
	public function destroy(string $uuid, int $id): DataResponse {
		if ($this->userId === null) {
			return $this->notLoggedIn();
		}

		return $this->respond(
			operation: function () use ($uuid, $id): DataResponse {
				$this->shareService->revokeShare(
					dashboardUuid: $uuid,
					shareId: $id,
					callerId: $this->userId
				);
				return new DataResponse(data: [], statusCode: Http::STATUS_NO_CONTENT);
			},
			notFound: 'Not found'
		);
	}//end destroy()

	/**
	 * Anonymously render a dashboard via public share token.
	 *
	 * Returns dashboard data (read-only). Returns 401 if password is required.
	 * Returns 404 if the token is invalid, revoked, or expired.
	 *
	 * Rate-limited at 60 requests / 60 seconds per IP (REQ-PSHR-009 D1).
	 *
	 * The password is read from the X-Share-Password header only, never from the
	 * query string, so it does not end up in access logs.
	 *
	 * @param string $token The share token from the URL.
	 *
	 * @return DataResponse HTTP 200 dashboard payload, 401 if password required, 404 if invalid.
	 *
	 * @spec openspec/changes/dashboard-public-share/tasks.md#task-6
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	#[BruteForceProtection(action: PublicShareService::ACTION_SHARE_ACCESS)]
	public function show(string $token): DataResponse {
		$ipAddress = $this->request->getRemoteAddress();
		$password  = $this->headerPassword();

		try {
			$result = $this->shareService->renderShareContent(
				token: $token,
				ipAddress: $ipAddress,
				password: $password
			);

			// Task-7 — flag the request as a public-share bearer so any
			// mutation service called during the render path (e.g. widget
			// content hydration) trips ShareReadOnlyException.
			$this->shareContext->markBearer(token: $token);

			return new DataResponse(data: $this->renderPayload(result: $result));
		} catch (SharePasswordRequiredException) {
			return new DataResponse(
				data: ['passwordRequired' => true],
				statusCode: Http::STATUS_UNAUTHORIZED
			);
		} catch (ShareNotFoundException) {
			return new DataResponse(
				data: ['error' => 'Not found'],
				statusCode: Http::STATUS_NOT_FOUND
			);
		} catch (Exception $e) {
			return $this->loggedFailure(exception: $e);
		}//end try
	}//end show()

	/**
	 * Verify password for a password-protected share.
	 *
	 * Returns {access: true} on success, {access: false} on wrong password.
	 * Rate-limited at 10 attempts / 60 seconds per IP (REQ-PSHR-009 D2).
	 *
	 * @param string $token The share token.
	 * @param string|null $password The supplied password.
	 *
	 * @return DataResponse HTTP 200 with {access: bool}, 429 when throttled, 404 when share invalid.
	 *
	 * @spec openspec/changes/dashboard-public-share/tasks.md#task-6
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 10, period: 60)]
	#[BruteForceProtection(action: PublicShareService::BRUTE_FORCE_ACTION_SHARE_UNLOCK)]
	public function unlock(string $token, #[\SensitiveParameter] ?string $password = null): DataResponse {
		$ipAddress = $this->request->getRemoteAddress();

		if ($password === null || $password === '') {
			return new DataResponse(
				data: ['access' => false],
				statusCode: Http::STATUS_UNAUTHORIZED
			);
		}

		try {
			$isSuccess = $this->shareService->unlockShare(
				token: $token,
				password: $password,
				ipAddress: $ipAddress
			);
			return $this->accessAnswer(isSuccess: $isSuccess);
		} catch (MaxDelayReached) {
			return new DataResponse(
				data: ['error' => 'Too many attempts'],
				statusCode: Http::STATUS_TOO_MANY_REQUESTS
			);
		} catch (ShareNotFoundException) {
			return new DataResponse(
				data: ['error' => 'Not found'],
				statusCode: Http::STATUS_NOT_FOUND
			);
		} catch (Exception $e) {
			return $this->loggedFailure(exception: $e);
		}//end try
	}//end unlock()

	/**
	 * Answer an owner request that failed for a reason other than the caller's
	 * access: a neutral 500, with the exception logged.
	 *
	 * @param Exception $exception The failure.
	 *
	 * @return DataResponse The 500 response.
	 */
	private function internalError(Exception $exception): DataResponse {
		$this->logger->error(
			message: 'Public share request failed: ' . $exception::class,
			context: ['app' => Application::APP_ID, 'exceptionClass' => $exception::class, 'exception' => $exception]
		);

		return new DataResponse(
			data: ['error' => 'Internal error'],
			statusCode: Http::STATUS_INTERNAL_SERVER_ERROR
		);
	}//end internalError()

	/**
	 * The 401 answer for a caller without a session.
	 *
	 * @return DataResponse
	 */
	private function notLoggedIn(): DataResponse {
		return new DataResponse(
			data: ['error' => 'Not logged in'],
			statusCode: Http::STATUS_UNAUTHORIZED
		);
	}//end notLoggedIn()

	/**
	 * Run an owner operation: unknown dashboard or share → 404 with the given
	 * message, not authorized → 403, anything else → the logged 500.
	 *
	 * @param \Closure $operation Runs the operation and builds the success response.
	 * @param string   $notFound  The 404 message.
	 *
	 * @return DataResponse
	 */
	private function respond(\Closure $operation, string $notFound): DataResponse {
		try {
			return $operation();
		} catch (DoesNotExistException|ShareNotFoundException) {
			return new DataResponse(
				data: ['error' => $notFound],
				statusCode: Http::STATUS_NOT_FOUND
			);
		} catch (OCSForbiddenException) {
			return new DataResponse(
				data: ['error' => 'Not authorized'],
				statusCode: Http::STATUS_FORBIDDEN
			);
		} catch (InvalidArgumentException) {
			return new DataResponse(
				data: ['error' => 'Invalid request'],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		} catch (Exception $e) {
			return $this->internalError(exception: $e);
		}//end try
	}//end respond()

	/**
	 * Log a non-sensitive error message.
	 *
	 * @param string $message The error message.
	 *
	 * @return void
	 */
	private function logError(string $message): void {
		$this->logger->warning(
			message: 'PublicShareController error: ' . $message,
			context: ['app' => Application::APP_ID]
		);
	}//end logError()

	/**
	 * The X-Share-Password header, or null when it is empty.
	 *
	 * @return string|null
	 */
	private function headerPassword(): string|null {
		$headerPassword = $this->request->getHeader('X-Share-Password');
		if ($headerPassword === '') {
			return null;
		}

		return $headerPassword;
	}//end headerPassword()

	/**
	 * The read-only render payload; the share's creator is left out.
	 *
	 * @param array<string, mixed> $result The rendered share: `share`, `dashboard` and `placements`.
	 *
	 * @return array<string, mixed>
	 */
	private function renderPayload(array $result): array {
		$shareData = $result['share']->jsonSerialize();
		unset($shareData['createdBy']);
		$placements = array_map(
			callback: static fn ($placement) => $placement->jsonSerialize(),
			array: $result['placements']
		);
		// A visitor cannot edit, so a widget the rules hide is left out (REQ-VIS-013).
		$placements = ($this->rules?->visibility?->visiblePlacements(
			placements: $placements,
			userId: (string)$this->userId,
			canEdit: false
		) ?? $placements);
		// A Nextcloud widget the instance does not have is left out, as on the page (REQ-WDG-074).
		$placements = ($this->rules?->ncWidgets?->without(placements: $placements) ?? $placements);
		$payload = [
			'share' => $shareData,
			'dashboard' => $result['dashboard']->jsonSerialize(),
			'placements' => $placements,
		];

		return $this->inReaderLanguage(payload: $payload, dashboardId: (int)$result['dashboard']->getId());
	}//end renderPayload()

	/**
	 * Log a public request failure and answer the neutral 500.
	 *
	 * @param Exception $exception The failure.
	 *
	 * @return DataResponse
	 */
	private function loggedFailure(Exception $exception): DataResponse {
		$this->logError(message: $exception->getMessage());
		return new DataResponse(
			data: ['error' => 'Internal error'],
			statusCode: Http::STATUS_INTERNAL_SERVER_ERROR
		);
	}//end loggedFailure()

	/**
	 * The unlock answer: `{access: bool}`, 200 when granted, 401 when not.
	 *
	 * @param bool $isSuccess Whether the password matched.
	 *
	 * @return DataResponse
	 */
	private function accessAnswer(bool $isSuccess): DataResponse {
		$status = Http::STATUS_UNAUTHORIZED;
		if ($isSuccess === true) {
			$status = Http::STATUS_OK;
		}

		return new DataResponse(data: ['access' => $isSuccess], statusCode: $status);
	}//end accessAnswer()

	/**
	 * The payload in the visitor's language: `?lang=`, else the browser's
	 * `Accept-Language`, else the primary. Only plain strings leave the
	 * server, so a visitor never receives every language (REQ-WTL-003).
	 *
	 * @param array<string, mixed> $payload     The render payload.
	 * @param int                  $dashboardId The dashboard id.
	 *
	 * @return array<string, mixed> The payload.
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-every-render-path-shows-the-readers-language-with-the-primary-as-fallback-req-wtl-003
	 */
	private function inReaderLanguage(array $payload, int $dashboardId): array {
		$texts = $this->rules?->readerTexts;
		if ($texts === null) {
			return $payload;
		}

		return $texts->resolvePayload(
			payload: $payload,
			dashboardId: $dashboardId,
			requested: (string)$this->request->getParam(key: 'lang', default: ''),
			acceptLanguage: $this->request->getHeader(name: 'Accept-Language')
		);
	}//end inReaderLanguage()
}//end class

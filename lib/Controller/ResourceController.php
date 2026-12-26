<?php

/**
 * ResourceController
 *
 * HTTP entry point for the resource-uploads capability. Exposes:
 *
 * - `POST /api/resources` (admin-only) — accepts a raw JSON body of
 *   the shape `{base64: 'data:image/<type>;base64,...'}` and returns
 *   a standardised `{status, url, name, size}` envelope.
 *
 * Read/listing routes (`GET /resource/{filename}`, `GET /api/resources`)
 * are served by {@see ResourceServeController}.
 *
 * All errors are mapped to a `{status: 'error', error: <stable_code>,
 * message: <display>}` envelope — raw exception messages are NEVER
 * returned to the client.
 *
 * @category  Controller
 * @package   OCA\LaunchPad\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use OCA\LaunchPad\Exception\FileMissingException;
use OCA\LaunchPad\Exception\FileTooLargeException;
use OCA\LaunchPad\Exception\ForbiddenException;
use OCA\LaunchPad\Exception\ResourceException;
use OCA\LaunchPad\Exception\StorageFailureException;
use OCA\LaunchPad\Service\ResourceService;
use OCA\LaunchPad\Settings\LaunchPadAdmin;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use Throwable;

/**
 * Resource upload + serving controller.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 *      Constructor wiring only: IRequest, ResourceService,
 *      ResourceUploadRequestParser, IUserSession, IGroupManager and a logger.
 *      Upload validation is already delegated to the parser and the service;
 *      what remains is the admin-guard and response surface
 *      (AuthorizedAdminSetting, JSONResponse, Http, Throwable).
 * @spec                                           openspec/specs/resource-uploads/spec.md
 */
class ResourceController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest      $request The HTTP request.
	 * @param ResourceTools $tools The resource service, upload request parser and logger.
	 * @param IUserSession  $userSession Session accessor.
	 * @param IGroupManager $groupManager Admin checker.
	 */
	public function __construct(
		IRequest $request,
		private readonly ResourceTools $tools,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
	) {
		parent::__construct(
			appName: 'launchpad',
			request: $request
		);
	}//end __construct()

	/**
	 * Handle `POST /api/resources`.
	 *
	 * Reads the raw JSON body from `php://input`, asserts an admin
	 * caller, delegates to ResourceService, and maps the response
	 * (success or any typed exception) to the standardised envelope.
	 *
	 * @return JSONResponse Either the success envelope with
	 *                      `{status, url, name, size}` or the error
	 *                      envelope with `{status, error, message}`.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/resource-uploads/spec.md
	 */
	#[AuthorizedAdminSetting(LaunchPadAdmin::class)]
	public function upload(): JSONResponse {
		return $this->respond(
			store: function (): array {
				$base64 = $this->tools->parser->extractBase64(
					request: $this->request,
					rawBody: $this->readRequestBody()
				);

				return $this->tools->resourceService->upload(base64DataUrl: $base64);
			},
			label: 'upload'
		);
	}//end upload()

	/**
	 * Handle `POST /api/resources/upload` — raw multipart upload.
	 *
	 * Accepts `multipart/form-data` with a single `file` entry and stores
	 * the raw bytes directly — no base64, so large images and GIFs never
	 * become a huge in-memory string in the browser. Admin-only, enforced
	 * both by the `AuthorizedAdminSetting` attribute and a defensive
	 * `assertAdmin()`. The response mirrors the base64 endpoint's
	 * `{status, url, name, size}` envelope.
	 *
	 * CSRF stays enforced (no `@NoCSRFRequired`): admin-only is not
	 * CSRF-safe — a logged-in admin lured to a hostile page could otherwise
	 * be made to POST a resource. The frontend uses `@nextcloud/axios`,
	 * which auto-sends the `requesttoken` header, so this is zero-cost.
	 *
	 * @return JSONResponse The success or error envelope.
	 *
	 * @spec openspec/specs/resource-uploads/spec.md
	 */
	#[AuthorizedAdminSetting(LaunchPadAdmin::class)]
	public function uploadMultipart(): JSONResponse {
		return $this->respond(
			store: function (): array {
				$file = $this->readUploadedFile();
				if ($file === null) {
					throw new FileMissingException();
				}

				return $this->tools->resourceService->uploadRaw(
					bytes: $file['bytes'],
					declaredType: $this->declaredTypeFromName(name: $file['name'])
				);
			},
			label: 'multipart upload'
		);
	}//end uploadMultipart()

	/**
	 * Run one admin-only store step and map its outcome to the envelope.
	 *
	 * Storage failures are logged as "Resource {label} storage failure";
	 * any other throwable is logged as "Unexpected resource {label} failure"
	 * and answered with a generic storage failure, so raw messages never leak.
	 *
	 * @param \Closure $store The store step; returns `{url, name, size}`.
	 * @param string   $label The endpoint label used in the log messages.
	 *
	 * @return JSONResponse The success or error envelope.
	 */
	private function respond(\Closure $store, string $label): JSONResponse {
		try {
			$this->assertAdmin();
			$result = $store();

			return new JSONResponse(
				data: [
					'status' => 'success',
					'url' => $result['url'],
					'name' => $result['name'],
					'size' => $result['size'],
				],
				statusCode: Http::STATUS_OK
			);
		} catch (ResourceException $e) {
			// Storage failures usually indicate an operational problem
			// (disk, permissions, etc.).
			if ($e instanceof StorageFailureException) {
				$this->logFailure(message: 'Resource '.$label.' storage failure', exception: $e);
			}

			return $this->errorResponse(exception: $e);
		} catch (Throwable $e) {
			$this->logFailure(message: 'Unexpected resource '.$label.' failure', exception: $e);

			return $this->errorResponse(
				exception: new StorageFailureException(message: 'Failed to store resource')
			);
		}//end try
	}//end respond()

	/**
	 * Log one upload failure with its exception message.
	 *
	 * @param string    $message   The log message.
	 * @param Throwable $exception The failure.
	 *
	 * @return void
	 */
	private function logFailure(string $message, Throwable $exception): void {
		$this->tools->logger->error(
			message: $message,
			context: ['exception' => $exception->getMessage()]
		);
	}//end logFailure()


	/**
	 * Read the single uploaded file from the `file` multipart field.
	 *
	 * Extracted so PHPUnit can override the `$_FILES` source. Returns the
	 * original filename and the raw bytes, or `null` when no usable file
	 * was uploaded (missing entry or a non-zero PHP upload error).
	 *
	 * @return array{name: string, bytes: string}|null The uploaded file, or null.
	 *
	 * @throws FileTooLargeException When the reported upload size exceeds the cap.
	 *
	 * @spec openspec/specs/resource-uploads/spec.md
	 */
	protected function readUploadedFile(): ?array {
		$raw = $this->singleUpload();
		if ($raw === null) {
			return null;
		}

		$tmp = $this->acceptedTmpPath(raw: $raw);
		if ($tmp === null) {
			return null;
		}

		return [
			'name' => (string)($raw['name'] ?? ''),
			'bytes' => (string)file_get_contents(filename: $tmp),
		];
	}//end readUploadedFile()

	/**
	 * The `file` multipart entry when it holds exactly one file, otherwise null.
	 *
	 * A multi-file `file[]` submission makes each entry an array (`error` and
	 * `tmp_name` become arrays). This endpoint takes a single file, so that shape
	 * is refused up front: casting an array to int or string later would emit an
	 * "Array to string conversion" warning.
	 *
	 * @return array<string, mixed>|null The entry, or null.
	 *
	 * @SuppressWarnings(PHPMD.Superglobals) — required for multipart uploads.
	 *
	 * @spec openspec/specs/resource-uploads/spec.md
	 */
	private function singleUpload(): ?array {
		// @phpstan-ignore-next-line — superglobal access is mixed.
		$raw = ($_FILES['file'] ?? null);
		if (is_array(value: $raw) === false || is_array(value: ($raw['error'] ?? null)) === true) {
			return null;
		}

		return $raw;
	}//end singleUpload()

	/**
	 * The temp path of an upload that may be read, or null when there is nothing to read.
	 *
	 * The reported size is a cheap pre-read cap, so a large file (allowed by a
	 * generous upload_max_filesize) is refused before file_get_contents() pulls
	 * it into memory; ResourceService::storeImageBytes() still checks the real
	 * bytes. is_uploaded_file() guards against local-file inclusion through a
	 * crafted tmp_name (the same defence as FilesWidgetService).
	 *
	 * @param array<string, mixed> $raw The single upload entry.
	 *
	 * @return string|null The temp path, or null.
	 *
	 * @throws FileTooLargeException When PHP or the reported size says the file is too large.
	 *
	 * @spec openspec/specs/resource-uploads/spec.md
	 */
	private function acceptedTmpPath(array $raw): ?string {
		$tmp = $this->completedTmpPath(raw: $raw);
		if ($tmp === null) {
			return null;
		}

		if ((int)($raw['size'] ?? 0) > ResourceService::MAX_BYTES) {
			throw new FileTooLargeException();
		}

		if (is_uploaded_file(filename: $tmp) === false) {
			return null;
		}

		return $tmp;
	}//end acceptedTmpPath()

	/**
	 * The temp path of an upload PHP completed, or null for a missing or failed upload.
	 *
	 * PHP refusing the file for its size (upload_max_filesize or the form's
	 * MAX_FILE_SIZE) means a file too large, not a missing file.
	 *
	 * @param array<string, mixed> $raw The single upload entry.
	 *
	 * @return string|null The temp path, or null.
	 *
	 * @throws FileTooLargeException When PHP refused the file for its size.
	 *
	 * @spec openspec/specs/resource-uploads/spec.md
	 */
	private function completedTmpPath(array $raw): ?string {
		$error = (int)($raw['error'] ?? UPLOAD_ERR_NO_FILE);
		if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) === true) {
			throw new FileTooLargeException();
		}

		$tmp = (string)($raw['tmp_name'] ?? '');
		if ($error !== UPLOAD_ERR_OK || $tmp === '') {
			return null;
		}

		return $tmp;
	}//end completedTmpPath()

	/**
	 * Derive a declared image type from an uploaded filename's extension.
	 *
	 * The bytes are cross-checked against this type downstream (raster MIME
	 * validation / SVG sanitisation), so a mislabelled extension is caught
	 * there rather than trusted here. An empty / extension-less name yields
	 * an empty string, which the service rejects as an invalid format.
	 *
	 * @param string $name The original uploaded filename.
	 *
	 * @return string The lowercased extension (without the dot), or ''.
	 *
	 * @spec openspec/specs/resource-uploads/spec.md
	 */
	private function declaredTypeFromName(string $name): string {
		return strtolower(string: (string)pathinfo(path: $name, flags: PATHINFO_EXTENSION));
	}//end declaredTypeFromName()

	/**
	 * Throw if the current session user is not an admin.
	 *
	 * Delegates to `IGroupManager::isAdmin` — both an unauthenticated
	 * request and an authenticated non-admin produce HTTP 403.
	 *
	 * @return void
	 *
	 * @throws ForbiddenException When the caller is not an admin.
	 */
	private function assertAdmin(): void {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new ForbiddenException();
		}

		if ($this->groupManager->isAdmin(userId: $user->getUID()) === false) {
			throw new ForbiddenException();
		}
	}//end assertAdmin()

	/**
	 * Read the raw request body.
	 *
	 * Extracted so tests can override the source — `php://input` is
	 * not realistically pluggable in PHPUnit otherwise. Production
	 * code reads from the standard PHP input stream.
	 *
	 * @return string The raw request body.
	 *
	 * @spec openspec/specs/resource-uploads/spec.md
	 */
	protected function readRequestBody(): string {
		return (string)file_get_contents(filename: 'php://input');
	}//end readRequestBody()

	/**
	 * Build the standardised error envelope from a typed exception.
	 *
	 * @param ResourceException $exception The typed exception.
	 *
	 * @return JSONResponse The error response.
	 */
	private function errorResponse(ResourceException $exception): JSONResponse {
		return new JSONResponse(
			data: [
				'status' => 'error',
				'error' => $exception->getErrorCode(),
				'message' => $exception->getDisplayMessage(),
			],
			statusCode: $exception->getHttpStatus()
		);
	}//end errorResponse()
}//end class

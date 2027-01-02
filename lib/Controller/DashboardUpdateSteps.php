<?php

/**
 * DashboardUpdateSteps
 *
 * The update helpers of DashboardApiController: the draft save, the field readers and the update guards.
 *
 * @category Controller
 * @package  OCA\LaunchPad\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use InvalidArgumentException;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Exception\ContrastTooLowException;
use OCA\LaunchPad\Exception\DraftConflictException;
use OCA\LaunchPad\Exception\ForbiddenException;
use OCA\LaunchPad\Service\CalculatedFields\CalculatedFieldSources;
use OCA\LaunchPad\Service\DashboardDraft;
use OCA\LaunchPad\Service\DashboardService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Helpers behind the dashboard update endpoint.
 *
 * The using class is a controller holding `$this->services`, `$this->access`
 * and `$this->context`, and using RespondsWithErrors.
 */
trait DashboardUpdateSteps {
	/**
	 * Store an edit-mode draft: the grid columns and the full placement list
	 * in one transaction with its version (REQ-EDIT-002, REQ-VERS-010). One
	 * refused change answers 403, a colleague's newer widget 409 with those
	 * widgets as saved now; either way nothing is stored.
	 *
	 * @param int                  $dashboardId The dashboard.
	 * @param array<string, mixed> $fields      The update fields: `gridColumns` and the full `placements` list.
	 *
	 * @return JSONResponse The stored dashboard and placements, or the refusal.
	 *
	 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/dashboards/spec.md#requirement-save-stores-the-whole-draft-at-once-req-edit-002
	 */
	private function saveDraft(int $dashboardId, array $fields): JSONResponse {
		if ($this->context->userId === null || $this->services->widgets->draftSave === null) {
			return $this->context->responseHelper->unauthorized();
		}

		// REQ-PUB-005: Save and publish is refused as one, before anything is written.
		$publish = $this->request->getParam(key: 'publish') === true;
		$refusal = $this->publishRefusal(dashboardId: $dashboardId, publish: $publish);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$saved = $this->services->widgets->draftSave->save(
				draft: new DashboardDraft(
					dashboardId: $dashboardId,
					userId: $this->context->userId,
					gridColumns: $fields['gridColumns'],
					placements: array_values($fields['placements']),
					afterVersion: $this->publishStep(publish: $publish)
				)
			);
		} catch (DraftConflictException $e) {
			return $this->staleDraftResponse(conflict: $e);
		} catch (ForbiddenException $e) {
			return $this->context->responseHelper->forbidden(message: $e->getMessage());
		} catch (InvalidArgumentException $e) {
			return $this->context->responseHelper->invalidArgument(message: $e->getMessage());
		} catch (\Exception $e) {
			return $this->context->responseHelper->error(exception: $e);
		}//end try

		return $this->savedDraftResponse(saved: $saved);
	}//end saveDraft()
	/**
	 * The 409 answer for a draft a colleague's newer widget outdated.
	 *
	 * @param DraftConflictException $conflict The conflict, carrying the placements as saved now.
	 *
	 * @return JSONResponse The refusal with those placements.
	 */
	private function staleDraftResponse(DraftConflictException $conflict): JSONResponse {
		return new JSONResponse(
			data: [
				'status'     => 'error',
				'error'      => 'stale',
				'message'    => $conflict->getMessage(),
				'placements' => array_map(static fn ($placement): array => $placement->jsonSerialize(), $conflict->getCurrent()),
			],
			statusCode: Http::STATUS_CONFLICT
		);
	}//end staleDraftResponse()
	/**
	 * The success answer of a stored draft: dashboard, placements and cleanup warnings.
	 *
	 * @param array<string, mixed> $saved The draft save result.
	 *
	 * @return JSONResponse The stored dashboard and placements.
	 */
	private function savedDraftResponse(array $saved): JSONResponse {
		$body = [
			'dashboard'  => $this->payloads()->dashboardJson(dashboard: $saved['dashboard'], userId: (string)$this->context->userId),
			'placements' => array_map(static fn ($placement): array => $placement->jsonSerialize(), $saved['placements']),
		];
		$warnings = $this->cleanupRemovedFields(removed: $saved['removed'] ?? []);
		if ($warnings !== []) {
			$body['warnings'] = $warnings;
		}

		return $this->context->responseHelper->success(data: $body);
	}//end savedDraftResponse()
	/**
	 * The step a save runs after writing its version: publish it when asked
	 * (Save and publish, already checked by the guard) or when nobody else can
	 * see the dashboard (REQ-PUB-002, REQ-PUB-007).
	 *
	 * @param bool $publish Whether the save asked to publish.
	 *
	 * @return \Closure|null The step, or null without the publication service.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-dashboard-nobody-else-can-see-publishes-on-save-req-pub-002
	 */
	private function publishStep(bool $publish): ?\Closure {
		$publication = $this->services->publication;
		$userId      = (string)$this->context->userId;
		if ($publication === null || $userId === '') {
			return null;
		}

		return static fn (Dashboard $dashboard): Dashboard => $publication->afterSave(
			dashboard: $dashboard,
			userId: $userId,
			publish: $publish
		);
	}//end publishStep()
	/**
	 * The 403 for a Save and publish by someone who may not publish, or null
	 * (REQ-PUB-005). Without the publication service nobody publishes through a save.
	 *
	 * @param int  $dashboardId The dashboard.
	 * @param bool $publish     Whether the save asks to publish.
	 *
	 * @return JSONResponse|null The refusal, or null to go on.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-who-may-publish-req-pub-005
	 */
	private function publishRefusal(int $dashboardId, bool $publish): ?JSONResponse {
		if ($publish === false) {
			return null;
		}

		$guard = $this->services->publication?->guard;
		if ($guard !== null && $guard->mayPublishDashboard(dashboardId: $dashboardId, userId: (string)$this->context->userId) === true) {
			return null;
		}

		return $this->context->responseHelper->forbidden(message: DashboardService::ERR_FORBIDDEN_NOT_OWNER_OR_ADMIN);
	}//end publishRefusal()
	/**
	 * Take the calculated fields of the widgets a draft Save removed off
	 * their source schema, as the single-widget DELETE does
	 * (widget-calculated-fields, task 28). Runs after the save, so a
	 * failing source leaves a warning instead of undoing the Save.
	 *
	 * @param list<\OCA\LaunchPad\Db\WidgetPlacement> $removed The removed widgets as they were stored.
	 *
	 * @return list<mixed> The cleanup warnings.
	 *
	 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/dashboards/spec.md#requirement-save-stores-the-whole-draft-at-once-req-edit-002
	 */
	private function cleanupRemovedFields(array $removed): array {
		$fields = $this->services->widgets->fields;
		if ($fields === null) {
			return [];
		}

		$warnings = [];
		foreach ($removed as $placement) {
			if ($fields->hasServerFields(fields: $placement->getCalculatedFieldsArray()) === false) {
				continue;
			}

			$warnings = [
				...$warnings,
				...$fields->cleanupServerFields(
					widget: [
						'id'     => (string) $placement->getId(),
						'source' => (new CalculatedFieldSources())->sourceKey(content: $placement->getContentArray()),
					]
				),
			];
		}

		return $warnings;
	}//end cleanupRemovedFields()
	/**
	 * The footer override fields of an update body (REQ-FTR-006): a field
	 * that is absent or not a string is null and leaves the dashboard alone.
	 *
	 * @return array{dashboardFooterMode: ?string, dashboardFooterHtml: ?string}
	 *
	 * @spec openspec/specs/footer-customization/spec.md
	 */
	private function footerParams(): array {
		$footer = [];
		foreach (['dashboardFooterMode', 'dashboardFooterHtml'] as $field) {
			$value = $this->request->getParam(key: $field);
			$footer[$field] = null;
			if (is_string($value) === true) {
				$footer[$field] = $value;
			}
		}

		return $footer;
	}//end footerParams()
	/**
	 * The look fields of an update body, by name, in patch order.
	 *
	 * A field that is absent, or that is not a string, is null and leaves the
	 * dashboard's value alone; an empty string clears it (REQ-THM-001, REQ-THM-003).
	 *
	 * @return array{themeAccent: ?string, themeBackgroundColor: ?string, themeBackgroundResource: ?string, customCss: ?string}
	 *
	 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-administrators-add-custom-css-cleaned-and-scoped-req-thm-003
	 */
	private function lookParams(): array {
		$look = [];
		foreach (['themeAccent', 'themeBackgroundColor', 'themeBackgroundResource', 'customCss'] as $field) {
			$value = $this->request->getParam(key: $field);
			$look[$field] = null;
			if (is_string($value) === true) {
				$look[$field] = $value;
			}
		}

		return $look;
	}//end lookParams()
	/**
	 * The refusal of custom CSS from a user who is no administrator.
	 *
	 * REQ-THM-003: custom CSS is an administrator tool, even on a dashboard
	 * the user may edit.
	 *
	 * @param string|null $customCss The CSS of the update, or null when it sends none.
	 *
	 * @return JSONResponse|null The refusal, or null to proceed.
	 *
	 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-administrators-add-custom-css-cleaned-and-scoped-req-thm-003
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function denyCustomCss(?string $customCss): ?JSONResponse {
		if ($customCss === null || $this->services->dashboardService->isAdmin(userId: (string)$this->context->userId) === true) {
			return null;
		}

		return $this->context->responseHelper->forbidden();
	}//end denyCustomCss()
	/**
	 * The number of grid columns the update body asks for (the edit bar's Columns).
	 *
	 * @return int|null The count, or null when absent or not a number.
	 *
	 * @spec openspec/specs/dashboards/spec.md#requirement-the-edit-bar-holds-a-draft-req-edit-001
	 */
	private function requestedGridColumns(): ?int {
		$raw   = $this->request->getParam(key: 'gridColumns', default: 0);
		$count = 0;
		if (is_numeric($raw) === true) {
			$count = (int) $raw;
		}

		if ($count === 0) {
			return null;
		}

		return $count;
	}//end requestedGridColumns()
	/**
	 * The default tile link target the update body asks for.
	 *
	 * @return string|null The value, or null when absent or not a string.
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-tile-open-behaviour/specs/tiles/spec.md#requirement-a-dashboard-sets-the-default-target-for-its-tiles-req-tob-002
	 */
	private function requestedLinkTarget(): ?string {
		$raw = $this->request->getParam(key: 'defaultLinkTarget');
		if (is_string($raw) === false) {
			return null;
		}

		return $raw;
	}//end requestedLinkTarget()
	/**
	 * Resolve the guard chain for {@see self::update()}.
	 *
	 * Order is load-bearing: the session, then the action check, then the
	 * injected user id, then the permission for the kind of update.
	 *
	 * @param int  $dashboardId     The dashboard ID.
	 * @param bool $metadataOnly    Whether the update leaves the placements alone.
	 * @param bool $touchesMetadata Whether the update changes a metadata field.
	 *
	 * @return JSONResponse|null The refusal, or null to proceed.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 * @spec openspec/specs/dashboard-locking/spec.md#requirement-req-lock-008-lock-lifecycle-on-dashboard-deletion
	 */
	private function denyUpdate(int $dashboardId, bool $metadataOnly, bool $touchesMetadata): ?JSONResponse {
		$refusal = $this->actionRefusal(action: 'dashboard.update');
		if ($refusal !== null) {
			return $refusal;
		}

		if ($this->mayUpdate(dashboardId: $dashboardId, metadataOnly: $metadataOnly, touchesMetadata: $touchesMetadata) === false) {
			// REQ-LOCK-008: a save on a dashboard that was deleted meanwhile
			// fails with "Dashboard not found", not with a refusal.
			if ($this->services->dashboardService->dashboardExists(dashboardId: $dashboardId) === false) {
				return $this->failure(message: 'Dashboard not found', statusCode: Http::STATUS_NOT_FOUND);
			}

			return $this->context->responseHelper->forbidden();
		}

		return null;
	}//end denyUpdate()
	/**
	 * Whether the user may make this kind of update.
	 *
	 * REQ-PERM-007: Metadata-only updates (name, description, icon) are
	 * allowed for all permission levels. Widget/tile/layout changes
	 * require add_only or full permission; an update that does both needs both.
	 *
	 * @param int  $dashboardId     The dashboard ID.
	 * @param bool $metadataOnly    Whether the update leaves the placements alone.
	 * @param bool $touchesMetadata Whether the update changes a metadata field.
	 *
	 * @return bool True when the update is allowed.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 * @spec openspec/specs/admin-roles/spec.md#requirement-req-role-002-dashboard-editor-role-definition
	 */
	private function mayUpdate(int $dashboardId, bool $metadataOnly, bool $touchesMetadata): bool {
		$mayEditMetadata = fn (): bool => $this->access->permissionService->canEditDashboardMetadata(
			userId: $this->context->userId,
			dashboardId: $dashboardId
		) !== false;

		if ($metadataOnly === true) {
			return $mayEditMetadata();
		}

		return $this->access->permissionService->canEditDashboard(
			userId: $this->context->userId,
			dashboardId: $dashboardId
		) !== false && ($touchesMetadata === false || $mayEditMetadata());
	}//end mayUpdate()
	/**
	 * Apply an allowed update and answer with the saved dashboard.
	 *
	 * Every successful save makes one version of the dashboard as saved, in
	 * the save's transaction (REQ-VERS-010/011). Parent, slug, depth and cycle
	 * violations answer 400 (REQ-DASH-023..029).
	 *
	 * @param int                  $dashboardId The dashboard ID.
	 * @param array<string, mixed> $fields      The nullable update fields by name, in patch order.
	 *
	 * @return JSONResponse The updated dashboard, or the error.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/dashboard-versioning/spec.md#requirement-every-save-makes-one-version-of-the-whole-dashboard-req-vers-010
	 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/dashboards/spec.md#requirement-save-stores-the-whole-draft-at-once-req-edit-002
	 */
	private function applyUpdate(int $dashboardId, array $fields): JSONResponse {
		// REQ-EDIT-002: an edit-mode Save sends its whole draft, marked as such,
		// so the older position-only `placements` patch keeps its meaning.
		if ($this->request->getParam(key: 'draft') === true && is_array($fields['placements']) === true) {
			return $this->saveDraft(dashboardId: $dashboardId, fields: $fields);
		}

		try {
			$data = $this->buildUpdateData(fields: $fields);
			$save = fn (): Dashboard => $this->services->dashboardService->updateDashboard(
				dashboardId: $dashboardId,
				userId: $this->context->userId,
				data: $data
			);

			// REQ-VERS-010/011: every successful save makes one version of
			// the dashboard as saved, without debounce, in the same
			// transaction; a failed save leaves no version.
			$dashboard = $this->saveWithVersion(dashboardId: $dashboardId, save: $save);

			return $this->context->responseHelper->success(
				data: ['dashboard' => $dashboard->jsonSerialize()]
			);
		} catch (ContrastTooLowException $e) {
			// REQ-THM-002: the measured ratio travels with the refusal.
			return new JSONResponse(
				data: ['status' => 'error', 'error' => 'contrast_too_low', 'ratio' => $e->getRatio(), 'message' => $e->getMessage()],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		} catch (InvalidArgumentException $e) {
			// REQ-DASH-023..029: parent / slug / depth / cycle violations
			// surface as HTTP 400 with the validation message verbatim.
			return $this->context->responseHelper->invalidArgument(message: $e->getMessage());
		} catch (ForbiddenException $e) {
			return $this->context->responseHelper->forbidden();
		} catch (\Exception $e) {
			return $this->context->responseHelper->error(exception: $e);
		}//end try
	}//end applyUpdate()

	/**
	 * Build update data from the nullable update fields.
	 *
	 * A null field is "not in the payload" and is left out. The parent
	 * UUID sentinel `__null__` and the empty string both clear the parent
	 * (re-root the dashboard, REQ-DASH-023), because the framework's typed
	 * string binding cannot represent an explicit NULL.
	 *
	 * @param array<string, mixed> $fields The update fields by name, in patch order.
	 *
	 * @return array<string, mixed> The non-null update data.
	 *
	 * @throws InvalidArgumentException When the grid column count is not 6, 8 or 12.
	 */
	private function buildUpdateData(array $fields): array {
		$data = array_filter(
			array: $fields,
			callback: function ($value) {
				return $value !== null;
			}
		);

		if (isset($data['gridColumns']) === true
			&& in_array(needle: $data['gridColumns'], haystack: self::GRID_COLUMN_OPTIONS, strict: true) === false
		) {
			throw new InvalidArgumentException(message: 'Grid columns must be 6, 8 or 12');
		}

		if (isset($data['parentUuid']) === true
			&& ($data['parentUuid'] === '__null__' || $data['parentUuid'] === '')
		) {
			$data['parentUuid'] = null;
		}

		return $data;
	}//end buildUpdateData()

	/**
	 * Run a dashboard save with its version (REQ-VERS-010/011): one version
	 * of the dashboard as saved, in the save's transaction, the first one
	 * preceded by the state before. Without a user there is no author, so
	 * the save runs without a version.
	 *
	 * @param int      $dashboardId The dashboard being saved.
	 * @param \Closure $save        Runs the save and returns the saved dashboard.
	 *
	 * @return Dashboard The saved dashboard.
	 *
	 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/dashboard-versioning/spec.md#requirement-every-save-makes-one-version-of-the-whole-dashboard-req-vers-010
	 */
	private function saveWithVersion(int $dashboardId, \Closure $save): Dashboard {
		if ($this->context->userId === null) {
			return $save();
		}

		return $this->access->history->versionService->saveWithVersion(
			dashboardId: $dashboardId,
			createdBy: $this->context->userId,
			save: $save,
			afterVersion: $this->publishStep(publish: false)
		);
	}//end saveWithVersion()
}

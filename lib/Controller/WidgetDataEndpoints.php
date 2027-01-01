<?php

/**
 * WidgetDataEndpoints
 *
 * The news and calendar widgets' read endpoints, behind WidgetApiController.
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

use DateTimeImmutable;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Throwable;

/**
 * Answers the news items and the calendar events and picker of the widgets
 * (REQ-NEWS-003, REQ-CAL-002, REQ-CAL-003). The routes stay on WidgetApiController.
 *
 * @spec openspec/specs/calendar-widget/spec.md
 */
class WidgetDataEndpoints {
	use RespondsWithErrors;
	use WidgetRequestRefusals;

	/**
	 * Constructor
	 *
	 * @param WidgetApiSources $sources The widget, news, calendar and placement services.
	 * @param WidgetApiAccess  $access  Holds the permissionService and policy.
	 * @param ActorResponses   $context Holds the actor, userId and responseHelper.
	 */
	public function __construct(
		private readonly WidgetApiSources $sources,
		private readonly WidgetApiAccess $access,
		private readonly ActorResponses $context,
	) {
	}//end __construct()

	/**
	 * Get aggregated events for a calendar-widget placement.
	 *
	 * Returns merged + sorted events from internal NC calendars and
	 * external ICS feeds configured on the placement. The date range
	 * is mandatory and is capped at one year in the controller as a
	 * defensive measure against runaway RRULE expansion.
	 *
	 * REQ-CAL-003.
	 *
	 * @param int $placementId The placement ID.
	 * @param string $from ISO 8601 start.
	 * @param string $to ISO 8601 end.
	 *
	 * @return JSONResponse The aggregated events payload.
	 *
	 * @spec openspec/specs/widgets/spec.md
	 */
	public function events(
		int $placementId,
		string $from = '',
		string $to = '',
	): JSONResponse {
		$denial = $this->denyCalendarEvents();
		if ($denial !== null) {
			return $denial;
		}

		$range = $this->resolveCalendarRange(from: $from, to: $to);
		if ($range['error'] !== null) {
			return $range['error'];
		}

		return $this->calendarEventsIn(placementId: $placementId, range: $range);
	}//end events()

	/**
	 * Look the placement up, check the view permission, then answer with
	 * its events inside the range.
	 *
	 * @param int                                                     $placementId The placement ID.
	 * @param array{start: DateTimeImmutable, end: DateTimeImmutable} $range       The resolved range.
	 *
	 * @return JSONResponse The events, or the refusal or error.
	 */
	private function calendarEventsIn(int $placementId, array $range): JSONResponse {
		try {
			$placement = $this->sources->widgetService->getPlacement(placementId: $placementId);
		} catch (Throwable $exception) {
			unset($exception);
			return $this->failure(message: 'Placement not found', statusCode: Http::STATUS_NOT_FOUND);
		}

		// M1: data-fetch endpoint — view permission is sufficient;
		// canStyleWidget would block VIEW_ONLY users.
		$refusal = $this->placementViewRefusal(placementId: $placementId);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->calendarEventsOf(placement: $placement, range: $range);
	}//end calendarEventsIn()

	/**
	 * Answer with a calendar placement's events inside the range.
	 *
	 * @param object                                                  $placement The calendar placement.
	 * @param array{start: DateTimeImmutable, end: DateTimeImmutable} $range     The resolved range.
	 *
	 * @return JSONResponse The events, or the error.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function calendarEventsOf(object $placement, array $range): JSONResponse {
		$config = $this->extractCalendarConfig(placement: $placement);

		try {
			$result = $this->sources->calendarService->getEvents(
				config: $config,
				from: $range['start']->format(format: \DATE_ATOM),
				to: $range['end']->format(format: \DATE_ATOM)
			);
		} catch (\Exception $exception) {
			return $this->context->responseHelper->error(exception: $exception);
		}

		return $this->context->responseHelper->success(data: $result);
	}//end calendarEventsOf()

	/**
	 * Resolve the authentication / authorisation guard chain for
	 * {@see self::calendarEvents()}.
	 *
	 * @return JSONResponse|NULL The refusal, or NULL to proceed.
	 *
	 * @spec openspec/specs/widgets/spec.md
	 */
	private function denyCalendarEvents(): ?JSONResponse {
		$refusal = $this->actionRefusal(action: 'widget.calendar-events');
		if ($refusal !== null) {
			return $refusal;
		}

		return null;
	}//end denyCalendarEvents()

	/**
	 * Parse, validate and cap the mandatory `from`/`to` date range of a
	 * calendar-events request.
	 *
	 * The window is capped at one year (design D1) as a defensive bound
	 * on RRULE expansion. On any validation failure the `error` member
	 * carries the response the caller must return and `start`/`end` are
	 * NULL.
	 *
	 * @param string $from ISO 8601 start.
	 * @param string $to ISO 8601 end.
	 *
	 * @return array{error: JSONResponse|null, start: DateTimeImmutable|null, end: DateTimeImmutable|null}
	 *
	 * @spec openspec/specs/widgets/spec.md
	 */
	private function resolveCalendarRange(string $from, string $to): array {
		$range = (new CalendarRangeParser())->parse(from: $from, to: $to);
		if ($range['refusal'] !== null) {
			return $this->rangeRefusal(message: $range['refusal']);
		}

		return [
			'error' => null,
			'start' => $range['start'],
			'end' => $range['end'],
		];
	}//end resolveCalendarRange()

	/**
	 * List the current user's internal Nextcloud calendars so the calendar
	 * widget's config form can offer a picker instead of free-text principal
	 * URIs (REQ-CAL-002). Each entry carries the calendar key (the identifier
	 * `fetchInternalEvents` filters on), display name, and colour.
	 *
	 * @return JSONResponse The user's calendars, or 401 when unauthenticated.
	 *
	 * @spec openspec/specs/calendar-widget/spec.md
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	public function calendars(): JSONResponse {
		$user = $this->context->actor->userSession->getUser();
		if ($user === null || $this->context->userId === null) {
			return $this->context->responseHelper->unauthorized();
		}

		try {
			$this->context->actor->actionAuth->requireAction($user, 'widget.calendar-events');
		} catch (\OCP\AppFramework\OCS\OCSForbiddenException) {
			return new JSONResponse(data: ['error' => 'Forbidden'], statusCode: Http::STATUS_FORBIDDEN);
		}

		try {
			$calendars = $this->sources->calendarService->listCalendars(userId: $this->context->userId);
		} catch (\Exception $exception) {
			return $this->context->responseHelper->error(exception: $exception);
		}

		return $this->context->responseHelper->success(data: ['calendars' => $calendars]);
	}//end calendars()

	/**
	 * Pull `internalCalendars`/`externalIcsUrls` arrays out of the
	 * placement's widgetContent JSON, applying defaults.
	 *
	 * @param object $placement The placement entity (WidgetPlacement).
	 *
	 * @return array{
	 *     internalCalendars: array<int, string>,
	 *     externalIcsUrls: array<int, string>,
	 *     viewMode: string,
	 *     daysAhead: int,
	 *     colorByCalendar: bool
	 * }
	 */
	private function extractCalendarConfig(object $placement): array {
		$widgetContent = $this->calendarWidgetContent(placement: $placement);

		return [
			'internalCalendars' => $this->nonEmptyStrings(values: (array)($widgetContent['internalCalendars'] ?? [])),
			'externalIcsUrls' => $this->nonEmptyStrings(values: (array)($widgetContent['externalIcsUrls'] ?? [])),
			'viewMode' => (string)($widgetContent['viewMode'] ?? 'agenda'),
			'daysAhead' => (int)($widgetContent['daysAhead'] ?? 14),
			'colorByCalendar' => (bool)($widgetContent['colorByCalendar'] ?? true),
		];
	}//end extractCalendarConfig()

	/**
	 * A range refusal: HTTP 400 with the message, no bounds.
	 *
	 * @param string $message The client message.
	 *
	 * @return array{error: JSONResponse, start: null, end: null}
	 */
	private function rangeRefusal(string $message): array {
		return [
			'error' => $this->failure(message: $message, statusCode: Http::STATUS_BAD_REQUEST),
			'start' => null,
			'end' => null,
		];
	}//end rangeRefusal()

	/**
	 * The placement's widget content as an array (decoded when stored as JSON; empty when unreadable).
	 *
	 * @param object $placement The widget placement.
	 *
	 * @return array<string, mixed>
	 */
	private function calendarWidgetContent(object $placement): array {
		$serialized = [];
		if (method_exists(object_or_class: $placement, method: 'jsonSerialize') === true) {
			$serialized = (array)$placement->jsonSerialize();
		}

		$widgetContent = $serialized['widgetContent'] ?? $serialized['content'] ?? [];

		if (is_string(value: $widgetContent) === true) {
			$decoded = json_decode(json: $widgetContent, associative: true);
			$widgetContent = [];
			if (is_array(value: $decoded) === true) {
				$widgetContent = $decoded;
			}
		}

		return (array)$widgetContent;
	}//end calendarWidgetContent()

	/**
	 * Every entry cast to string, empty strings dropped, re-indexed.
	 *
	 * @param array<int|string, mixed> $values The configured entries.
	 *
	 * @return string[]
	 */
	private function nonEmptyStrings(array $values): array {
		return array_values(
			array: array_filter(
				array: array_map(callback: 'strval', array: $values),
				callback: static fn (string $value): bool => $value !== ''
			)
		);
	}//end nonEmptyStrings()

	/**
	 * The news items of a placement: refuses an unpermitted caller or a limit
	 * outside [1, 50], else answers with the items.
	 *
	 * @param int      $placementId Placement entity id.
	 * @param int|null $limit       Optional caller cap (default 10).
	 *
	 * @return JSONResponse The items, or the refusal.
	 *
	 * @spec openspec/specs/widgets/spec.md
	 */
	public function newsItems(int $placementId, ?int $limit): JSONResponse {
		$refusal = $this->actionRefusal(action: 'widget.news-items');
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->newsFor(placementId: $placementId, limit: self::effectiveNewsLimit(limit: $limit));
	}//end newsItems()

	/**
	 * The news limit to use: 10 when none was given.
	 *
	 * @param int|null $limit The requested limit.
	 *
	 * @return int The limit.
	 */
	private static function effectiveNewsLimit(?int $limit): int {
		if ($limit === null) {
			return 10;
		}

		return $limit;
	}//end effectiveNewsLimit()

	/**
	 * Check the limit and the view permission, then answer with the news
	 * items.
	 *
	 * @param int $placementId The placement ID.
	 * @param int $limit       The effective limit.
	 *
	 * @return JSONResponse The items, or the refusal.
	 *
	 * @spec openspec/changes/archive/2026-11-19-responsehelper-instance-api/tasks.md#task-2
	 */
	private function newsFor(int $placementId, int $limit): JSONResponse {
		if ($limit < 1 || $limit > 50) {
			return $this->failure(message: 'limit out of range (1..50)', statusCode: Http::STATUS_BAD_REQUEST);
		}

		// M1: data-fetch endpoints only need view permission; canStyleWidget
		// blocks VIEW_ONLY users who are legitimate consumers of this data.
		$refusal = $this->placementViewRefusal(placementId: $placementId);
		if ($refusal !== null) {
			return $refusal;
		}

		$payload = $this->sources->newsWidgetService->getItemsForPlacement(
			placementId: $placementId,
			limit: $limit
		);

		return $this->context->responseHelper->success(data: $payload);
	}//end newsFor()
}//end class

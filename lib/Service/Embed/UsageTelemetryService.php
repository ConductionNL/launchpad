<?php

/**
 * UsageTelemetryService
 *
 * Embed usage telemetry (REQ-EMB-008): writes one PII-free
 * `embed_usage_event` per request unless the organisation turned telemetry
 * off, and answers the usage report of a token with aggregates only — by
 * day, host origin, viewport, browser, interaction and status — never a row
 * per visitor. Turning telemetry on or off is written to the audit log.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service\Embed
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service\Embed;

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Entity\EmbedAnswer;
use OCA\LaunchPad\Entity\EmbedUsageEvent;
use OCA\LaunchPad\Entity\EmbedVisit;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Records embed usage and reports it in aggregate.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) The entity classes are stateless value helpers: named constructors and pure converters.
 *
 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-008--usage-telemetry-without-leaking-pii
 */
class UsageTelemetryService {

	/**
	 * The app setting that turns telemetry on (default) or off.
	 *
	 * @var string
	 */
	public const SETTING = 'embed_telemetry_enabled';

	/**
	 * The report window, in days.
	 *
	 * @var integer
	 */
	public const REPORT_DAYS = 7;

	/**
	 * How many browsers the report lists.
	 *
	 * @var integer
	 */
	private const TOP_BROWSERS = 10;

	/**
	 * Constructor.
	 *
	 * @param EmbedObjectStore $store      The register objects.
	 * @param IAppConfig       $appConfig  Holds the telemetry setting.
	 * @param ITimeFactory     $time       The clock.
	 * @param IEventDispatcher $dispatcher Carries the audit event.
	 * @param LoggerInterface  $logger     Logs an event that could not be written.
	 */
	public function __construct(
		private readonly EmbedObjectStore $store,
		private readonly IAppConfig $appConfig,
		private readonly ITimeFactory $time,
		private readonly IEventDispatcher $dispatcher,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether usage events are written.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/embedded-analytics/tasks.md#task-30
	 */
	public function isEnabled(): bool {
		return $this->appConfig->getValueBool(Application::APP_ID, self::SETTING, true);
	}//end isEnabled()

	/**
	 * Turn telemetry on or off, and audit the change.
	 *
	 * @param bool   $enabled Whether to write usage events.
	 * @param string $userId  The admin.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/embedded-analytics/tasks.md#task-30
	 */
	public function setEnabled(bool $enabled, string $userId): void {
		$before = $this->isEnabled();
		$this->appConfig->setValueBool(Application::APP_ID, self::SETTING, $enabled);
		if ($before === $enabled) {
			return;
		}

		$state = 'off';
		if ($enabled === true) {
			$state = 'on';
		}

		$this->dispatcher->dispatchTyped(
			new CriticalActionPerformedEvent('LaunchPad embed usage telemetry turned %s by %s', [$state, $userId])
		);
	}//end setEnabled()

	/**
	 * Write one usage event; nothing when telemetry is off. A write failure
	 * is logged and never reaches the caller (the embed still renders).
	 *
	 * @param string      $tokenId The token.
	 * @param EmbedAnswer $answer  What the request was answered.
	 * @param EmbedVisit  $visit   What the embedding page sent.
	 *
	 * @return array<string, mixed>|null The stored event, null when none was written.
	 *
	 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md#requirement-req-emb-008--usage-telemetry-without-leaking-pii
	 */
	public function record(string $tokenId, EmbedAnswer $answer, EmbedVisit $visit): ?array {
		if ($this->isEnabled() === false) {
			return null;
		}

		$event = EmbedUsageEvent::build(
			tokenId: $tokenId,
			answer: $answer,
			visit: $visit,
			timestamp: gmdate('Y-m-d\TH:i:s\Z', $this->time->getTime())
		);

		try {
			return $this->store->save(schema: EmbedObjectStore::USAGE, object: $event);
		} catch (Throwable $failure) {
			$this->logger->warning('[UsageTelemetryService] A usage event could not be written: ' . $failure->getMessage(), ['token' => $tokenId]);
			return null;
		}
	}//end record()

	/**
	 * A token's usage over the last seven days, in aggregate only.
	 *
	 * @param string      $tokenId   The token.
	 * @param string|null $revokedAt When the token was revoked, to count use after it.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/embedded-analytics/tasks.md#task-29
	 */
	public function report(string $tokenId, ?string $revokedAt=null): array {
		$tally = $this->tallyFor(tokenId: $tokenId, revokedAt: $revokedAt);

		arsort($tally['origins']);
		arsort($tally['browsers']);
		ksort($tally['statuses']);

		return $this->shapeReport(tokenId: $tokenId, tally: $tally);
	}//end report()

	/**
	 * The tally of a token's events inside the report window.
	 *
	 * @param string      $tokenId   The embed token id.
	 * @param string|null $revokedAt When the token was revoked, if it was.
	 *
	 * @return array<string, mixed>
	 */
	private function tallyFor(string $tokenId, ?string $revokedAt): array {
		$now   = $this->time->getTime();
		$since = gmdate('Y-m-d', $now - ((self::REPORT_DAYS - 1) * 86400));
		$tally = self::emptyTally(now: $now, revokedAt: $revokedAt);

		foreach ($this->store->findBy(schema: EmbedObjectStore::USAGE, filters: ['tokenId' => $tokenId]) as $event) {
			$timestamp = (string)($event['timestamp'] ?? '');
			if (substr($timestamp, 0, 10) >= $since) {
				$tally = self::tallyEvent(tally: $tally, event: $event);
			}
		}

		return $tally;
	}//end tallyFor()

	/**
	 * The report array of a sorted tally.
	 *
	 * @param string               $tokenId The embed token id.
	 * @param array<string, mixed> $tally   The sorted tally.
	 *
	 * @return array<string, mixed>
	 */
	private function shapeReport(string $tokenId, array $tally): array {
		return [
			'tokenId'          => $tokenId,
			'days'             => self::REPORT_DAYS,
			'telemetryEnabled' => $this->isEnabled(),
			'summary'          => [
				'pageViews'           => $tally['pageViews'],
				'lastActivity'        => $tally['last'],
				'usedAfterRevocation' => $tally['afterRevoke'],
			],
			'byDate'           => self::series(counts: $tally['byDate']),
			'byHostOrigin'     => self::series(counts: $tally['origins']),
			'byViewport'       => $tally['viewports'],
			'byBrowser'        => self::series(counts: array_slice($tally['browsers'], 0, self::TOP_BROWSERS, true)),
			'interactions'     => $tally['interactions'],
			'rateLimited'      => $tally['rateLimited'],
			'byStatus'         => $tally['statuses'],
		];
	}//end shapeReport()

	/**
	 * The counters of a report before any event is read.
	 *
	 * @param int         $now       The current time (Unix seconds).
	 * @param string|null $revokedAt When the token was revoked, if it was.
	 *
	 * @return array<string, mixed> The empty tally.
	 *
	 * @spec openspec/changes/embedded-analytics/tasks.md#task-29
	 */
	private static function emptyTally(int $now, ?string $revokedAt): array {
		return [
			'byDate'       => self::emptyDays(now: $now),
			'origins'      => [],
			'viewports'    => ['small' => 0, 'medium' => 0, 'large' => 0, 'unknown' => 0],
			'browsers'     => [],
			'interactions' => ['filterApplied' => 0, 'drillDown' => 0, 'export' => 0],
			'statuses'     => [],
			'pageViews'    => 0,
			'rateLimited'  => 0,
			'afterRevoke'  => 0,
			'last'         => null,
			'revokedAt'    => $revokedAt,
		];
	}//end emptyTally()

	/**
	 * One zero per day of the report window, oldest first.
	 *
	 * @param int $now The current time (Unix seconds).
	 *
	 * @return array<string, int> The days (Y-m-d) with a zero count.
	 *
	 * @spec openspec/changes/embedded-analytics/tasks.md#task-29
	 */
	private static function emptyDays(int $now): array {
		$byDate = [];
		for ($day = (self::REPORT_DAYS - 1); $day >= 0; $day--) {
			$byDate[gmdate('Y-m-d', $now - ($day * 86400))] = 0;
		}

		return $byDate;
	}//end emptyDays()

	/**
	 * Count one usage event inside the report window.
	 *
	 * @param array<string, mixed> $tally The counters so far.
	 * @param array<string, mixed> $event The stored usage event.
	 *
	 * @return array<string, mixed> The counters with this event added.
	 *
	 * @spec openspec/changes/embedded-analytics/tasks.md#task-29
	 */
	private static function tallyEvent(array $tally, array $event): array {
		$type  = (string)($event['eventType'] ?? '');
		$tally = self::tallyTime(tally: $tally, timestamp: (string)($event['timestamp'] ?? ''));
		$tally = self::tallyStatus(tally: $tally, event: $event);
		if (isset($tally['interactions'][$type]) === true) {
			$tally['interactions'][$type]++;
			return $tally;
		}

		if ($type !== 'pageView') {
			return $tally;
		}

		return self::tallyPageView(tally: $tally, event: $event);
	}//end tallyEvent()

	/**
	 * Track the latest event time and the uses after revocation.
	 *
	 * @param array<string, mixed> $tally     The counters so far.
	 * @param string               $timestamp The event's timestamp.
	 *
	 * @return array<string, mixed> The counters with this event's time added.
	 *
	 * @spec openspec/changes/embedded-analytics/tasks.md#task-29
	 */
	private static function tallyTime(array $tally, string $timestamp): array {
		$tally['last'] = max((string)($tally['last'] ?? ''), $timestamp);
		if ($tally['revokedAt'] !== null && $timestamp > $tally['revokedAt']) {
			$tally['afterRevoke']++;
		}

		return $tally;
	}//end tallyTime()

	/**
	 * Count the event's response status, and whether it was rate limited.
	 *
	 * @param array<string, mixed> $tally The counters so far.
	 * @param array<string, mixed> $event The stored usage event.
	 *
	 * @return array<string, mixed> The counters with this status added.
	 *
	 * @spec openspec/changes/embedded-analytics/tasks.md#task-29
	 */
	private static function tallyStatus(array $tally, array $event): array {
		$status = (string)(int)($event['responseStatusCode'] ?? 0);
		$tally['statuses'][$status] = (($tally['statuses'][$status] ?? 0) + 1);
		if ($status === '429' || ($event['eventType'] ?? '') === 'rateLimited') {
			$tally['rateLimited']++;
		}

		return $tally;
	}//end tallyStatus()

	/**
	 * Count one page view: its day, host origin, viewport and browser.
	 *
	 * @param array<string, mixed> $tally The counters so far.
	 * @param array<string, mixed> $event The stored pageView event.
	 *
	 * @return array<string, mixed> The counters with this page view added.
	 *
	 * @spec openspec/changes/embedded-analytics/tasks.md#task-29
	 */
	private static function tallyPageView(array $tally, array $event): array {
		$date     = substr((string)($event['timestamp'] ?? ''), 0, 10);
		$origin   = (string)($event['hostOrigin'] ?? 'unknown');
		$browser  = (string)($event['userAgent'] ?? 'Other');
		$viewport = self::viewportOf(tally: $tally, event: $event);
		$tally['pageViews']++;
		if (isset($tally['byDate'][$date]) === true) {
			$tally['byDate'][$date]++;
		}

		$tally['origins'][$origin]   = (($tally['origins'][$origin] ?? 0) + 1);
		$tally['browsers'][$browser] = (($tally['browsers'][$browser] ?? 0) + 1);
		$tally['viewports'][$viewport]++;
		return $tally;
	}//end tallyPageView()

	/**
	 * The page view's viewport size, 'unknown' when it is not one the report counts.
	 *
	 * @param array<string, mixed> $tally The counters so far.
	 * @param array<string, mixed> $event The stored pageView event.
	 *
	 * @return string The viewport key.
	 *
	 * @spec openspec/changes/embedded-analytics/tasks.md#task-29
	 */
	private static function viewportOf(array $tally, array $event): string {
		$viewport = (string)($event['viewportSize'] ?? 'unknown');
		if (isset($tally['viewports'][$viewport]) === false) {
			return 'unknown';
		}

		return $viewport;
	}//end viewportOf()

	/**
	 * Counts as a chart series: [{label, count}].
	 *
	 * @param array<string|int, int> $counts Label => count.
	 *
	 * @return list<array{label: string, count: int}>
	 */
	private static function series(array $counts): array {
		$series = [];
		foreach ($counts as $label => $count) {
			$series[] = ['label' => (string)$label, 'count' => $count];
		}

		return $series;
	}//end series()
}//end class

<?php

/**
 * DemoSeedContent
 *
 * The organisation-wide content of a demo seed: the app catalogue, the
 * announcements and the allowed sites. Entries are matched by name or UUID
 * and brought to the seeded values, so a re-run adds nothing.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 * @spec      openspec/specs/demo-data-showcases/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Support\WidgetTexts;
use OCA\LaunchPad\Support\AnnouncementTexts;
use DateTime;
use DateTimeZone;
use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Db\Announcement;
use OCA\LaunchPad\Db\AnnouncementMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use OCP\IURLGenerator;

/**
 * Seed the app catalogue, announcements and allowed sites.
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 * @SuppressWarnings(PHPMD.StaticAccess) AnnouncementTexts and WidgetTexts are stateless helpers of pure functions over the text value shape.
 */
class DemoSeedContent {
	/**
	 * How many days a seeded announcement shows when its entry names no `showForDays`.
	 *
	 * @var int
	 */
	public const SHOW_FOR_DAYS = 90;

	/**
	 * Constructor.
	 *
	 * @param CatalogueService         $catalogue     The app catalogue.
	 * @param AnnouncementMapper       $announcements Announcements and banners.
	 * @param IAppConfig               $appConfig     The allowed-site lists.
	 * @param ProfileFieldService|null $profileFields Stores the seed colleagues' start dates.
	 * @param IURLGenerator|null       $urlGenerator  Makes a tile's path on this instance a full web address.
	 */
	public function __construct(
		private readonly CatalogueService $catalogue,
		private readonly AnnouncementMapper $announcements,
		private readonly IAppConfig $appConfig,
		private readonly ?ProfileFieldService $profileFields = null,
		private readonly ?IURLGenerator $urlGenerator = null,
	) {
	}//end __construct()

	/**
	 * Give the seed's new colleagues a start date (REQ-PPL-014): the field the
	 * administrator marked as the start date, or a new self-filled date field
	 * marked so when there is none. Dates are days from today, so the demo's
	 * "New colleagues" stays current whenever it is loaded.
	 *
	 * @param array<string, mixed> $entry `{field: {key, label}, offsets: {uid: days}}`.
	 * @param string               $today Today, `YYYY-MM-DD`.
	 *
	 * @return array<string, string> The start date written per person.
	 *
	 * @spec openspec/changes/archive/2026-11-25-people-new-colleagues/specs/people-widget/spec.md#requirement-the-people-widget-can-list-new-colleagues-req-ppl-014
	 */
	public function seedStartDates(array $entry, string $today): array {
		$offsets = (array)($entry['offsets'] ?? []);
		if ($this->profileFields === null || $offsets === []) {
			return [];
		}

		$key = $this->startDateKey(field: (array)($entry['field'] ?? []));
		$base = strtotime(datetime: $today.' 12:00:00 UTC');
		$written = [];
		foreach ($offsets as $userId => $days) {
			$date = gmdate(format: 'Y-m-d', timestamp: $base + ((int)$days * 86400));
			$this->profileFields->saveOwnValues(userId: (string)$userId, values: [$key => $date]);
			$written[(string)$userId] = $date;
		}

		return $written;
	}//end seedStartDates()

	/**
	 * The key of the start-date field, adding the seed's field when none is marked.
	 *
	 * @param array<string, mixed> $field `{key, label}` of the seed's field.
	 *
	 * @return string The key.
	 *
	 * @spec openspec/changes/archive/2026-11-25-people-new-colleagues/specs/people-widget/spec.md#requirement-the-people-widget-can-list-new-colleagues-req-ppl-014
	 */
	private function startDateKey(array $field): string {
		$definitions = $this->profileFields->getDefinitions();
		foreach ($definitions as $definition) {
			if (($definition['startDate'] ?? false) === true) {
				return (string)$definition['key'];
			}
		}

		$key = (string)($field['key'] ?? 'start_date');
		$definitions[] = [
			'key' => $key,
			'label' => (string)($field['label'] ?? 'Start date'),
			'type' => 'date',
			'source' => 'self',
			'searchable' => false,
			'shownInWidget' => false,
			'startDate' => true,
		];
		$this->profileFields->saveDefinitions(raw: $definitions);

		return $key;
	}//end startDateKey()

	/**
	 * Add the seeded hosts to each JSON host list in app config, keeping
	 * the hosts an administrator added.
	 *
	 * @param array<string, mixed> $values Config key to list of hosts.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-launchpad-demo-seed/specs/demo-data-showcases/spec.md
	 */
	public function mergeAppConfig(array $values): void {
		foreach ($values as $key => $hosts) {
			$current = json_decode(
				json: $this->appConfig->getValueString(Application::APP_ID, (string)$key, '[]'),
				associative: true
			);
			if (is_array($current) === false) {
				$current = [];
			}

			$merged = array_values(
				array: array_unique(array: [...array_map(callback: 'strval', array: $current), ...array_map(callback: 'strval', array: (array)$hosts)])
			);
			$this->appConfig->setValueString(Application::APP_ID, (string)$key, (string)json_encode(value: $merged));
		}
	}//end mergeAppConfig()

	/**
	 * The web path of a file under launchpad's `img/` on this instance.
	 *
	 * @param string $file The file name, such as `nextcloud-white.svg`.
	 *
	 * @return string The path.
	 *
	 * @spec openspec/changes/archive/2026-12-05-demo-seed-brand-tiles/specs/demo-data-showcases/spec.md
	 */
	public function imagePath(string $file): string {
		if ($this->urlGenerator === null) {
			return '/apps/launchpad/img/' . $file;
		}

		return $this->urlGenerator->imagePath(appName: 'launchpad', file: $file);
	}//end imagePath()

	/**
	 * Add or update one catalogue entry per seeded tile, matched by name, or
	 * by the app or address it opens (so a seed loaded in another language
	 * renames its entries instead of adding a second set).
	 *
	 * @param array<string, array<string, mixed>> $tiles The seed's tile catalogue.
	 *
	 * @return array{created: int, updated: int} What this run changed.
	 *
	 * @spec openspec/changes/archive/2026-11-25-launchpad-demo-seed/specs/demo-data-showcases/spec.md
	 */
	public function seedCatalogue(array $tiles): array {
		$byName = [];
		$byLink = [];
		foreach ($this->catalogue->listAll() as $app) {
			$byName[(string)$app->getName()] = (string)$app->getUuid();
			$byLink[(string)$app->getLinkType() . ':' . (string)$app->getLinkValue()] ??= (string)$app->getUuid();
		}

		$counts   = ['created' => 0, 'updated' => 0];
		$position = 0;
		foreach ($tiles as $tile) {
			// A brand tile opens the vendor's site, not an app of the organisation.
			if (isset($tile['brand']) === true) {
				continue;
			}

			$input = $this->catalogueInput(tile: $tile, position: $position++);
			$uuid  = ($byName[$input['name']] ?? $byLink[$input['linkType'] . ':' . $input['linkValue']] ?? null);
			if ($uuid !== null) {
				$this->catalogue->update(uuid: $uuid, input: $input);
				$counts['updated']++;
				continue;
			}

			$this->catalogue->create(input: $input);
			$counts['created']++;
		}

		return $counts;
	}//end seedCatalogue()

	/**
	 * The catalogue input of a seeded tile: a Nextcloud app link when the
	 * tile names an app, its web address otherwise.
	 *
	 * @param array<string, mixed> $tile     The tile.
	 * @param integer              $position Its sort order.
	 *
	 * @return array<string, mixed> The catalogue input.
	 */
	private function catalogueInput(array $tile, int $position): array {
		$appId    = (string)($tile['appId'] ?? '');
		$linkType = 'url';
		$link     = (string)($tile['url'] ?? '');
		if ($appId !== '') {
			$linkType = 'app';
			$link     = $appId;
		}

		// The catalogue stores full web addresses; a seed path such as /openproject/ is on this instance.
		if ($linkType === 'url' && str_starts_with(haystack: $link, needle: '/') === true && $this->urlGenerator !== null) {
			$link = $this->urlGenerator->getAbsoluteURL(url: $link);
		}

		return [
			'name'         => (string)$tile['name'],
			'description'  => (string)($tile['description'] ?? ''),
			'icon'         => 'icon-category-office',
			'iconType'     => 'class',
			'linkType'     => $linkType,
			'linkValue'    => $link,
			'targetGroups' => [],
			'sortOrder'    => $position,
		];
	}//end catalogueInput()

	/**
	 * Add or update the seeded announcements, matched by UUID.
	 *
	 * @param array<int, array<string, mixed>> $entries   The seed announcements, as written.
	 * @param DemoSeedLanguages|null           $languages The languages of the run: title and text are written in
	 *                                                    each, the first is primary (REQ-ATL-005); null for the
	 *                                                    entries as they are, in English.
	 * @param array<string, string>            $display   The strings of the language single texts are written in:
	 *                                                    the category column takes that language, and its names
	 *                                                    per language are written beside it.
	 *
	 * @return integer The number of announcements written.
	 *
	 * @spec openspec/changes/archive/2026-11-25-launchpad-demo-seed/specs/demo-data-showcases/spec.md
	 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-the-demo-seed-writes-announcement-texts-per-language-req-atl-005
	 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-the-category-reads-in-the-readers-language-req-atl-007
	 */
	public function seedAnnouncements(array $entries, ?DemoSeedLanguages $languages=null, array $display=[]): int {
		$now      = new DateTime();
		$language = AnnouncementTexts::FALLBACK_LANGUAGE;
		if ($languages !== null) {
			$language = $languages->languages()[0];
			$entries  = array_map(
				static function (array $entry) use ($languages, $display): array {
					foreach (AnnouncementTexts::FIELDS as $field) {
						if (isset($entry[$field]) === true) {
							$entry[$field] = $languages->text(value: $entry[$field]);
						}
					}

					$category = $entry['category'] ?? null;
					if (is_string(value: $category) === true) {
						$entry['categoryNames'] = $languages->text(value: $category);
						if (isset($display[$category]) === true) {
							$entry['category'] = $display[$category];
						}
					}

					return $entry;
				},
				$entries
			);
		}

		foreach ($entries as $entry) {
			try {
				$announcement = $this->announcements->findByUuid(uuid: (string)$entry['uuid']);
				$this->announcements->update(entity: $this->applyAnnouncement(announcement: $announcement, entry: $entry, language: $language));
			} catch (DoesNotExistException) {
				$announcement = $this->applyAnnouncement(announcement: new Announcement(), entry: $entry, language: $language);
				// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
				$announcement->setCreatedAt($now);
				$this->announcements->insert(entity: $announcement);
			}
		}

		return count($entries);
	}//end seedAnnouncements()

	/**
	 * Write a seeded announcement's fields, published from now (or `publishedDaysAgo` days back) and shown until
	 * `showForDays` days from now (REQ-ANN-001: an announcement has an end time, so the form can save it).
	 *
	 * @param Announcement         $announcement The announcement.
	 * @param array<string, mixed> $entry        The seed announcement.
	 * @param string               $language     The primary language.
	 *
	 * @return Announcement The announcement.
	 */
	private function applyAnnouncement(Announcement $announcement, array $entry, string $language): Announcement {
		$now = new DateTime();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$announcement->setUuid((string)$entry['uuid']);
		$announcement->setKind((string)($entry['kind'] ?? Announcement::KIND_NEWS));
		$maps = [];
		foreach (AnnouncementTexts::FIELDS as $field) {
			$value = $entry[$field] ?? '';
			if (is_array($value) === false) {
				$value = [$language => (string)$value];
			}

			$maps[$field] = WidgetTexts::normaliseMap(map: $value);
		}

		AnnouncementTexts::write(announcement: $announcement, maps: $maps, primary: WidgetTexts::baseLanguage(code: $language));
		if ($announcement->getBody() === null) {
			$announcement->setBody('');
		}

		$announcement->setCategory((string)($entry['category'] ?? ''));
		AnnouncementTexts::writeCategoryNames(announcement: $announcement, names: (array)($entry['categoryNames'] ?? []));
		$announcement->setLevel((string)($entry['level'] ?? 'info'));
		$announcement->setDismissible((int)($entry['dismissible'] ?? 1));
		$announcement->setTargetGroups((string)json_encode(value: array_values(array: (array)($entry['targetGroups'] ?? []))));
		$announcement->setStatus(Announcement::STATUS_PUBLISHED);
		$announcement->setPublishAt($this->publishedAt(entry: $entry));
		$announcement->setExpiresAt($this->showUntil(entry: $entry));
		$announcement->setRequiresConfirmation((int)($entry['requiresConfirmation'] ?? 0));
		$announcement->setConfirmBefore($this->confirmBefore(entry: $entry));
		$announcement->setAllowComments(0);
		$announcement->setAuthorId((string)($entry['author'] ?? 'admin'));
		$announcement->setUpdatedAt($now);
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		return $announcement;
	}//end applyAnnouncement()

	/**
	 * The date a seeded announcement asks to be confirmed before: `confirmBeforeDays` whole days from now, or none
	 * without a positive offset or without `requiresConfirmation` (REQ-ANN-007: the deadline lies after publication).
	 *
	 * @param array<string, mixed> $entry The seed announcement.
	 *
	 * @return DateTime|null The deadline.
	 *
	 * @spec openspec/changes/archive/2026-12-05-demo-seed-today-announcement-card/specs/announcements/spec.md
	 */
	private function confirmBefore(array $entry): ?DateTime {
		$days = (int)($entry['confirmBeforeDays'] ?? 0);
		if ((int)($entry['requiresConfirmation'] ?? 0) !== 1 || $days <= 0) {
			return null;
		}

		$moment = new DateTime();
		$moment->modify(modifier: '+'.$days.' days');
		return $moment;
	}//end confirmBefore()

	/**
	 * When a seeded announcement was published: now, or `publishedDaysAgo` whole days back, so a compact news list
	 * reads "vandaag", "vrijdag", ... as the boards draw it (REQ-ANN-010). A past day may carry `publishedAtTime`
	 * ("17:20", in `timezone`, else the server's zone), so a label with the time ("gisteren 17:20") reads as the
	 * board; today keeps now, because a later time today would not be published yet.
	 *
	 * @param array<string, mixed> $entry The seed announcement.
	 *
	 * @return DateTime The publication moment.
	 *
	 * @spec openspec/changes/archive/2026-12-04-announcement-meta-author-and-time/specs/announcements/spec.md
	 */
	private function publishedAt(array $entry): DateTime {
		$moment = new DateTime();
		$days   = max(0, (int)($entry['publishedDaysAgo'] ?? 0));
		if ($days === 0) {
			return $moment;
		}

		$time  = (string)($entry['publishedAtTime'] ?? '');
		$parts = [];
		if (preg_match(pattern: '/^([01]\d|2[0-3]):([0-5]\d)$/', subject: $time, matches: $parts) === 1) {
			$zone   = $this->zone(name: (string)($entry['timezone'] ?? ''));
			$moment = new DateTime(datetime: 'now', timezone: $zone);
			$moment->setTime(hour: (int)$parts[1], minute: (int)$parts[2]);
		}

		$moment->modify(modifier: '-'.$days.' days');
		// The table stores the wall time without its zone, so hand it over in the server's zone.
		$moment->setTimezone(timezone: new DateTimeZone(timezone: date_default_timezone_get()));
		return $moment;
	}//end publishedAt()

	/**
	 * The named time zone, or the server's own for an empty or unknown name.
	 *
	 * @param string $name An IANA zone name such as Europe/Amsterdam.
	 *
	 * @return DateTimeZone The zone.
	 */
	private function zone(string $name): DateTimeZone {
		if ($name !== '' && in_array(needle: $name, haystack: DateTimeZone::listIdentifiers(), strict: true) === true) {
			return new DateTimeZone(timezone: $name);
		}

		return new DateTimeZone(timezone: date_default_timezone_get());
	}//end zone()

	/**
	 * Until when a seeded announcement shows: `showForDays` whole days from now, by default
	 * SHOW_FOR_DAYS, so every seeded announcement has the end time the form requires (REQ-ANN-001).
	 *
	 * @param array<string, mixed> $entry The seed announcement.
	 *
	 * @return DateTime The end time.
	 *
	 * @spec openspec/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
	 */
	private function showUntil(array $entry): DateTime {
		$days = max(1, (int)($entry['showForDays'] ?? self::SHOW_FOR_DAYS));

		return (new DateTime())->modify(modifier: '+'.$days.' days');
	}//end showUntil()
}//end class

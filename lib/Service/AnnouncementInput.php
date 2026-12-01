<?php

/**
 * AnnouncementInput
 *
 * Checks an author's fields and copies them onto an announcement
 * (engagement-announcements, REQ-ANN-001, REQ-ANN-005). Pure: it reads and
 * writes nothing but the announcement it is given.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use DateTime;
use Exception;
use InvalidArgumentException;
use OCA\LaunchPad\Db\Announcement;
use OCA\LaunchPad\Support\AnnouncementTexts;
use OCA\LaunchPad\Support\WidgetTexts;

/**
 * The fields an author may set, checked.
 *
 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
 */
class AnnouncementInput {

	/**
	 * The longest category name.
	 */
	public const MAX_CATEGORY = 64;

	/**
	 * Copy the accepted fields of the input onto the announcement.
	 *
	 * Only the fields present are written; a news item loses any level, and a
	 * notice without one gets `info`.
	 *
	 * @param Announcement         $announcement The announcement.
	 * @param array<string, mixed> $input        The fields.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a field is not valid.
	 *
	 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
	 */
	public function apply(Announcement $announcement, array $input): void {
		if (array_key_exists('kind', $input) === true) {
			if (in_array($input['kind'], [Announcement::KIND_NEWS, Announcement::KIND_NOTICE], true) === false) {
				throw new InvalidArgumentException('kind must be news or notice');
			}

			$announcement->setKind($input['kind']);
		}

		$this->applyTextFields(announcement: $announcement, input: $input);
		$this->applyNoticeFields(announcement: $announcement, input: $input);
		$this->applyTargetingFields(announcement: $announcement, input: $input);
		$this->applyConfirmationFields(announcement: $announcement, input: $input);
	}//end apply()

	/**
	 * Apply "Ask for read confirmation" and "Confirm before". Without the
	 * question the deadline is cleared; with it, a deadline must lie after
	 * the publish time, so readers get time to confirm (REQ-ANN-007).
	 *
	 * @param Announcement         $announcement The announcement to change.
	 * @param array<string, mixed> $input        The fields to apply.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the deadline is not a date or not after the publish time.
	 *
	 * @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-an-announcement-asks-for-a-read-confirmation-req-ann-007
	 */
	private function applyConfirmationFields(Announcement $announcement, array $input): void {
		if (array_key_exists('requiresConfirmation', $input) === true) {
			$announcement->setRequiresConfirmation((int) ($input['requiresConfirmation'] === true));
		}

		if (array_key_exists('confirmBefore', $input) === true) {
			$announcement->setConfirmBefore($this->date(value: $input['confirmBefore'], field: 'confirmBefore'));
		}

		$announcement->settleConfirmation();
	}//end applyConfirmationFields()

	/**
	 * The title, text and category. Title and text are a plain string, the
	 * primary language's value, or a language map; `language` names the
	 * primary language, and changing it keeps every language's value
	 * (REQ-ATL-002, REQ-ATL-003).
	 *
	 * @param Announcement         $announcement The announcement.
	 * @param array<string, mixed> $input        The fields.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the title is missing or too long, or the category is too long.
	 */
	private function applyTextFields(Announcement $announcement, array $input): void {
		$this->refuseStrayMaps(input: $input);
		$current = AnnouncementTexts::primary(announcement: $announcement);
		$primary = $current;
		if (array_key_exists('language', $input) === true) {
			$primary = WidgetTexts::baseLanguage(code: $input['language']);
			if ($primary === '' || preg_match('/^[a-z]{2,3}$/', $primary) !== 1) {
				throw new InvalidArgumentException('language must be a language code');
			}
		}

		// A text without a language map is the primary language's value; on a
		// new primary every stored language keeps its value (REQ-ATL-003).
		$maps = AnnouncementTexts::maps(announcement: $announcement);
		foreach (AnnouncementTexts::FIELDS as $field) {
			if (array_key_exists($field, $input) === true) {
				$maps[$field] = $this->textMap(value: $input[$field], field: $field, primary: $primary);
			}
		}

		foreach ($maps['title'] as $title) {
			if (mb_strlen(trim($title)) > 255) {
				throw new InvalidArgumentException('A title of 1 to 255 characters is required');
			}
		}

		if (trim($maps['title'][$primary] ?? '') === '') {
			throw new InvalidArgumentException('A title of 1 to 255 characters is required');
		}

		AnnouncementTexts::write(announcement: $announcement, maps: $maps, primary: $primary);
		$this->applyCategory(announcement: $announcement, input: $input);
	}//end applyTextFields()

	/**
	 * One text as a language map: a plain string is the primary language's
	 * value, a map is taken as sent.
	 *
	 * @param mixed  $value   The sent value.
	 * @param string $field   `title` or `body`.
	 * @param string $primary The primary language.
	 *
	 * @return array<string, string> The map, trimmed titles, without empty values.
	 *
	 * @throws InvalidArgumentException When the value is neither a string nor a language map.
	 */
	private function textMap(mixed $value, string $field, string $primary): array {
		if ($value === null) {
			return [];
		}

		if (is_array($value) === true && WidgetTexts::isMap(value: $value) === false) {
			throw new InvalidArgumentException($field . ' must be a text or a map from language code to text');
		}

		$map = $value;
		if (is_array($value) === false) {
			$map = [$primary => (string)$value];
		}

		if ($field === 'title') {
			$map = array_map(static fn (?string $text): string => trim((string)$text), $map);
		}

		return WidgetTexts::normaliseMap(map: $map);
	}//end textMap()

	/**
	 * Refuse a language map on any field but the title and the text (REQ-ATL-002).
	 *
	 * @param array<string, mixed> $input The fields.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException Naming the field.
	 */
	private function refuseStrayMaps(array $input): void {
		foreach ($input as $field => $value) {
			if (in_array($field, AnnouncementTexts::FIELDS, true) === false && WidgetTexts::isMap(value: $value) === true) {
				throw new InvalidArgumentException((string)$field . ' is not translatable: send one value');
			}
		}
	}//end refuseStrayMaps()

	/**
	 * The category: empty clears it.
	 *
	 * @param Announcement         $announcement The announcement.
	 * @param array<string, mixed> $input        The fields.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the category is too long.
	 */
	private function applyCategory(Announcement $announcement, array $input): void {
		if (array_key_exists('category', $input) === true) {
			$category = null;
			if ($input['category'] !== null && trim((string) $input['category']) !== '') {
				$category = $this->category(value: (string) $input['category']);
			}

			$announcement->setCategory($category);
		}
	}//end applyCategory()

	/**
	 * The notice-only fields: level and dismissible.
	 *
	 * @param Announcement         $announcement The announcement.
	 * @param array<string, mixed> $input        The fields.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the level is not info or warning.
	 */
	private function applyNoticeFields(Announcement $announcement, array $input): void {
		if (array_key_exists('level', $input) === true) {
			if ($input['level'] !== null && in_array($input['level'], ['info', 'warning'], true) === false) {
				throw new InvalidArgumentException('level must be info or warning');
			}

			$announcement->setLevel($input['level']);
		}

		if ($announcement->getKind() === Announcement::KIND_NOTICE && $announcement->getLevel() === null) {
			$announcement->setLevel('info');
		}

		if ($announcement->getKind() === Announcement::KIND_NEWS) {
			$announcement->setLevel(null);
		}

		if (array_key_exists('dismissible', $input) === true) {
			$announcement->setDismissible((int) ($input['dismissible'] === true));
		}

		if (array_key_exists('allowComments', $input) === true) {
			$announcement->setAllowComments((int) ($input['allowComments'] === true));
		}
	}//end applyNoticeFields()

	/**
	 * Target groups and the time window.
	 *
	 * @param Announcement         $announcement The announcement.
	 * @param array<string, mixed> $input        The fields.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the groups are not a list of names or a time is not a date.
	 */
	private function applyTargetingFields(Announcement $announcement, array $input): void {
		if (array_key_exists('targetGroups', $input) === true) {
			$groups = $input['targetGroups'];
			if (is_array($groups) === false || array_is_list($groups) === false || array_filter($groups, 'is_string') !== $groups) {
				throw new InvalidArgumentException('targetGroups must be a list of group ids');
			}

			$announcement->setTargetGroupList(array_values(array_filter(array_map('trim', $groups), static fn (string $group): bool => $group !== '')));
		}

		foreach (['publishAt' => 'setPublishAt', 'expiresAt' => 'setExpiresAt'] as $field => $setter) {
			if (array_key_exists($field, $input) === true) {
				$announcement->$setter($this->date(value: $input[$field], field: $field));
			}
		}
	}//end applyTargetingFields()

	/**
	 * An ISO 8601 date, or null.
	 *
	 * @param mixed  $value The value.
	 * @param string $field The field, for the message.
	 *
	 * @return DateTime|null
	 *
	 * @throws InvalidArgumentException When the value is not a date.
	 */
	private function date(mixed $value, string $field): ?DateTime {
		if ($value === null || $value === '') {
			return null;
		}

		if (is_string($value) === false) {
			throw new InvalidArgumentException($field . ' must be an ISO 8601 date');
		}

		try {
			return new DateTime($value);
		} catch (Exception) {
			throw new InvalidArgumentException($field . ' must be an ISO 8601 date');
		}
	}//end date()

	/**
	 * Refuse an announcement without an end time ("Show until"), or one that ends before it is published.
	 *
	 * @param Announcement $announcement The announcement.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the end time is missing or not after the publish time.
	 *
	 * @spec openspec/changes/archive/2026-11-24-announcement-show-until/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
	 */
	public function assertEndTime(Announcement $announcement): void {
		$expiresAt = $announcement->getExpiresAt();
		if ($expiresAt === null) {
			throw new InvalidArgumentException('expiresAt is required: an announcement needs a "Show until" end time');
		}

		$publishAt = $announcement->getPublishAt();
		if ($publishAt !== null && $expiresAt <= $publishAt) {
			throw new InvalidArgumentException('The end time must be after the publish time');
		}
	}//end assertEndTime()

	/**
	 * A category name, trimmed.
	 *
	 * @param string $value The name.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When it is empty or too long.
	 *
	 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-readers-follow-categories-req-ann-003
	 */
	public function category(string $value): string {
		$category = trim($value);
		if ($category === '' || mb_strlen($category) > self::MAX_CATEGORY) {
			throw new InvalidArgumentException('A category of 1 to ' . self::MAX_CATEGORY . ' characters is required');
		}

		return $category;
	}//end category()
}//end class

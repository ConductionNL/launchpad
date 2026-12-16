<?php

/**
 * DashboardCreateAction
 *
 * Validation of the create action a dashboard stores: the one thing its
 * start page lets the reader create, as a label and the page that creates it.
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
 * @spec openspec/changes/dashboard-create-action/specs/dashboard-create-action/spec.md#requirement-req-dca-001-a-dashboard-may-name-one-create-action
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use InvalidArgumentException;

/**
 * A dashboard's create action: `{label, href}`.
 *
 * The label is a text or a language map (`{"nl": "Nieuwe lead", "en": "New
 * lead"}`); the href is a path on this Nextcloud (`/index.php/apps/...`),
 * never another host, so the action cannot send a reader elsewhere.
 *
 * @spec openspec/changes/dashboard-create-action/specs/dashboard-create-action/spec.md#requirement-req-dca-001-a-dashboard-may-name-one-create-action
 */
class DashboardCreateAction {

	/**
	 * The longest label, per language.
	 */
	public const MAX_LABEL_LENGTH = 64;

	/**
	 * The longest href.
	 */
	public const MAX_HREF_LENGTH = 512;

	/**
	 * A language code: `nl`, `en`, `pt_BR`, `de-DE`.
	 */
	private const LANGUAGE_PATTERN = '/^[a-z]{2,3}([_-][A-Za-z0-9]{2,8})?$/';

	/**
	 * The action as given, normalised, or the refusal. Null and the empty
	 * array both mean "no create action".
	 *
	 * @param mixed $value The `createAction` of an update or a seed.
	 *
	 * @return array{label: string|array<string, string>, href: string}|null The action, or null for none.
	 *
	 * @throws InvalidArgumentException When the value is not a valid create action.
	 *
	 * @spec openspec/changes/dashboard-create-action/specs/dashboard-create-action/spec.md#requirement-req-dca-001-a-dashboard-may-name-one-create-action
	 */
	public static function validated(mixed $value): ?array {
		if ($value === null || $value === []) {
			return null;
		}

		if (is_array($value) === false) {
			throw new InvalidArgumentException(message: 'createAction must be an object with label and href, or null');
		}

		return [
			'label' => self::label(value: $value['label'] ?? null),
			'href'  => self::href(value: $value['href'] ?? null),
		];
	}//end validated()

	/**
	 * The label: a non-empty text, or a map of language code to non-empty text.
	 *
	 * @param mixed $value The label.
	 *
	 * @return string|array<string, string> The label.
	 *
	 * @throws InvalidArgumentException When the label is missing or malformed.
	 */
	private static function label(mixed $value): string|array {
		if (is_string($value) === true) {
			return self::text(value: $value);
		}

		if (is_array($value) === false || $value === [] || array_is_list($value) === true) {
			throw new InvalidArgumentException(message: 'createAction.label must be a text or a language map');
		}

		$map = [];
		foreach ($value as $language => $text) {
			if (preg_match(pattern: self::LANGUAGE_PATTERN, subject: (string)$language) !== 1 || is_string($text) === false) {
				throw new InvalidArgumentException(message: 'createAction.label must map language codes to texts');
			}

			$map[(string)$language] = self::text(value: $text);
		}

		return $map;
	}//end label()

	/**
	 * One label text, trimmed.
	 *
	 * @param string $value The text.
	 *
	 * @return string The text.
	 *
	 * @throws InvalidArgumentException When the text is empty or too long.
	 */
	private static function text(string $value): string {
		$text = trim($value);
		if ($text === '' || mb_strlen($text) > self::MAX_LABEL_LENGTH) {
			throw new InvalidArgumentException(message: 'createAction.label must be 1 to ' . self::MAX_LABEL_LENGTH . ' characters');
		}

		return $text;
	}//end text()

	/**
	 * The href: a path on this Nextcloud.
	 *
	 * @param mixed $value The href.
	 *
	 * @return string The href.
	 *
	 * @throws InvalidArgumentException When the href is not a local path.
	 */
	private static function href(mixed $value): string {
		if (is_string($value) === false) {
			throw new InvalidArgumentException(message: 'createAction.href must be a path on this Nextcloud');
		}

		$href = trim($value);
		$local = str_starts_with($href, '/') === true && str_starts_with($href, '//') === false && str_contains($href, '\\') === false;
		if ($local === false || strlen($href) > self::MAX_HREF_LENGTH || preg_match(pattern: '/[\x00-\x20]/', subject: $href) === 1) {
			throw new InvalidArgumentException(message: 'createAction.href must be a path on this Nextcloud');
		}

		return $href;
	}//end href()
}//end class

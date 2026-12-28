<?php

/**
 * ProfileFieldDefinitions
 *
 * Checks and normalises the custom profile field definitions an administrator
 * saves (REQ-PEX-001).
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
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use InvalidArgumentException;

/**
 * The rules a list of profile field definitions must meet.
 *
 * Split out of ProfileFieldService so that class stays within phpmd's method count.
 *
 * @spec openspec/specs/people-widget/spec.md
 */
class ProfileFieldDefinitions {

	private const TYPES = ['text', 'tags', 'date'];
	private const SOURCES = ['self', 'ldap'];
	private const VISIBILITIES = ['everyone', 'groups'];

	/**
	 * Check and normalise a list of definitions: at most
	 * ProfileFieldService::MAX_FIELDS, unique keys, one start date (the last
	 * one marked wins) and at most one department.
	 *
	 * @param array $raw Raw definitions.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws InvalidArgumentException When a definition is invalid.
	 *
	 * @spec openspec/changes/archive/2026-11-24-read-receipts-dialog/specs/dashboard-acknowledgements/spec.md#requirement-the-read-confirmations-dialog-req-ack-010
	 * @spec openspec/changes/archive/2026-11-25-people-new-colleagues/specs/people-widget/spec.md#requirement-a-profile-field-can-hold-a-start-date-req-pex-005
	 */
	public function validate(array $raw): array {
		if (count(value: $raw) > ProfileFieldService::MAX_FIELDS) {
			throw new InvalidArgumentException(message: 'At most ' . ProfileFieldService::MAX_FIELDS . ' profile fields');
		}

		$result = [];
		foreach (array_values(array: $raw) as $entry) {
			$result = self::withDefinition(definitions: $result, definition: $this->validateDefinition(entry: $entry));
		}

		self::requireOneDepartmentAtMost(definitions: $result);

		return $result;
	}//end validate()

	/**
	 * The checked definitions with one more at the end; its key must be new, and a start date unmarks the earlier one.
	 *
	 * @param array<int, array<string, mixed>> $definitions The definitions checked so far.
	 * @param array<string, mixed>             $definition  The next checked definition.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws InvalidArgumentException When the key is already taken.
	 */
	private static function withDefinition(array $definitions, array $definition): array {
		if (in_array(needle: $definition['key'], haystack: array_column(array: $definitions, column_key: 'key'), strict: true) === true) {
			throw new InvalidArgumentException(message: 'Duplicate field key: ' . $definition['key']);
		}

		if ($definition['startDate'] === true) {
			// REQ-PEX-005: marking another field as the start date unmarks the previous one.
			$definitions = array_map(callback: static fn (array $earlier): array => array_merge($earlier, ['startDate' => false]), array: $definitions);
		}

		$definitions[] = $definition;

		return $definitions;
	}//end withDefinition()

	/**
	 * At most one field is the department of read confirmations (REQ-ACK-010).
	 *
	 * @param array<int, array<string, mixed>> $definitions The checked definitions.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When two fields are marked as the department.
	 *
	 * @spec openspec/changes/archive/2026-11-24-read-receipts-dialog/specs/dashboard-acknowledgements/spec.md#requirement-the-read-confirmations-dialog-req-ack-010
	 */
	private static function requireOneDepartmentAtMost(array $definitions): void {
		$departments = array_filter(array: $definitions, callback: static fn (array $definition): bool => $definition['department'] === true);
		if (count(value: $departments) > 1) {
			throw new InvalidArgumentException(message: 'Only one profile field can be the department');
		}
	}//end requireOneDepartmentAtMost()

	/**
	 * Check and normalise one definition.
	 *
	 * @param mixed $entry Raw definition.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the definition is invalid.
	 */
	private function validateDefinition(mixed $entry): array {
		if (is_array(value: $entry) === false) {
			throw new InvalidArgumentException(message: 'A profile field must be an object');
		}

		$definition = $this->definitionFrom(entry: $entry, key: self::validKey(entry: $entry));

		return self::withCheckedLdapAttribute(definition: $definition);
	}//end validateDefinition()

	/**
	 * The definition's key, checked: lower case letters, digits or `_`,
	 * starting with a letter, at most 32 characters.
	 *
	 * @param array<string, mixed> $entry Raw definition.
	 *
	 * @return string The key.
	 *
	 * @throws InvalidArgumentException When the key is malformed.
	 */
	private static function validKey(array $entry): string {
		$key = (string)($entry['key'] ?? '');
		if (preg_match(pattern: '/^[a-z][a-z0-9_]{0,31}$/', subject: $key) !== 1) {
			throw new InvalidArgumentException(message: 'Field key must be lower case letters, digits or _: ' . $key);
		}

		return $key;
	}//end validKey()

	/**
	 * The definition's trimmed label, checked: 1 to 64 characters.
	 *
	 * @param array<string, mixed> $entry Raw definition.
	 * @param string               $key   The checked key (for the message).
	 *
	 * @return string The label.
	 *
	 * @throws InvalidArgumentException When the label is empty or too long.
	 */
	private static function validLabel(array $entry, string $key): string {
		$label = trim(string: (string)($entry['label'] ?? ''));
		if ($label === '' || mb_strlen(string: $label) > 64) {
			throw new InvalidArgumentException(message: 'Field label must be 1 to 64 characters: ' . $key);
		}

		return $label;
	}//end validLabel()

	/**
	 * The normalised definition: label, then type, source and visibility
	 * checked in that order; flags default to not searchable and shown.
	 *
	 * @param array<string, mixed> $entry Raw definition.
	 * @param string               $key   The checked key.
	 *
	 * @return array<string, mixed> The definition, LDAP attribute unchecked.
	 *
	 * @throws InvalidArgumentException When a field is invalid.
	 *
	 * @spec openspec/changes/archive/2026-11-24-read-receipts-dialog/specs/dashboard-acknowledgements/spec.md#requirement-the-read-confirmations-dialog-req-ack-010
	 * @spec openspec/changes/archive/2026-11-25-people-new-colleagues/specs/people-widget/spec.md#requirement-a-profile-field-can-hold-a-start-date-req-pex-005
	 */
	private function definitionFrom(array $entry, string $key): array {
		return [
			'key' => $key,
			'label' => self::validLabel(entry: $entry, key: $key),
			'type' => $this->oneOf(value: $entry['type'] ?? 'text', allowed: self::TYPES, name: 'type'),
			'source' => $this->oneOf(value: $entry['source'] ?? 'self', allowed: self::SOURCES, name: 'source'),
			'ldapAttribute' => trim(string: (string)($entry['ldapAttribute'] ?? '')),
			'searchable' => ($entry['searchable'] ?? false) === true,
			'shownInWidget' => ($entry['shownInWidget'] ?? true) === true,
			'visibility' => $this->oneOf(value: $entry['visibility'] ?? 'everyone', allowed: self::VISIBILITIES, name: 'visibility'),
			// REQ-ACK-010: the field read confirmations show as Department.
			'department' => ($entry['department'] ?? false) === true,
			// REQ-PEX-005: the date field that holds the start date ("in dienst sinds").
			'startDate' => ($entry['startDate'] ?? false) === true && ($entry['type'] ?? 'text') === 'date',
		];
	}//end definitionFrom()

	/**
	 * An LDAP field must name a valid LDAP attribute; any other field keeps
	 * none.
	 *
	 * @param array<string, mixed> $definition The normalised definition.
	 *
	 * @return array<string, mixed> The definition.
	 *
	 * @throws InvalidArgumentException When an LDAP field has no valid attribute.
	 */
	private static function withCheckedLdapAttribute(array $definition): array {
		if ($definition['source'] === 'ldap'
			&& preg_match(pattern: '/^[A-Za-z][A-Za-z0-9-]{0,63}$/', subject: $definition['ldapAttribute']) !== 1
		) {
			throw new InvalidArgumentException(message: 'An LDAP field needs an LDAP attribute name: ' . $definition['key']);
		}

		if ($definition['source'] !== 'ldap') {
			$definition['ldapAttribute'] = '';
		}

		return $definition;
	}//end withCheckedLdapAttribute()

	/**
	 * Check that a value is one of the allowed strings.
	 *
	 * @param mixed $value The value.
	 * @param string[] $allowed Allowed values.
	 * @param string $name Property name for the message.
	 *
	 * @return string The value.
	 *
	 * @throws InvalidArgumentException When it is not allowed.
	 */
	private function oneOf(mixed $value, array $allowed, string $name): string {
		if (is_string(value: $value) === false || in_array(needle: $value, haystack: $allowed, strict: true) === false) {
			throw new InvalidArgumentException(message: 'Field ' . $name . ' must be one of ' . implode(separator: ', ', array: $allowed));
		}

		return $value;
	}//end oneOf()
}//end class

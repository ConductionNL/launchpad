<?php

/**
 * MetadataFieldShape
 *
 * The shape rules of a dashboard metadata field definition: its key, label,
 * type and options. MetadataService asks it before it saves a definition.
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
 * @spec openspec/specs/dashboard-metadata-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Db\MetadataField;
use OCA\LaunchPad\Exception\InvalidMetadataFieldException;

/**
 * Shape validation of a metadata field definition.
 *
 * @spec openspec/specs/dashboard-metadata-fields/spec.md
 */
class MetadataFieldShape {

	/**
	 * Maximum field-key length (matches schema column).
	 *
	 * @var int
	 */
	private const MAX_KEY_LENGTH = 64;

	/**
	 * Maximum label length (matches schema column).
	 *
	 * @var int
	 */
	private const MAX_LABEL_LENGTH = 255;

	/**
	 * Validate the slug shape: lowercase alphanumeric + underscore,
	 * 1..MAX_KEY_LENGTH characters.
	 *
	 * @param string $key The candidate slug.
	 *
	 * @return void
	 *
	 * @throws InvalidMetadataFieldException When malformed.	 *
	 * @spec openspec/specs/dashboard-metadata-fields/spec.md
	 */
	public function assertKey(string $key): void {
		if ($key === '' || strlen(string: $key) > self::MAX_KEY_LENGTH) {
			throw new InvalidMetadataFieldException(
				message: 'Field key must be 1..' . self::MAX_KEY_LENGTH . ' characters'
			);
		}

		if (preg_match(pattern: '/^[a-z0-9_]+$/', subject: $key) !== 1) {
			throw new InvalidMetadataFieldException(
				message: 'Field key must be lowercase alphanumeric with underscores only'
			);
		}
	}//end assertKey()

	/**
	 * Validate label length.
	 *
	 * @param string $label The candidate label.
	 *
	 * @return void
	 *
	 * @throws InvalidMetadataFieldException When malformed.	 *
	 * @spec openspec/specs/dashboard-metadata-fields/spec.md
	 */
	public function assertLabel(string $label): void {
		if ($label === '' || strlen(string: $label) > self::MAX_LABEL_LENGTH) {
			throw new InvalidMetadataFieldException(
				message: 'Field label must be 1..' . self::MAX_LABEL_LENGTH . ' characters'
			);
		}
	}//end assertLabel()

	/**
	 * Validate that the type is in the supported enum.
	 *
	 * @param string $type The candidate type.
	 *
	 * @return void
	 *
	 * @throws InvalidMetadataFieldException When unsupported.	 *
	 * @spec openspec/specs/dashboard-metadata-fields/spec.md
	 */
	public function assertType(string $type): void {
		if (in_array(needle: $type, haystack: MetadataField::VALID_TYPES, strict: true) === false) {
			throw new InvalidMetadataFieldException(
				message: "Unsupported field type '" . $type . "'"
			);
		}
	}//end assertType()

	/**
	 * Validate that `options` matches the type: select types REQUIRE
	 * a non-empty string array; non-select types REQUIRE NULL.
	 *
	 * @param string $type The field type.
	 * @param array<int, mixed>|null $options The candidate options (validated entry-by-entry).
	 *
	 * @return void
	 *
	 * @throws InvalidMetadataFieldException When mismatched.	 *
	 * @spec openspec/specs/dashboard-metadata-fields/spec.md
	 */
	public function assertOptions(string $type, ?array $options): void {
		if ($this->isSelectType(type: $type) === true) {
			$this->assertSelectOptions(options: $options);
			return;
		}

		if ($options !== null && count($options) > 0) {
			throw new InvalidMetadataFieldException(
				message: "Type '" . $type . "' does not support options"
			);
		}
	}//end assertOptions()

	/**
	 * Whether a field type takes a list of options (select / multi-select).
	 *
	 * @param string $type The field type.
	 *
	 * @return bool True for the select types.
	 */
	private function isSelectType(string $type): bool {
		return ($type === MetadataField::TYPE_SELECT
			|| $type === MetadataField::TYPE_MULTI_SELECT);
	}//end isSelectType()

	/**
	 * Validate the `options` array of a select / multi-select field.
	 *
	 * The list MUST be present, non-empty, and hold only non-empty
	 * strings — an entry-by-entry runtime check because callers can hand
	 * in an arbitrarily shaped decoded JSON array.
	 *
	 * @param array<int, mixed>|null $options The candidate options.
	 *
	 * @return void
	 *
	 * @throws InvalidMetadataFieldException When missing, empty, or holding
	 *                                       a non-string / empty entry.
	 */
	private function assertSelectOptions(?array $options): void {
		if ($options === null || count($options) === 0) {
			throw new InvalidMetadataFieldException(
				message: 'Select type requires non-empty options array'
			);
		}

		$this->assertOptionEntries(options: $options);
	}//end assertSelectOptions()

	/**
	 * Validate that every option is a non-empty string.
	 *
	 * @param array<int, mixed> $options The candidate options.
	 *
	 * @return void
	 *
	 * @throws InvalidMetadataFieldException On a non-string or empty entry.
	 */
	private function assertOptionEntries(array $options): void {
		// Defensive runtime check: callers may pass non-string entries.
		foreach ($options as $option) {
			if (is_string($option) === false || $option === '') {
				throw new InvalidMetadataFieldException(
					message: 'Select options must be non-empty strings'
				);
			}
		}
	}//end assertOptionEntries()
}//end class

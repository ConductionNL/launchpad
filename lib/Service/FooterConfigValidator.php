<?php

/**
 * Validates the footer's structured config and colour settings.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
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

namespace OCA\LaunchPad\Service;

use InvalidArgumentException;

/**
 * Refuses a structured footer config or a colour that does not match the
 * schema. The allowed keys and layout modes stay on {@see FooterService}.
 *
 * @spec openspec/specs/footer-customization/spec.md
 */
class FooterConfigValidator {
	/**
	 * Validate a structured footer config against the schema (REQ-FTR-003).
	 * Throws on extra keys, malformed `links`, or an unknown `layoutMode`.
	 *
	 * @param array<string, mixed> $config The structured config.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException On schema mismatch.
	 *
	 * @spec openspec/specs/footer-customization/spec.md
	 */
	public function validateStructuredConfig(array $config): void {
		$this->assertKnownConfigKeys(config: $config);

		if (array_key_exists(key: 'layoutMode', array: $config) === true) {
			$this->assertLayoutMode(mode: $config['layoutMode']);
		}

		if (array_key_exists(key: 'links', array: $config) === true) {
			$this->assertFooterLinks(links: $config['links']);
		}
	}//end validateStructuredConfig()

	/**
	 * Validate that a value is a `#rgb` / `#rrggbb` hex colour string
	 * (REQ-FTR-009). Throws on anything else.
	 *
	 * @param mixed  $value     The value to validate.
	 * @param string $fieldName The field name for the error message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the value is not a hex string.
	 *
	 * @spec openspec/specs/footer-customization/spec.md
	 */
	public function assertHexColour(mixed $value, string $fieldName): void {
		if (is_string($value) === false
			|| preg_match(pattern: '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', subject: $value) !== 1
		) {
			throw new InvalidArgumentException(
				message: $fieldName . ' must be a hex color string (e.g. #1a1a1a)'
			);
		}
	}//end assertHexColour()

	/**
	 * Refuse a structured config that carries a key outside the schema; the
	 * refusal names the unknown key and every allowed one (REQ-FTR-003).
	 *
	 * @param array<string, mixed> $config The structured config.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException On an unknown key.
	 */
	private function assertKnownConfigKeys(array $config): void {
		foreach (array_keys(array: $config) as $key) {
			if (in_array(needle: $key, haystack: FooterService::STRUCTURED_CONFIG_KEYS, strict: true) === false) {
				throw new InvalidArgumentException(
					message: 'footerConfig contains unknown key: ' . (string)$key
						. '; allowed keys: ' . implode(separator: ', ', array: FooterService::STRUCTURED_CONFIG_KEYS)
				);
			}
		}
	}//end assertKnownConfigKeys()

	/**
	 * Refuse a layoutMode outside {@see FooterService::LAYOUT_MODES}.
	 *
	 * @param mixed $mode The layoutMode value.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException On an unknown layout mode.
	 */
	private function assertLayoutMode(mixed $mode): void {
		if (is_string($mode) === false
			|| in_array(needle: $mode, haystack: FooterService::LAYOUT_MODES, strict: true) === false
		) {
			throw new InvalidArgumentException(
				message: 'footerConfig.layoutMode must be one of: ' . implode(separator: ', ', array: FooterService::LAYOUT_MODES)
			);
		}
	}//end assertLayoutMode()

	/**
	 * Refuse a links value that is not a list of {label, url} string pairs.
	 *
	 * @param mixed $links The links value.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException On a malformed links value.
	 */
	private function assertFooterLinks(mixed $links): void {
		if (is_array($links) === false) {
			throw new InvalidArgumentException(
				message: 'footerConfig.links must be an array'
			);
		}

		foreach ($links as $entry) {
			if ($this->isFooterLink(entry: $entry) === false) {
				throw new InvalidArgumentException(
					message: 'footerConfig.links entries must be {label, url} string pairs'
				);
			}
		}
	}//end assertFooterLinks()

	/**
	 * Whether a links entry is a {label, url} string pair.
	 *
	 * @param mixed $entry One links entry.
	 *
	 * @return bool TRUE for a well-formed entry.
	 */
	private function isFooterLink(mixed $entry): bool {
		if (is_array($entry) === false) {
			return false;
		}

		return isset($entry['label']) === true
			&& isset($entry['url']) === true
			&& is_string($entry['label']) === true
			&& is_string($entry['url']) === true;
	}//end isFooterLink()
}//end class

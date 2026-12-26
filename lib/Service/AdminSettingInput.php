<?php

/**
 * AdminSettingInput
 *
 * Reads single entries of submitted admin settings.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

/**
 * Reads single entries of submitted admin settings, for AdminSettingsService.
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-update-admin-settings-req-aset-002
 */
final class AdminSettingInput {
	/**
	 * One admin-supplied extension as a bare lowercase token without leading
	 * dots, or null when it is not text or not a bare alphanumeric token.
	 *
	 * @param mixed $value The entry as submitted.
	 *
	 * @return string|null The token, or null to drop the entry.
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-update-admin-settings-req-aset-002
	 */
	public static function extensionToken(mixed $value): ?string {
		if (is_string($value) === false) {
			return null;
		}

		$token = strtolower(string: ltrim(string: trim(string: $value), characters: '.'));
		if (preg_match(pattern: '/^[a-z0-9]+$/', subject: $token) !== 1) {
			return null;
		}

		return $token;
	}//end extensionToken()

	/**
	 * A refused value as a refusal message shows it.
	 *
	 * @param mixed $value The refused value.
	 *
	 * @return string The value as text, or '(not text)' when it is not scalar.
	 *
	 * @spec openspec/specs/communities-widget/spec.md#requirement-administrators-pin-official-communities-req-comm-003
	 */
	public static function shownValue(mixed $value): string {
		if (is_scalar($value) === true) {
			return (string) $value;
		}

		return '(not text)';
	}//end shownValue()
}//end class

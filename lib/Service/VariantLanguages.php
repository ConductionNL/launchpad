<?php

/**
 * VariantLanguages
 *
 * A dashboard's languages read from its translation rows: the primary and
 * every language it has, the primary first.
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
 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-primary-language-is-the-primary-variant-req-wtl-002
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

/**
 * Reads the primary and available languages from a dashboard's translation rows.
 *
 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-primary-language-is-the-primary-variant-req-wtl-002
 */
final class VariantLanguages {
	/**
	 * The languages of these translation rows: each code once, lower case,
	 * the primary row's first; rows without a code are skipped.
	 *
	 * @param array $variants The dashboard's translation rows.
	 *
	 * @return array{primaryLanguage: string, availableLanguages: list<string>}
	 *
	 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-the-primary-language-is-the-primary-variant-req-wtl-002
	 */
	public static function fromRows(array $variants): array {
		$primary   = '';
		$available = [];
		foreach ($variants as $variant) {
			$code = strtolower((string)$variant->getLanguageCode());
			if ($code === '' || in_array($code, $available, true) === true) {
				continue;
			}

			// The primary row's code goes first, every other code last.
			$isPrimary = (int)$variant->getIsPrimary() === 1;
			$available = array_merge(array_fill(0, (int)$isPrimary, $code), $available, array_fill(0, (int)($isPrimary === false), $code));
			$primary   = [$primary, $code][(int)$isPrimary];
		}

		return ['primaryLanguage' => $primary, 'availableLanguages' => $available];
	}//end fromRows()
}//end class

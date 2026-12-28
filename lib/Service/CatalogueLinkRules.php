<?php

/**
 * CatalogueLinkRules
 *
 * Checks the address of an app catalogue entry: a Nextcloud app or a web
 * address of the right shape, refused with a message the admin can act
 * on. Split from CatalogueService.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use InvalidArgumentException;

/**
 * The checked link type and address of a catalogue entry.
 *
 * @spec openspec/changes/archive/2026-11-19-launcher-app-catalogue/tasks.md#task-3
 */
class CatalogueLinkRules {
	/**
	 * What a link value must look like, per link type.
	 */
	private const LINK_PATTERNS = [
		'url' => '#^https?://[^\s/$.?\#].[^\s]*$#i',
		'app' => '/^[a-z0-9_-]+$/i',
	];


	/**
	 * Why a link value is refused, per link type.
	 */
	private const LINK_REFUSALS = [
		'url' => 'Give a web address that starts with http:// or https://.',
		'app' => 'Give the id of a Nextcloud app.',
	];



	/**
	 * The entry's link type and value.
	 *
	 * @param array<string, mixed> $input The fields.
	 *
	 * @return array{0: string, 1: string} The type (`app` or `url`) and the value.
	 *
	 * @throws InvalidArgumentException When the type or the value is invalid.
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-app-catalogue/tasks.md#task-3
	 */
	public function valid(array $input): array {
		$linkType  = (string)($input['linkType'] ?? 'url');
		$linkValue = trim(string: (string)($input['linkValue'] ?? ''));
		$refusal   = $this->linkRefusal(linkType: $linkType, linkValue: $linkValue);
		if ($refusal !== null) {
			throw new InvalidArgumentException(message: $refusal);
		}

		return [$linkType, $linkValue];
	}//end valid()


	/**
	 * Why a link is refused, or null when it is valid.
	 *
	 * @param string $linkType  `app` or `url`.
	 * @param string $linkValue The app id or the web address.
	 *
	 * @return string|null
	 */
	private function linkRefusal(string $linkType, string $linkValue): ?string {
		if (isset(self::LINK_PATTERNS[$linkType]) === false) {
			return 'The address is a Nextcloud app or a web address.';
		}

		if (preg_match(pattern: self::LINK_PATTERNS[$linkType], subject: $linkValue) !== 1) {
			return self::LINK_REFUSALS[$linkType];
		}

		return null;
	}//end linkRefusal()

}//end class

<?php

/**
 * The audience of one mandatory-read announcement version, before it is written to the register.
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/acknowledgements-report-template/proposal.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

/**
 * Who must confirm one version of an announcement, and by when.
 *
 * @spec openspec/changes/acknowledgements-report-template/proposal.md
 */
class AcknowledgementRequestDraft {

	/**
	 * Constructor.
	 *
	 * @param string            $announcementKey The announcement identity.
	 * @param int               $contentVersion  The version of the announcement's text.
	 * @param array<int,string> $audience        The user ids who must confirm it.
	 * @param string|null       $deadline        The deadline, or null for none.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly string $announcementKey,
		public readonly int $contentVersion,
		public readonly array $audience,
		public readonly ?string $deadline,
	) {
	}//end __construct()
}//end class

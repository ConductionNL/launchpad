<?php
/**
 * ProfileAudience
 *
 * Who a projected profile is for, and whether it may show birthdates.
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

/**
 * The viewer of a people profile and the widget's birthday setting.
 *
 * @spec openspec/specs/people-widget/spec.md
 */
final class ProfileAudience {

	/**
	 * Constructor.
	 *
	 * @param bool        $showBirthdays When false, the birthdate is left out unconditionally (REQ-PPL-005).
	 * @param string|null $viewerId      Who the profile is for; null for no particular viewer.
	 */
	public function __construct(
		public readonly bool $showBirthdays,
		public readonly ?string $viewerId,
	) {
	}//end __construct()
}//end class

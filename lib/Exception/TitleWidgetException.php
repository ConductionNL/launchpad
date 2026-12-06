<?php

/**
 * TitleWidgetException
 *
 * A change the dashboard's title widget does not allow: a second one on the
 * same dashboard, or removing it (dashboard-title-widget REQ-TTL-002,
 * REQ-TTL-003). The controllers answer it with 409.
 *
 * @category Exception
 * @package  OCA\LaunchPad\Exception
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-title-widget-cannot-be-removed-duplicated-or-hidden-req-ttl-003
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Exception;

/**
 * A refused change to the title widget.
 *
 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-title-widget-cannot-be-removed-duplicated-or-hidden-req-ttl-003
 */
class TitleWidgetException extends \RuntimeException {
	/**
	 * The message for removing the title widget.
	 *
	 * @var string
	 */
	public const NOT_REMOVABLE = 'The title belongs to the dashboard. You can move and resize it, not remove or duplicate it.';

	/**
	 * The message for a second title widget.
	 *
	 * @var string
	 */
	public const ALREADY_PLACED = 'This dashboard already has its title.';
}//end class

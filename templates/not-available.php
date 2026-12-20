<?php
/**
 * Not-available page (REQ-DASH-041).
 *
 * What a portal-only user sees when they open Launchpad by its address:
 * one line saying the app is not available to them, no workspace, no
 * create button and no tour.
 *
 * @category Template
 * @package  OCA\LaunchPad
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @var array $_
 */
?>
<div id="launchpad-not-available" class="launchpad-not-available" role="status">
	<h2><?php p($l->t('Launchpad is not available for your account.')); ?></h2>
</div>

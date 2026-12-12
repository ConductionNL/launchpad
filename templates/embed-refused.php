<?php
/**
 * Refused embed page (embedded-analytics scenario 6.8).
 *
 * What the iframe shows when the render route refuses the token: one line
 * saying so, and the refusal's code and message for
 * `src/embed-refused.js`, which answers the SDK's init handshake with them.
 * Nothing of the subject is on this page.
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
 * @var array{error: string, message: string} $_
 */

\OCP\Util::addScript('launchpad', 'launchpad-embed-refused');
?>
<div id="launchpad-embed-refused" class="launchpad-embed-refused" role="alert"
	data-error="<?php p($_['error']); ?>" data-message="<?php p($_['message']); ?>">
	<?php p($l->t('This content cannot be shown on this website.')); ?>
</div>

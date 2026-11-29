<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<!--
	MoreMenuFooter: the foot of the More menu, under both columns (board LpMeer,
	REQ-SHELL-017): "Powered by" with the sendent and Conduction logos, each a
	link that opens in a new tab with `rel="noopener noreferrer"`.
-->

<template>
	<footer class="lp-more-menu-footer" data-testid="more-menu-footer">
		<span class="lp-more-menu-footer__caption">
			{{ t('launchpad', 'Powered by') }}
		</span>
		<a
			class="lp-more-menu-footer__link"
			href="https://sendent.com"
			target="_blank"
			rel="noopener noreferrer"
			aria-label="sendent">
			<img :src="sendentLogo" alt="sendent" class="lp-more-menu-footer__image lp-more-menu-footer__image--sendent">
		</a>
		<span class="lp-more-menu-footer__divider" aria-hidden="true" />
		<a
			class="lp-more-menu-footer__link"
			href="https://conduction.nl"
			target="_blank"
			rel="noopener noreferrer"
			aria-label="Conduction">
			<img
				:src="conductionLogo"
				alt="Conduction"
				class="lp-more-menu-footer__image">
		</a>
	</footer>
</template>

<script>
import { t } from '@nextcloud/l10n'
// Bundled as data URIs (asset/inline), not fetched from the app's img/
// folder: a URL built at runtime depends on where the instance serves the
// app from (apps/ or a custom apps directory such as apps-extra/), and a
// wrong one showed as a broken Conduction logo in the unfolded menu
// (Ruben's review item 26). An inline image always loads, in every state.
import conductionLogo from '../../../img/conduction-wordmark-gold.svg'
import sendentLogo from '../../../img/sendent-logo.png'

export default {
	name: 'MoreMenuFooter',

	computed: {
		/**
		 * @return {string} The sendent logo, as a data URI.
		 * @spec openspec/changes/archive/2026-11-28-more-menu-favourites/tasks.md#task-5
		 */
		sendentLogo() {
			return sendentLogo
		},

		/**
		 * @return {string} The Conduction logo: the gold wordmark board LpMeer
		 *   draws, readable on light and dark themes alike, as a data URI.
		 * @spec openspec/changes/archive/2026-11-28-more-menu-favourites/tasks.md#task-5
		 */
		conductionLogo() {
			return conductionLogo
		},
	},

	methods: {
		t,
	},
}
</script>

<style scoped>
/* Board LpMeer: "Powered by" in plain 12px muted text, the two logos 15
   and 13px high with a thin rule between them. */
.lp-more-menu-footer {
	display: flex;
	align-items: center;
	justify-content: center;
	gap: 14px;
	padding: 10px 10px 12px;
	border-top: 1px solid var(--color-border, #e0e0e0);
}

.lp-more-menu-footer__caption {
	font-size: 12px;
	font-weight: 400;
	color: var(--color-text-maxcontrast, #757575);
}

.lp-more-menu-footer__divider {
	width: 1px;
	height: 14px;
	background: var(--color-border, #e4e6ea);
}

.lp-more-menu-footer__link {
	display: inline-flex;
	align-items: center;
	padding: 2px 4px;
	border-radius: 4px;
	transition: background-color 0.15s ease;
}

.lp-more-menu-footer__link:hover,
.lp-more-menu-footer__link:focus-visible {
	background: var(--color-background-hover, #f5f5f5);
}

.lp-more-menu-footer__image {
	height: 13px;
	width: auto;
	object-fit: contain;
}

.lp-more-menu-footer__image--sendent {
	height: 15px;
}

@media (prefers-reduced-motion: reduce) {
	.lp-more-menu-footer__link {
		transition-duration: 0.01ms;
	}
}
</style>

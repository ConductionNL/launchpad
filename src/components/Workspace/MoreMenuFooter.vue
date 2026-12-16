<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<!--
	MoreMenuFooter: the foot of the More menu, under both columns (board LpMore,
	REQ-SHELL-017): "Powered by" with the sendent and Conduction logos, each a
	link that opens in a new tab with `rel="noopener noreferrer"`.
-->

<template>
	<footer class="lp-more-menu-footer" data-testid="more-menu-footer">
		<span class="lp-more-menu-footer__caption">
			{{ t('launchpad', 'Powered by') }}
		</span>
		<template v-for="(brand, index) in brands" :key="brand.id">
			<span
				v-if="index > 0"
				class="lp-more-menu-footer__divider"
				aria-hidden="true" />
			<a
				class="lp-more-menu-footer__link"
				:href="brand.href"
				target="_blank"
				rel="noopener noreferrer"
				:aria-label="brand.name">
				<template v-if="brand.mark">
					<img
						:src="brand.mark.light"
						alt=""
						aria-hidden="true"
						class="lp-more-menu-footer__image lp-more-menu-footer__image--on-light lp-more-menu-footer__mark"
						:data-testid="`more-menu-footer-mark-${brand.id}`" />
					<img
						:src="brand.mark.dark"
						alt=""
						aria-hidden="true"
						class="lp-more-menu-footer__image lp-more-menu-footer__image--on-dark lp-more-menu-footer__mark" />
				</template>
				<img
					:src="brand.light"
					:alt="brand.name"
					class="lp-more-menu-footer__image lp-more-menu-footer__image--on-light"
					:class="`lp-more-menu-footer__image--${brand.id}`" />
				<img
					:src="brand.dark"
					alt=""
					aria-hidden="true"
					class="lp-more-menu-footer__image lp-more-menu-footer__image--on-dark"
					:class="`lp-more-menu-footer__image--${brand.id}`" />
			</a>
		</template>
	</footer>
</template>

<script>
import { t } from '@nextcloud/l10n'
// Bundled as data URIs (asset/inline), not fetched from the app's img/
// folder: a URL built at runtime depends on where the instance serves the
// app from (apps/ or a custom apps directory such as apps-extra/). The files
// are the brands' own (REUSE.toml): sendent's primary logo from its press
// kit, Conduction's hex avatar and wordmark from identity.conduction.nl/downloads.
import conductionAvatar from '../../../img/conduction-avatar.svg'
import conductionAvatarWhite from '../../../img/conduction-logo-white.svg'
import conductionWordmarkWhite from '../../../img/conduction-wordmark-white.svg'
import conductionWordmark from '../../../img/conduction-wordmark.svg'
import sendentLogoWhite from '../../../img/sendent-logo-white.svg'
import sendentLogo from '../../../img/sendent-logo.png'

/**
 * The Powered by logos: the full-colour file for a light theme and the white
 * one for a dark theme, which the stylesheet picks between. Conduction's logo
 * is its hex mark beside its wordmark.
 */
const BRANDS = Object.freeze([
	{
		id: 'sendent',
		name: 'sendent',
		href: 'https://sendent.com',
		light: sendentLogo,
		dark: sendentLogoWhite,
	},
	{
		id: 'conduction',
		name: 'Conduction',
		href: 'https://conduction.nl',
		light: conductionWordmark,
		dark: conductionWordmarkWhite,
		mark: { light: conductionAvatar, dark: conductionAvatarWhite },
	},
])

export default {
	name: 'MoreMenuFooter',

	computed: {
		/**
		 * @return {Array<{id: string, name: string, href: string, light: string, dark: string, mark?: {light: string, dark: string}}>} The logos, as data URIs.
		 * @spec openspec/specs/runtime-shell/spec.md#requirement-the-more-menu-ends-in-the-powered-by-footer-req-shell-017
		 */
		brands() {
			return BRANDS
		},
	},

	methods: {
		t,
	},
}
</script>

<style scoped>
/* Board LpMore: "Powered by" in plain 12px muted text, the two logos 15
   and 13px high with a thin rule between them. Each logo keeps at least
   its own height free around it (sendent's press kit: clear space equal to
   the height of the S). */
.lp-more-menu-footer {
	display: flex;
	align-items: center;
	justify-content: center;
	gap: 12px;
	padding: 14px 10px;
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

/* The hex stands as high as the sendent logo, the wordmark beside it. */
.lp-more-menu-footer__mark {
	height: 15px;
	margin-inline-end: 5px;
}

.lp-more-menu-footer__image--on-dark {
	display: none;
}

@media (prefers-reduced-motion: reduce) {
	.lp-more-menu-footer__link {
		transition-duration: 0.01ms;
	}
}
</style>

<style>
/* Unscoped, since Nextcloud marks the active theme on the body: dark and
   dark high contrast directly, the system default through the colour scheme. */
body[data-theme-dark] .lp-more-menu-footer__image--on-light,
body[data-theme-dark-highcontrast] .lp-more-menu-footer__image--on-light {
	display: none;
}

body[data-theme-dark] .lp-more-menu-footer__image--on-dark,
body[data-theme-dark-highcontrast] .lp-more-menu-footer__image--on-dark {
	display: inline;
}

@media (prefers-color-scheme: dark) {
	body[data-theme-default] .lp-more-menu-footer__image--on-light {
		display: none;
	}

	body[data-theme-default] .lp-more-menu-footer__image--on-dark {
		display: inline;
	}
}
</style>

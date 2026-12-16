<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<!-- Board LpMobile: a card in the brand colour, the phone glyph in a
	     white square beside the title and line, Not now and Install at the
	     end. The first-paint shell draws the same box (templates/index.php
	     .lp-fp__ib), so nothing moves when the page takes over. -->
	<section
		v-if="shown"
		class="launchpad-install-banner"
		role="region"
		:aria-label="t('launchpad', 'Put Launchpad on your home screen')"
		data-testid="install-banner">
		<div class="launchpad-install-banner__row">
			<span class="launchpad-install-banner__glyph" aria-hidden="true">
				<CellphoneArrowDown :size="22" />
			</span>
			<span class="launchpad-install-banner__text">
				<strong class="launchpad-install-banner__title">{{
					t('launchpad', 'Put Launchpad on your home screen')
				}}</strong>
				<span>{{
					t(
						'launchpad',
						'Then your workplace opens with one tap, like an app',
					)
				}}</span>
			</span>
		</div>
		<p
			v-if="showSteps"
			class="launchpad-install-banner__steps"
			role="status"
			data-testid="install-banner-steps">
			{{
				t(
					'launchpad',
					'In your browser, choose Share and then Add to Home Screen.',
				)
			}}
		</p>
		<div class="launchpad-install-banner__actions">
			<button
				type="button"
				class="launchpad-install-banner__button"
				data-testid="install-banner-not-now"
				@click="notNow">
				{{ t('launchpad', 'Not now') }}
			</button>
			<button
				type="button"
				class="launchpad-install-banner__button launchpad-install-banner__button--install"
				data-testid="install-banner-install"
				@click="install">
				{{ t('launchpad', 'Install') }}
			</button>
		</div>
	</section>
</template>

<script>
import { t } from '@nextcloud/l10n'
import CellphoneArrowDown from 'vue-material-design-icons/CellphoneArrowDown.vue'
import { FLAG_PROP } from '../../constants/propDefinitions.js'
import {
	clearPrompt,
	installPrompt,
	isStandalone,
	readNotNowAt,
	shouldShowInstallBanner,
	writeNotNowAt,
} from '../../utils/installPrompt.js'

/**
 * The browser storage, or null where reading it throws.
 *
 * @return {Storage|null}
 */
function browserStorage() {
	try {
		return window.localStorage
	} catch {
		return null
	}
}

/**
 * InstallBanner: on a phone, offers to put LaunchPad on the home screen
 * (board LpMobile). Install opens the browser's prompt, or shows the steps
 * where the browser has none; Not now hides it on this device for 30 days.
 *
 * @spec openspec/changes/archive/2026-11-24-phone-install-banner/specs/platform-baseline/spec.md#requirement-a-phone-offers-to-put-launchpad-on-the-home-screen-req-plb-009
 */
export default {
	name: 'InstallBanner',

	components: {
		CellphoneArrowDown,
	},

	props: {
		/** Whether this is the kiosk view: no banner there. */
		kiosk: FLAG_PROP,
		/** Whether this is a public page: no banner there. */
		isPublic: FLAG_PROP,
	},

	data() {
		return {
			width: window.innerWidth,
			standalone: isStandalone(window),
			notNowAt: readNotNowAt(browserStorage()),
			showSteps: false,
		}
	},

	computed: {
		/**
		 * Whether the banner shows now.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-11-24-phone-install-banner/specs/platform-baseline/spec.md#requirement-a-phone-offers-to-put-launchpad-on-the-home-screen-req-plb-009
		 */
		shown() {
			return shouldShowInstallBanner({
				width: this.width,
				standalone: this.standalone,
				kiosk: this.kiosk,
				isPublic: this.isPublic,
				notNowAt: this.notNowAt,
				now: Date.now(),
			})
		},
	},

	/**
	 * Follow the width and a finished install.
	 *
	 * @return {void}
	 * @spec openspec/changes/archive/2026-11-24-phone-install-banner/specs/platform-baseline/spec.md#requirement-a-phone-offers-to-put-launchpad-on-the-home-screen-req-plb-009
	 */
	mounted() {
		window.addEventListener('resize', this.onResize)
		window.addEventListener('appinstalled', this.onInstalled)
	},

	/**
	 * Stop following them.
	 *
	 * @return {void}
	 * @spec openspec/changes/archive/2026-11-24-phone-install-banner/specs/platform-baseline/spec.md#requirement-a-phone-offers-to-put-launchpad-on-the-home-screen-req-plb-009
	 */
	beforeUnmount() {
		window.removeEventListener('resize', this.onResize)
		window.removeEventListener('appinstalled', this.onInstalled)
	},

	methods: {
		t,

		/**
		 * Follow the viewport width.
		 *
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-24-phone-install-banner/specs/platform-baseline/spec.md#requirement-a-phone-offers-to-put-launchpad-on-the-home-screen-req-plb-009
		 */
		onResize() {
			this.width = window.innerWidth
		},

		/**
		 * The page was installed: the banner goes.
		 *
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-24-phone-install-banner/specs/platform-baseline/spec.md#requirement-a-phone-offers-to-put-launchpad-on-the-home-screen-req-plb-009
		 */
		onInstalled() {
			this.standalone = true
		},

		/**
		 * Open the browser's install prompt, or show the steps where the
		 * browser offers none.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-24-phone-install-banner/specs/platform-baseline/spec.md#requirement-a-phone-offers-to-put-launchpad-on-the-home-screen-req-plb-009
		 */
		async install() {
			const prompt = installPrompt()
			if (!prompt || typeof prompt.prompt !== 'function') {
				this.showSteps = true
				return
			}
			clearPrompt()
			try {
				await prompt.prompt()
				const choice = prompt.userChoice ? await prompt.userChoice : null
				if (choice && choice.outcome === 'accepted') {
					this.standalone = true
				}
			} catch {
				this.showSteps = true
			}
		},

		/**
		 * Hide the banner on this device for 30 days.
		 *
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-24-phone-install-banner/specs/platform-baseline/spec.md#requirement-a-phone-offers-to-put-launchpad-on-the-home-screen-req-plb-009
		 */
		notNow() {
			const now = Date.now()
			writeNotNowAt(browserStorage(), now)
			this.notNowAt = now
		},
	},
}
</script>

<style scoped>
/* Board LpMobile. Heights match the shell's .lp-fp__ib box. */
.launchpad-install-banner {
	display: flex;
	flex-direction: column;
	gap: 10px;
	margin: 4px 0 14px;
	padding: 14px 16px;
	/* LpMobile: the deep brand colour and the card corners of the set
	   (square in zuiddrecht), as the edit bar takes them. */
	border-radius: var(--cn-board-card-radius, 12px);
	background: var(
		--sc-primary-deep,
		var(--nldesign-color-primary-hover, var(--color-primary-element))
	);
	color: var(--color-primary-element-text);
	font-size: 14px;
	line-height: 19.6px;
}

.launchpad-install-banner__row {
	display: flex;
	align-items: flex-start;
	gap: 12px;
}

.launchpad-install-banner__glyph {
	display: flex;
	flex: none;
	align-items: center;
	justify-content: center;
	width: 40px;
	height: 40px;
	border-radius: 10px;
	background: var(--color-main-background);
	color: var(--color-primary-element);
}

.launchpad-install-banner__text {
	display: flex;
	flex: 1;
	flex-direction: column;
	gap: 2px;
	min-width: 0;
}

.launchpad-install-banner__title {
	font-size: 16px;
	line-height: 20px;
}

.launchpad-install-banner__steps {
	margin: 0;
}

.launchpad-install-banner__actions {
	display: flex;
	gap: 8px;
	justify-content: flex-end;
}

.launchpad-install-banner__button {
	height: 38px;
	min-height: 38px;
	margin: 0;
	padding: 0 14px;
	border: 1px solid currentColor;
	border-radius: 8px;
	background: transparent;
	color: inherit;
	font-size: 14px;
	font-weight: 600;
	cursor: pointer;
}

/* Not "--primary": the house style paints every button whose class holds
   "primary" white with !important, which made Install white on white. */
.launchpad-install-banner__button--install {
	padding: 0 16px;
	border-color: var(--color-main-background);
	background: var(--color-main-background);
	color: var(--color-primary-element);
}

.launchpad-install-banner__button:focus-visible {
	outline: 2px solid var(--color-main-background);
	outline-offset: 2px;
}
</style>

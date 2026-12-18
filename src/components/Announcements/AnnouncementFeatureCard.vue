<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<article
		class="announcement-feature"
		:class="{ 'announcement-feature--small': small }"
		data-test="announcement-feature">
		<div class="announcement-feature__head">
			<span
				v-if="announcement.category"
				class="announcement-feature__chip announcement-feature__chip--category"
				>{{ categoryName }}</span
			>
			<span
				v-if="announcement.requiresConfirmation && !small"
				class="announcement-feature__chip announcement-feature__chip--required"
				data-test="announcement-feature-required">
				<Lock :size="13" />{{ t('launchpad', 'Required') }}
			</span>
			<span
				v-if="meta"
				class="announcement-feature__meta"
				data-test="announcement-feature-meta"
				>{{ meta }}</span
			>
		</div>
		<h3 class="announcement-feature__title">
			{{ announcement.title }}
		</h3>
		<p v-if="announcement.body" class="announcement-feature__body">
			{{ announcement.body }}
		</p>
		<!-- REQ-ANN-007: the check and the x both confirm; the x also hides it. -->
		<footer class="announcement-feature__foot" data-test="announcement-read-row">
			<NcButton
				:variant="confirmed ? 'secondary' : 'primary'"
				:disabled="preview"
				data-test="announcement-confirm-read"
				@click="$emit('confirm', announcement.uuid, 'check')">
				<template #icon>
					<Check :size="16" />
				</template>
				{{
					confirmed || small
						? t('launchpad', 'Read')
						: t('launchpad', 'I have read this')
				}}
			</NcButton>
			<NcButton
				variant="secondary"
				:disabled="preview"
				:aria-label="t('launchpad', 'Read, do not show again')"
				:title="t('launchpad', 'Read, do not show again')"
				data-test="announcement-close"
				@click="$emit('confirm', announcement.uuid, 'x')">
				<template #icon>
					<Close :size="18" />
				</template>
			</NcButton>
			<span
				v-if="note"
				class="announcement-feature__note"
				data-test="announcement-feature-note"
				>{{ note }}</span
			>
			<span class="announcement-feature__spacer" />
			<NcButton
				variant="tertiary"
				:disabled="preview"
				data-test="announcement-open"
				@click="$emit('open', announcement.uuid)">
				<template v-if="!small" #icon>
					<OpenInNew :size="16" />
				</template>
				{{
					small
						? t('launchpad', 'Open')
						: t('launchpad', 'Open announcement')
				}}
			</NcButton>
			<NcButton
				v-if="manageUrl"
				variant="tertiary"
				:href="manageUrl"
				data-test="announcement-manage">
				<template #icon>
					<Cog :size="16" />
				</template>
				{{ t('launchpad', 'Manage') }}
			</NcButton>
		</footer>
	</article>
</template>

<script>
import { t } from '@nextcloud/l10n'
import { NcButton } from '@nextcloud/vue'
import Check from 'vue-material-design-icons/Check.vue'
import Close from 'vue-material-design-icons/Close.vue'
import Cog from 'vue-material-design-icons/Cog.vue'
import Lock from 'vue-material-design-icons/Lock.vue'
import OpenInNew from 'vue-material-design-icons/OpenInNew.vue'
import { confirmBeforeLabel } from './AnnouncementCard.vue'
import { categoryLabel } from '../../utils/announcementCategory.js'
import { readerDateLocale } from '../../utils/readerDateLocale.js'

/**
 * The foot row's line: the deadline, then (for a manager) how many of the
 * readers confirmed, then that the check and the x both count as read,
 * joined by " · ". The last part only when the announcement asks for a
 * confirmation (a deadline or a count is shown).
 *
 * @param {string} deadline "Confirm before 9 October", or ''.
 * @param {{confirmed: number, audience: number}|null} receipt The counts, null for a reader.
 * @param {boolean} asksConfirmation Whether the announcement asks for a read confirmation.
 * @return {string}
 * @spec openspec/specs/announcements/spec.md
 */
export function featureNote(deadline, receipt, asksConfirmation = false) {
	const parts = [deadline]
	const confirmed = Number(receipt?.confirmed)
	const audience = Number(receipt?.audience)
	if (Number.isInteger(confirmed) && Number.isInteger(audience) && audience > 0) {
		parts.push(
			t('launchpad', '{confirmed} of {audience} colleagues confirmed', {
				confirmed,
				audience,
			}),
		)
	}
	if (asksConfirmation) {
		parts.push(t('launchpad', 'check and x both count as read'))
	}
	return parts.filter(Boolean).join(' · ')
}

/**
 * AnnouncementFeatureCard — one announcement as board LpIntranet draws it
 * (REQ-ANN-014): the category and Required chips with the author and time,
 * a 20px title, the full text, and a foot row under a rule with "I have read
 * this", the x, the deadline and (for a manager) the confirmed count, Open
 * announcement and (for a manager) Manage.
 *
 * @spec openspec/specs/announcements/spec.md
 */
export default {
	name: 'AnnouncementFeatureCard',

	components: { Check, Close, Cog, Lock, NcButton, OpenInNew },

	props: {
		/** The announcement, as the announcements API returns it. */
		announcement: { type: Object, required: true },

		/** The publication day as the widget labels it ("today 08:30"). */
		dayLabel: { type: String, default: '' },

		/** Whether the reader confirmed it (REQ-ANN-007). */
		confirmed: { type: Boolean, default: false },

		/** `{confirmed, audience}` for a manager, null for a reader. */
		receipt: { type: Object, default: null },

		/** For a manager: the Announcements tab on this announcement; '' for a reader. */
		manageUrl: { type: String, default: '' },

		/** A miniature: the buttons are inert. */
		preview: { type: Boolean, default: false },

		/**
		 * The small card of board LpToday (REQ-ANN-016): no Required chip, a
		 * 17px title, "Read" and "Open", tighter rhythm, so it fits a
		 * three-row card with its read row.
		 */
		small: { type: Boolean, default: false },
	},

	emits: ['confirm', 'open'],

	computed: {
		/**
		 * @return {string} The category's name in the reader's language.
		 *
		 * @spec openspec/specs/announcements/spec.md
		 */
		categoryName() {
			return categoryLabel(this.announcement)
		},

		/**
		 * @return {string} "Team informatie · today 08:30".
		 *
		 * @spec openspec/specs/announcements/spec.md
		 */
		meta() {
			return [this.announcement.authorName, this.dayLabel]
				.filter(Boolean)
				.join(' · ')
		},

		/**
		 * @return {string} The deadline and, for a manager, the confirmed count.
		 *
		 * @spec openspec/specs/announcements/spec.md
		 */
		note() {
			const deadline = this.announcement.requiresConfirmation
				? confirmBeforeLabel(
						this.announcement.confirmBefore,
						readerDateLocale(),
					)
				: ''
			return featureNote(
				deadline,
				this.receipt,
				Boolean(this.announcement.requiresConfirmation) && !this.small,
			)
		},
	},

	methods: {
		t,
	},
}
</script>

<style scoped>
.announcement-feature {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.announcement-feature__head {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px;
}

.announcement-feature__chip {
	display: inline-flex;
	align-items: center;
	gap: 4px;
	padding: 2px 10px;
	border-radius: 12px;
	font-size: 13px;
	font-weight: 600;
	line-height: 1.2;
}

.announcement-feature__chip--category {
	background: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
}

.announcement-feature__chip--required {
	background: var(--color-background-dark);
	color: var(--color-main-text);
}

.announcement-feature__meta,
.announcement-feature__note {
	font-size: 13px;
	line-height: 1.2;
	color: var(--color-text-maxcontrast);
}

.announcement-feature__title {
	margin: 0;
	font-size: 20px;
	font-weight: 700;
	line-height: 1.2;
}

.announcement-feature__body {
	margin: 0;
	font-size: 15px;
	line-height: 1.55;
	white-space: pre-line;
}

.announcement-feature__foot {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 10px 16px;
	padding-top: 12px;
	border-top: 1px solid var(--color-border);
}

.announcement-feature__spacer {
	flex: 1;
}

/* LpToday's small card: 17px title, 14px text, 8px rhythm. */
.announcement-feature--small {
	gap: 8px;
}

.announcement-feature--small .announcement-feature__title {
	font-size: 17px;
	line-height: 1.25;
}

.announcement-feature--small .announcement-feature__body {
	font-size: 14px;
	line-height: 1.45;
}

.announcement-feature--small .announcement-feature__foot {
	gap: 8px 12px;
	padding-top: 8px;
}
</style>

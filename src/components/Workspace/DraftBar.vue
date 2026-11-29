<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
  -
  - DraftBar: the bar under the header while a person who may change the
  - dashboard works in a draft (board LpConcept). Four situations: a
  - publisher (View published version, Schedule, Publish now), someone who
  - may not publish (no buttons, names who can), a scheduled draft (Change
  - schedule, Publish now) and edit mode (Save and publish).
-->
<template>
	<div
		v-if="shown"
		class="launchpad-draft-bar"
		:class="{
			'launchpad-draft-bar--scheduled': situation === 'scheduled',
			'launchpad-draft-bar--edit': situation === 'edit',
		}"
		role="status"
		:data-situation="situation"
		data-testid="draft-bar">
		<ClockOutline v-if="situation === 'scheduled'" :size="20" class="launchpad-draft-bar__icon" />
		<Pencil v-else :size="20" class="launchpad-draft-bar__icon" />
		<p class="launchpad-draft-bar__text" data-testid="draft-bar-text">
			<strong>{{ lead }}</strong>
			{{ detail }}
		</p>
		<div v-if="situation !== 'edit' || canPublish" class="launchpad-draft-bar__actions">
			<template v-if="situation === 'edit'">
				<NcButton
					variant="primary"
					:disabled="busy"
					data-testid="draft-bar-save-publish"
					@click="$emit('saveAndPublish')">
					<template #icon>
						<Check :size="20" />
					</template>
					{{ t('launchpad', 'Save and publish') }}
				</NcButton>
			</template>
			<template v-else>
				<button
					v-if="canView && published !== null && situation !== 'scheduled'"
					type="button"
					class="launchpad-draft-bar__link"
					data-testid="draft-bar-view-published"
					@click="$emit('viewPublished', published.versionNumber)">
					{{ t('launchpad', 'View published version') }}
				</button>
				<template v-if="canPublish">
					<NcButton
						variant="secondary"
						:disabled="busy"
						data-testid="draft-bar-schedule"
						@click="$emit('schedule')">
						{{ situation === 'scheduled' ? t('launchpad', 'Change schedule') : t('launchpad', 'Schedule') }}
					</NcButton>
					<NcButton
						variant="primary"
						:disabled="busy"
						data-testid="draft-bar-publish"
						@click="$emit('publish')">
						<template v-if="situation !== 'scheduled'" #icon>
							<Check :size="20" />
						</template>
						{{ t('launchpad', 'Publish now') }}
					</NcButton>
				</template>
			</template>
		</div>
	</div>
</template>

<script>
import { NcButton } from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'
import Check from 'vue-material-design-icons/Check.vue'
import ClockOutline from 'vue-material-design-icons/ClockOutline.vue'
import Pencil from 'vue-material-design-icons/Pencil.vue'
import { FLAG_PROP, NULLABLE_OBJECT_PROP } from '../../constants/propDefinitions.js'
import { publicationState, versionDay, versionMoment } from '../../utils/publication.js'

/**
 * DraftBar: tells a person who may change the dashboard that they work in a
 * draft colleagues do not see yet, and offers to publish it.
 *
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-draft-bar-says-what-colleagues-see-req-pub-007
 */
export default {
	name: 'DraftBar',

	components: { Check, ClockOutline, NcButton, Pencil },

	props: {
		dashboard: NULLABLE_OBJECT_PROP,
		/** Whether the page is in edit mode: the bar sits under the edit bar. */
		inEditMode: FLAG_PROP,
		/** Whether a publish or save is under way. */
		busy: FLAG_PROP,
		/** Whether the page can show an older version (View published version). */
		canView: FLAG_PROP,
	},

	emits: ['publish', 'schedule', 'viewPublished', 'saveAndPublish'],

	computed: {
		/**
		 * @return {object} The dashboard's publication fields.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-draft-bar-says-what-colleagues-see-req-pub-007
		 */
		state() {
			return publicationState(this.dashboard)
		},

		/**
		 * @return {object|null} The published version.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-draft-bar-says-what-colleagues-see-req-pub-007
		 */
		published() {
			return this.state.published
		},

		/**
		 * @return {boolean} Whether this person may publish.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-draft-bar-says-what-colleagues-see-req-pub-007
		 */
		canPublish() {
			return this.state.canPublish
		},

		/**
		 * The bar shows while there is a draft; in edit mode also when saving
		 * would make one, which a dashboard without readers never does.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-draft-bar-says-what-colleagues-see-req-pub-007
		 */
		shown() {
			if (this.state.legacy) {
				return false
			}
			if (this.state.hasDraft) {
				return true
			}
			return this.inEditMode && this.state.hasReaders
		},

		/**
		 * @return {'edit'|'scheduled'|'publisher'|'editor'} Which of the four situations.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-draft-bar-says-what-colleagues-see-req-pub-007
		 */
		situation() {
			if (this.inEditMode) {
				return 'edit'
			}
			if (this.state.scheduled !== null) {
				return 'scheduled'
			}
			return this.canPublish ? 'publisher' : 'editor'
		},

		/**
		 * @return {string} The published version's day, or empty when none is published.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-draft-bar-says-what-colleagues-see-req-pub-007
		 */
		publishedDay() {
			return this.published ? versionDay(this.published.createdAt) : ''
		},

		/**
		 * @return {string} The bold first sentence.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-draft-bar-says-what-colleagues-see-req-pub-007
		 */
		lead() {
			if (this.situation === 'scheduled') {
				return t('launchpad', 'This draft goes live on {when}.', { when: versionMoment(this.state.scheduled.publishAt) })
			}
			if (this.situation === 'edit') {
				return t('launchpad', 'You are editing a draft.')
			}
			return t('launchpad', 'You are working in a draft.')
		},

		/**
		 * @return {string} What colleagues see, and in edit mode what Save does.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-draft-bar-says-what-colleagues-see-req-pub-007
		 */
		detail() {
			const day = this.publishedDay
			switch (this.situation) {
			case 'scheduled':
				return day
					? t('launchpad', 'Until then colleagues see the version of {when}.', { when: day })
					: t('launchpad', 'Until then colleagues do not see this dashboard.')
			case 'edit':
				return (day
					? t('launchpad', 'Colleagues still see the version of {when}.', { when: day })
					: t('launchpad', 'Colleagues do not see this dashboard until it is published.'))
					+ ' ' + t('launchpad', 'Save keeps your changes in the draft; publish afterwards, or both at once.')
			case 'editor':
				return (day
					? t('launchpad', 'Colleagues still see the version of {when}.', { when: day })
					: t('launchpad', 'Colleagues do not see this dashboard until it is published.'))
					+ ' ' + t('launchpad', 'Only {name} or an administrator can publish.', { name: this.ownerName })
			default:
				return day
					? t('launchpad', 'Colleagues still see the version of {when} until you publish.', { when: day })
					: t('launchpad', 'Colleagues do not see this dashboard until you publish.')
			}
		},

		/**
		 * @return {string} Who owns the dashboard, as a name when the server sends one.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-draft-bar-says-what-colleagues-see-req-pub-007
		 */
		ownerName() {
			return this.dashboard?.ownerDisplayName || this.dashboard?.userId
		},
	},

	methods: { t },
}
</script>

<style scoped>
.launchpad-draft-bar {
	display: flex;
	align-items: center;
	gap: 12px;
	padding: 10px 28px;
	border-bottom: 1px solid var(--color-warning);
	background: color-mix(in srgb, var(--color-warning) 12%, var(--color-main-background));
	color: var(--color-main-text);
	font-size: 14px;
}

.launchpad-draft-bar--scheduled {
	border: 1px solid var(--color-primary-element);
	border-radius: var(--border-radius-large, 10px);
	background: var(--color-primary-element-light);
}

.launchpad-draft-bar--edit {
	border: 1px solid var(--color-warning);
	border-top: none;
}

.launchpad-draft-bar__icon {
	flex: none;
}

.launchpad-draft-bar__text {
	flex: 1 1 auto;
	margin: 0;
	line-height: 1.45;
}

.launchpad-draft-bar__actions {
	display: flex;
	flex: none;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px;
}

.launchpad-draft-bar__link {
	margin-inline-end: 12px;
	padding: 0;
	border: none;
	background: none;
	color: var(--color-main-text);
	font-weight: 600;
	text-decoration: underline;
	cursor: pointer;
}

.launchpad-draft-bar__link:focus-visible {
	outline: 2px solid var(--color-primary-element);
	outline-offset: 2px;
}

@media (max-width: 768px) {
	.launchpad-draft-bar {
		flex-wrap: wrap;
		padding: 10px 16px;
	}
}
</style>

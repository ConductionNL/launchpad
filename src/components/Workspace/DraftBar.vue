<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
  -
  - DraftBar: the bar under the header while a person who may change the
  - dashboard works in a draft (board LpDraft). Four situations: a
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
		<NcNoteCard :type="situation === 'scheduled' ? 'info' : 'warning'">
			<template #icon>
				<ClockOutline v-if="situation === 'scheduled'" :size="20" />
				<Pencil v-else :size="20" />
			</template>
			<p class="launchpad-draft-bar__text" data-testid="draft-bar-text">
				<strong>{{ lead }}</strong>
				{{ detail }}
			</p>
			<div v-if="hasActions" class="launchpad-draft-bar__actions">
				<NcButton
					v-if="situation === 'edit'"
					variant="primary"
					:disabled="busy"
					data-testid="draft-bar-save-publish"
					@click="$emit('saveAndPublish')">
					<template #icon>
						<Check :size="20" />
					</template>
					{{ t('launchpad', 'Save and publish') }}
				</NcButton>
				<template v-else>
					<NcButton
						v-if="canViewPublished"
						variant="tertiary"
						data-testid="draft-bar-view-published"
						@click="$emit('viewPublished', published.versionNumber)">
						{{ t('launchpad', 'View published version') }}
					</NcButton>
					<template v-if="canPublish">
						<NcButton
							variant="secondary"
							:disabled="busy"
							data-testid="draft-bar-schedule"
							@click="$emit('schedule')">
							{{
								situation === 'scheduled'
									? t('launchpad', 'Change schedule')
									: t('launchpad', 'Schedule')
							}}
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
		</NcNoteCard>
	</div>
</template>

<script>
import { NcButton, NcNoteCard } from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'
import Check from 'vue-material-design-icons/Check.vue'
import ClockOutline from 'vue-material-design-icons/ClockOutline.vue'
import Pencil from 'vue-material-design-icons/Pencil.vue'
import { FLAG_PROP, NULLABLE_OBJECT_PROP } from '../../constants/propDefinitions.js'
import {
	publicationState,
	versionDay,
	versionMoment,
} from '../../utils/publication.js'

/**
 * DraftBar: tells a person who may change the dashboard that they work in a
 * draft colleagues do not see yet, and offers to publish it.
 *
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-draft-bar-says-what-colleagues-see-req-pub-007
 */
export default {
	name: 'DraftBar',

	components: { Check, ClockOutline, NcButton, NcNoteCard, Pencil },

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
		 * @return {boolean} Whether View published version is offered.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-draft-bar-says-what-colleagues-see-req-pub-007
		 */
		canViewPublished() {
			return (
				this.canView
				&& this.published !== null
				&& this.situation !== 'scheduled'
			)
		},

		/**
		 * @return {boolean} Whether the notice carries any button.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-draft-bar-says-what-colleagues-see-req-pub-007
		 */
		hasActions() {
			return (
				this.canPublish
				|| (this.situation !== 'edit' && this.canViewPublished)
			)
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
				return t('launchpad', 'This draft goes live on {when}.', {
					when: versionMoment(this.state.scheduled.publishAt),
				})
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
			if (this.situation === 'scheduled') {
				return this.scheduledDetail
			}
			if (this.situation === 'edit') {
				return this.editDetail
			}
			if (this.situation === 'editor') {
				return this.editorDetail
			}
			return this.untilYouPublish
		},

		/**
		 * @return {string} What colleagues see, and what Save does, in edit mode.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-draft-bar-says-what-colleagues-see-req-pub-007
		 */
		editDetail() {
			const save = t(
				'launchpad',
				'Save keeps your changes in the draft; publish afterwards, or both at once.',
			)
			return `${this.colleaguesStillSee} ${save}`
		},

		/**
		 * @return {string} What colleagues see, and who can publish, for an editor who is not the owner.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-draft-bar-says-what-colleagues-see-req-pub-007
		 */
		editorDetail() {
			const who = this.ownerName
				? t(
						'launchpad',
						'Only {name} or an administrator can publish.',
						{
							name: this.ownerName,
						},
					)
				: t('launchpad', 'Only an administrator can publish.')
			return `${this.colleaguesStillSee} ${who}`
		},

		/**
		 * @return {string} What colleagues see until a scheduled publication.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-draft-bar-says-what-colleagues-see-req-pub-007
		 */
		scheduledDetail() {
			const day = this.publishedDay
			return day
				? t(
						'launchpad',
						'Until then colleagues see the version of {when}.',
						{
							when: day,
						},
					)
				: t('launchpad', 'Until then colleagues do not see this dashboard.')
		},

		/**
		 * @return {string} What colleagues see while the draft is open.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-draft-bar-says-what-colleagues-see-req-pub-007
		 */
		colleaguesStillSee() {
			const day = this.publishedDay
			return day
				? t('launchpad', 'Colleagues still see the version of {when}.', {
						when: day,
					})
				: t(
						'launchpad',
						'Colleagues do not see this dashboard until it is published.',
					)
		},

		/**
		 * @return {string} What colleagues see until the owner publishes.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-draft-bar-says-what-colleagues-see-req-pub-007
		 */
		untilYouPublish() {
			const day = this.publishedDay
			return day
				? t(
						'launchpad',
						'Colleagues still see the version of {when} until you publish.',
						{ when: day },
					)
				: t(
						'launchpad',
						'Colleagues do not see this dashboard until you publish.',
					)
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
	margin: 0 8px 8px;
}

.launchpad-draft-bar__text {
	margin: 0;
}

.launchpad-draft-bar__actions {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px;
	margin-top: 8px;
}
</style>

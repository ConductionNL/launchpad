<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="publication-tab" data-testid="publication-tab">
		<p class="publication-tab__hint">
			{{ hintText }}
		</p>

		<!-- A scheduled draft leads the tab (LpPublication, scheduled state). -->
		<section
			v-if="state.scheduled && !editingSchedule"
			class="publication-tab__card publication-tab__card--scheduled"
			data-testid="publication-scheduled">
			<p class="publication-tab__scheduled-head">
				<span
					class="publication-tab__badge publication-tab__badge--scheduled"
					>{{ t('launchpad', 'Scheduled') }}</span
				>
				<strong>{{
					t('launchpad', 'Goes live on {when}', {
						when: moment(state.scheduled.publishAt),
					})
				}}</strong>
			</p>
			<p class="publication-tab__meta">
				{{ scheduledReplaces }}
			</p>
			<div class="publication-tab__buttons">
				<NcButton
					variant="primary"
					:disabled="busy"
					data-testid="publication-publish"
					@click="publish">
					{{ t('launchpad', 'Publish now') }}
				</NcButton>
				<NcButton
					variant="secondary"
					:disabled="busy"
					data-testid="schedule-change"
					@click="openSchedule">
					{{ t('launchpad', 'Change schedule') }}
				</NcButton>
				<NcButton
					v-if="!state.legacy"
					variant="tertiary"
					:disabled="busy"
					data-testid="schedule-cancel"
					@click="cancelSchedule">
					{{ t('launchpad', 'Cancel schedule') }}
				</NcButton>
			</div>
		</section>

		<div
			class="publication-tab__cards"
			:class="{
				'publication-tab__cards--stacked':
					state.scheduled && !editingSchedule,
			}">
			<!-- The published version (card Published). -->
			<section
				class="publication-tab__card"
				data-testid="publication-published">
				<header class="publication-tab__card-head">
					<h3>{{ t('launchpad', 'Published') }}</h3>
					<span
						class="publication-tab__badge"
						:class="
							state.published
								? 'publication-tab__badge--live'
								: 'publication-tab__badge--none'
						"
						data-testid="publication-status">
						{{ publishedBadge }}
					</span>
				</header>
				<template v-if="state.published">
					<p class="publication-tab__version">
						{{
							t('launchpad', 'Version of {when}', {
								when: moment(state.published.createdAt),
							})
						}}
					</p>
					<p class="publication-tab__meta">
						{{
							t('launchpad', 'By {name} · live since {when}', {
								name: who(state.published),
								when: moment(state.published.publishedAt),
							})
						}}
					</p>
					<template v-if="!state.scheduled || editingSchedule">
						<p
							class="publication-tab__meta publication-tab__meta--small">
							{{
								t(
									'launchpad',
									'This is what colleagues, the kiosk screen, the public link and every embed see.',
								)
							}}
						</p>
						<div class="publication-tab__buttons">
							<NcButton
								v-if="canView"
								variant="secondary"
								data-testid="publication-view"
								@click="
									$emit(
										'viewVersion',
										state.published.versionNumber,
									)
								">
								{{ t('launchpad', 'View') }}
							</NcButton>
							<NcButton
								variant="tertiary"
								:disabled="busy"
								data-testid="publication-unpublish"
								@click="unpublish">
								{{ t('launchpad', 'Take offline') }}
							</NcButton>
						</div>
					</template>
				</template>
				<p
					v-else
					class="publication-tab__meta"
					data-testid="publication-nothing">
					{{
						everPublished
							? t(
									'launchpad',
									'This dashboard is offline. Only you and administrators see it.',
								)
							: t(
									'launchpad',
									'This dashboard has never been published. Only you and administrators see it.',
								)
					}}
				</p>
			</section>

			<!-- The draft (card Draft); a scheduled draft is told above. -->
			<section
				v-if="!state.scheduled || editingSchedule"
				class="publication-tab__card"
				:class="{ 'publication-tab__card--draft': draftReady }"
				data-testid="publication-draft">
				<header class="publication-tab__card-head">
					<h3>{{ t('launchpad', 'Draft') }}</h3>
					<span
						v-if="draftReady"
						class="publication-tab__badge publication-tab__badge--draft">
						{{ t('launchpad', 'Not published yet') }}
					</span>
				</header>
				<template v-if="draftReady">
					<p class="publication-tab__version">
						{{
							t('launchpad', 'Version of {when}', {
								when: moment(state.draft.createdAt),
							})
						}}
					</p>
					<p
						class="publication-tab__meta"
						data-testid="publication-draft-meta">
						{{ draftMeta }}
					</p>
					<ul
						v-if="changes.length > 0"
						class="publication-tab__changes"
						data-testid="publication-changes">
						<li v-for="(change, index) in changes" :key="index">
							{{ change }}
						</li>
					</ul>
					<div class="publication-tab__buttons">
						<NcButton
							variant="primary"
							:disabled="busy"
							data-testid="publication-publish"
							@click="publish">
							<template #icon>
								<Check :size="20" />
							</template>
							{{ t('launchpad', 'Publish now') }}
						</NcButton>
						<NcButton
							variant="secondary"
							:disabled="busy"
							data-testid="publication-schedule-open"
							@click="openSchedule">
							{{ t('launchpad', 'Schedule') }}
						</NcButton>
					</div>
				</template>
				<p
					v-else
					class="publication-tab__meta"
					data-testid="publication-no-draft">
					{{ noDraftText }}
				</p>
			</section>
		</div>

		<!-- Schedule publication. -->
		<section
			v-if="!state.scheduled || editingSchedule"
			class="publication-tab__schedule"
			data-testid="publication-schedule">
			<h3 class="publication-tab__heading">
				{{ t('launchpad', 'Schedule publication') }}
			</h3>
			<p
				class="publication-tab__meta publication-tab__meta--small"
				data-testid="publication-schedule-hint">
				{{ scheduleHint }}
			</p>
			<div class="publication-tab__fields">
				<label class="publication-tab__field">
					<span class="publication-tab__label">{{
						t('launchpad', 'Goes live on')
					}}</span>
					<input
						ref="goLive"
						v-model="goLive"
						type="datetime-local"
						data-testid="schedule-go-live" />
				</label>
				<label class="publication-tab__field">
					<span class="publication-tab__label">
						{{ t('launchpad', 'Goes offline on') }}
						<span class="publication-tab__optional">{{
							t('launchpad', '(optional)')
						}}</span>
					</span>
					<input
						v-model="takeDown"
						type="datetime-local"
						data-testid="schedule-take-down" />
					<span class="publication-tab__meta publication-tab__meta--small">
						{{
							t(
								'launchpad',
								'After that nobody sees the dashboard until you publish again.',
							)
						}}
					</span>
				</label>
			</div>
			<p
				v-if="error"
				class="publication-tab__error"
				role="alert"
				data-testid="schedule-error">
				{{ error }}
			</p>
			<div class="publication-tab__buttons">
				<NcButton
					variant="secondary"
					:disabled="busy || !(goLive || takeDown)"
					data-testid="schedule-save"
					@click="schedule">
					{{ t('launchpad', 'Save schedule') }}
				</NcButton>
			</div>
		</section>
	</div>
</template>

<script>
import { NcButton } from '@conduction/nextcloud-vue'
import { n, t } from '@nextcloud/l10n'
import Check from 'vue-material-design-icons/Check.vue'
import {
	FLAG_PROP,
	NULLABLE_OBJECT_PROP,
} from '../../../constants/propDefinitions.js'
import { api } from '../../../services/api.js'
import { useDashboardStore } from '../../../stores/dashboard.js'
import {
	publicationState,
	versionDay,
	versionMoment,
} from '../../../utils/publication.js'
import { parseServerStamp } from '../../../utils/serverStamp.js'

/**
 * Turn a `datetime-local` value into ISO-8601 with the viewer's offset.
 *
 * @param {string} local Value like `2026-10-01T09:00`.
 * @return {string|null} ISO string, or null when empty or unreadable.
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-manager-can-publish-unpublish-and-schedule-a-dashboard-req-schedui-001
 */
export function toIso(local) {
	if (!local) {
		return null
	}
	const date = new Date(local)
	return Number.isNaN(date.getTime()) ? null : date.toISOString()
}

/**
 * A server stamp as a `datetime-local` value in the viewer's time zone.
 *
 * @param {string|null|undefined} value The server's timestamp.
 * @return {string} Value like `2026-10-12T08:00`, or empty.
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-manager-can-publish-unpublish-and-schedule-a-dashboard-req-schedui-001
 */
export function toLocalInput(value) {
	const parsed = parseServerStamp(value)
	if (parsed === null) {
		return ''
	}
	const pad = (number) => String(number).padStart(2, '0')
	return `${parsed.getFullYear()}-${pad(parsed.getMonth() + 1)}-${pad(parsed.getDate())}T${pad(parsed.getHours())}:${pad(parsed.getMinutes())}`
}

/**
 * The person-facing reason a schedule was refused.
 *
 * @param {string} message The server's message.
 * @return {string} The explanation.
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-manager-can-publish-unpublish-and-schedule-a-dashboard-req-schedui-001
 */
export function scheduleRefusal(message) {
	if (message === 'unpublishAt must be after publishAt') {
		return t('launchpad', 'The dashboard has to go live before it comes down.')
	}
	if (message === 'publishAt must be a future timestamp') {
		return t('launchpad', 'Choose a time in the future.')
	}
	return t('launchpad', 'The dashboard could not be scheduled.')
}

/**
 * PublicationTab: the Publication tab of the dashboard settings (board
 * LpPublication): the published version, the draft with what changed since,
 * and the schedule. The server checks owner or administrator again.
 *
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-manager-can-publish-unpublish-and-schedule-a-dashboard-req-schedui-001
 */
export default {
	name: 'PublicationTab',

	components: { Check, NcButton },

	props: {
		dashboard: NULLABLE_OBJECT_PROP,
		/** Whether the page can show an older version (View on the card Published). */
		canView: FLAG_PROP,
	},

	emits: ['viewVersion'],

	/** @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-manager-can-publish-unpublish-and-schedule-a-dashboard-req-schedui-001 */
	data() {
		return {
			goLive: '',
			takeDown: '',
			error: '',
			busy: false,
			editingSchedule: false,
			versions: [],
		}
	},

	computed: {
		/**
		 * @return {object} The dashboard's publication fields.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-manager-can-publish-unpublish-and-schedule-a-dashboard-req-schedui-001
		 */
		state() {
			return publicationState(this.dashboard)
		},

		/**
		 * @return {string} The badge of the card Published.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-manager-can-publish-unpublish-and-schedule-a-dashboard-req-schedui-001
		 */
		publishedBadge() {
			if (!this.state.published) {
				return t('launchpad', 'Nothing')
			}
			const until = this.state.scheduled?.publishAt ?? this.state.unpublishAt
			return until
				? t('launchpad', 'Live until {when}', { when: versionMoment(until) })
				: t('launchpad', 'Live')
		},

		/**
		 * Whether a Save publishes at once: the dashboard has no readers
		 * besides the people who may change it (REQ-PUB-002, #4198).
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-dashboard-nobody-else-can-see-publishes-on-save-req-pub-002
		 */
		publishesOnSave() {
			return !this.state.legacy && this.state.hasReaders === false
		},

		/**
		 * The line above the cards: what a Save does on this dashboard (#4198).
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-dashboard-nobody-else-can-see-publishes-on-save-req-pub-002
		 */
		hintText() {
			return this.publishesOnSave
				? t(
						'launchpad',
						'Nobody else sees this dashboard, so what you save goes live at once. Once colleagues can see it, your changes go into a draft until you publish them.',
					)
				: t(
						'launchpad',
						'Colleagues only see the published version. Everything you change after that goes into a draft until you publish it.',
					)
		},

		/**
		 * What the card Draft says without a draft: that the published version
		 * is the newest only when one is published; otherwise what saving does
		 * (#3490).
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-manager-can-publish-unpublish-and-schedule-a-dashboard-req-schedui-001
		 */
		noDraftText() {
			if (this.publishesOnSave) {
				return t(
					'launchpad',
					'Nobody else sees this dashboard, so what you save next goes live at once.',
				)
			}
			return this.state.published
				? t(
						'launchpad',
						'The published version is the newest. What you save next becomes a draft.',
					)
				: t(
						'launchpad',
						'Nothing to publish yet. What you save next becomes a draft you can publish.',
					)
		},

		/**
		 * The hint of Schedule publication, naming only a draft and a
		 * published version that are there (#3490).
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-manager-can-publish-unpublish-and-schedule-a-dashboard-req-schedui-001
		 */
		scheduleHint() {
			if (!this.draftReady) {
				return t(
					'launchpad',
					'Choose when this dashboard goes live or offline by itself.',
				)
			}
			return this.state.published
				? t(
						'launchpad',
						'The draft goes live by itself at the moment you choose. Until then colleagues see the published version.',
					)
				: t(
						'launchpad',
						'The draft goes live by itself at the moment you choose. Until then only you and administrators see it.',
					)
		},

		/**
		 * Whether the card Draft offers a version to publish: the server's
		 * draft, or, after Take offline on a dashboard nobody else reads, the
		 * version that was live (#3490).
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-manager-can-publish-unpublish-and-schedule-a-dashboard-req-schedui-001
		 */
		draftReady() {
			if (this.state.hasDraft) {
				return true
			}
			return (
				!this.state.published
				&& this.state.draft !== null
				&& this.everPublished
			)
		},

		/**
		 * @return {boolean} Whether any version was ever published.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-manager-can-publish-unpublish-and-schedule-a-dashboard-req-schedui-001
		 */
		everPublished() {
			return this.versions.some((version) => Boolean(version.publishedAt))
		},

		/**
		 * @return {Array<object>} Versions newer than the published one, newest first.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-manager-can-publish-unpublish-and-schedule-a-dashboard-req-schedui-001
		 */
		newerVersions() {
			const since = this.state.published?.versionNumber ?? 0
			return this.versions
				.filter((version) => version.versionNumber > since)
				.sort((a, b) => b.versionNumber - a.versionNumber)
		},

		/**
		 * @return {string[]} What changed since the published version, from the version notes.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-manager-can-publish-unpublish-and-schedule-a-dashboard-req-schedui-001
		 */
		changes() {
			return this.newerVersions
				.map((version) => version.note)
				.filter(
					(note) =>
						typeof note === 'string'
						&& note.trim() !== ''
						&& note !== 'pre-restore',
				)
		},

		/**
		 * @return {string} "By {name} · {n} changes since the published version".
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-manager-can-publish-unpublish-and-schedule-a-dashboard-req-schedui-001
		 */
		draftMeta() {
			const by = t('launchpad', 'By {name}', {
				name: this.who(this.state.draft),
			})
			const count = this.newerVersions.length
			if (!this.state.published || count === 0) {
				return by
			}
			return (
				by
				+ ' · '
				+ n(
					'launchpad',
					'{count} change since the published version',
					'{count} changes since the published version',
					count,
					{ count },
				)
			)
		},

		/**
		 * @return {string} Which draft replaces which published version at go-live.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-manager-can-publish-unpublish-and-schedule-a-dashboard-req-schedui-001
		 */
		scheduledReplaces() {
			const draft = this.state.draft ?? this.state.scheduled
			const params = {
				when: versionMoment(draft?.createdAt),
				name: this.who(draft),
			}
			if (!this.state.published) {
				return t(
					'launchpad',
					'The draft of {when} ({name}) then becomes the published version.',
					params,
				)
			}
			return t(
				'launchpad',
				'The draft of {when} ({name}) then replaces the version of {day}.',
				{
					...params,
					day: versionDay(this.state.published.createdAt),
				},
			)
		},
	},

	watch: {
		'dashboard.uuid': {
			immediate: true,
			/**
			 * Read the versions for the change list when the tab opens.
			 *
			 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-manager-can-publish-unpublish-and-schedule-a-dashboard-req-schedui-001
			 */
			handler() {
				this.loadVersions()
			},
		},
	},

	methods: {
		t,

		moment: versionMoment,

		/**
		 * @param {object|null} version A version.
		 * @return {string} Who saved it.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-manager-can-publish-unpublish-and-schedule-a-dashboard-req-schedui-001
		 */
		who(version) {
			return version?.createdByName || version?.createdBy || ''
		},

		/**
		 * Read the version list; the tab works without it.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-manager-can-publish-unpublish-and-schedule-a-dashboard-req-schedui-001
		 */
		async loadVersions() {
			if (!this.dashboard?.uuid) {
				this.versions = []
				return
			}
			try {
				const { data } = await api.listVersions(this.dashboard.uuid)
				this.versions = Array.isArray(data?.versions) ? data.versions : []
			} catch {
				this.versions = []
			}
		},

		/**
		 * Open the schedule form, filled with the current schedule.
		 *
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-manager-can-publish-unpublish-and-schedule-a-dashboard-req-schedui-001
		 */
		openSchedule() {
			this.editingSchedule = true
			this.goLive = toLocalInput(this.state.scheduled?.publishAt)
			this.takeDown = toLocalInput(
				this.state.scheduled?.unpublishAt ?? this.state.unpublishAt,
			)
			this.$nextTick(() => this.$refs.goLive?.focus())
		},

		/**
		 * Run one publication call with the tab busy, then read the versions again.
		 *
		 * @param {function(object): Promise<unknown>} call The store call, given the store.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-manager-can-publish-unpublish-and-schedule-a-dashboard-req-schedui-001
		 */
		async run(call) {
			this.busy = true
			try {
				await call(useDashboardStore())
				this.editingSchedule = false
			} finally {
				this.busy = false
			}
			await this.loadVersions()
		},

		/**
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-manager-can-publish-unpublish-and-schedule-a-dashboard-req-schedui-001
		 */
		publish() {
			return this.run((store) => store.publishDashboard(this.dashboard.uuid))
		},

		/**
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-manager-can-publish-unpublish-and-schedule-a-dashboard-req-schedui-001
		 */
		unpublish() {
			return this.run((store) => store.unpublishDashboard(this.dashboard.uuid))
		},

		/**
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-manager-can-publish-unpublish-and-schedule-a-dashboard-req-schedui-001
		 */
		cancelSchedule() {
			return this.run((store) => store.cancelSchedule(this.dashboard.uuid))
		},

		/**
		 * Save the go-live and take-down times; a refusal stays in the tab.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-manager-can-publish-unpublish-and-schedule-a-dashboard-req-schedui-001
		 */
		async schedule() {
			this.error = ''
			this.busy = true
			try {
				await useDashboardStore().scheduleDashboard(
					this.dashboard.uuid,
					toIso(this.goLive),
					toIso(this.takeDown),
				)
				this.goLive = ''
				this.takeDown = ''
				this.editingSchedule = false
			} catch (error) {
				this.error = scheduleRefusal(error?.response?.data?.message ?? '')
			} finally {
				this.busy = false
			}
		},
	},
}
</script>

<style scoped>
.publication-tab {
	display: flex;
	flex-direction: column;
	gap: 16px;
}

.publication-tab__hint {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: 14px;
	line-height: 1.5;
}

.publication-tab__cards {
	display: grid;
	grid-template-columns: repeat(2, minmax(0, 1fr));
	gap: 18px;
}

.publication-tab__cards--stacked {
	grid-template-columns: 1fr;
}

.publication-tab__card {
	display: flex;
	flex-direction: column;
	gap: 4px;
	padding: 14px 16px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 10px);
	background: var(--color-background-hover);
}

.publication-tab__card--draft {
	border-color: var(--color-warning);
	background: color-mix(
		in srgb,
		var(--color-warning) 8%,
		var(--color-main-background)
	);
}

.publication-tab__card--scheduled {
	border-color: var(--color-primary-element);
	background: var(--color-primary-element-light);
}

.publication-tab__card-head {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 8px;
	margin-bottom: 6px;
}

.publication-tab__card-head h3 {
	margin: 0;
	font-size: 16px;
	font-weight: 700;
	line-height: 1.2;
}

.publication-tab__version {
	margin: 0;
	font-size: 14px;
	font-weight: 600;
}

.publication-tab__scheduled-head {
	display: flex;
	align-items: center;
	gap: 10px;
	margin: 0;
	font-size: 14px;
}

.publication-tab__meta {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: 14px;
	line-height: 1.5;
}

.publication-tab__meta--small {
	font-size: 13px;
}

.publication-tab__changes {
	margin: 6px 0 0;
	padding-inline-start: 18px;
	list-style: disc;
	font-size: 13px;
	line-height: 1.5;
}

.publication-tab__buttons {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px;
	margin-top: 12px;
}

.publication-tab__badge {
	padding: 2px 10px;
	border-radius: var(--border-radius-pill);
	background: var(--color-background-dark);
	font-size: 13px;
	font-weight: 600;
	white-space: nowrap;
}

.publication-tab__badge--live {
	background: var(
		--color-success-light,
		color-mix(in srgb, var(--color-success) 14%, transparent)
	);
	color: var(--color-success-text, var(--color-success));
}

.publication-tab__badge--draft {
	background: color-mix(in srgb, var(--color-warning) 18%, transparent);
	color: var(--color-warning-text, var(--color-main-text));
}

.publication-tab__badge--scheduled {
	background: var(--color-main-background);
	color: var(--color-main-text);
}

.publication-tab__heading {
	margin: 0;
	font-size: 15px;
	font-weight: 700;
}

.publication-tab__schedule {
	display: flex;
	flex-direction: column;
	gap: 6px;
}

.publication-tab__fields {
	display: grid;
	grid-template-columns: repeat(2, minmax(0, 1fr));
	gap: 18px;
	margin-top: 8px;
}

.publication-tab__field {
	display: flex;
	flex-direction: column;
	gap: 6px;
}

.publication-tab__label {
	font-size: 14px;
	font-weight: 600;
}

.publication-tab__optional {
	color: var(--color-text-maxcontrast);
	font-weight: 400;
}

.publication-tab__field input {
	width: 100%;
	min-height: 40px;
	margin: 0;
}

.publication-tab__error {
	margin: 0;
	color: var(--color-error-text);
}

@media (max-width: 640px) {
	.publication-tab__cards,
	.publication-tab__fields {
		grid-template-columns: 1fr;
	}
}
</style>

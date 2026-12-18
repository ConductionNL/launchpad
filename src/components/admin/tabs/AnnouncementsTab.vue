<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="announcements-tab" data-testid="announcements-tab">
		<!-- Board LpEditAnnouncement (REQ-ANN-006): New announcement and
		     Edit open the form in the dialog shell over the list, which stays
		     as it is. -->
		<AnnouncementDialog
			v-if="editing"
			:key="editing.uuid || 'new'"
			:announcement="editing.uuid ? editing : null"
			@close="closeForm"
			@published="onSaved"
			@end="endFromForm"
			@delete="removeFromForm" />

		<CnSettingsSection
			v-if="receiptsOf"
			:name="
				t('launchpad', 'Seen and confirmed: {title}', {
					title: titleOf(receiptsOf),
				})
			"
			:description="receiptsIntro"
			data-testid="admin-announcement-receipts">
			<p v-if="receipts === null" class="announcements-tab__hint">
				{{ t('launchpad', 'Loading…') }}
			</p>
			<template v-else-if="receipts.error">
				<p class="announcements-tab__hint">
					{{ receipts.error }}
				</p>
			</template>
			<AnnouncementReceipts
				v-else
				:announcement="receiptsOf"
				:report="receipts"
				@back="openForm(receiptsOf)" />
		</CnSettingsSection>

		<CnSettingsSection
			v-else
			:name="t('launchpad', 'Announcements')"
			:description="
				t(
					'launchpad',
					'News and maintenance notices, active, scheduled or ended. Seen counts once an announcement was on someone\'s screen; confirmed counts at the check or the x.',
				)
			"
			data-testid="admin-announcements">
			<!-- Board LpAnnouncements: a radio Show filter, the table with the
			     status as a pill and Edit / Seen and confirmed per row, and
			     New announcement under it. End now and Delete live in the
			     announcement's form. -->
			<p v-if="error" class="announcements-tab__error" role="alert">
				{{ error }}
			</p>
			<fieldset
				class="announcements-tab__filters"
				data-testid="announcement-filters">
				<legend>{{ t('launchpad', 'Show') }}</legend>
				<label
					v-for="option in filterOptions"
					:key="option.id"
					class="announcements-tab__option"
					:data-testid="`announcement-filter-${option.id}`">
					<input
						v-model="filter"
						type="radio"
						name="announcements-tab-filter"
						:value="option.id" />
					<span>{{ option.label }}</span>
				</label>
			</fieldset>
			<p v-if="!loading && items.length === 0" class="announcements-tab__hint">
				{{ t('launchpad', 'No announcements yet.') }}
			</p>
			<div v-else class="announcements-tab__scroll">
				<table class="announcements-tab__table">
					<thead>
						<tr>
							<th scope="col">
								{{ t('launchpad', 'Announcement') }}
							</th>
							<th scope="col">
								{{ t('launchpad', 'Kind') }}
							</th>
							<th scope="col">
								{{ t('launchpad', 'Status') }}
							</th>
							<th scope="col">
								{{ t('launchpad', 'Seen') }}
							</th>
							<th scope="col">
								{{ t('launchpad', 'Confirmed') }}
							</th>
							<th scope="col">
								<span class="hidden-visually">{{
									t('launchpad', 'Actions')
								}}</span>
							</th>
						</tr>
					</thead>
					<tbody>
						<tr
							v-for="item in shownItems"
							:key="item.uuid"
							data-testid="announcement-row">
							<td class="announcements-tab__name">
								{{ titleOf(item) }}
							</td>
							<td>
								{{
									item.kind === 'notice'
										? t('launchpad', 'Maintenance notice')
										: t('launchpad', 'News')
								}}
							</td>
							<td>
								<span
									:class="`announcements-tab__pill announcements-tab__pill--${statusOf(item)}`"
									data-testid="announcement-status">
									{{ statusPill(item) }}
								</span>
							</td>
							<td data-testid="announcement-seen-count">
								{{ seenOf(item) }}
							</td>
							<td data-testid="announcement-confirmed-count">
								{{ item.confirmedCount ?? 0 }}
							</td>
							<td class="announcements-tab__actions">
								<div class="announcements-tab__action-row">
									<!-- The board drops Edit on an ended row; it stays, because
									     Delete lives in the form now. -->
									<NcButton
										variant="secondary"
										data-testid="announcement-edit"
										@click="openForm(item)">
										{{ t('launchpad', 'Edit') }}
									</NcButton>
									<NcButton
										v-if="
											item.status === 'published'
											&& statusOf(item) !== 'scheduled'
										"
										variant="secondary"
										data-testid="announcement-receipts"
										@click="openReceipts(item)">
										{{ t('launchpad', 'Seen and confirmed') }}
									</NcButton>
								</div>
							</td>
						</tr>
						<tr v-if="shownItems.length === 0">
							<td
								colspan="6"
								class="announcements-tab__empty"
								data-testid="announcement-filter-empty">
								{{ t('launchpad', 'No announcements to show.') }}
							</td>
						</tr>
					</tbody>
				</table>
			</div>
			<div class="announcements-tab__new">
				<NcButton
					variant="primary"
					data-testid="announcement-new"
					@click="openForm(null)">
					{{ t('launchpad', 'New announcement') }}
				</NcButton>
			</div>
		</CnSettingsSection>

		<!-- REQ-ACK-008: the widgets that ask readers to confirm, each opening
		     its read confirmations (REQ-ACK-010). -->
		<CnSettingsSection
			v-if="!receiptsOf"
			:name="t('launchpad', 'Widgets that ask for confirmation')"
			:description="
				t(
					'launchpad',
					'Widgets on dashboards that ask their readers to confirm they have read them.',
				)
			"
			data-testid="admin-acknowledged-widgets">
			<p v-if="widgetsError" class="announcements-tab__error" role="alert">
				{{ widgetsError }}
			</p>
			<p v-else-if="widgets.length === 0" class="announcements-tab__hint">
				{{ t('launchpad', 'No widget asks for confirmation.') }}
			</p>
			<table v-else class="announcements-tab__table">
				<thead>
					<tr>
						<th scope="col">
							{{ t('launchpad', 'Widget') }}
						</th>
						<th scope="col">
							{{ t('launchpad', 'Dashboard') }}
						</th>
						<th scope="col">
							{{ t('launchpad', 'Confirmed') }}
						</th>
						<th scope="col">
							{{ t('launchpad', 'Not confirmed yet') }}
						</th>
						<th scope="col">
							{{ t('launchpad', 'Confirm before') }}
						</th>
						<th scope="col">
							<span class="hidden-visually">{{
								t('launchpad', 'Actions')
							}}</span>
						</th>
					</tr>
				</thead>
				<tbody>
					<tr
						v-for="widget in widgets"
						:key="widget.announcementKey"
						data-testid="acknowledged-widget-row">
						<td>{{ widget.title }}</td>
						<td>{{ widget.dashboard || '–' }}</td>
						<td>
							{{
								t('launchpad', '{count} of {total}', {
									count: widget.acknowledgedCount,
									total:
										widget.acknowledgedCount
										+ widget.pendingCount,
								})
							}}
						</td>
						<td>{{ widget.pendingCount }}</td>
						<td :class="{ 'announcements-tab__error': widget.overdue }">
							{{ formatTime(widget.deadline) }}
						</td>
						<td class="announcements-tab__actions">
							<div class="announcements-tab__action-row">
								<NcButton
									variant="secondary"
									data-testid="acknowledged-widget-open"
									@click="openWidget(widget)">
									{{ t('launchpad', 'Read confirmations') }}
								</NcButton>
							</div>
						</td>
					</tr>
				</tbody>
			</table>
		</CnSettingsSection>

		<AcknowledgementReportModal
			:open="openWidgetItem !== null"
			:announcementKey="openWidgetItem ? openWidgetItem.announcementKey : ''"
			:title="openWidgetItem ? openWidgetItem.title : ''"
			:dashboardName="openWidgetItem ? openWidgetItem.dashboard : ''"
			:widget="true"
			@close="openWidgetItem = null" />

		<CnConfirmDialog
			v-if="deleteTarget !== null"
			:dialogTitle="t('launchpad', 'Delete announcement')"
			:message="deleteQuestion"
			:confirmLabel="t('launchpad', 'Delete')"
			variant="error"
			data-testid="announcement-delete-confirm"
			@confirm="answerDelete(true)"
			@close="answerDelete(false)" />
	</div>
</template>

<script>
import { CnConfirmDialog, CnSettingsSection } from '@conduction/nextcloud-vue'
import { resolveWidgetText } from '@conduction/nextcloud-vue/src/utils/widgetText.js'
import { getLanguage } from '@nextcloud/l10n'
import { NcButton } from '@nextcloud/vue'
import AnnouncementDialog from '../../../dialogs/AnnouncementDialog.vue'
import AcknowledgementReportModal from '../../../modals/AcknowledgementReportModal.vue'
import AnnouncementReceipts from './AnnouncementReceipts.vue'
import { announcementsApi } from '../../../services/announcementsApi.js'
import { logger } from '../../../utils/logger.js'
import { readerDateLocale } from '../../../utils/readerDateLocale.js'
import { receiptDate } from '../../../utils/readReceipts.js'

/**
 * The state of an announcement on the tab: draft, scheduled, active or ended.
 *
 * @param {object} item The announcement.
 * @param {Date} now The current moment.
 * @return {'draft'|'scheduled'|'active'|'ended'}
 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-tab-lists-every-announcement-req-ann-008
 */
export function announcementStatus(item, now) {
	if (item.status !== 'published') {
		return 'draft'
	}
	if (item.expiresAt && new Date(item.expiresAt).getTime() <= now.getTime()) {
		return 'ended'
	}
	if (item.publishAt && new Date(item.publishAt).getTime() > now.getTime()) {
		return 'scheduled'
	}
	return 'active'
}

/**
 * The announcements a Show filter keeps: active, scheduled, ended or all.
 * A draft is under All only.
 *
 * @param {Array<object>} items The announcements.
 * @param {string} filter `active`, `scheduled`, `ended` or `all`.
 * @param {Date} now The current moment.
 * @return {Array<object>}
 * @spec openspec/specs/announcements/spec.md#requirement-the-announcements-tab-lists-every-announcement-req-ann-008
 */
export function filterAnnouncements(items, filter, now) {
	const list = Array.isArray(items) ? items : []
	return filter === 'all'
		? list
		: list.filter((item) => announcementStatus(item, now) === filter)
}

/**
 * The tab's state in the URL fragment: `#announcements`,
 * `#announcements/<uuid>` (its form) or `#announcements/<uuid>/receipts`.
 *
 * @param {string} hash The fragment.
 * @return {{uuid: string, section: string}}
 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-tab-lists-every-announcement-req-ann-008
 */
export function announcementsFragment(hash) {
	const [tab, uuid = '', section = ''] = String(hash ?? '')
		.replace(/^#/, '')
		.split('/')
	if (tab !== 'announcements') {
		return { uuid: '', section: '' }
	}
	return {
		uuid,
		section: section === 'receipts' ? 'receipts' : uuid ? 'edit' : '',
	}
}

/**
 * The Announcements tab of the admin settings page (board LpAnnouncements,
 * admin-settings REQ-ADM-034): the one place where announcements are
 * managed. It lists every announcement, news and notices, draft, scheduled,
 * active and ended (REQ-ANN-008); New announcement and Edit open the form
 * with its live preview as a section of the tab (REQ-ANN-006); End now sets
 * the end time to now; Delete asks first; each row shows how many have
 * seen and confirmed it, and Seen and confirmed opens the receipts of a
 * published announcement (REQ-ANN-009, AnnouncementReceipts). The open
 * announcement and section are in the URL fragment, so the widget's Manage
 * link opens it directly.
 *
 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-tab-lists-every-announcement-req-ann-008
 */
export default {
	name: 'AnnouncementsTab',

	components: {
		AcknowledgementReportModal,
		AnnouncementDialog,
		AnnouncementReceipts,
		CnConfirmDialog,
		CnSettingsSection,
		NcButton,
	},

	inject: {
		launchpadTabCount: { default: null },
	},

	data() {
		return {
			items: [],
			loading: true,
			error: '',
			editing: null,
			receiptsOf: null,
			receipts: null,
			widgets: [],
			widgetsError: '',
			filter: 'active',
			openWidgetItem: null,
			deleteTarget: null,
			deleteAnswer: null,
		}
	},

	computed: {
		/**
		 * The live announcements, as the server counts the tab for its tab pill, once loaded; null before (#3463).
		 *
		 * @return {number|null}
		 * @spec openspec/specs/admin-settings/spec.md#requirement-the-administration-shows-the-thirteen-drawn-tabs-req-adm-032
		 */
		tabCountReport() {
			return this.loading
				? null
				: this.items.filter(
						(item) => announcementStatus(item, this.now()) === 'active',
					).length
		},

		/**
		 * @return {string} The question the delete confirm asks.
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
		 */
		deleteQuestion() {
			const title = this.deleteTarget ? this.titleOf(this.deleteTarget) : ''
			return this.t('launchpad', 'Delete the announcement "{title}"?', {
				title,
			})
		},

		/**
		 * @return {Array<{id: string, label: string}>} The Show filter, as LpAnnouncements draws it.
		 * @spec openspec/specs/announcements/spec.md#requirement-the-announcements-tab-lists-every-announcement-req-ann-008
		 */
		filterOptions() {
			return [
				{ id: 'active', label: this.t('launchpad', 'Active') },
				{ id: 'scheduled', label: this.t('launchpad', 'Scheduled') },
				{ id: 'ended', label: this.t('launchpad', 'Ended') },
				{ id: 'all', label: this.t('launchpad', 'All') },
			]
		},

		/**
		 * @return {Array<object>} The announcements the Show filter keeps.
		 * @spec openspec/specs/announcements/spec.md#requirement-the-announcements-tab-lists-every-announcement-req-ann-008
		 */
		shownItems() {
			return filterAnnouncements(this.items, this.filter, this.now())
		},

		/**
		 * The line under the receipts' title, as LpReadReceipts writes
		 * it: the audience, the deadline, and what seen and confirmed count.
		 *
		 * @return {string}
		 * @spec openspec/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
		 */
		receiptsIntro() {
			const report =
				this.receipts && !this.receipts.error ? this.receipts : null
			const parts = []
			if (report) {
				const audience =
					report.audienceCount
					?? (Array.isArray(report.rows) ? report.rows.length : 0)
				parts.push(
					this.n(
						'launchpad',
						'Audience %n person',
						'Audience %n people',
						audience,
					),
				)
				const deadline = receiptDate(report.deadline, {
					weekday: 'long',
					day: 'numeric',
					month: 'long',
				})
				if (deadline) {
					parts.push(
						this.t('launchpad', 'deadline {date}', { date: deadline }),
					)
				}
			}
			const lead = parts.length > 0 ? `${parts.join(' · ')}. ` : ''
			return (
				lead
				+ this.t(
					'launchpad',
					"Seen counts once the announcement was on someone's screen; confirmed counts at the check or the x on the announcement or in the notice at the top.",
				)
			)
		},
	},

	watch: {
		/**
		 * Hand the tab its new number after a create or delete (#3463).
		 *
		 * @param {number|null} count The number, or null before the list loaded.
		 * @spec openspec/specs/admin-settings/spec.md#requirement-the-administration-shows-the-thirteen-drawn-tabs-req-adm-032
		 */
		tabCountReport(count) {
			if (count !== null && typeof this.launchpadTabCount === 'function') {
				this.launchpadTabCount('announcements', count)
			}
		},
	},

	/** @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-tab-lists-every-announcement-req-ann-008 */
	async mounted() {
		await Promise.all([this.load(), this.loadWidgets()])
		this.followFragment()
	},

	methods: {
		/**
		 * An announcement's title in the manager's language, else its primary (REQ-ATL-004).
		 *
		 * @param {object} item The announcement as the manager API sends it.
		 * @return {string}
		 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-every-path-shows-the-readers-language-with-the-primary-as-fallback-req-atl-004
		 */
		titleOf(item) {
			return resolveWidgetText(
				item ? item.title : '',
				getLanguage(),
				item ? item.language : '',
			)
		},

		announcementStatus,

		/**
		 * @return {Date} The current moment.
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-tab-lists-every-announcement-req-ann-008
		 */
		now() {
			return new Date()
		},

		/**
		 * Load every announcement.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-tab-lists-every-announcement-req-ann-008
		 */
		async load() {
			this.loading = true
			this.error = ''
			try {
				this.items = await announcementsApi.manageList()
			} catch (error) {
				logger.error('Loading the announcements failed:', error)
				this.error = this.t(
					'launchpad',
					'The announcements could not be loaded.',
				)
			} finally {
				this.loading = false
			}
			await this.loadCounts()
		},

		/**
		 * Load the widgets that ask for confirmation (REQ-ACK-008).
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/dashboard-acknowledgements/spec.md#requirement-an-editor-can-see-who-has-confirmed-req-ack-008
		 */
		async loadWidgets() {
			this.widgetsError = ''
			try {
				this.widgets = await announcementsApi.acknowledgedWidgets()
			} catch (error) {
				logger.error(
					'Loading the widgets that ask for confirmation failed:',
					error,
				)
				this.widgets = []
				this.widgetsError = this.t(
					'launchpad',
					'The widgets that ask for confirmation could not be loaded.',
				)
			}
		},

		/**
		 * Open the read confirmations of one widget (REQ-ACK-010).
		 *
		 * @param {object} widget The row.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/dashboard-acknowledgements/spec.md#requirement-the-read-confirmations-dialog-req-ack-010
		 */
		openWidget(widget) {
			this.openWidgetItem = widget
		},

		/**
		 * Add how many have seen and confirmed each announcement; the list
		 * shows without them when they cannot be loaded (REQ-ANN-008).
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-tab-lists-every-announcement-req-ann-008
		 */
		async loadCounts() {
			if (this.items.length === 0) {
				return
			}
			try {
				const counts = await announcementsApi.receiptCounts(
					this.items.map((item) => item.uuid),
				)
				this.items = this.items.map((item) => ({
					...item,
					seenCount: counts[item.uuid]?.seen ?? 0,
					confirmedCount: counts[item.uuid]?.confirmed ?? 0,
					audienceCount: counts[item.uuid]?.audience ?? null,
				}))
			} catch (error) {
				logger.error('Loading the seen and confirmed counts failed:', error)
			}
		},

		/**
		 * Open the announcement or section the fragment names.
		 *
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-tab-lists-every-announcement-req-ann-008
		 */
		followFragment() {
			const { uuid, section } = announcementsFragment(
				globalThis.location?.hash ?? '',
			)
			const item = this.items.find((candidate) => candidate.uuid === uuid)
			if (!item) {
				return
			}
			if (section === 'receipts') {
				this.openReceipts(item)
			} else {
				this.openForm(item)
			}
		},

		/**
		 * Keep the tab's state in the fragment without a new history entry.
		 *
		 * @param {string} suffix '', `/<uuid>` or `/<uuid>/receipts`.
		 * @return {void}
		 */
		setFragment(suffix) {
			globalThis.history?.replaceState?.(null, '', `#announcements${suffix}`)
		},

		/**
		 * Open the form for a new (null) or a stored announcement.
		 *
		 * @param {object|null} item The announcement.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
		 */
		openForm(item) {
			this.receiptsOf = null
			this.editing = item ? { ...item } : { uuid: '' }
			this.setFragment(item ? `/${item.uuid}` : '')
		},

		/**
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
		 */
		closeForm() {
			this.editing = null
			this.setFragment('')
		},

		/**
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-tab-lists-every-announcement-req-ann-008
		 */
		openList() {
			this.receiptsOf = null
			this.receipts = null
			this.setFragment('')
		},

		/**
		 * After Save: back to the list, reloaded, on the saved announcement's
		 * Show filter.
		 *
		 * @param {object} [saved] The announcement as stored.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
		 */
		async onSaved(saved) {
			this.closeForm()
			await this.load()
			// Show the bucket the saved announcement is in, so it is in view.
			if (saved && typeof saved === 'object') {
				const status = announcementStatus(saved, this.now())
				this.filter = status === 'draft' ? 'all' : status
			}
		},

		/**
		 * End now, from the announcement's form (board LpAnnouncements).
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/announcements/spec.md#requirement-the-announcement-form-as-lpannouncements-draws-it-req-ann-006
		 */
		async endFromForm() {
			const item = this.editing
			this.closeForm()
			if (item && item.uuid) {
				await this.endNow(item)
			}
		},

		/**
		 * Delete, from the announcement's form, after asking.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/announcements/spec.md#requirement-the-announcement-form-as-lpannouncements-draws-it-req-ann-006
		 */
		async removeFromForm() {
			const item = this.editing
			if (!item || !item.uuid) {
				return
			}
			const removed = await this.remove(item)
			if (removed) {
				this.closeForm()
			}
		},

		/**
		 * Show who confirmed one announcement (REQ-ANN-009).
		 *
		 * @param {object} item The announcement.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
		 */
		async openReceipts(item) {
			this.editing = null
			this.receiptsOf = item
			this.receipts = null
			this.setFragment(`/${item.uuid}/receipts`)
			try {
				this.receipts = await announcementsApi.receipts(item.uuid)
			} catch (error) {
				logger.error('Loading the receipts failed:', error)
				this.receipts = {
					error: this.t(
						'launchpad',
						'Seen and confirmed could not be loaded.',
					),
				}
			}
		},

		/**
		 * End an active announcement now: its end time becomes now, so it
		 * leaves every dashboard (REQ-ANN-006).
		 *
		 * @param {object} item The announcement.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
		 */
		async endNow(item) {
			try {
				await announcementsApi.update(item.uuid, {
					expiresAt: new Date().toISOString(),
				})
				await this.load()
			} catch (error) {
				logger.error('Ending the announcement failed:', error)
				this.error = this.t(
					'launchpad',
					'The announcement could not be ended.',
				)
			}
		},

		/**
		 * Ask, in a confirm dialog, whether to delete an announcement. Replaces
		 * the native `confirm()`: the dialog answers on a later tick, so the
		 * question is a promise that `answerDelete` settles (REVIEW-LAUNCHPAD 37).
		 *
		 * @param {object} item The announcement.
		 * @return {Promise<boolean>} Whether the person chose Delete.
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
		 */
		askDelete(item) {
			if (this.deleteAnswer) {
				this.deleteAnswer(false)
			}
			this.deleteTarget = item
			return new Promise((resolve) => {
				this.deleteAnswer = resolve
			})
		},

		/**
		 * Settle the open delete question and close its dialog.
		 *
		 * @param {boolean} confirmed Whether the person chose Delete.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
		 */
		answerDelete(confirmed) {
			const resolve = this.deleteAnswer
			this.deleteAnswer = null
			this.deleteTarget = null
			if (resolve) {
				resolve(confirmed)
			}
		},

		/**
		 * Delete an announcement, after asking (REQ-ANN-006).
		 *
		 * @param {object} item The announcement.
		 * @return {Promise<boolean>} Whether it was deleted.
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
		 */
		async remove(item) {
			if (!(await this.askDelete(item))) {
				return false
			}
			try {
				await announcementsApi.remove(item.uuid)
				await this.load()
				return true
			} catch (error) {
				logger.error('Deleting the announcement failed:', error)
				this.error = this.t(
					'launchpad',
					'The announcement could not be deleted.',
				)
				return false
			}
		},

		/**
		 * The status as the list names it.
		 *
		 * @param {object} item The announcement.
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-tab-lists-every-announcement-req-ann-008
		 */
		statusLabel(item) {
			const labels = {
				draft: this.t('launchpad', 'Draft'),
				scheduled: this.t('launchpad', 'Scheduled'),
				active: this.t('launchpad', 'Active'),
				ended: this.t('launchpad', 'Ended'),
			}
			return labels[announcementStatus(item, this.now())]
		},

		/**
		 * The Seen cell: "151 of 164" once the announcement reached anyone's
		 * screen and its audience is known, else the count alone
		 * (LpAnnouncements).
		 *
		 * @param {object} item The announcement.
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-29-admin-sections-one-pattern/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
		 */
		seenOf(item) {
			const count = item.seenCount ?? 0
			const total = item.audienceCount
			return Number.isInteger(total) && count > 0
				? this.t('launchpad', '{count} of {total}', { count, total })
				: String(count)
		},

		/**
		 * @param {object} item The announcement.
		 * @return {'draft'|'scheduled'|'active'|'ended'} Its status now.
		 * @spec openspec/specs/announcements/spec.md#requirement-the-announcements-tab-lists-every-announcement-req-ann-008
		 */
		statusOf(item) {
			return announcementStatus(item, this.now())
		},

		/**
		 * The status pill's text with its period: "Active · 12 Oct to 30 Oct",
		 * "Scheduled · 14 Oct 08:00", "Ended · 30 Sep" (LpAnnouncements).
		 *
		 * @param {object} item The announcement.
		 * @return {string}
		 * @spec openspec/specs/announcements/spec.md#requirement-the-announcements-tab-lists-every-announcement-req-ann-008
		 */
		statusPill(item) {
			const day = (iso) => {
				const date = iso ? new Date(iso) : null
				return date && !Number.isNaN(date.getTime())
					? date.toLocaleDateString(readerDateLocale(), {
							day: 'numeric',
							month: 'short',
						})
					: ''
			}
			const moment = (iso) => {
				const date = iso ? new Date(iso) : null
				return date && !Number.isNaN(date.getTime())
					? date.toLocaleString(readerDateLocale(), {
							day: 'numeric',
							month: 'short',
							hour: '2-digit',
							minute: '2-digit',
						})
					: ''
			}
			const label = this.statusLabel(item)
			let period = ''
			switch (this.statusOf(item)) {
				case 'active': {
					const from = day(item.publishAt)
					const to = day(item.expiresAt)
					period =
						from && to
							? this.t('launchpad', '{from} to {to}', { from, to })
							: to
								? this.t('launchpad', 'until {date}', { date: to })
								: ''
					break
				}
				case 'scheduled':
					period = moment(item.publishAt)
					break
				case 'ended':
					period = day(item.expiresAt)
					break
			}
			return period ? `${label} · ${period}` : label
		},

		/**
		 * A stored time in the reader's locale, or a dash.
		 *
		 * @param {string|null} iso The time.
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcements-tab-lists-every-announcement-req-ann-008
		 */
		formatTime(iso) {
			if (!iso) {
				return '–'
			}
			const date = new Date(iso)
			return Number.isNaN(date.getTime())
				? '–'
				: date.toLocaleString(readerDateLocale(), {
						dateStyle: 'medium',
						timeStyle: 'short',
					})
		},
	},
}
</script>

<style scoped>
.announcements-tab__hint {
	color: var(--color-text-maxcontrast);
}

.announcements-tab__error {
	color: var(--color-error-text);
}

/* Board LpAnnouncements, drawn in NcAdminSettings's rows: the Show
   radios, the table, then New announcement at the end. */
.announcements-tab__filters {
	margin: 0 0 20px;
	padding: 0;
	border: 0;
	display: flex;
	flex-direction: column;
	gap: 10px;
}

.announcements-tab__filters legend {
	padding: 0 0 8px;
	font-size: 14px;
	font-weight: 600;
}

.announcements-tab__option {
	display: flex;
	align-items: center;
	gap: 10px;
	font-size: 15px;
	font-weight: 500;
}

.announcements-tab__option input {
	width: 18px;
	height: 18px;
	margin: 0;
	accent-color: var(--color-primary-element);
}

.announcements-tab__scroll {
	overflow-x: auto;
}

.announcements-tab__table {
	width: 100%;
	border-collapse: collapse;
	font-size: 14px;
}

.announcements-tab__table th,
.announcements-tab__table td {
	padding: 10px 12px;
	text-align: start;
	vertical-align: middle;
	white-space: normal;
	border-bottom: 1px solid var(--color-border);
}

.announcements-tab__table th {
	font-weight: 600;
	color: var(--color-text-maxcontrast);
	background: var(--color-background-hover);
	white-space: nowrap;
}

.announcements-tab__name {
	font-weight: 600;
}

.announcements-tab__empty {
	text-align: center !important;
	color: var(--color-text-maxcontrast);
}

.announcements-tab__pill {
	display: inline-block;
	padding: 3px 10px;
	border-radius: 12px;
	font-size: 13px;
	font-weight: 600;
	white-space: nowrap;
	background: var(--color-background-dark);
	color: var(--color-main-text);
}

.announcements-tab__pill--active {
	background: var(--color-success-hover, #e7f3ea);
	color: var(--color-success-text, #1e6b2a);
}

.announcements-tab__pill--scheduled {
	background: var(--color-warning-hover, #fff4de);
	color: var(--color-warning-text, #7a4f00);
}

/* The row's actions are outlined buttons side by side. The cell stays a
   table cell (as a flex box it left the table layout, so the buttons
   stacked and ran out of the card). */
.announcements-tab__table td.announcements-tab__actions {
	white-space: nowrap;
	text-align: end;
}

.announcements-tab__action-row {
	display: inline-flex;
	gap: 8px;
}

.announcements-tab__new {
	display: flex;
	justify-content: flex-end;
	margin-top: 20px;
}
</style>

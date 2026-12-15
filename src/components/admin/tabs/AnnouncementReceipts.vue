<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="announcement-receipts" data-testid="announcement-receipts-view">
		<!-- Board LpReadReceipts (REQ-ANN-009): the back link at the
		     card's end, six figures in a four-column grid, a radio 'Show'
		     filter, the people with status and when, a note, and Download
		     and Send reminder at the bottom. -->
		<div class="announcement-receipts__back">
			<button
				type="button"
				class="announcement-receipts__link"
				data-testid="announcement-receipts-back"
				@click="$emit('back')">
				{{ t('launchpad', 'Back to the announcement') }}
			</button>
		</div>

		<dl
			class="announcement-receipts__figures"
			data-testid="announcement-receipts-counts">
			<div class="announcement-receipts__figure">
				<dt>{{ t('launchpad', 'Confirmed') }}</dt>
				<dd>
					<span data-testid="receipts-confirmed">{{
						confirmedCount
					}}</span>
					{{
						t('launchpad', 'of {audience}', { audience: audienceCount })
					}}
				</dd>
			</div>
			<div class="announcement-receipts__figure">
				<dt>{{ t('launchpad', 'With the check') }}</dt>
				<dd data-testid="receipts-via-check">
					{{ report.confirmedViaCheck ?? 0 }}
				</dd>
			</div>
			<div class="announcement-receipts__figure">
				<dt>{{ t('launchpad', 'With the x') }}</dt>
				<dd data-testid="receipts-via-x">
					{{ report.confirmedViaX ?? 0 }}
				</dd>
			</div>
			<div class="announcement-receipts__figure">
				<dt>{{ t('launchpad', 'Seen') }}</dt>
				<dd data-testid="receipts-seen">
					{{ report.seenCount ?? 0 }}
				</dd>
			</div>
			<div class="announcement-receipts__figure">
				<dt>{{ t('launchpad', 'Not confirmed yet') }}</dt>
				<dd data-testid="receipts-not-confirmed">
					{{ notConfirmedCount }}
				</dd>
			</div>
			<div class="announcement-receipts__figure">
				<dt>{{ t('launchpad', 'Not seen yet') }}</dt>
				<dd data-testid="receipts-not-seen">
					{{ report.notSeenCount ?? 0 }}
				</dd>
			</div>
		</dl>

		<fieldset
			class="announcement-receipts__filters"
			data-testid="receipts-filters">
			<legend>{{ t('launchpad', 'Show') }}</legend>
			<label
				v-for="option in filterOptions"
				:key="option.id"
				class="announcement-receipts__option"
				:data-testid="`receipts-filter-${option.id}`">
				<input
					v-model="filter"
					type="radio"
					name="announcement-receipts-filter"
					:value="option.id" />
				<span>{{ option.label }}</span>
			</label>
		</fieldset>

		<div class="announcement-receipts__scroll">
			<table class="announcement-receipts__table">
				<thead>
					<tr>
						<th scope="col">
							{{ t('launchpad', 'Employee') }}
						</th>
						<th scope="col">
							{{
								report.departmentLabel
								|| t('launchpad', 'Department')
							}}
						</th>
						<th scope="col">
							{{ t('launchpad', 'Status') }}
						</th>
						<th scope="col">
							{{ t('launchpad', 'When') }}
						</th>
					</tr>
				</thead>
				<tbody>
					<tr
						v-for="row in shownRows"
						:key="row.userId"
						data-testid="receipts-row">
						<td class="announcement-receipts__name">
							{{ row.displayName || row.userId }}
						</td>
						<td>{{ row.department || '—' }}</td>
						<td>
							<span
								:class="`announcement-receipts__pill announcement-receipts__pill--${toneOf(row)}`">
								{{ statusText(row) }}
							</span>
						</td>
						<td>{{ whenText(row) }}</td>
					</tr>
				</tbody>
			</table>
		</div>

		<p class="announcement-receipts__note" data-testid="receipts-shown">
			{{
				t(
					'launchpad',
					'{shown} of {total} shown. Download gives the whole list as a spreadsheet, with the date and time of each confirmation and whether it was with the check or the x.',
					{ shown: shownRows.length, total: filteredTotal },
				)
			}}
		</p>
		<p
			v-if="message"
			class="announcement-receipts__message"
			role="status"
			data-testid="receipts-message">
			{{ message }}
		</p>

		<div class="announcement-receipts__tools">
			<NcButton
				variant="secondary"
				data-testid="receipts-download"
				@click="download">
				{{ t('launchpad', 'Download') }}
			</NcButton>
			<NcButton
				variant="secondary"
				:disabled="!canRemind || reminding"
				data-testid="receipts-remind"
				@click="remind">
				{{
					n(
						'launchpad',
						'Send a reminder to %n person',
						'Send a reminder to %n people',
						notConfirmedCount,
					)
				}}
			</NcButton>
		</div>
	</div>
</template>

<script>
import { NcButton } from '@nextcloud/vue'
import { announcementsApi } from '../../../services/announcementsApi.js'
import { logger } from '../../../utils/logger.js'
import { receiptDate } from '../../../utils/readReceipts.js'

/**
 * A row's status: confirmed via the check or the x, seen, or not seen.
 *
 * @param {object} row A report row.
 * @return {'check'|'x'|'seen'|'not-seen'}
 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
 */
export function receiptStatus(row) {
	if (row.confirmedAt || row.status === 'acknowledged') {
		return row.confirmedVia === 'x' ? 'x' : 'check'
	}
	return row.seenAt ? 'seen' : 'not-seen'
}

/**
 * The rows a filter keeps: everyone, confirmed, seen, not confirmed or not seen.
 *
 * @param {Array<object>} rows The report rows.
 * @param {string} filter `all`, `confirmed`, `seen`, `not-confirmed` or `not-seen`.
 * @return {Array<object>}
 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
 */
export function filterReceipts(rows, filter) {
	return rows.filter((row) => {
		const status = receiptStatus(row)
		switch (filter) {
			case 'confirmed':
				return status === 'check' || status === 'x'
			case 'seen':
				return status !== 'not-seen'
			case 'not-confirmed':
				return status === 'seen' || status === 'not-seen'
			case 'not-seen':
				return status === 'not-seen'
			default:
				return true
		}
	})
}

/**
 * The CSV of every person: name, user id, status, kind and time. Cells are
 * quoted, and a leading formula character is neutralised.
 *
 * @param {Array<object>} rows The report rows.
 * @return {string}
 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
 */
export function receiptsCsv(rows) {
	const cell = (value) => {
		let text = String(value ?? '')
		if (/^[=+\-@\t\r]/.test(text)) {
			text = `'${text}`
		}
		return `"${text.replace(/"/g, '""')}"`
	}
	const lines = [
		['name', 'user', 'status', 'confirmed_via', 'seen_at', 'confirmed_at']
			.map(cell)
			.join(','),
	]
	for (const row of rows) {
		const status = receiptStatus(row)
		const confirmed = status === 'check' || status === 'x'
		lines.push(
			[
				row.displayName || row.userId,
				row.userId,
				confirmed ? 'confirmed' : status === 'seen' ? 'seen' : 'not seen',
				confirmed ? status : '',
				row.seenAt ?? '',
				row.confirmedAt ?? row.acknowledgedAt ?? '',
			]
				.map(cell)
				.join(','),
		)
	}
	return lines.join('\r\n') + '\r\n'
}

/**
 * Seen and confirmed for one announcement (board LpReadReceipts,
 * REQ-ANN-009): the audience, how many have seen it and not yet, how many
 * confirmed with the check and with the x and how many have not; filters
 * Everyone, Confirmed, Not confirmed and Not seen; one row per person with
 * status and time; Download as CSV; and Send reminder, at most once a day.
 * Laid out as the board draws it: figures, a radio filter, the table with
 * a When column, and the two actions at the bottom.
 *
 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
 */
export default {
	name: 'AnnouncementReceipts',

	components: { NcButton },

	props: {
		/** The announcement. */
		announcement: {
			type: Object,
			required: true,
		},

		/** The report of GET /api/announcements/{uuid}/receipts. */
		report: {
			type: Object,
			required: true,
		},
	},

	emits: ['back'],

	data() {
		return {
			filter: 'all',
			reminding: false,
			reminded: false,
			message: '',
		}
	},

	computed: {
		/**
		 * @return {number} The audience size.
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
		 */
		audienceCount() {
			return (
				this.report.audienceCount
				?? (Array.isArray(this.report.rows) ? this.report.rows.length : 0)
			)
		},

		/**
		 * @return {number} How many confirmed, either way.
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
		 */
		confirmedCount() {
			return this.report.confirmedCount ?? this.report.acknowledgedCount ?? 0
		},

		/**
		 * @return {number} How many have not confirmed.
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
		 */
		notConfirmedCount() {
			return (
				this.report.notConfirmedCount
				?? Math.max(0, this.audienceCount - this.confirmedCount)
			)
		},

		/**
		 * @return {Array<{id: string, label: string}>} The five filters.
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
		 */
		filterOptions() {
			return [
				{ id: 'all', label: this.t('launchpad', 'Everyone') },
				{ id: 'confirmed', label: this.t('launchpad', 'Confirmed') },
				{ id: 'seen', label: this.t('launchpad', 'Seen') },
				{
					id: 'not-confirmed',
					label: this.t('launchpad', 'Not confirmed yet'),
				},
				{ id: 'not-seen', label: this.t('launchpad', 'Not seen yet') },
			]
		},

		/**
		 * @return {Array<object>} The rows the filter keeps.
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
		 */
		shownRows() {
			return filterReceipts(
				Array.isArray(this.report.rows) ? this.report.rows : [],
				this.filter,
			)
		},

		/**
		 * @return {number} How many people the filter keeps.
		 * @spec openspec/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
		 */
		filteredTotal() {
			return this.shownRows.length
		},

		/**
		 * @return {boolean} Whether Send reminder may be pressed now.
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
		 */
		canRemind() {
			return (
				this.report.canRemind !== false
				&& !this.reminded
				&& this.announcement.status === 'published'
			)
		},
	},

	methods: {
		/**
		 * @param {object} row A report row.
		 * @return {'success'|'warning'|'neutral'} The pill's tone, as the board colours it.
		 * @spec openspec/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
		 */
		toneOf(row) {
			const status = receiptStatus(row)
			if (status === 'check' || status === 'x') {
				return 'success'
			}
			return status === 'seen' ? 'warning' : 'neutral'
		},

		/**
		 * @param {object} row A report row.
		 * @return {string} The status as the list names it.
		 * @spec openspec/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
		 */
		statusText(row) {
			switch (receiptStatus(row)) {
				case 'check':
					return this.t('launchpad', 'Confirmed with the check')
				case 'x':
					return this.t('launchpad', 'Confirmed with the x')
				case 'seen':
					return this.t('launchpad', 'Seen, not confirmed yet')
				default:
					return this.t('launchpad', 'Not seen yet')
			}
		},

		/**
		 * @param {object} row A report row.
		 * @return {string} "confirmed 13 Oct", "seen 13 Oct", or ''.
		 * @spec openspec/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
		 */
		whenText(row) {
			const status = receiptStatus(row)
			const options = { day: 'numeric', month: 'short' }
			if (status === 'check' || status === 'x') {
				const date = receiptDate(
					row.confirmedAt || row.acknowledgedAt,
					options,
				)
				return date ? this.t('launchpad', 'confirmed {date}', { date }) : ''
			}
			const date = receiptDate(row.seenAt, options)
			return status === 'seen' && date
				? this.t('launchpad', 'seen {date}', { date })
				: ''
		},

		/**
		 * Download every person as CSV.
		 *
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
		 */
		download() {
			const blob = new Blob(
				[
					receiptsCsv(
						Array.isArray(this.report.rows) ? this.report.rows : [],
					),
				],
				{ type: 'text/csv;charset=utf-8' },
			)
			const url = URL.createObjectURL(blob)
			const link = document.createElement('a')
			link.href = url
			link.download = `seen-and-confirmed-${this.announcement.uuid}.csv`
			document.body.appendChild(link)
			link.click()
			link.remove()
			URL.revokeObjectURL(url)
		},

		/**
		 * Send reminder to everyone who has not confirmed.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-seen-and-confirmed-per-announcement-req-ann-009
		 */
		async remind() {
			this.reminding = true
			this.message = ''
			try {
				const result = await announcementsApi.remind(this.announcement.uuid)
				this.reminded = true
				this.message = this.n(
					'launchpad',
					'Reminder sent to %n person',
					'Reminder sent to %n people',
					result.sent ?? 0,
				)
			} catch (error) {
				logger.error('Sending the reminder failed:', error)
				this.message =
					error?.response?.data?.message
					|| this.t('launchpad', 'The reminder could not be sent.')
			} finally {
				this.reminding = false
			}
		},
	},
}
</script>

<style scoped>
/* Board LpReadReceipts, drawn in NcAdminSettings's rows. */
.announcement-receipts {
	display: flex;
	flex-direction: column;
	gap: 20px;
}

.announcement-receipts__back {
	display: flex;
	justify-content: flex-end;
}

.announcement-receipts__link {
	border: 0;
	background: transparent;
	padding: 4px 0;
	min-height: 0;
	font-size: 14px;
	font-weight: 600;
	color: var(--color-primary-element);
	cursor: pointer;
}

.announcement-receipts__figures {
	margin: 0;
	display: grid;
	grid-template-columns: repeat(4, minmax(0, 1fr));
	gap: 6px 24px;
	font-size: 14px;
}

.announcement-receipts__figure {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

/* The settings page styles dt/dd as a two-column form; the figures read
   label over value. */
.announcement-receipts__figure dt,
.announcement-receipts__figure dd {
	width: auto;
	margin: 0;
	padding: 0;
	text-align: start;
	line-height: 1.3;
}

.announcement-receipts__figure dt {
	color: var(--color-text-maxcontrast);
}

.announcement-receipts__figure dd {
	font-size: 15px;
	font-weight: 600;
}

.announcement-receipts__filters {
	margin: 0;
	padding: 0;
	border: 0;
	display: flex;
	flex-direction: column;
	gap: 10px;
}

.announcement-receipts__filters legend {
	padding: 0 0 8px;
	font-size: 14px;
	font-weight: 600;
}

.announcement-receipts__option {
	display: flex;
	align-items: center;
	gap: 10px;
	font-size: 15px;
	font-weight: 500;
}

.announcement-receipts__option input {
	width: 18px;
	height: 18px;
	margin: 0;
	accent-color: var(--color-primary-element);
}

.announcement-receipts__scroll {
	overflow-x: auto;
}

.announcement-receipts__table {
	width: 100%;
	border-collapse: collapse;
	font-size: 14px;
}

.announcement-receipts__table th,
.announcement-receipts__table td {
	padding: 10px 12px;
	text-align: start;
	vertical-align: middle;
	border-bottom: 1px solid var(--color-border);
}

.announcement-receipts__table th {
	font-weight: 600;
	color: var(--color-text-maxcontrast);
	background: var(--color-background-hover);
	white-space: nowrap;
}

.announcement-receipts__name {
	font-weight: 600;
}

.announcement-receipts__pill {
	display: inline-block;
	padding: 3px 10px;
	border-radius: 12px;
	font-size: 13px;
	font-weight: 600;
	white-space: nowrap;
}

.announcement-receipts__pill--success {
	background: var(--color-success-hover, #e7f3ea);
	color: var(--color-success-text, #1e6b2a);
}

.announcement-receipts__pill--warning {
	background: var(--color-warning-hover, #fff4de);
	color: var(--color-warning-text, #7a4f00);
}

.announcement-receipts__pill--neutral {
	background: var(--color-background-dark);
	color: var(--color-main-text);
}

.announcement-receipts__note,
.announcement-receipts__message {
	margin: 0;
	font-size: 15px;
	line-height: 1.5;
}

.announcement-receipts__tools {
	display: flex;
	flex-wrap: wrap;
	gap: 10px;
}

@media (max-width: 720px) {
	.announcement-receipts__figures {
		grid-template-columns: repeat(2, minmax(0, 1fr));
	}
}
</style>

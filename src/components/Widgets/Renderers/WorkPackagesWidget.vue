<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="work-packages-widget" data-testid="work-packages-widget">
		<p
			v-if="state === 'not-installed'"
			class="work-packages-widget__state"
			data-testid="work-packages-not-installed">
			{{
				t(
					'launchpad',
					'Work packages need the OpenProject integration. Ask your administrator to enable it.',
				)
			}}
		</p>
		<p
			v-else-if="state === 'not-connected'"
			class="work-packages-widget__state"
			data-testid="work-packages-not-connected">
			{{
				t(
					'launchpad',
					'Connect your OpenProject account to see your work packages.',
				)
			}}
			<a :href="connectUrl" class="work-packages-widget__connect">{{
				t('launchpad', 'Connect OpenProject')
			}}</a>
		</p>
		<CnStatusList
			v-else
			:items="items"
			:badgePosition="badgePosition"
			:dueFormat="dueFormat"
			:loading="state === 'loading'"
			:error="
				state === 'error'
					? t(
							'launchpad',
							'The work packages could not be loaded. Try again later.',
						)
					: ''
			"
			:emptyLabel="
				scope === 'project'
					? t('launchpad', 'This project has no open work packages')
					: t('launchpad', 'You have no open work packages')
			" />
	</div>
</template>

<script>
import { CnStatusList } from '@conduction/nextcloud-vue'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { OBJECT_PROP } from '../../../constants/propDefinitions.js'
import { loadWorkPackages } from '../../../services/workPackages.js'

/** The badge variants a placement may give a status (CnStatusBadge's set). */
const STATUS_VARIANTS = [
	'default',
	'primary',
	'success',
	'warning',
	'error',
	'info',
	'purple',
	'teal',
]

/**
 * WorkPackagesWidget: the `work-packages` widget (board LpWorkspace "Mijn
 * werkpakketten", LpDepartment "Werkpakketten van het team"). The open
 * OpenProject work packages, due date first, each a link into OpenProject
 * with its status, project and due date. They are read through the official
 * OpenProject integration with the person's own token.
 *
 * `content`: `{ scope, project, limit, statusVariants, noteOpenCount, badgePosition, dueFormat, listLink }`. `scope` `mine`
 * (default) lists the person's own; `project` lists every open one of
 * `project`. `limit` defaults to 4. `statusVariants` maps a status name to a
 * badge variant (`{ "New": "default", "On hold": "warning" }`); a status it
 * does not name, or a variant the badge does not know, keeps `info`.
 * `noteOpenCount` `true` reports "%n open" (the number listed) as the
 * card's header note, after the placement's own `headerNote` with " · ";
 * absent or false reports nothing, as before. `badgePosition` `below` puts
 * each status pill under its title and `dueFormat` `relative` writes a due
 * date as today / tomorrow / a weekday (CnStatusList's props); anything else
 * keeps the list's defaults (`end`, `label`). `listLink` (a label) puts
 * a link to the same list in OpenProject at the card's foot, once read.
 *
 * @spec openspec/changes/work-packages-widget/specs/work-packages-widget/spec.md
 */
export default {
	name: 'WorkPackagesWidget',

	components: { CnStatusList },

	props: {
		/**
		 * The widget is a miniature in Add widget (REQ-WDG-048): it draws
		 * its sample content and sends no request.
		 */
		preview: { type: Boolean, default: false },

		/**
		 * The placement row, which the widget does not read; declared so the
		 * binding every renderer gets does not fall through as an attribute.
		 */
		// eslint-disable-next-line vue/no-unused-properties
		placement: OBJECT_PROP,

		/** Persisted widget content: `{ scope, project, limit, statusVariants, noteOpenCount, badgePosition, dueFormat, listLink }`. */
		content: OBJECT_PROP,
	},

	emits: ['header'],

	data() {
		return { state: 'loading', workPackages: [], connectUrl: '', listUrl: '' }
	},

	computed: {
		/**
		 * @return {string} `mine` or `project`.
		 * @spec openspec/changes/work-packages-widget/specs/work-packages-widget/spec.md#requirement-a-team-page-lists-one-projects-work-packages-req-wp-003
		 */
		scope() {
			return this.content?.scope === 'project' ? 'project' : 'mine'
		},

		/**
		 * @return {string} `below` when the placement asks for it, `end` otherwise.
		 * @spec openspec/changes/work-packages-row-layout/specs/work-packages-widget/spec.md#requirement-a-placement-chooses-the-row-layout-and-due-date-wording-req-wp-007
		 */
		badgePosition() {
			return this.content?.badgePosition === 'below' ? 'below' : 'end'
		},

		/**
		 * @return {string} `relative` when the placement asks for it, `label` otherwise.
		 * @spec openspec/changes/work-packages-row-layout/specs/work-packages-widget/spec.md#requirement-a-placement-chooses-the-row-layout-and-due-date-wording-req-wp-007
		 */
		dueFormat() {
			return this.content?.dueFormat === 'relative' ? 'relative' : 'label'
		},

		/**
		 * The work packages as list items: subject as a link, the project (on a
		 * project list the assignee, as board LpDepartment draws it: the card
		 * already names its project) as detail, the due date and the status.
		 *
		 * @return {Array<object>}
		 * @spec openspec/changes/work-packages-widget/specs/work-packages-widget/spec.md#requirement-the-widget-lists-open-work-packages-due-date-first-req-wp-001
		 */
		items() {
			return this.workPackages.map((workPackage) => ({
				id: String(workPackage.id),
				title: workPackage.subject || `#${workPackage.id}`,
				href: workPackage.url,
				external: true,
				meta:
					this.scope === 'project' && workPackage.assignee
						? workPackage.assignee
						: workPackage.project,
				due: workPackage.dueDate,
				status: workPackage.status
					? {
							label: workPackage.status,
							variant: this.statusVariant(workPackage.status),
						}
					: null,
			}))
		},
	},

	/**
	 * @spec openspec/changes/work-packages-widget/specs/work-packages-widget/spec.md#requirement-the-widget-lists-open-work-packages-due-date-first-req-wp-001
	 * @spec openspec/changes/archive/2026-11-27-add-widget-dialog-with-miniatures/specs/widgets/spec.md#requirement-a-widgets-miniature-is-the-widget-itself-scaled-down-req-wdg-048
	 */
	async created() {
		if (this.preview) {
			return
		}
		const limit = Number(this.content?.limit)
		const result = await loadWorkPackages({
			scope: this.scope,
			project: String(this.content?.project || ''),
			limit: Number.isInteger(limit) && limit > 0 ? limit : 4,
		})
		this.workPackages = result.workPackages
		this.connectUrl = result.connectUrl
		this.listUrl = result.listUrl || ''
		this.state = result.state
		this.reportHeader()
	},

	methods: {
		t,

		/**
		 * Report the card head once the work packages are read: with
		 * `content.noteOpenCount` the number listed as the header note
		 * ("OpenProject · 4 open" when the placement's `headerNote` is
		 * "OpenProject"), and with `content.listLink` (a label, plain or per
		 * language) a link to the same list in OpenProject at the card's
		 * foot. A failed or unconnected read reports nothing; a link without
		 * an OpenProject address is left out.
		 *
		 * @return {void}
		 * @spec openspec/changes/work-packages-open-count-note/specs/work-packages-widget/spec.md#requirement-a-placement-notes-the-number-of-open-work-packages-req-wp-006
		 * @spec openspec/changes/work-packages-list-link/specs/work-packages-widget/spec.md#requirement-a-placement-links-the-card-to-the-list-in-openproject-req-wp-008
		 */
		reportHeader() {
			if (this.state !== 'ok') {
				return
			}
			const header = {}
			if (this.content?.noteOpenCount === true) {
				const count = this.workPackages.length
				const open = n('launchpad', '%n open', '%n open', count)
				const lead =
					typeof this.content?.headerNote === 'string'
						? this.content.headerNote.trim()
						: ''
				header.note = lead === '' ? open : `${lead} · ${open}`
			}
			const label = this.content?.listLink
			if (
				this.listUrl !== ''
				&& label
				&& (typeof label === 'string'
					? label.trim() !== ''
					: typeof label === 'object')
			) {
				header.link = { label, href: this.listUrl }
			}
			if (Object.keys(header).length > 0) {
				this.$emit('header', header)
			}
		},

		/**
		 * The badge variant of a status: the one `content.statusVariants` names
		 * for it, `info` otherwise (and for a variant the badge does not know).
		 *
		 * @param {string} status The status name as OpenProject gives it.
		 * @return {string} A badge variant.
		 * @spec openspec/changes/work-packages-status-variants/specs/work-packages-widget/spec.md#requirement-a-placement-colours-a-status-by-name-req-wp-005
		 */
		statusVariant(status) {
			const map = this.content?.statusVariants
			const variant =
				map
				&& typeof map === 'object'
				&& !Array.isArray(map)
				&& Object.hasOwn(map, status)
					? map[status]
					: null
			return STATUS_VARIANTS.includes(variant) ? variant : 'info'
		},
	},
}
</script>

<style scoped>
.work-packages-widget {
	height: 100%;
	min-height: 0;
	overflow-y: auto;
}

.work-packages-widget__state {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.work-packages-widget__connect {
	display: block;
	margin-top: 8px;
	color: var(--color-primary-element);
	text-decoration: underline;
}
</style>

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The confirm dialogs (boards LpDiscardChanges, LpRemoveWidget,
 * LpDeleteDashboard, LpRestoreVersion) take the shared confirm width role (560 px), not the
 * form role (Ruben, 5 Dec 2026: boards follow the shared roles).
 *
 * @spec openspec/specs/dashboards/spec.md
 */
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import DeleteDashboardDialog from '../DeleteDashboardDialog.vue'
import DiscardChangesDialog from '../DiscardChangesDialog.vue'
import EditDraftLeaveDialog from '../EditDraftLeaveDialog.vue'
import RemoveWidgetDialog from '../RemoveWidgetDialog.vue'
import RestoreVersionDialog from '../RestoreVersionDialog.vue'

const stubs = {
	CnDialog: {
		name: 'CnDialog',
		props: ['name', 'kicker', 'variant', 'width', 'open', 'size'],
		emits: ['closing', 'update:open'],
		template: '<div><slot /><slot name="actions" /></div>',
	},
	NcButton: { emits: ['click'], template: '<button @click="$emit(\'click\')"><slot /></button>' },
}

describe('confirm dialogs use the confirm width role', () => {
	it.each([
		['DiscardChangesDialog', DiscardChangesDialog, {}],
		['RemoveWidgetDialog', RemoveWidgetDialog, { kind: 'widget', name: 'Weather', dashboardName: 'My workplace' }],
		['EditDraftLeaveDialog', EditDraftLeaveDialog, { open: true, mode: 'cancel', count: 1 }],
		['DeleteDashboardDialog', DeleteDashboardDialog, { open: true, name: 'Team' }],
		['RestoreVersionDialog', RestoreVersionDialog, { open: true }],
	])('%s passes width="confirm"', (_name, component, props) => {
		const wrapper = mount(component, { props, global: { stubs } })
		expect(wrapper.findComponent({ name: 'CnDialog' }).props('width')).toBe('confirm')
	})
})

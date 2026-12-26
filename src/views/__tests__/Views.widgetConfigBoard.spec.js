/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The widget configure window follows board LpConfigureWidget: the dashboard's
 * name is its kicker, it never shows a type select (REQ-WDG-010), the
 * widget menu's style action opens the same window, and Announcements has a
 * Preview section.
 *
 * @spec openspec/specs/widgets/spec.md#requirement-widget-picker-req-wdg-010
 */

import fs from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'
import Views from '../Views.vue'
import { getWidgetTypeEntry } from '../../constants/widgetRegistry.js'

const kicker = (state) => Views.computed.customWidgetKicker.call(state)
const source = fs.readFileSync(path.resolve(__dirname, '../Views.vue'), 'utf8')
const modalTag = source.slice(
	source.indexOf('<CnAddWidgetModal'),
	source.indexOf('@submit="saveCustomWidget" />'),
)

describe('Views widget configure window (board LpConfigureWidget)', () => {
	it('passes the active dashboard name as the kicker', () => {
		expect(kicker({ activeDashboard: { name: 'Managementinformatie' } })).toBe(
			'Managementinformatie',
		)
	})

	it('passes an empty kicker without an active dashboard or name', () => {
		expect(kicker({ activeDashboard: null })).toBe('')
		expect(kicker({ activeDashboard: { name: '' } })).toBe('')
	})

	it('opens the window without a type select and with the kicker', () => {
		expect(modalTag).toContain(':typeSelect="false"')
		expect(modalTag).toContain(':kicker="customWidgetKicker"')
	})

	it('opens the configure window from the style action, no separate style window', () => {
		expect(source).toContain('@style="handleContextMenuEdit(item)"')
		expect(source).not.toContain('@style="openStyleEditor(item)"')
	})

	it('edits a placed widget in the kit settings window with its form helpers (hydra 2.3)', () => {
		const settingsTag = source.slice(
			source.indexOf('<CnWidgetSettingsModal'),
			source.indexOf('@delete="deleteWidget" />'),
		)
		for (const prop of [
			':languages=',
			':notices="customWidgetNotices"',
			':uploadFn="iconUploadFn"',
			':fileUploadFn="imageFileUpload"',
			':calendarsFetcher="fetchCalendars"',
		]) {
			expect(settingsTag).toContain(prop)
		}
		expect(modalTag).not.toContain(':editingWidget=')
	})

	it('gives Announcements a Preview section', () => {
		expect(getWidgetTypeEntry('announcements').preview).toBe(true)
	})
})

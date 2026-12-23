/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit tests for `OrgMenuMovedNotice.vue`, the line on General that
 * says where the former organisation menu went (menu-widget task 6).
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import OrgMenuMovedNotice from '../OrgMenuMovedNotice.vue'
import { api } from '../../../services/api.js'
import { logger } from '../../../utils/logger.js'

vi.mock('@nextcloud/l10n', () => ({
	t: (_app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (_m, key) => vars[key] ?? `{${key}}`),
}))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (path, vars = {}) =>
		'/index.php' + path.replace(/\{(\w+)\}/g, (_m, key) => vars[key]),
}))
vi.mock('../../../utils/logger.js', () => ({ logger: { error: vi.fn() } }))
vi.mock('../../../services/api.js', () => ({
	api: { getOrgMenuDashboard: vi.fn() },
}))
vi.mock('@nextcloud/vue', () => ({
	NcNoteCard: { name: 'NcNoteCard', template: '<div class="note"><slot /></div>' },
}))

async function mountNotice() {
	const wrapper = mount(OrgMenuMovedNotice)
	await flushPromises()
	return wrapper
}

/** @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-6 */
describe('OrgMenuMovedNotice', () => {
	beforeEach(() => {
		vi.clearAllMocks()
	})

	it('names the dashboard the menu went to and links to it', async () => {
		api.getOrgMenuDashboard.mockResolvedValue({
			dashboardUuid: 'd-1',
			dashboardName: 'Today',
			dashboardSlug: 'today',
		})

		const wrapper = await mountNotice()

		expect(wrapper.text()).toBe(
			'The organisation menu is now the Menu widget on the dashboard Today',
		)
		expect(
			wrapper
				.find('[data-testid="admin-org-menu-moved-link"]')
				.attributes('href'),
		).toBe('/index.php/apps/launchpad/today')
	})

	it('shows nothing when no menu was migrated', async () => {
		api.getOrgMenuDashboard.mockResolvedValue({
			dashboardUuid: '',
			dashboardName: '',
			dashboardSlug: '',
		})

		const wrapper = await mountNotice()

		expect(wrapper.find('[data-testid="admin-org-menu-moved"]').exists()).toBe(
			false,
		)
	})

	it('shows nothing and logs when the read fails', async () => {
		api.getOrgMenuDashboard.mockRejectedValue(new Error('down'))

		const wrapper = await mountNotice()

		expect(wrapper.find('[data-testid="admin-org-menu-moved"]').exists()).toBe(
			false,
		)
		expect(logger.error).toHaveBeenCalled()
	})
})

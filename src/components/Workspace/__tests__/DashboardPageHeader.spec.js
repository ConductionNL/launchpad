/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A dashboard without a greeting row opens with its name and the slot the
 * "Meer" menu docks into (LpWorkspace, LpIntranet, LpDepartment).
 *
 * @spec openspec/specs/runtime-shell/spec.md#requirement-req-shell-009-no-navigation-panel-the-destinations-are-in-the-more-menu
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import CnSegmentedControl from '@conduction/nextcloud-vue/src/components/CnSegmentedControl/CnSegmentedControl.vue'
import DashboardPageHeader, {
	lastChangedText,
	rightsText,
} from '../DashboardPageHeader.vue'
import { PAGE_HEADER_DOCK_CLASS } from '../../../utils/headerActionsDock.js'

vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal()),
	getCanonicalLocale: () => 'nl',
	getLanguage: () => 'nl',
	t: (_app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (_m, key) => vars[key] ?? ''),
}))

const NOW = new Date(2026, 9, 5, 10, 47)

function mountHeader(props) {
	return mount(DashboardPageHeader, {
		props: {
			dashboard: { name: 'Mijn werkplek', description: '', updatedAt: null },
			...props,
		},
	})
}

describe('DashboardPageHeader', () => {
	it('holds the actions only when the title is a widget in the grid (REQ-TTL-007)', () => {
		const wrapper = mountHeader({
			titleInGrid: true,
			source: 'group',
			permissionLevel: 'view_only',
		})
		expect(wrapper.find('h1').exists()).toBe(false)
		expect(wrapper.find('.launchpad-page-header__meta').exists()).toBe(false)
		expect(wrapper.classes()).toContain('launchpad-page-header--actions')
		expect(wrapper.find('.' + PAGE_HEADER_DOCK_CLASS).exists()).toBe(true)
	})

	it('shows the dashboard name as the page title and a dock slot for the menu', () => {
		const wrapper = mountHeader({})
		expect(wrapper.find('h1').text()).toBe('Mijn werkplek')
		expect(wrapper.find('.' + PAGE_HEADER_DOCK_CLASS).exists()).toBe(true)
	})

	it('has no button of its own: Download, Edit and Add widget are in the More menu (review item 8)', () => {
		for (const props of [
			{},
			{ source: 'group' },
			{ isDefault: true },
			{ permissionLevel: 'view_only' },
		]) {
			const header = mountHeader(props)
			expect(header.findAll('button')).toHaveLength(0)
			expect(header.find('[data-testid="dashboard-download"]').exists()).toBe(
				false,
			)
		}
	})

	it('names a personal dashboard, the one that opens first, and a shared one; a group dashboard has no chip', () => {
		expect(
			mountHeader({ source: 'user' })
				.find('[data-testid="dashboard-page-header-kind"]')
				.text(),
		).toBe('Personal dashboard')
		expect(
			mountHeader({ source: 'user', isDefault: true })
				.find('[data-testid="dashboard-page-header-kind"]')
				.text(),
		).toBe('Personal dashboard · opens first')
		expect(
			mountHeader({ source: 'shared' })
				.find('[data-testid="dashboard-page-header-kind"]')
				.text(),
		).toBe('Shared with you')
		expect(
			mountHeader({ source: 'group' })
				.find('[data-testid="dashboard-page-header-kind"]')
				.exists(),
		).toBe(false)
	})

	// @spec openspec/changes/archive/2026-11-25-dashboard-period-and-download/specs/dashboards/spec.md#requirement-the-header-says-what-dashboard-this-is-and-what-the-reader-may-do-req-dpd-001
	it('names the group of a group dashboard, its display name first, and nothing for the organisation-wide one', () => {
		const kind = (props) =>
			mountHeader(props).find('[data-testid="dashboard-page-header-kind"]')
		const dashboard = {
			name: 'Managementinformatie',
			description: '',
			updatedAt: null,
		}
		expect(
			kind({
				source: 'group',
				dashboard: { ...dashboard, groupId: 'Bedrijfsvoering' },
			}).text(),
		).toBe('Group dashboard of Bedrijfsvoering')
		expect(
			kind({
				source: 'group',
				dashboard: {
					...dashboard,
					groupId: 'bv',
					groupDisplayName: 'Bedrijfsvoering',
				},
			}).text(),
		).toBe('Group dashboard of Bedrijfsvoering')
		expect(
			kind({
				source: 'group',
				dashboard: { ...dashboard, groupId: 'default' },
			}).exists(),
		).toBe(false)
		expect(
			kind({
				source: 'default',
				dashboard: { ...dashboard, groupId: 'default' },
			}).exists(),
		).toBe(false)
	})

	it('joins the description and the last change into the meta line', () => {
		const wrapper = mountHeader({
			source: 'group',
			dashboard: {
				name: 'Intranet Zuiddrecht',
				description: 'Groepsdashboard van Communicatie',
				updatedAt: new Date().toISOString(),
			},
		})
		expect(wrapper.find('.launchpad-page-header__meta').text()).toMatch(
			/^Groepsdashboard van Communicatie · Last changed today \d\d:\d\d$/,
		)
	})
})

// @spec openspec/changes/archive/2026-11-25-dashboard-period-and-download/specs/dashboards/spec.md#requirement-the-header-says-what-dashboard-this-is-and-what-the-reader-may-do-req-dpd-001
describe("the reader's rights in the meta line", () => {
	it('says view only, you may add widgets, and nothing with full rights', () => {
		expect(rightsText('view_only')).toBe('view only')
		expect(rightsText('add_only')).toBe('you may add widgets')
		expect(rightsText('full')).toBe('')
		expect(rightsText(undefined)).toBe('')
	})

	// #3445: everyone reads the start page; its description says what it is.
	it("says nothing on the organisation's start page", () => {
		expect(rightsText('view_only', { slug: 'start', groupId: 'default' })).toBe(
			'',
		)
		expect(rightsText('view_only', { slug: 'start', groupId: 'sales' })).toBe(
			'view only',
		)
		expect(rightsText('view_only', { slug: 'news', groupId: 'default' })).toBe(
			'view only',
		)
	})

	it('reads "Groepsdashboard van Bedrijfsvoering · view only · Last changed today 10:45" for a view-only reader', () => {
		const changed = new Date()
		changed.setHours(10, 45, 0, 0)
		const wrapper = mountHeader({
			source: 'group',
			permissionLevel: 'view_only',
			dashboard: {
				name: 'Managementinformatie',
				description: 'Groepsdashboard van Bedrijfsvoering',
				updatedAt: changed.toISOString(),
			},
		})
		expect(wrapper.find('.launchpad-page-header__meta').text()).toBe(
			'Groepsdashboard van Bedrijfsvoering · view only · Last changed today 10:45',
		)
	})

	it('names adding widgets for an add-only reader', () => {
		const wrapper = mountHeader({
			source: 'shared',
			permissionLevel: 'add_only',
			dashboard: { name: 'Team', description: '', updatedAt: null },
		})
		expect(wrapper.find('.launchpad-page-header__meta').text()).toContain(
			'you may add widgets',
		)
	})

	it('adds nothing for the owner with full rights', () => {
		const wrapper = mountHeader({
			source: 'user',
			dashboard: { name: 'Mijn werkplek', description: '', updatedAt: null },
		})
		expect(wrapper.find('.launchpad-page-header__meta').text()).toBe(
			'Personal dashboard',
		)
	})
})

// @spec openspec/changes/archive/2026-11-25-dashboard-period-and-download/specs/dashboards/spec.md#requirement-a-dashboard-can-have-a-period-that-its-figures-follow-req-dpd-002
describe('the period choice (REQ-DPD-002)', () => {
	it('is absent on a dashboard without dated sources', () => {
		expect(
			mountHeader({}).find('[data-testid="dashboard-period"]').exists(),
		).toBe(false)
	})

	it('offers This month, Quarter and Year and asks the page for the chosen one', async () => {
		const wrapper = mount(DashboardPageHeader, {
			props: {
				dashboard: {
					name: 'Managementinformatie',
					description: '',
					updatedAt: null,
				},
				showsPeriod: true,
				period: 'month',
			},
			global: { components: { CnSegmentedControl } },
		})
		const control = wrapper.find('[data-testid="dashboard-period"]')
		expect(control.exists()).toBe(true)
		const options = control.findAll('button')
		expect(options.map((button) => button.text())).toEqual([
			'This month',
			'Quarter',
			'Year',
		])
		expect(options[0].attributes('aria-checked')).toBe('true')
		await options[1].trigger('click')
		expect(wrapper.emitted('update:period')).toEqual([['quarter']])
	})
})

describe('lastChangedText', () => {
	it('says the time today, the weekday within a week and the date before that', () => {
		expect(
			lastChangedText(new Date(2026, 9, 5, 9, 10).toISOString(), NOW, 'nl'),
		).toBe('Last changed today 09:10')
		expect(
			lastChangedText(new Date(2026, 9, 2, 16, 0).toISOString(), NOW, 'nl'),
		).toBe('Last changed vrijdag')
		expect(
			lastChangedText(new Date(2026, 8, 28, 12, 0).toISOString(), NOW, 'nl'),
		).toBe('Last changed 28 september')
	})

	it('says nothing without a usable date', () => {
		expect(lastChangedText(null, NOW, 'nl')).toBe('')
		expect(lastChangedText('not a date', NOW, 'nl')).toBe('')
	})
})

// @spec openspec/changes/archive/2026-11-25-dashboard-period-and-download/specs/dashboards/spec.md#requirement-a-reader-can-download-the-dashboard-req-dpd-003

describe("the meta line keeps the first-paint shell's description box", () => {
	// The shell prints the description as one flex item; the header must paint
	// no larger text block when it takes over, or that paint becomes the page's
	// largest contentful paint instead of the shell's (first-paint-skeleton).
	it('puts the description in a flex item of its own, the rights and last change in a second one', () => {
		const changed = new Date()
		changed.setHours(10, 45, 0, 0)
		const wrapper = mountHeader({
			source: 'group',
			permissionLevel: 'view_only',
			dashboard: {
				name: 'Managementinformatie',
				description: ' Groepsdashboard van Bedrijfsvoering ',
				updatedAt: changed.toISOString(),
			},
		})
		const items = wrapper.findAll('.launchpad-page-header__meta > span')
		expect(items.map((item) => item.classes()[0])).toEqual([
			'launchpad-page-header__description',
			'launchpad-page-header__rest',
		])
		expect(items[0].text()).toBe('Groepsdashboard van Bedrijfsvoering')
		expect(items[1].classes()).toContain('launchpad-page-header__rest--joined')
		expect(items[1].element.textContent).toBe(
			' · view only · Last changed today 10:45',
		)
	})

	it('starts the line with the rights when there is no description', () => {
		const wrapper = mountHeader({
			source: 'group',
			permissionLevel: 'view_only',
			dashboard: {
				name: 'Managementinformatie',
				description: '',
				updatedAt: null,
			},
		})
		expect(wrapper.find('.launchpad-page-header__description').exists()).toBe(
			false,
		)
		const rest = wrapper.find('.launchpad-page-header__rest')
		expect(rest.element.textContent).toBe('view only')
		expect(rest.classes()).not.toContain('launchpad-page-header__rest--joined')
	})
})

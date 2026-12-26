/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The announcement form edits a stored announcement on the Announcements tab
 * (announcements-managed-in-settings REQ-ANN-006).
 *
 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
 * @spec openspec/changes/archive/2026-11-29-admin-sections-one-pattern/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
 */

import { mount } from '@vue/test-utils'
import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it, vi } from 'vitest'
vi.mock('../../services/announcementsApi.js', () => ({
	announcementsApi: {
		groups: vi.fn(async () => []),
		reach: vi.fn(async () => 0),
		reachFor: vi.fn(),
		publish: vi.fn(),
		create: vi.fn(),
		update: vi.fn(),
	},
}))
vi.mock('../../utils/logger.js', () => ({
	logger: { error: vi.fn(), warn: vi.fn() },
}))

import AnnouncementDialog, {
	formFromAnnouncement,
	storedLanguages,
	toLocalInput,
} from '../AnnouncementDialog.vue'

describe('AnnouncementDialog editing', () => {
	it('turns a stored time into a datetime-local value and back', () => {
		const local = toLocalInput('2026-12-01T08:30:00Z')
		expect(local).toMatch(/^2026-12-0[12]T\d\d:30$/)
		expect(new Date(local).toISOString()).toBe('2026-12-01T08:30:00.000Z')
		expect(toLocalInput(null)).toBe('')
		expect(toLocalInput('nonsense')).toBe('')
	})

	it('fills the categories from the list, else the single category (REQ-ANN-020)', () => {
		expect(
			formFromAnnouncement({ category: 'HR', categories: ['HR', 'IT'] })
				.categories,
		).toEqual(['HR', 'IT'])
		expect(formFromAnnouncement({ category: 'HR' }).categories).toEqual(['HR'])
	})

	it('fills the form from a stored announcement', () => {
		const form = formFromAnnouncement({
			kind: 'notice',
			title: 'Onderhoud',
			body: 'Zaterdag',
			category: null,
			targetGroups: ['Burgerzaken'],
			level: 'warning',
			allowComments: false,
			expiresAt: '2026-12-01T12:00:00Z',
			requiresConfirmation: 1,
			confirmBefore: '2026-11-30T22:59:00Z',
		})
		expect(form.kind).toBe('notice')
		expect(form.title).toBe('Onderhoud')
		expect(form.categories).toEqual([])
		expect(form.targetGroups).toEqual(['Burgerzaken'])
		expect(form.requiresConfirmation).toBe(true)
		expect(form.confirmBefore).toMatch(/^2026-1[12]-\d\d$/)
		expect(form.publishAt).toBe('')
	})

	it('starts from the stored announcement and names the heading', () => {
		const t = (_app, text) => text
		const stored = { uuid: 'abc', title: 'X', expiresAt: null }
		const data = AnnouncementDialog.data.call({ announcement: stored })
		expect(data.uuid).toBe('abc')
		expect(data.form.title).toBe('X')
		expect(AnnouncementDialog.data.call({ announcement: null }).uuid).toBe('')
		expect(
			AnnouncementDialog.computed.heading.call({ announcement: stored, t }),
		).toBe('Edit announcement')
	})

	it('keeps the language maps and the primary language in the form (REQ-ATL-002)', () => {
		const stored = {
			uuid: 'abc',
			language: 'en',
			languages: ['en', 'nl'],
			title: { en: 'Maintenance', nl: 'Onderhoud' },
			body: 'Saturday.',
		}
		const form = formFromAnnouncement(stored)
		expect(form.language).toBe('en')
		expect(form.title).toEqual({ en: 'Maintenance', nl: 'Onderhoud' })
		expect(storedLanguages(stored)).toEqual(['en', 'nl'])
		expect(storedLanguages({ language: 'nl' })).toEqual(['nl'])
	})

	it('adds a language, makes it primary without a text changing language, and removes one (REQ-ATL-003)', () => {
		const vm = {
			form: { language: 'nl', title: 'Onderhoud', body: '' },
			languages: ['nl'],
			activeLanguage: 'nl',
			removingLanguage: null,
		}
		AnnouncementDialog.methods.addLanguage.call(vm, 'en')
		expect(vm.languages).toEqual(['nl', 'en'])
		expect(vm.activeLanguage).toBe('en')

		AnnouncementDialog.methods.makePrimary.call(vm, 'en')
		expect(vm.form.language).toBe('en')
		expect(vm.form.title).toEqual({ nl: 'Onderhoud' })

		vm.form.title = { nl: 'Onderhoud', en: 'Maintenance' }
		vm.removingLanguage = 'nl'
		AnnouncementDialog.methods.removeLanguage.call(vm, 'nl')
		expect(vm.form.title).toBe('Maintenance')
		expect(vm.languages).toEqual(['en'])
		expect(vm.removingLanguage).toBe(null)
	})

	it('names each language with how complete it is, and previews the active language', () => {
		const vm = {
			form: {
				language: 'nl',
				title: { nl: 'Onderhoud', en: 'Maintenance' },
				body: 'Zaterdag.',
			},
			languages: ['nl', 'en'],
			activeLanguage: 'en',
			languageName: (code) => code.toUpperCase(),
		}
		vm.languageState = AnnouncementDialog.computed.languageState.call(vm)
		expect(vm.languageState).toEqual({
			active: 'en',
			primary: 'nl',
			available: ['nl', 'en'],
		})
		expect(
			AnnouncementDialog.computed.languageOptions
				.call(vm)
				.map((option) => option.meta),
		).toEqual(['Primary language', '1 of 2'])
		expect(AnnouncementDialog.computed.titleMissing.call(vm)).toBe(false)
		vm.payload = { title: vm.form.title, body: vm.form.body }
		const preview = AnnouncementDialog.computed.previewItem.call(vm)
		expect(preview.title).toBe('Maintenance')
		expect(preview.body).toBe('Zaterdag.')
	})

	it('reads Save for a stored announcement, Publish or Schedule for a new one', () => {
		const label = (announcement, scheduled) =>
			AnnouncementDialog.computed.primaryLabel.call({
				announcement,
				scheduled,
			})
		expect(label({ uuid: 'abc' }, true)).toBe('Save')
		expect(label(null, false)).toBe('Publish')
		expect(label(null, true)).toBe('Schedule')
	})
})

describe('AnnouncementDialog in the dialog shell (board LpEditAnnouncement)', () => {
	const source = readFileSync(join(__dirname, '../AnnouncementDialog.vue'), 'utf8')

	it('is a CnDialog with the Announcements kicker, never a form in the page', () => {
		expect(source).toContain('<CnDialog')
		expect(source).toContain(":kicker=\"t('launchpad', 'Announcements')\"")
		expect(source).not.toContain('inline:')
		expect(source).not.toContain('NcModal')
	})

	const stubs = {
		CnDialog: {
			name: 'CnDialog',
			props: ['name', 'kicker'],
			emits: ['closing'],
			template: '<div><slot /><slot name="footer" /></div>',
		},
		NcButton: {
			props: ['disabled'],
			emits: ['click'],
			template:
				'<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
		},
		NcSelect: true,
		NcTextField: true,
		NcTextArea: true,
		NcCheckboxRadioSwitch: true,
		AnnouncementCard: true,
		NoticeBanner: true,
		DiscardChangesDialog: {
			name: 'DiscardChangesDialog',
			emits: ['discard', 'keep'],
			template: '<div data-testid="discard-changes-dialog" />',
		},
	}
	const mountDialog = (announcement) =>
		mount(AnnouncementDialog, {
			props: { announcement },
			global: {
				stubs,
				mocks: {
					t: (_app, text) => text,
					n: (_app, one, many, count) => (count === 1 ? one : many),
				},
			},
		})

	it("puts End now and Delete in the footer of a stored announcement, and closes on the shell's close", async () => {
		vi.useFakeTimers({ now: new Date('2026-11-29T12:00:00Z') })
		const stored = {
			uuid: 'abc',
			title: 'X',
			status: 'published',
			publishAt: '2026-11-01T00:00:00Z',
			expiresAt: '2026-12-31T00:00:00Z',
		}
		const wrapper = mountDialog(stored)
		expect(wrapper.findComponent({ name: 'CnDialog' }).props('name')).toBe(
			'Edit announcement',
		)
		expect(wrapper.find('[data-test="editor-end"]').exists()).toBe(true)
		await wrapper.find('[data-test="editor-delete"]').trigger('click')
		expect(wrapper.emitted('delete')).toHaveLength(1)
		wrapper.findComponent({ name: 'CnDialog' }).vm.$emit('closing')
		expect(wrapper.emitted('close')).toHaveLength(1)
		vi.useRealTimers()
	})

	it('has no End now or Delete for a new announcement', () => {
		const wrapper = mountDialog(null)
		expect(wrapper.findComponent({ name: 'CnDialog' }).props('name')).toBe(
			'New announcement',
		)
		expect(wrapper.find('[data-test="editor-delete"]').exists()).toBe(false)
		expect(wrapper.find('[data-test="editor-end"]').exists()).toBe(false)
	})

	it('closes at once on Cancel when nothing changed', async () => {
		const wrapper = mountDialog(null)
		await wrapper.find('[data-test="editor-cancel"]').trigger('click')
		expect(wrapper.emitted('close')).toHaveLength(1)
		expect(wrapper.find('[data-testid="discard-changes-dialog"]').exists()).toBe(
			false,
		)
	})

	it('asks to discard unsaved changes on Cancel or Escape, and keeps the form on Keep editing', async () => {
		const wrapper = mountDialog({
			uuid: 'abc',
			title: 'X',
			status: 'draft',
			expiresAt: null,
		})
		wrapper.vm.form.title = 'X changed'
		await wrapper.find('[data-test="editor-cancel"]').trigger('click')
		const ask = wrapper.findComponent({ name: 'DiscardChangesDialog' })
		expect(ask.exists()).toBe(true)
		expect(wrapper.emitted('close')).toBeUndefined()

		ask.vm.$emit('keep')
		await wrapper.vm.$nextTick()
		expect(
			wrapper.findComponent({ name: 'DiscardChangesDialog' }).exists(),
		).toBe(false)
		expect(wrapper.vm.form.title).toBe('X changed')

		wrapper.findComponent({ name: 'CnDialog' }).vm.$emit('closing')
		await wrapper.vm.$nextTick()
		wrapper.findComponent({ name: 'DiscardChangesDialog' }).vm.$emit('discard')
		expect(wrapper.emitted('close')).toHaveLength(1)
	})
})

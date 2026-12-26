/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * VersionViewBar, the bar of board LpViewVersion: which version the page
 * shows, what colleagues see, Back and Restore (REQ-VERSUI-006).
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import VersionViewBar from '../VersionViewBar.vue'

vi.mock('@nextcloud/l10n', () => ({
	getCanonicalLocale: () => 'en-GB',
	t: (_app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (_m, k) => vars[k] ?? `{${k}}`),
}))

vi.mock('@conduction/nextcloud-vue', () => ({
	NcButton: {
		name: 'NcButton',
		props: ['disabled', 'variant'],
		emits: ['click'],
		template:
			'<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
	},
	NcNoteCard: {
		name: 'NcNoteCard',
		props: ['type'],
		template:
			'<div class="notecard" :data-type="type"><slot name="icon" /><slot /></div>',
	},
}))

const VERSION = {
	versionNumber: 12,
	createdAt: '2026-09-28 07:05:00',
	createdBy: 'femke',
	createdByName: 'Femke de Wit',
}
const PUBLISHED = { versionNumber: 14, createdAt: '2026-10-02 14:40:00' }

describe('VersionViewBar', () => {
	it('names the version, its author and the version colleagues see', async () => {
		const wrapper = mount(VersionViewBar, {
			props: { version: VERSION, published: PUBLISHED, canRestore: true },
		})
		const text = wrapper.find('[data-testid="version-view-bar-text"]').text()
		expect(text).toMatch(
			/You are viewing the version of Monday 28 September, \d\d:05 by Femke de Wit\./,
		)
		expect(text).toContain(
			'Only you see this view; colleagues see the version of Friday 2 October.',
		)

		await wrapper.find('[data-testid="version-view-back"]').trigger('click')
		await wrapper.find('[data-testid="version-view-restore"]').trigger('click')
		expect(wrapper.emitted('back')).toHaveLength(1)
		expect(wrapper.emitted('restore')).toHaveLength(1)
	})

	it('says when the shown version is the published one, or when nothing is published', () => {
		expect(
			mount(VersionViewBar, {
				props: { version: PUBLISHED, published: PUBLISHED },
			}).text(),
		).toContain('This is the version colleagues see.')
		expect(
			mount(VersionViewBar, {
				props: { version: VERSION, published: null },
			}).text(),
		).toContain('colleagues see nothing until a version is published.')
	})

	it('offers no Restore for the newest version', () => {
		const wrapper = mount(VersionViewBar, {
			props: { version: VERSION, published: PUBLISHED, canRestore: false },
		})
		expect(wrapper.find('[data-testid="version-view-restore"]').exists()).toBe(
			false,
		)
	})

	it('is the shared info notice with its buttons inside, under the text', () => {
		const card = mount(VersionViewBar, {
			props: { version: VERSION, published: PUBLISHED, canRestore: true },
		}).find('.notecard')
		expect(card.attributes('data-type')).toBe('info')
		expect(
			card
				.find(
					'.launchpad-version-bar__actions [data-testid="version-view-back"]',
				)
				.exists(),
		).toBe(true)
	})
})

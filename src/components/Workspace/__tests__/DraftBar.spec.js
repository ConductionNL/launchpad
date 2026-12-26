/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DraftBar, the bar of board LpDraft in its four situations (publisher,
 * someone who may not publish, scheduled draft, edit mode), and when it is
 * not shown (publication-is-a-version REQ-PUB-007). The dashboard fields are
 * Dashboard::jsonSerialize's publication fields from the change's design.
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import DraftBar from '../DraftBar.vue'

vi.mock('@nextcloud/l10n', () => ({
	getCanonicalLocale: () => 'en-GB',
	// Like @nextcloud/l10n, an object value is read through its `value`, so null throws.
	t: (_app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (_m, k) =>
			k in vars
				? typeof vars[k] === 'object'
					? `${vars[k].value}`
					: `${vars[k]}`
				: `{${k}}`,
		),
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

const PUBLISHED = {
	versionNumber: 14,
	createdAt: '2026-10-02 14:40:00',
	createdBy: 'femke',
	publishedAt: '2026-10-02 15:00:00',
}
const DRAFT = {
	versionNumber: 15,
	createdAt: '2026-10-05 08:12:00',
	createdBy: 'pieter',
}

/**
 * @param {object} fields Fields over a dashboard with a published version and a draft.
 * @return {object} The dashboard.
 */
function dashboard(fields = {}) {
	return {
		uuid: 'd',
		userId: 'femke',
		ownerDisplayName: 'Femke de Wit',
		publicationStatus: 'published',
		publishedVersion: PUBLISHED,
		draftVersion: DRAFT,
		scheduledVersion: null,
		hasDraft: true,
		canPublish: true,
		hasReaders: true,
		...fields,
	}
}

/**
 * @param {object} props The bar's props.
 * @return {object} The wrapper.
 */
function mountBar(props) {
	return mount(DraftBar, { props: { canView: true, ...props } })
}

describe('DraftBar', () => {
	it('a publisher reads which version colleagues see and gets View published version, Schedule and Publish now', async () => {
		const wrapper = mountBar({ dashboard: dashboard() })
		expect(wrapper.attributes('data-situation')).toBe('publisher')
		const text = wrapper.find('[data-testid="draft-bar-text"]').text()
		expect(text).toContain('You are working in a draft.')
		expect(text).toContain(
			'Colleagues still see the version of Friday 2 October until you publish.',
		)

		await wrapper.find('[data-testid="draft-bar-publish"]').trigger('click')
		await wrapper.find('[data-testid="draft-bar-schedule"]').trigger('click')
		await wrapper
			.find('[data-testid="draft-bar-view-published"]')
			.trigger('click')
		expect(wrapper.emitted('publish')).toHaveLength(1)
		expect(wrapper.emitted('schedule')).toHaveLength(1)
		expect(wrapper.emitted('viewPublished')[0]).toEqual([14])
	})

	it('someone who may not publish gets no buttons and reads who can publish', () => {
		const wrapper = mountBar({ dashboard: dashboard({ canPublish: false }) })
		expect(wrapper.attributes('data-situation')).toBe('editor')
		expect(wrapper.text()).toContain(
			'Only Femke de Wit or an administrator can publish.',
		)
		expect(wrapper.find('[data-testid="draft-bar-publish"]').exists()).toBe(
			false,
		)
		expect(wrapper.find('[data-testid="draft-bar-schedule"]').exists()).toBe(
			false,
		)
		expect(
			wrapper.find('[data-testid="draft-bar-view-published"]').exists(),
		).toBe(true)
	})

	it('on a group dashboard without an owner someone who may not publish reads that an administrator can', () => {
		const wrapper = mountBar({
			dashboard: dashboard({
				canPublish: false,
				userId: null,
				ownerDisplayName: null,
			}),
		})
		expect(wrapper.attributes('data-situation')).toBe('editor')
		expect(wrapper.text()).toContain('Only an administrator can publish.')
	})

	it('a scheduled draft names its moment and offers Change schedule and Publish now', () => {
		const wrapper = mountBar({
			dashboard: dashboard({
				scheduledVersion: {
					versionNumber: 15,
					publishAt: '2099-10-12 06:00:00',
				},
			}),
		})
		expect(wrapper.attributes('data-situation')).toBe('scheduled')
		expect(wrapper.classes()).toContain('launchpad-draft-bar--scheduled')
		const text = wrapper.text()
		expect(text).toMatch(/This draft goes live on .*12 October, \d\d:00\./)
		expect(text).toContain(
			'Until then colleagues see the version of Friday 2 October.',
		)
		expect(wrapper.find('[data-testid="draft-bar-schedule"]').text()).toBe(
			'Change schedule',
		)
		expect(
			wrapper.find('[data-testid="draft-bar-view-published"]').exists(),
		).toBe(false)
	})

	it('in edit mode it sits under the edit bar with Save and publish only', async () => {
		const wrapper = mountBar({
			dashboard: dashboard({ hasDraft: false, draftVersion: null }),
			inEditMode: true,
		})
		expect(wrapper.attributes('data-situation')).toBe('edit')
		expect(wrapper.text()).toContain('You are editing a draft.')
		expect(wrapper.text()).toContain(
			'Save keeps your changes in the draft; publish afterwards, or both at once.',
		)
		expect(wrapper.find('[data-testid="draft-bar-publish"]').exists()).toBe(
			false,
		)
		await wrapper.find('[data-testid="draft-bar-save-publish"]').trigger('click')
		expect(wrapper.emitted('saveAndPublish')).toHaveLength(1)
	})

	it('in edit mode someone who may not publish reads the bar without a button', () => {
		const wrapper = mountBar({
			dashboard: dashboard({ canPublish: false }),
			inEditMode: true,
		})
		expect(wrapper.find('[data-testid="draft-bar"]').exists()).toBe(true)
		expect(wrapper.find('[data-testid="draft-bar-save-publish"]').exists()).toBe(
			false,
		)
	})

	it('shows nothing when the newest version is published, without readers, or from a server without versions', () => {
		expect(
			mountBar({
				dashboard: dashboard({ hasDraft: false, draftVersion: null }),
			})
				.find('[data-testid="draft-bar"]')
				.exists(),
		).toBe(false)
		expect(
			mountBar({
				dashboard: dashboard({
					hasDraft: false,
					draftVersion: null,
					hasReaders: false,
				}),
				inEditMode: true,
			})
				.find('[data-testid="draft-bar"]')
				.exists(),
		).toBe(false)
		expect(
			mountBar({ dashboard: { uuid: 'd', publicationStatus: 'draft' } })
				.find('[data-testid="draft-bar"]')
				.exists(),
		).toBe(false)
		expect(
			mountBar({ dashboard: null }).find('[data-testid="draft-bar"]').exists(),
		).toBe(false)
	})

	it('a draft that was never published says colleagues do not see the dashboard yet', () => {
		const wrapper = mountBar({
			dashboard: dashboard({ publishedVersion: null }),
		})
		expect(wrapper.text()).toContain(
			'Colleagues do not see this dashboard until you publish.',
		)
		expect(
			wrapper.find('[data-testid="draft-bar-view-published"]').exists(),
		).toBe(false)
	})

	it('offers no View published version while the page cannot show a version', () => {
		const wrapper = mountBar({ dashboard: dashboard(), canView: false })
		expect(
			wrapper.find('[data-testid="draft-bar-view-published"]').exists(),
		).toBe(false)
	})

	it('is the shared warning notice in every situation but a scheduled draft, which is the info notice', () => {
		const type = (props) =>
			mountBar(props).find('.notecard').attributes('data-type')
		expect(type({ dashboard: dashboard() })).toBe('warning')
		expect(type({ dashboard: dashboard({ canPublish: false }) })).toBe('warning')
		expect(type({ dashboard: dashboard(), inEditMode: true })).toBe('warning')
		expect(
			type({
				dashboard: dashboard({
					scheduledVersion: {
						versionNumber: 15,
						publishAt: '2099-10-12 06:00:00',
					},
				}),
			}),
		).toBe('info')
	})

	it('puts its buttons inside the notice, under the text', () => {
		const card = mountBar({ dashboard: dashboard() }).find('.notecard')
		expect(card.find('[data-testid="draft-bar-text"]').exists()).toBe(true)
		expect(
			card
				.find(
					'.launchpad-draft-bar__actions [data-testid="draft-bar-publish"]',
				)
				.exists(),
		).toBe(true)
	})
})

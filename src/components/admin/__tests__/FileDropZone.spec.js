/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { mount } from '@vue/test-utils'
import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it } from 'vitest'
import FileDropZone from '../FileDropZone.vue'

function mountZone() {
	return mount(FileDropZone, {
		props: {
			text: 'Drop an export file here.',
			accept: '.zip',
			inputTest: 'import-file-input',
		},
		global: { stubs: { NcButton: { template: '<button><slot /></button>' } } },
	})
}

describe('FileDropZone', () => {
	it('shows the line that says what to drop and a Choose file button', () => {
		const wrapper = mountZone()
		expect(wrapper.find('.file-drop-zone__text').text()).toBe(
			'Drop an export file here.',
		)
		expect(wrapper.find('[data-test="file-drop-zone-choose"]').text()).toBe(
			'Choose file',
		)
		expect(
			wrapper.find('[data-test="import-file-input"]').attributes('accept'),
		).toBe('.zip')
	})

	it('emits a dropped file and names it', async () => {
		const wrapper = mountZone()
		const file = new File(['zip'], 'export.zip')
		await wrapper.trigger('dragover')
		expect(wrapper.classes()).toContain('file-drop-zone--dragging')
		await wrapper.trigger('drop', { dataTransfer: { files: [file] } })
		expect(wrapper.emitted('select')[0]).toEqual([file])
		expect(wrapper.find('[data-test="file-drop-zone-name"]').text()).toBe(
			'export.zip',
		)
		expect(wrapper.classes()).not.toContain('file-drop-zone--dragging')
	})

	it('emits a chosen file', async () => {
		const wrapper = mountZone()
		const file = new File(['zip'], 'chosen.zip')
		const input = wrapper.find('[data-test="import-file-input"]')
		Object.defineProperty(input.element, 'files', {
			value: [file],
			configurable: true,
		})
		await input.trigger('change')
		expect(wrapper.emitted('select')[0]).toEqual([file])
	})

	it('sets its instruction as centred body text across the card, never larger than a section title (#3471)', () => {
		const style = readFileSync(
			join(__dirname, '../FileDropZone.vue'),
			'utf8',
		).split('<style scoped>')[1]
		const text = style.match(/\.file-drop-zone__text \{([^}]*)\}/)[1]
		expect(text).toContain('font-size: var(--default-font-size, 15px)')
		expect(text).toContain('font-weight: normal')
		expect(text).toContain('text-align: center')
		expect(style.match(/\.file-drop-zone \{([^}]*)\}/)[1]).toContain(
			'align-self: stretch',
		)
	})
})

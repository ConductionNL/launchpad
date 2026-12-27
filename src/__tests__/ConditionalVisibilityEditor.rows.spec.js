/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The visibility editor's row bookkeeping: which rules are includes and which
 * excludes, the two sections and their headings per match mode, whether a rule
 * is saved, unsaved or still only in the draft, and which rows are open for
 * editing. The component's own computed values and methods run with its
 * imports stood in for.
 *
 * @spec openspec/specs/conditional-visibility/spec.md
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('@conduction/nextcloud-vue', () => ({ NcButton: {}, NcLoadingIcon: {}, NcSelect: {}, NcTextField: {} }))
vi.mock('@nextcloud/auth', () => ({ getCurrentUser: () => null }))
vi.mock('@nextcloud/l10n', () => ({ getLanguage: () => 'en', t: (app, text) => text }))
vi.mock('vue-material-design-icons/Eye.vue', () => ({ default: {} }))
vi.mock('vue-material-design-icons/EyeOff.vue', () => ({ default: {} }))
vi.mock('vue-material-design-icons/Plus.vue', () => ({ default: {} }))
vi.mock('../components/Widgets/VisibilityRuleRow.vue', () => ({ default: {} }))
vi.mock('../composables/useVisibilityPreview.js', () => ({ previewRuleId: (rule) => rule.id, useVisibilityPreview: () => ({ state: {} }) }))
vi.mock('../services/api.js', () => ({ api: {} }))
vi.mock('../utils/logger.js', () => ({ logger: {} }))

const { default: editor } = await import('../components/Widgets/ConditionalVisibilityEditor.vue')

const INCLUDE = { id: 1, isInclude: true }
const EXCLUDE = { id: 2, isInclude: false }
const IMPLICIT = { id: 3 }
const UNSAVED = { id: null, _localKey: 7 }
const DRAFTED = { id: null, _localKey: 8, _inDraft: true }

/**
 * A stand-in instance with the editor's computed values as getters and its methods bound.
 *
 * @param {object} state Fields laid over the empty state.
 * @return {object} The instance.
 */
function instance(state = {}) {
	const vm = { rules: [], matchMode: 'any', busyKeys: {}, editingKeys: {}, ...state }
	for (const [name, fn] of Object.entries(editor.computed)) {
		Object.defineProperty(vm, name, { get: () => fn.call(vm) })
	}
	for (const [name, fn] of Object.entries(editor.methods)) {
		vm[name] = fn.bind(vm)
	}
	return vm
}

describe('ConditionalVisibilityEditor rules', () => {
	it('splits the rules into includes and excludes, a rule without a flag being an include', () => {
		const vm = instance({ rules: [INCLUDE, EXCLUDE, IMPLICIT] })

		expect(vm.includeRules).toEqual([INCLUDE, IMPLICIT])
		expect(vm.excludeRules).toEqual([EXCLUDE])
		expect(vm.isEmpty).toBe(false)
		expect(instance().isEmpty).toBe(true)
	})

	it('offers the two match modes', () => {
		expect(instance().matchModes.map((mode) => mode.id)).toEqual(['all', 'any'])
	})

	it('words the include heading by the match mode and adds the exclude section', () => {
		const rules = [INCLUDE, EXCLUDE]

		const all = instance({ rules, matchMode: 'all' }).sections
		const any = instance({ rules, matchMode: 'any' }).sections

		expect(all.map((section) => section.id)).toEqual(['include', 'exclude'])
		expect(all[0].heading).toBe('Show when ALL of these match')
		expect(any[0].heading).toBe('Show when ANY of these match')
		expect(any[1].heading).toBe('Hide when ANY of these match')
	})

	it('leaves out a section with no rules', () => {
		expect(instance({ rules: [INCLUDE] }).sections.map((section) => section.id)).toEqual(['include'])
		expect(instance({ rules: [EXCLUDE] }).sections.map((section) => section.id)).toEqual(['exclude'])
		expect(instance().sections).toEqual([])
	})
})

describe('ConditionalVisibilityEditor row state', () => {
	it('keys a saved row by its id and a new row by its local key', () => {
		const vm = instance()

		expect(vm.rowKey({ id: 5 })).toBe('id-5')
		expect(vm.rowKey({ id: 0 })).toBe('id-0')
		expect(vm.rowKey(UNSAVED)).toBe('local-7')
	})

	it('tracks which rows are busy', () => {
		const vm = instance()

		vm.setRowBusy(INCLUDE, true)
		expect(vm.isRowBusy(INCLUDE)).toBe(true)
		expect(vm.isRowBusy(EXCLUDE)).toBe(false)

		vm.setRowBusy(INCLUDE, false)
		expect(vm.isRowBusy(INCLUDE)).toBe(false)
	})

	it('calls a rule unsaved only when it has no id and is not in the draft', () => {
		const vm = instance()

		expect(vm.isUnsaved(UNSAVED)).toBe(true)
		expect(vm.isUnsaved(DRAFTED)).toBe(false)
		expect(vm.isUnsaved(INCLUDE)).toBe(false)
	})

	it('reports an unsaved rule among the rules', () => {
		expect(instance({ rules: [INCLUDE, UNSAVED] }).hasUnsavedRule).toBe(true)
		expect(instance({ rules: [INCLUDE, DRAFTED] }).hasUnsavedRule).toBe(false)
	})

	it('opens a new row for editing and lets a saved row be toggled open and shut', () => {
		const vm = instance()

		expect(vm.isEditing(UNSAVED)).toBe(true)
		expect(vm.isEditing(INCLUDE)).toBe(false)

		vm.toggleEdit(INCLUDE)
		expect(vm.isEditing(INCLUDE)).toBe(true)
		expect(vm.isEditing(EXCLUDE)).toBe(false)

		vm.toggleEdit(INCLUDE)
		expect(vm.isEditing(INCLUDE)).toBe(false)
	})
})

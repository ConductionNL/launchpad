/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The workspace page shows an older version read-only (REQ-VERSUI-006,
 * board LpViewVersion): the snapshot's widgets replace the shown ones,
 * nothing is editable, the address carries ?version=, Back writes nothing,
 * Restore makes a draft, and a refusal keeps the current version. The
 * draft bar's Publish now and Save and publish (REQ-PUB-007) are here too.
 */

import { showError, showSuccess } from '@nextcloud/dialogs'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { api } from '../../services/api.js'

vi.mock('../../services/api.js', () => ({
	api: {
		fetchVersion: vi.fn(),
		listVersions: vi.fn(),
		restoreVersion: vi.fn(),
		publishDashboard: vi.fn(),
	},
}))
vi.mock('@nextcloud/dialogs', () => ({
	showError: vi.fn(),
	showSuccess: vi.fn(),
	showInfo: vi.fn(),
}))

let Views

const SNAPSHOT = JSON.stringify({
	dashboard: { name: 'Intranet' },
	placements: [{ id: 7, widgetId: 'notes', isVisible: 1 }],
})

/**
 * @param {object} fields Host fields over an owner on dashboard `d`.
 * @return {object} host
 */
function makeHost(fields = {}) {
	const host = {
		activeDashboard: {
			id: 1,
			uuid: 'd',
			publishedVersion: {
				versionNumber: 14,
				createdAt: '2026-10-02 14:40:00',
			},
		},
		permissionLevel: 'full',
		viewedVersion: null,
		restorePrompt: false,
		restoringViewed: false,
		isEditMode: false,
		isConfigModalOpen: true,
		configSaveError: '',
		widgetPlacements: [{ id: 1, widgetId: 'mail', isVisible: 1 }],
		presence: { stop: vi.fn() },
		switchDashboard: vi.fn(),
		...fields,
	}
	for (const [name, fn] of Object.entries(Views.methods)) {
		if (!(name in host)) {
			host[name] = fn.bind(host)
		}
	}
	for (const name of [
		'canEdit',
		'viewedVersionLabel',
		'publishedVersionOfActive',
	]) {
		Object.defineProperty(host, name, {
			get: () => Views.computed[name].call(host),
		})
	}
	return host
}

beforeEach(async () => {
	setActivePinia(createPinia())
	vi.clearAllMocks()
	window.history.replaceState(null, '', '/apps/launchpad/intranet')
	api.fetchVersion.mockResolvedValue({
		data: {
			version: {
				versionNumber: 12,
				createdAt: '2026-09-28 07:05:00',
				createdBy: 'femke',
			},
			snapshot: SNAPSHOT,
		},
	})
	api.listVersions.mockResolvedValue({
		data: {
			versions: [
				{ versionNumber: 15 },
				{ versionNumber: 14 },
				{ versionNumber: 12 },
			],
		},
	})
	Views = (await import('../Views.vue')).default
})

describe('Views: viewing an older version', () => {
	it('REQ-VERSUI-006: shows the version read-only with its number, closes the settings and puts it in the address', async () => {
		const host = makeHost()
		await host.viewVersion(12)

		expect(api.fetchVersion).toHaveBeenCalledWith('d', 12)
		expect(host.viewedVersion.placements).toEqual([
			{ id: 7, widgetId: 'notes', isVisible: 1 },
		])
		expect(host.viewedVersion.newest).toBe(15)
		expect(host.isConfigModalOpen).toBe(false)
		expect(host.canEdit).toBe(false)
		expect(host.viewedVersionLabel).toBe('Version 12 of 15')
		expect(host.publishedVersionOfActive.versionNumber).toBe(14)
		expect(window.location.search).toBe('?version=12')
	})

	it('REQ-VERSUI-006: Back returns to the current version and writes nothing', async () => {
		const host = makeHost()
		await host.viewVersion(12)
		host.backToCurrentVersion()

		expect(host.viewedVersion).toBeNull()
		expect(host.canEdit).toBe(true)
		expect(window.location.search).toBe('')
		expect(api.restoreVersion).not.toHaveBeenCalled()
	})

	it('REQ-VERSUI-006: a refused version (403, 404) keeps the current version and says so', async () => {
		api.fetchVersion.mockRejectedValue(
			Object.assign(new Error('forbidden'), { response: { status: 403 } }),
		)
		const host = makeHost()
		await host.viewVersion(12)

		expect(host.viewedVersion).toBeNull()
		expect(showError).toHaveBeenCalledWith('This version could not be opened.')
		expect(window.location.search).toBe('')
	})

	it('REQ-VERSUI-006: leaving edit mode is asked first, and staying keeps the page as it is', async () => {
		const host = makeHost({
			isEditMode: true,
			confirmLeaveDraft: vi.fn().mockResolvedValue(false),
			leaveEditMode: vi.fn(),
		})
		await host.viewVersion(12)
		expect(api.fetchVersion).not.toHaveBeenCalled()
		expect(host.viewedVersion).toBeNull()
	})

	it('REQ-VERSUI-003: Restore this version restores it as a draft and shows the current version', async () => {
		api.restoreVersion.mockResolvedValue({ data: {} })
		const host = makeHost()
		await host.viewVersion(12)
		host.restorePrompt = true
		await host.restoreViewedVersion()

		expect(api.restoreVersion).toHaveBeenCalledWith('d', 12)
		expect(api.publishDashboard).not.toHaveBeenCalled()
		expect(host.viewedVersion).toBeNull()
		expect(host.restorePrompt).toBe(false)
		expect(showSuccess).toHaveBeenCalledWith(
			'Version 12 restored as a draft. Publish the draft to show it to colleagues.',
		)
		expect(host.switchDashboard).toHaveBeenCalledWith(1)
	})

	it('REQ-VERSUI-003: a failed restore keeps the version shown and says so', async () => {
		api.restoreVersion.mockRejectedValue(new Error('down'))
		const host = makeHost()
		await host.viewVersion(12)
		await host.restoreViewedVersion()

		expect(host.viewedVersion).not.toBeNull()
		expect(showError).toHaveBeenCalledWith('The version could not be restored.')
		expect(host.restoringViewed).toBe(false)
	})
})

describe('Views: the draft bar', () => {
	it('REQ-PUB-007: Publish now publishes the active dashboard once', async () => {
		api.publishDashboard.mockResolvedValue({
			data: { dashboard: { uuid: 'd', hasDraft: false } },
		})
		const host = makeHost({ publishingDraft: false })
		await Promise.all([host.onDraftPublish(), host.onDraftPublish()])
		expect(api.publishDashboard).toHaveBeenCalledTimes(1)
		expect(api.publishDashboard).toHaveBeenCalledWith('d')
		expect(host.publishingDraft).toBe(false)
	})

	it('REQ-PUB-007: Schedule opens the dashboard settings on the Publication tab', () => {
		const host = makeHost({ isConfigModalOpen: false })
		host.openPublicationTab()
		expect(host.isConfigModalOpen).toBe(true)
		expect(host.configModalInitialTab).toBe('publication')
	})

	it('REQ-PUB-007: Save and publish asks the save to publish as well', async () => {
		const saveDraft = vi.fn().mockResolvedValue({ saved: true })
		const host = makeHost({
			savingDraft: false,
			saveDraft,
			leaveEditMode: vi.fn(),
		})
		await host.onSaveEdit({ publish: true })
		expect(saveDraft).toHaveBeenCalledWith({ publish: true })
		await host.onSaveEdit()
		expect(saveDraft).toHaveBeenLastCalledWith({ publish: false })
	})
})

describe('Views: switching dashboard ends the view of a version (#3479)', () => {
	it('goes back to the current version when another dashboard opens, and not when the same one does', () => {
		const handler = Views.watch['activeDashboard.uuid'].handler
		const host = {
			viewedVersion: { dashboardUuid: 'u-1', version: {} },
			backToCurrentVersion: vi.fn(),
			openFilterSession: vi.fn(),
			recordViewEventDebounced: vi.fn(),
			recordViewEventAfterLoad: vi.fn(),
			historyBooted: false,
		}

		handler.call(host, 'u-1')
		expect(host.backToCurrentVersion).not.toHaveBeenCalled()

		handler.call(host, 'u-2')
		expect(host.backToCurrentVersion).toHaveBeenCalledTimes(1)
	})
})

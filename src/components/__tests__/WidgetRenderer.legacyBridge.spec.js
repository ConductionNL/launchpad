/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * #3781: with the legacy widget bridge off an older-type widget's script is
 * not on the page; the card says it is not available at once, instead of
 * trying for ten seconds and staying blank. With the bridge on nothing changes.
 *
 * @spec openspec/specs/widgets/spec.md
 */

import { readFileSync as readRaw } from 'node:fs'
import { join } from 'node:path'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { squash } from '../../test-helpers/squash.js'

const readFileSync = (...args) => squash(readRaw(...args))

const bridge = vi.hoisted(() => ({ on: true, callback: false }))
vi.mock('../../utils/loadInitialState.js', () => ({
	isLegacyWidgetBridgeOn: () => bridge.on,
}))
vi.mock('../../services/widgetBridge.js', () => ({
	widgetBridge: { hasWidgetCallback: () => bridge.callback },
}))
vi.mock('../../utils/logger.js', () => ({
	logger: { debug: vi.fn(), error: vi.fn(), warn: vi.fn() },
}))

const { default: WidgetRenderer } = await import('../WidgetRenderer.vue')

/**
 * A renderer instance with its methods bound and the mount path spied.
 *
 * @return {object}
 */
function instance() {
	const ctx = {
		widget: { id: 'dossiq_cases', itemApiVersions: [] },
		legacyUnavailable: false,
		settle: vi.fn(),
		mountLegacyWidget: vi.fn(),
		$emit: vi.fn(),
		$nextTick: (cb) => {
			if (cb) {
				cb()
			}
			return Promise.resolve()
		},
	}
	ctx.initLegacyWidget = WidgetRenderer.methods.initLegacyWidget.bind(ctx)
	return ctx
}

describe('WidgetRenderer: older-type widget and the legacy widget bridge (#3781)', () => {
	beforeEach(() => {
		bridge.on = true
		bridge.callback = false
	})

	it('with the bridge off shows the unavailable state at once and settles', async () => {
		bridge.on = false
		const ctx = instance()
		await ctx.initLegacyWidget()
		expect(ctx.legacyUnavailable).toBe(true)
		expect(ctx.settle).toHaveBeenCalled()
		expect(ctx.mountLegacyWidget).not.toHaveBeenCalled()
	})

	it('with the bridge off tells the card it is unavailable, so the card drops its footer links (#3781 recheck)', async () => {
		bridge.on = false
		const ctx = instance()
		await ctx.initLegacyWidget()
		expect(ctx.$emit).toHaveBeenCalledWith('unavailable')
	})

	it('with the bridge on tries to mount as before', async () => {
		vi.useFakeTimers()
		const ctx = instance()
		const done = ctx.initLegacyWidget()
		await vi.runAllTimersAsync()
		await done
		vi.useRealTimers()
		expect(ctx.legacyUnavailable).toBe(false)
		expect(ctx.mountLegacyWidget).toHaveBeenCalled()
	})

	it('with the bridge off still mounts a widget whose script did register', async () => {
		bridge.on = false
		bridge.callback = true
		vi.useFakeTimers()
		const ctx = instance()
		const done = ctx.initLegacyWidget()
		await vi.runAllTimersAsync()
		await done
		vi.useRealTimers()
		expect(ctx.legacyUnavailable).toBe(false)
		expect(ctx.mountLegacyWidget).toHaveBeenCalled()
	})

	it('draws the unavailable state before the mount container', () => {
		const source = readFileSync(join(__dirname, '../WidgetRenderer.vue'), 'utf8')
		const unavailable = source.indexOf('v-else-if="legacyUnavailable"')
		expect(unavailable).toBeGreaterThan(-1)
		expect(unavailable).toBeLessThan(
			source.indexOf('ref="legacyWidgetContainer"'),
		)
		expect(source).toContain(
			"t('launchpad', 'An administrator has switched off the legacy widget bridge that this widget needs.')",
		)
	})
})

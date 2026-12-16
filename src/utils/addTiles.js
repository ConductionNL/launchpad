// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>

/**
 * The choices of the Add tiles dialog (REQ-TILE-043): what each section
 * offers as a tile, which tiles a dashboard already holds, and the chosen
 * tiles without duplicates.
 *
 * A choice is `{key, kind, tile}`: `kind` is `tile` for an ordinary tile
 * (`{title, icon, iconType, linkType, linkValue}`) or `app` (an App or link tile in app mode) for a
 * discovered app (`{appId}`). The key is what makes two choices the same
 * tile: the link for a tile, the app for an app tile.
 *
 * @spec openspec/changes/archive/2026-11-27-add-tiles-dialog/specs/tiles/spec.md#requirement-the-add-tiles-dialog-req-tile-043
 */

import { translate as t } from '@nextcloud/l10n'
import { tileFromCatalogueApp } from './discoveredTile.js'
import { readerDateLocale } from './readerDateLocale.js'

/**
 * The key of an ordinary tile: its link type and value; an app tile and an
 * app-link tile to the same app share it.
 *
 * @param {{linkType?: string, linkValue?: string}} tile The tile.
 * @return {string} the key.
 * @spec openspec/changes/archive/2026-11-27-add-tiles-dialog/specs/tiles/spec.md#requirement-the-add-tiles-dialog-req-tile-043
 */
export function tileKey(tile) {
	const type = String(tile?.linkType || 'url')
	let value = String(tile?.linkValue || '')
	if (type === 'app') {
		value = value.replace(/^\/apps\//, '').replace(/\/$/, '')
	}
	return `${type}:${value}`
}

/**
 * The keys of the tiles a dashboard already holds.
 *
 * @param {Array<object>} placements The dashboard's placements.
 * @return {Set<string>} the keys.
 * @spec openspec/changes/archive/2026-11-27-add-tiles-dialog/specs/tiles/spec.md#requirement-the-add-tiles-dialog-req-tile-043
 */
export function existingTileKeys(placements) {
	const keys = new Set()
	for (const placement of placements || []) {
		const appMode =
			placement?.widgetId === 'app-tile'
			|| (placement?.widgetId === 'tile' && placement.content?.mode === 'app')
		if (appMode && placement.content?.appId) {
			keys.add(
				tileKey({ linkType: 'app', linkValue: placement.content.appId }),
			)
		} else if (placement?.tileLinkType) {
			keys.add(
				tileKey({
					linkType: placement.tileLinkType,
					linkValue: placement.tileLinkValue,
				}),
			)
		}
	}
	return keys
}

/**
 * A catalogue entry as a choice.
 *
 * @param {object} app The catalogue entry.
 * @return {{key: string, kind: string, tile: object}} the choice.
 * @spec openspec/changes/archive/2026-11-27-add-tiles-dialog/specs/tiles/spec.md#requirement-the-add-tiles-dialog-req-tile-043
 */
export function catalogueChoice(app) {
	const tile = tileFromCatalogueApp(app)
	return { key: tileKey(tile), kind: 'tile', tile }
}

/**
 * A discovered app as a choice: its own app tile.
 *
 * @param {{appId: string}} app The discovered app.
 * @return {{key: string, kind: string, tile: object}} the choice.
 * @spec openspec/changes/archive/2026-11-27-add-tiles-dialog/specs/tiles/spec.md#requirement-tiles-for-services-found-on-the-server-req-tile-044
 */
export function discoveredChoice(app) {
	return {
		key: tileKey({ linkType: 'app', linkValue: app.appId }),
		kind: 'app',
		tile: { appId: String(app.appId) },
	}
}

/**
 * A service found on the server as a choice: a web-address tile to it.
 *
 * @param {{name: string, url: string}} service The found service (`GET /api/tiles/found-services`).
 * @return {{key: string, kind: string, tile: object}} the choice.
 * @spec openspec/changes/archive/2026-11-27-add-tiles-dialog/specs/tiles/spec.md#requirement-tiles-for-services-found-on-the-server-req-tile-044
 */
export function foundServiceChoice(service) {
	const tile = {
		title: String(service?.name || ''),
		icon: 'icon-link',
		iconType: 'class',
		linkType: 'url',
		linkValue: String(service?.url || ''),
	}
	return { key: tileKey(tile), kind: 'tile', tile }
}

/**
 * An office pack tile as a choice: one tile of its own.
 *
 * @param {{title: string, linkType: string, linkValue: string, icon?: string, iconType?: string}} pack The pack tile.
 * @return {{key: string, kind: string, tile: object}} the choice.
 * @spec openspec/changes/archive/2026-11-27-add-tiles-dialog/specs/tiles/spec.md#requirement-the-add-tiles-dialog-req-tile-043
 */
export function officeChoice(pack) {
	const tile = {
		title: String(pack.title || ''),
		icon: pack.icon || '',
		iconType: pack.iconType === 'url' ? 'url' : 'class',
		linkType: pack.linkType,
		linkValue: String(pack.linkValue || ''),
	}
	return { key: tileKey(tile), kind: 'tile', tile }
}

/**
 * The chosen tiles to add: one per key, leaving out what the dashboard holds.
 *
 * @param {Array<{key: string}>} choices The chosen choices, in order.
 * @param {Set<string>} existing The keys on the dashboard.
 * @return {Array<{key: string, kind: string, tile: object}>} the tiles to add.
 * @spec openspec/changes/archive/2026-11-27-add-tiles-dialog/specs/tiles/spec.md#requirement-the-add-tiles-dialog-req-tile-043
 */
export function tilesToAdd(choices, existing = new Set()) {
	const seen = new Set(existing)
	const out = []
	for (const choice of choices || []) {
		if (!choice?.key || seen.has(choice.key)) {
			continue
		}
		seen.add(choice.key)
		out.push(choice)
	}
	return out
}

/**
 * How a catalogue app signs on: with the person's Nextcloud account, by
 * single sign-on, or on the site itself.
 *
 * @param {{linkType?: string, signOn?: string}} app The catalogue entry.
 * @return {'nextcloud'|'sso'|'own'} the kind.
 * @spec openspec/changes/archive/2026-11-27-add-tiles-dialog/specs/tiles/spec.md#requirement-the-add-tiles-dialog-req-tile-043
 */
export function signOnKind(app) {
	if (app?.signOn === 'sso') {
		return 'sso'
	}
	return app?.linkType === 'app' ? 'nextcloud' : 'own'
}

/**
 * The line beside a found service: its state, its port and when it was found.
 *
 * @param {{state: string, port: number, foundAt: number}} service The found service.
 * @return {string} e.g. "Running · port 3000 · found 27/11/2026, 06:10".
 * @spec openspec/changes/archive/2026-11-27-add-tiles-dialog/specs/tiles/spec.md#requirement-tiles-for-services-found-on-the-server-req-tile-044
 */
export function foundServiceMeta(service) {
	const state =
		service.state === 'running'
			? t('launchpad', 'Running')
			: t('launchpad', 'Not responding')
	const parts = [
		state,
		t('launchpad', 'port {port}', { port: String(service.port) }),
	]
	if (Number(service.foundAt) > 0) {
		const when = new Date(Number(service.foundAt) * 1000).toLocaleString(
			readerDateLocale(),
			{
				dateStyle: 'short',
				timeStyle: 'short',
			},
		)
		parts.push(t('launchpad', 'found {time}', { time: when }))
	}
	return parts.join(' · ')
}

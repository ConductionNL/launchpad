/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * How embed tokens name what they show (#3863, #3865): one name for a
 * widget in the token form, the admin Embed tokens list and Dashboard
 * settings → Sharing, the title the dashboard shows (`resolveWidgetTitle`),
 * and a revocation reason in the words the Revoke dialog offers.
 *
 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md
 */

import { t } from '@nextcloud/l10n'
import { getActivePinia } from 'pinia'
import { useWidgetStore } from '../stores/widgets.js'
import { allChildren, childLabel, childSubjectId } from './containerChildren.js'
import { resolveWidgetTitle } from './widgetTitle.js'

/**
 * The Nextcloud Dashboard widget catalog the page has loaded, so a widget
 * from another app is named by its title ("Recent statuses"). Empty where
 * no store runs.
 *
 * @return {Array<object>} `{id, title}` entries.
 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md
 */
export function widgetCatalog() {
	return getActivePinia() ? useWidgetStore().availableWidgets : []
}

/**
 * Load the widget catalog and the widget type registry when the page has
 * none yet (the admin settings page), so widget names resolve there too:
 * the registry names Launchpad's own types (#3863). Resolves once both are
 * in; a caller sets the placements it names after that.
 *
 * @return {Promise<void>}
 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md
 */
export async function ensureWidgetCatalog() {
	const registry = import('../constants/widgetRegistry.js').catch(() => null)
	if (getActivePinia()) {
		const store = useWidgetStore()
		if (store.availableWidgets.length === 0 && !store.loading) {
			await store.loadAvailableWidgets()
		}
	}
	await registry
}

/**
 * Every embeddable widget of a dashboard, with its name: the placements and,
 * REQ-WDG-050, the widgets inside a well or tabs widget, named by their trail.
 *
 * @param {Array<object>} placements The dashboard's widget placements.
 * @param {Array<object>} catalog The Nextcloud Dashboard widget catalog.
 * @return {Array<{id: (number|string), label: string}>}
 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md
 */
export function embedWidgetOptions(placements, catalog = []) {
	const options = []
	for (const placement of placements ?? []) {
		const label = resolveWidgetTitle(placement, catalog)
		options.push({ id: placement.id, label })
		for (const { child, trail } of allChildren(placement.content)) {
			const id = childSubjectId(placement.id, child)
			if (id !== '') {
				options.push({
					id,
					label: [label, ...trail, childLabel(child)].join(' › '),
				})
			}
		}
	}
	return options
}

/**
 * The name of the widget a token shows, or '' when it is not among these
 * placements.
 *
 * @param {number|string} subjectId The token's subject id.
 * @param {Array<object>} placements Widget placements to look in.
 * @param {Array<object>} catalog The Nextcloud Dashboard widget catalog.
 * @return {string}
 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md
 */
export function embedWidgetName(subjectId, placements, catalog = []) {
	const option = embedWidgetOptions(placements, catalog).find(
		(item) => String(item.id) === String(subjectId),
	)
	return option?.label ?? ''
}

/**
 * A revocation reason in the Revoke dialog's words; an unknown code as is.
 *
 * @param {string} reason The stored reason code.
 * @return {string}
 * @spec openspec/changes/embedded-analytics/specs/embedded-analytics/spec.md
 */
export function revokeReasonLabel(reason) {
	const labels = {
		compromised: t('launchpad', 'The token was exposed'),
		no_longer_needed: t('launchpad', 'No longer needed'),
		host_decommissioned: t('launchpad', 'The embedding site is gone'),
		other: t('launchpad', 'Other'),
	}
	return labels[reason] ?? String(reason ?? '')
}

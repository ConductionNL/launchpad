/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Points the library's Nextcloud widget components at Launchpad's own routes
 * (`GET /api/widgets`, `GET /api/widgets/items`), which are backed by core's
 * widget registry. Without this they call the Dashboard app's OCS API, which
 * answers 404 when that app is disabled.
 *
 * @spec openspec/specs/widgets/spec.md
 */

import { setNcWidgetSource } from '@conduction/nextcloud-vue'
import { api } from '../services/api.js'

/**
 * Configure the library's widget source to read through Launchpad's API.
 *
 * @return {void}
 */
export function configureNcWidgetSource() {
	setNcWidgetSource({
		async list() {
			const response = await api.getAvailableWidgets()
			return response.data
		},
		async items({ ids, limit }) {
			const response = await api.getWidgetItems(ids, limit)
			return response.data
		},
	})
}

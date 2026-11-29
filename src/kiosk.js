/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Kiosk player entry (/apps/launchpad/kiosk/{token}). Boots the full-screen
 * KioskPlayerView with the token from the URL. No login is required; the
 * player reads the playlist as JSON from the same route.
 *
 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
 */

// The shared widget catalog, so a card on the screen carries the name the
// dashboard page gives it (resolveWidgetTitle). See public.js.
import { registerBuiltinDashboardWidgets } from '@conduction/nextcloud-vue'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { createApp, h } from 'vue'
import KioskPlayerView from './views/KioskPlayerView.vue'

import './publicPath.js'
import './styles/kiosk.css'
// The dashboard page's card and tile rules, so the screen draws them alike.
import './styles/workspace.css'

registerBuiltinDashboardWidgets()

const pathSegments = window.location.pathname.replace(/\/+$/, '').split('/')
const token = pathSegments[pathSegments.length - 1] || ''

const app = createApp({
	name: 'LaunchpadKioskRoot',
	render: () => h(KioskPlayerView, { token }),
})

app.mixin({ methods: { t, n } })
app.mount('#kiosk-vue')

export default app

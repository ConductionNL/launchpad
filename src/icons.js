/*!
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import AccountPlusOutline from 'vue-material-design-icons/AccountPlusOutline.vue'
import AlertCircleOutline from 'vue-material-design-icons/AlertCircleOutline.vue'
import BookOpenVariantOutline from 'vue-material-design-icons/BookOpenVariantOutline.vue'
import CalendarCheckOutline from 'vue-material-design-icons/CalendarCheckOutline.vue'
import CalendarClock from 'vue-material-design-icons/CalendarClock.vue'
import CalendarPlus from 'vue-material-design-icons/CalendarPlus.vue'
import CalendarToday from 'vue-material-design-icons/CalendarToday.vue'
import ChartBoxOutline from 'vue-material-design-icons/ChartBoxOutline.vue'
import ChartLine from 'vue-material-design-icons/ChartLine.vue'
import ChartTimelineVariant from 'vue-material-design-icons/ChartTimelineVariant.vue'
import ClipboardCheckOutline from 'vue-material-design-icons/ClipboardCheckOutline.vue'
import ClockPlusOutline from 'vue-material-design-icons/ClockPlusOutline.vue'
import CogOutline from 'vue-material-design-icons/CogOutline.vue'
import EmailPlusOutline from 'vue-material-design-icons/EmailPlusOutline.vue'
import FileExportOutline from 'vue-material-design-icons/FileExportOutline.vue'
import FileReplaceOutline from 'vue-material-design-icons/FileReplaceOutline.vue'
import History from 'vue-material-design-icons/History.vue'
import KeyOutline from 'vue-material-design-icons/KeyOutline.vue'
import MapMarkerPath from 'vue-material-design-icons/MapMarkerPath.vue'
import PaletteOutline from 'vue-material-design-icons/PaletteOutline.vue'
import PowerPlugOutline from 'vue-material-design-icons/PowerPlugOutline.vue'
import SendOutline from 'vue-material-design-icons/SendOutline.vue'
import ServerNetwork from 'vue-material-design-icons/ServerNetwork.vue'
import ShieldKeyOutline from 'vue-material-design-icons/ShieldKeyOutline.vue'
import Sitemap from 'vue-material-design-icons/Sitemap.vue'
import StoreOutline from 'vue-material-design-icons/StoreOutline.vue'
import TicketOutline from 'vue-material-design-icons/TicketOutline.vue'
import TimerPlayOutline from 'vue-material-design-icons/TimerPlayOutline.vue'
import ViewDashboardOutline from 'vue-material-design-icons/ViewDashboardOutline.vue'

/**
 * MDI icons LaunchPad's manifests name, keyed by the PascalCase name used
 * in `src/manifest.json` and `lib/Settings/launchpad_register.json`.
 *
 * This map is not decoration. `CnIcon` resolves a manifest icon name ONLY
 * through the registry `registerIcons()` populates, and it has no fallback
 * for a name it cannot find — an unregistered name renders NOTHING: no
 * glyph, no placeholder, no console error. So every name that appears as an
 * `icon` in a manifest has to appear here too, and the two lists have to be
 * kept in step by hand.
 *
 * Importing the icons individually (rather than pulling in the whole
 * vue-material-design-icons package) is what keeps the bundle small — the
 * package ships several thousand components.
 *
 * @see openspec/architecture — ADR-077 (semantic icon vocabulary)
 * @type {Record<string, import('vue').Component>}
 */
export const LAUNCHPAD_ICONS = {
	// Menu: "Dashboards" + the register's Dashboard schema (ADR-077 Tier A
	// concept `dashboard`).
	BookOpenVariantOutline,
	ChartBoxOutline,
	MapMarkerPath,
	Sitemap,
	StoreOutline,
	ViewDashboardOutline,
	// Menu: "Templates" (Tier B concept `template`).
	FileReplaceOutline,
	// Menu: "Settings" (Tier A concept `settings`).
	CogOutline,
	// Menu and header action: "Integrations" (adopt-connection-registry).
	PowerPlugOutline,
	// Schema and widget icons named in lib/Settings/launchpad_register.json,
	// register.d/*.json and src/manifest.json: unregistered, they rendered
	// nothing (hydra gate-60, ADR-077 rule 3).
	CalendarClock,
	ChartLine,
	ChartTimelineVariant,
	ClipboardCheckOutline,
	FileExportOutline,
	History,
	KeyOutline,
	PaletteOutline,
	SendOutline,
	ShieldKeyOutline,
	// Placement menu actions (content.menuActions) of the seeded boards and
	// templates (widget-menu-actions): CnIcon renders them in the reader menu.
	AccountPlusOutline,
	AlertCircleOutline,
	CalendarCheckOutline,
	CalendarPlus,
	CalendarToday,
	ClockPlusOutline,
	EmailPlusOutline,
	ServerNetwork,
	TicketOutline,
	TimerPlayOutline,
}

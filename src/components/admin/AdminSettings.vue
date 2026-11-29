<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="launchpad-admin">
		<!-- The board look: the shell draws the h1, the path line and the
		     Documentatie button, and lays its sections out as cards in two
		     columns (board LpBeheerAlgemeen). The shell's own `look` switches
		     the board look on. The page sits in Nextcloud's settings
		     framework (`/settings/admin/launchpad`, REQ-ADM-032); the open
		     tab is the URL fragment, which the shell keeps (`tabInFragment`).
		     The version card comes first on General (Restart setup, Tour).
		     Board LpBeheerAlgemeen: one column of cards, and the card reads
		     "Configured version <v>, up to date" without an application-name
		     row (launchpad has no separate configuration version, so the
		     installed version is the configured one). -->
		<CnAdminSettingsShell
			ref="shell"
			appId="launchpad"
			appName="Launchpad"
			look="board"
			:title="pageTitle"
			docUrl="https://launchpad.conduction.nl/docs/intro"
			:breadcrumbs="breadcrumbs"
			:breadcrumbNote="breadcrumbNote"
			:showVersionCard="false"
			compact
			:sectionColumns="1"
			:showReimport="false"
			:showUpdateButton="true"
			:tabs="beheerTabs"
			tabsVariant="underline"
			tabInFragment
			lazyTabs
			@tabChange="onTabChange">
			<!-- REQ-ADM-034: the Announcements tab, the one a delegated
			     announcements manager holds. -->
			<template #tab-announcements>
				<AnnouncementsTab />
			</template>
			<!-- Each tab draws its own content in the shell's `tab-<id>` slot.
			     With `lazyTabs` the shell mounts only the open tab's slot: it
			     fetches fresh on each visit, and the page does not load all
			     tabs at once. General's panel holds, like every other tab's,
			     all of its content: the version card, the setup wizard banner
			     (REQ-WIZ-001) and its cards (board LpBeheerAlgemeen). -->
			<template #tab-general>
				<CnVersionInfoCard
					v-if="showsVersionCard"
					appName="Launchpad"
					look="board"
					:appVersion="appVersion"
					:configuredVersion="appVersion"
					:isUpToDate="true"
					:description="t('launchpad', 'About this Launchpad installation.')"
					:showAppName="false"
					inlineUpToDate
					compact
					data-testid="admin-version-card">
					<!-- REQ-ADM-032: the version card's own actions: Restart setup, the
					     admin tour and the documentation, with what a restart does
					     under them (board LpBeheerAlgemeen). -->
					<template #actions>
						<NcButton
							variant="secondary"
							data-testid="admin-version-restart-setup"
							@click="openWizard">
							{{ t('launchpad', 'Restart setup') }}
						</NcButton>
						<NcButton
							v-if="adminTour"
							variant="secondary"
							data-testid="admin-version-tour"
							@click="startAdminTour">
							{{ t('launchpad', 'Admin tour') }}
						</NcButton>
						<NcButton
							variant="secondary"
							href="https://launchpad.conduction.nl/docs/intro"
							target="_blank"
							rel="noopener noreferrer"
							data-testid="admin-version-documentation">
							{{ t('launchpad', 'Documentation') }}
						</NcButton>
						<p class="launchpad-admin__restart-hint" data-testid="admin-version-restart-hint">
							{{ t('launchpad', 'Restart setup takes you from welcome to done again: groups, sample dashboards and roles. Your current dashboards stay.') }}
						</p>
					</template>
					<!-- Board LpBeheerAlgemeen: support and the Nextcloud version among the facts. -->
					<template #additional-items>
						<div class="cn-version-info__item" data-testid="admin-version-support">
							<span class="cn-version-info__label">{{ t('launchpad', 'Support') }}</span>
							<span class="cn-version-info__value">
								<a href="mailto:support@conduction.nl">support@conduction.nl</a>, {{ t('launchpad', 'for an SLA') }} <a href="mailto:sales@conduction.nl">sales@conduction.nl</a>
							</span>
						</div>
						<div v-if="nextcloudVersion" class="cn-version-info__item" data-testid="admin-version-nextcloud">
							<span class="cn-version-info__label">{{ t('launchpad', 'Nextcloud') }}</span>
							<span class="cn-version-info__value">{{ nextcloudVersion }}</span>
						</div>
					</template>
				</CnVersionInfoCard>
				<div
					v-if="wizardState && !wizardState.complete"
					class="launchpad-admin__wizard-banner"
					data-test="setup-wizard-banner">
					<div>
						<strong>{{ t('launchpad', 'Run setup wizard') }}</strong>
						<p>
							{{
								t(
									'launchpad',
									'Get your intranet started: configure groups, install demo data, and set up admin roles.',
								)
							}}
						</p>
					</div>
					<NcButton
						variant="secondary"
						data-test="setup-wizard-open"
						@click="openWizard">
						{{ t('launchpad', 'Run setup wizard') }}
					</NcButton>
				</div>
				<!-- A completed setup re-runs from the version card's Restart
				     setup (REQ-WIZ-011); board LpBeheerAlgemeen draws no second
				     button above the card. -->
				<!-- Algemeen (board LpBeheerAlgemeen): the organisation-wide
				     defaults, group-shared dashboards and the default-app note,
				     each a card of the shell's grid. -->
				<CnSettingsSection
					:name="t('launchpad', 'Default settings')"
					:description="t('launchpad', 'Apply to everyone, unless a role says otherwise.')"
					data-testid="admin-default-settings">

				<div class="launchpad-admin__field">
					<NcSelect
						v-model="settings.defaultPermissionLevel"
						:inputLabel="t('launchpad', 'Default permission level')"
						:options="permissionOptions"
						label="label"
						trackBy="id"
						:clearable="false" />
				</div>

				<NcCheckboxRadioSwitch
					type="switch"
					:modelValue="settings.allowUserDashboards"
					data-testid="admin-allow-user-dashboards"
					@update:modelValue="settings.allowUserDashboards = $event">
					{{ t('launchpad', 'Allow users to create custom dashboards') }}
				</NcCheckboxRadioSwitch>
				<p class="launchpad-admin__hint launchpad-admin__hint--inline">
					{{
						t(
							'launchpad',
							'Off: everyone works from the dashboards the administration prepares. Existing personal dashboards remain visible and editable.',
						)
					}}
				</p>

				<NcCheckboxRadioSwitch
					type="switch"
					:modelValue="settings.allowMultipleDashboards"
					@update:modelValue="settings.allowMultipleDashboards = $event">
					{{ t('launchpad', 'Allow users to have multiple dashboards') }}
				</NcCheckboxRadioSwitch>

				<!-- drill-down-cross-widget-filter REQ-CWF-010: off by default;
				     only later filter changes are recorded. -->
				<NcCheckboxRadioSwitch
					type="switch"
					:modelValue="settings.filterTelemetryEnabled"
					data-testid="admin-filter-telemetry-enabled"
					@update:modelValue="settings.filterTelemetryEnabled = $event">
					{{ t('launchpad', 'Record how dashboard filters are used') }}
				</NcCheckboxRadioSwitch>
				<p class="launchpad-admin__hint launchpad-admin__hint--inline">
					{{
						t(
							'launchpad',
							'When on, applying, resetting or bookmarking dashboard filters records which dimensions were filtered, never the values. Earlier filter changes are not recorded.',
						)
					}}
				</p>

				<div class="launchpad-admin__field">
					<NcSelect
						v-model="settings.defaultGridColumns"
						:inputLabel="t('launchpad', 'Default grid columns')"
						:options="gridColumnOptions"
						:clearable="false" />
				</div>

				<!-- dashboard-quota-limits REQ-QUOTA-001: numeric governance
				     quotas. `0` = unlimited (no enforcement). -->
				<!-- Board LpBeheerAlgemeen: the two limits side by side. -->
				<div class="launchpad-admin__quota-row">
				<div
					class="launchpad-admin__field"
					data-testid="admin-quota-dashboards">
					<NcTextField
						v-model="settings.maxDashboardsPerUser"
						type="number"
						min="0"
						max="10000"
						:label="t('launchpad', 'Maximum dashboards per user')"
						@update:modelValue="
							onQuotaInput('maxDashboardsPerUser', $event)
						" />
					<p class="launchpad-admin__hint launchpad-admin__hint--inline">
						{{
							t(
								'launchpad',
								'0 = unlimited. Lowering a limit never deletes existing dashboards; it only blocks new ones until users are back under the limit.',
							)
						}}
					</p>
				</div>

				<div
					class="launchpad-admin__field"
					data-testid="admin-quota-widgets">
					<NcTextField
						v-model="settings.maxWidgetsPerDashboard"
						type="number"
						min="0"
						max="10000"
						:label="t('launchpad', 'Maximum widgets per dashboard')"
						@update:modelValue="
							onQuotaInput('maxWidgetsPerDashboard', $event)
						" />
					<p class="launchpad-admin__hint launchpad-admin__hint--inline">
						{{
							t(
								'launchpad',
								'0 = unlimited. Counts placements on a single dashboard. Admin template rollout and compulsory widgets are exempt.',
							)
						}}
					</p>
				</div>
				</div>
				<div class="launchpad-admin__card-actions">
					<NcButton
						variant="primary"
						data-testid="admin-default-settings-save"
						:disabled="savingDefaults"
						@click="saveDefaults">
						{{ t('launchpad', 'Save') }}
					</NcButton>
				</div>
				</CnSettingsSection>

				<!-- Board LpBeheerAlgemeen: 'Launchpad as default app' is its own
				     card with its own Save (REQ-PSP-003: on by default; switching
				     it off gives the default app back). -->
				<CnSettingsSection
					:name="t('launchpad', 'Launchpad as default app')"
					data-testid="admin-default-app">
					<NcCheckboxRadioSwitch
						type="switch"
						:modelValue="settings.defaultAppEnabled"
						data-testid="admin-default-app-enabled"
						@update:modelValue="settings.defaultAppEnabled = $event">
						{{ t('launchpad', 'Open LaunchPad after signing in') }}
					</NcCheckboxRadioSwitch>
					<p class="launchpad-admin__hint launchpad-admin__hint--inline">
						{{
							t(
								'launchpad',
								'Instead of the Nextcloud dashboard. The start page is Today, unless someone chose another start dashboard. A default app chosen by the administrator is kept.',
							)
						}}
					</p>
					<div class="launchpad-admin__card-actions">
						<NcButton
							variant="primary"
							data-testid="admin-default-app-save"
							:disabled="savingDefaultApp"
							@click="saveDefaultApp">
							{{ t('launchpad', 'Save') }}
						</NcButton>
					</div>
				</CnSettingsSection>

				<!-- REQ-ASET-021: the outside websites widgets may embed or fetch from. -->
				<LazyMount rootMargin="0px" :eager="opensOnSection">
					<AllowedSitesSettings />
				</LazyMount>

				<!-- Board LpBeheerAlgemeen: Custom CSS follows Allowed websites; the
				     undrawn cards come after. -->
				<!-- Administrator CSS, cleaned and scoped on save (REQ-THM-003). -->
				<CnSettingsSection :name="t('launchpad', 'Custom CSS')">
					<LazyMount rootMargin="0px" :eager="opensOnSection">
						<AdminCustomCss />
					</LazyMount>
				</CnSettingsSection>

				<!-- REQ-TILE-044: the services on the server Add tiles may list. -->
				<LazyMount rootMargin="0px" :eager="opensOnSection">
					<DiscoverableServicesSettings />
				</LazyMount>

				<!-- launcher-tile-launch-types: program schemes and sign-on templates. -->
				<LazyMount rootMargin="0px" :eager="opensOnSection">
					<TileLaunchSettings />
				</LazyMount>

				<!-- launcher-tile-internal-address REQ-TIA-001: the office networks a
				     tile's office-network address is used on. Saved on its own, so a
				     malformed range never blocks the other settings. -->
				<CnSettingsSection
					:name="t('launchpad', 'Office networks')"
					data-testid="admin-office-networks">
					<p class="launchpad-admin__hint">
						{{
							t(
								'launchpad',
								'On these networks a tile with an address on the office network opens that address. One IPv4 or IPv6 range per line, such as 10.20.0.0/16.',
							)
						}}
					</p>
					<label class="launchpad-admin__label" for="launchpad-office-networks">
						{{ t('launchpad', 'Office network ranges') }}
					</label>
					<textarea
						id="launchpad-office-networks"
						v-model="officeNetworksText"
						class="launchpad-admin__textarea"
						rows="4"
						data-testid="admin-office-networks-input" />
					<p
						v-if="officeNetworksError"
						class="launchpad-admin__error"
						role="alert"
						data-testid="admin-office-networks-error">
						{{ officeNetworksError }}
					</p>
					<p class="launchpad-admin__hint" data-testid="admin-office-networks-current">
						{{ currentAddressLine }}
					</p>
					<NcButton
						data-testid="admin-office-networks-save"
						@click="saveOfficeNetworks">
						{{ t('launchpad', 'Save office networks') }}
					</NcButton>
				</CnSettingsSection>

				<!-- Group-shared dashboards (REQ-DASH-015..017). Owns the
				     `set-group-default` / `group-default-badge` data-test hooks. -->
				<CnSettingsSection :name="t('launchpad', 'Group-shared dashboards')">

				<p class="launchpad-admin__hint">
					{{
						t(
							'launchpad',
							'Promote a single dashboard per group as the default. Members of the group will land on it when they have no personal preference yet.',
						)
					}}
				</p>

				<div v-if="loadingGroupDashboards" class="launchpad-admin__hint">
					{{ t('launchpad', 'Loading group dashboards…') }}
				</div>

				<div
					v-for="(rows, groupId) in groupSharedDashboards"
					:key="groupId"
					class="launchpad-admin__group">
					<h4 class="launchpad-admin__group-title">
						{{ groupId }}
					</h4>
					<div v-if="rows.length === 0" class="launchpad-admin__hint">
						{{
							t(
								'launchpad',
								'No group-shared dashboards in this group yet.',
							)
						}}
					</div>
					<div v-else class="launchpad-admin__templates">
						<div
							v-for="dash in rows"
							:key="dash.uuid"
							class="launchpad-admin__template">
							<div class="launchpad-admin__template-info">
								<CnDashboardIcon :name="dash.icon" :size="20" />
								<strong>{{ dash.name }}</strong>
								<span
									v-if="dash.isDefault === 1"
									class="launchpad-admin__badge"
									data-test="group-default-badge">
									{{ t('launchpad', 'Default') }}
								</span>
							</div>
							<div class="launchpad-admin__template-actions">
								<NcButton
									v-if="dash.isDefault !== 1"
									variant="secondary"
									data-test="set-group-default"
									:disabled="settingGroupDefault === dash.uuid"
									@click="setGroupDefault(groupId, dash.uuid)">
									{{ t('launchpad', 'Set as default') }}
								</NcButton>
							</div>
						</div>
					</div>
				</div>
				</CnSettingsSection>


				<!-- REQ-ADM-032: embeds and search shortcuts are cards of
				     Algemeen, not tabs of their own (boards LpBeheer*). -->
				<CnSettingsSection
					:name="t('launchpad', 'Embeds')"
					data-admin-section="embeds">
					<LazyMount rootMargin="0px" :eager="opensOnSection">
						<EmbedsTab />
					</LazyMount>
				</CnSettingsSection>
				<CnSettingsSection
					:name="t('launchpad', 'Search shortcuts')"
					data-admin-section="search-shortcuts">
					<LazyMount rootMargin="0px" :eager="opensOnSection">
						<SearchShortcutsTab />
					</LazyMount>
				</CnSettingsSection>
				<!-- menu-widget task 6: the Footer card of the former Organisation
				     menu tab, and where that menu went. -->
				<div class="launchpad-admin__folded" data-admin-section="org-navigation">
					<OrgMenuMovedNotice />
					<FooterSettings />
				</div>
			</template>
			<template #tab-templates>
				<TemplatesPage />
			</template>
			<template #tab-controls>
				<OperationsTab />
				<!-- REQ-ADM-032: the app catalogue is a section of Bediening. -->
				<div class="launchpad-admin__folded" data-admin-section="app-catalogue">
					<AppCatalogueTab :groups="injectedAllGroups" />
				</div>
			</template>
			<template #tab-roles-permissions>
				<RolesPermissionsTab />
			</template>
			<template #tab-versions-analytics>
				<VersioningAuditTab />
			</template>
			<template #tab-sharing>
				<SharingTab
					:groups="injectedAllGroups"
					:configuredGroups="configuredGroups" />
			</template>
			<template #tab-kiosk>
				<KioskTab />
			</template>
			<template #tab-demo-data>
				<DemoDataTab />
			</template>
			<template #tab-group-dashboards>
				<GroupDashboardsTab />
				<!-- REQ-ADM-032: pinned communities are a section of Groepsdashboards. -->
				<div class="launchpad-admin__folded" data-admin-section="communities">
					<CommunitiesTab />
				</div>
			</template>
			<template #tab-detail-fields>
				<MetadataFieldsSettings />
			</template>
			<template #tab-profile-fields>
				<ProfileFieldsTab />
			</template>
		</CnAdminSettingsShell>

		<!-- Setup wizard modal (REQ-WIZ-002). -->
		<SetupWizardModal
			v-if="showWizard"
			data-test="setup-wizard-modal"
			@close="closeWizard"
			@completed="onWizardCompleted" />

		<!-- runtime-shell REQ-SHELL-011: the admin page's own first-visit
		     tour. Mounted once the General tab has been open, so it starts on
		     the general settings and keeps running when the tab changes. -->
		<CnWalkthrough
			v-if="adminTourMounted"
			:appId="adminTourWalkthroughKey"
			:manifest="adminTour"
			:seenVersion="adminTourSeen"
			:translate="translateTour"
			look="board"
			@complete="onAdminTourComplete" />
	</div>
</template>

<script>
import {
	CnAdminSettingsShell,
	CnDashboardIcon,
	CnSettingsSection,
	CnVersionInfoCard,
	CnWalkthrough,
	NcButton,
	NcCheckboxRadioSwitch,
	NcSelect,
	NcTextField,
} from '@conduction/nextcloud-vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import { defineAsyncComponent } from 'vue'
import LazyMount from '../LazyMount.vue'
import AdminCustomCss from './AdminCustomCss.vue'
import AllowedSitesSettings from './AllowedSitesSettings.vue'
import DiscoverableServicesSettings from './DiscoverableServicesSettings.vue'
import EmbedsTab from './tabs/EmbedsTab.vue'
import SearchShortcutsTab from './tabs/SearchShortcutsTab.vue'
import TileLaunchSettings from './TileLaunchSettings.vue'
import manifest from '../../manifest.json'
import { api } from '../../services/api.js'
import { ADMIN_TABS, adminTab } from '../../utils/adminPage.js'
import { ADMIN_TOUR_WALKTHROUGH_KEY, adminTourManifest, loadAdminTourSeen, persistAdminTourSeen, restartAdminTour } from '../../utils/adminWalkthrough.js'
import { logger } from '../../utils/logger.js'

// Only General shows on arrival: every other tab (lazyTabs mounts a tab's
// slot when it opens), the detail-fields panel and the setup wizard load
// their code when first shown, so the settings bundle the page parses first
// holds General alone.
const SetupWizardModal = defineAsyncComponent(() => import('../../modals/SetupWizardModal.vue'))
const MetadataFieldsSettings = defineAsyncComponent(() => import('./MetadataFieldsSettings.vue'))
const AnnouncementsTab = defineAsyncComponent(() => import('./tabs/AnnouncementsTab.vue'))
const AppCatalogueTab = defineAsyncComponent(() => import('./tabs/AppCatalogueTab.vue'))
const CommunitiesTab = defineAsyncComponent(() => import('./tabs/CommunitiesTab.vue'))
const DemoDataTab = defineAsyncComponent(() => import('./tabs/DemoDataTab.vue'))
const GroupDashboardsTab = defineAsyncComponent(() => import('./tabs/GroupDashboardsTab.vue'))
const KioskTab = defineAsyncComponent(() => import('./tabs/KioskTab.vue'))
const OperationsTab = defineAsyncComponent(() => import('./tabs/OperationsTab.vue'))
const FooterSettings = defineAsyncComponent(() => import('./FooterSettings.vue'))
const OrgMenuMovedNotice = defineAsyncComponent(() => import('./OrgMenuMovedNotice.vue'))
const ProfileFieldsTab = defineAsyncComponent(() => import('./tabs/ProfileFieldsTab.vue'))
const RolesPermissionsTab = defineAsyncComponent(() => import('./tabs/RolesPermissionsTab.vue'))
const SharingTab = defineAsyncComponent(() => import('./tabs/SharingTab.vue'))
const TemplatesPage = defineAsyncComponent(() => import('./tabs/TemplatesPage.vue'))
const VersioningAuditTab = defineAsyncComponent(() => import('./tabs/VersioningAuditTab.vue'))

/** How long an old address keeps its section in view while the tab above it loads (REQ-ADM-032). */
const REVEAL_SETTLE_MS = 3000

export default {
	name: 'AdminSettings',

	components: {
		AdminCustomCss,
		AllowedSitesSettings,
		AnnouncementsTab,
		CnAdminSettingsShell,
		CnSettingsSection,
		CnVersionInfoCard,
		CnWalkthrough,
		DiscoverableServicesSettings,
		LazyMount,
		NcButton,
		NcSelect,
		NcCheckboxRadioSwitch,
		NcTextField,
		CnDashboardIcon,
		SetupWizardModal,
		TemplatesPage,
		OperationsTab,
		EmbedsTab,
		RolesPermissionsTab,
		VersioningAuditTab,
		MetadataFieldsSettings,
		TileLaunchSettings,
		KioskTab,
		CommunitiesTab,
		ProfileFieldsTab,
		SearchShortcutsTab,
		SharingTab,
		FooterSettings,
		OrgMenuMovedNotice,
		DemoDataTab,
		GroupDashboardsTab,
		AppCatalogueTab,
	},

	// REQ-INIT-004: read the initial-state snapshot the administration page
	// pushes via `AdminPageController::show()`. Treated as a hint for the
	// initial render only — `loadData()` overwrites with the API truth.
	inject: {
		injectedAllGroups: { from: 'allGroups', default: () => [] },
		injectedConfiguredGroups: { from: 'configuredGroups', default: () => [] },
		allowUserDashboards: {
			from: 'allowUserDashboards',
			default: false,
		},

		configuredGroups: {
			from: 'configuredGroups',
			default: () => [],
		},

		// REQ-ADM-032: the running version for the version card.
		appVersion: { from: 'version', default: '' },
	},

	props: {
		/**
		 * The tab the page's address names (REQ-ADM-032). An unknown or
		 * empty tab opens General.
		 */
		tab: {
			type: String,
			default: '',
		},

		/**
		 * A former tab the address points at (REQ-ADM-032), e.g. `embeds`:
		 * the page opens its host tab scrolled to that section.
		 */
		section: {
			type: String,
			default: '',
		},

		/**
		 * The tabs the viewer holds (REQ-ADM-034), in the page's order; the
		 * page shows only these.
		 */
		heldTabs: {
			type: Array,
			default: () => [...ADMIN_TABS],
		},

		/**
		 * The number on a tab's pill, by tab id: the rows the tab lists
		 * (board LpBeheerAlgemeen: Announcements, Templates, Roles). An empty
		 * set arrives from the server as an array.
		 */
		tabCounts: {
			type: [Object, Array],
			default: () => ({}),
		},
	},

	emits: ['tabChange'],

	/** @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/specs/admin-settings/spec.md#requirement-the-admin-page-lives-in-nextclouds-settings-framework-req-adm-036 */
	data() {
		return {
			loading: true,
			savingDefaults: false,
			savingDefaultApp: false,
			settings: {
				defaultPermissionLevel: {
					id: 'add_only',
					label: this.t('launchpad', 'Add only'),
				},

				allowUserDashboards: this.allowUserDashboards ?? false,
				allowMultipleDashboards: true,
				// drill-down-cross-widget-filter REQ-CWF-010: off by default.
				filterTelemetryEnabled: false,
				// REQ-PSP-003: on by default.
				defaultAppEnabled: true,
				defaultGridColumns: 12,
				// dashboard-quota-limits REQ-QUOTA-001 — `0` = unlimited.
				maxDashboardsPerUser: 0,
				maxWidgetsPerDashboard: 0,
			},

			// launcher-tile-internal-address REQ-TIA-001.
			officeNetworksText: '',
			officeNetworksError: '',

			permissionOptions: [
				{ id: 'view_only', label: this.t('launchpad', 'View only') },
				{ id: 'add_only', label: this.t('launchpad', 'Add only') },
				{ id: 'full', label: this.t('launchpad', 'Full customization') },
			],

			gridColumnOptions: [6, 8, 12],
			// REQ-DASH-015..017 — group-shared dashboards listing.
			groupSharedDashboards: {},
			loadingGroupDashboards: false,
			settingGroupDefault: null,
			// Setup wizard banner state (REQ-WIZ-001).
			wizardState: null,
			showWizard: false,
			activeTab: adminTab(this.tab),
			// runtime-shell REQ-SHELL-011: the admin tour, its seen version
			// (null until loaded) and whether it has been mounted.
			adminTour: adminTourManifest(manifest),
			adminTourWalkthroughKey: ADMIN_TOUR_WALKTHROUGH_KEY,
			adminTourSeen: null,
			adminTourMounted: false,
		}
	},

	computed: {
		/**
		 * @return {string} The Nextcloud version the server reports, for the
		 *   version card's facts (board LpBeheerAlgemeen); '' when unknown.
		 * @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/specs/admin-settings/spec.md#requirement-the-admin-page-lives-in-nextclouds-settings-framework-req-adm-036
		 */
		nextcloudVersion() {
			return window.OC?.config?.versionstring ?? ''
		},

		/**
		 * Whether the page opens on a named section: then the General cards
		 * below the fold mount at once, so the scroll lands where it should
		 * and nothing above it grows afterwards.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/specs/admin-settings/spec.md#requirement-the-admin-page-lives-in-nextclouds-settings-framework-req-adm-036
		 */
		opensOnSection() {
			return Boolean(this.section)
		},

		/**
		 * Whether the admin tour may be mounted now: there is one, its seen
		 * version is loaded, and the General tab is open (REQ-SHELL-011).
		 *
		 * @return {boolean}
		 * @spec openspec/changes/record-parity-requirements/specs/runtime-shell/spec.md#requirement-the-admin-area-has-its-own-first-visit-tour-req-shell-011
		 */
		adminTourReady() {
			// The tour waits while the setup wizard is open (REQ-ADM-032, D6).
			return this.adminTour !== null && this.adminTourSeen !== null && this.activeTab === 'general' && !this.showWizard
		},

		/**
		 * The administrator's own address and whether it is inside the
		 * office networks, so a wrong proxy setup shows at once.
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-19-launcher-tile-internal-address/specs/tiles/spec.md#requirement-administrators-declare-the-office-networks-req-tia-001
		 */
		currentAddressLine() {
			const address = this.settings.currentAddress || ''
			if (address === '') {
				return ''
			}
			if (this.settings.currentAddressInOfficeNetworks === true) {
				return this.t('launchpad', 'Your current address is {address}, which is inside the office networks.', { address })
			}
			return this.t('launchpad', 'Your current address is {address}, which is outside the office networks.', { address })
		},

		/**
		 * The page title names the open tab, as the boards do
		 * ("Launchpad-beheer: algemeen").
		 *
		 * @spec openspec/specs/admin-settings/spec.md
		 * @return {string}
		 */
		pageTitle() {
			const tab = this.beheerTabs.find((entry) => entry.id === this.activeTab)
			const label = tab ? tab.label.toLocaleLowerCase() : ''
			// The tab name goes into text interpolation, which escapes it again.
			return this.t('launchpad', 'Launchpad administration: {tab}', { tab: label }, undefined, { escape: false })
		},

		/**
		 * The path line under the title: the Nextcloud administration
		 * settings, the app, then the open tab.
		 *
		 * @spec openspec/specs/admin-settings/spec.md
		 * @return {Array<{label: string, href?: string}>}
		 */
		breadcrumbs() {
			const tab = this.beheerTabs.find((entry) => entry.id === this.activeTab)
			const crumbs = [
				{
					label: this.t('launchpad', 'Administration settings'),
					href: generateUrl('/settings/admin'),
				},
				{ label: 'Launchpad' },
			]
			if (tab) {
				crumbs.push({ label: tab.label })
			}
			return crumbs
		},

		/**
		 * The note after the path. Only Algemeen has one: its settings hold
		 * for the whole organisation.
		 *
		 * @spec openspec/specs/admin-settings/spec.md
		 * @return {string}
		 */
		breadcrumbNote() {
			return this.activeTab === 'general'
				? this.t('launchpad', 'applies to the whole organisation')
				: ''
		},

		/**
		 * Ordered Beheer tab descriptors: the thirteen tabs the Beheer boards
		 * draw, those the viewer holds (REQ-ADM-032, REQ-ADM-034). Labels live here so they stay translatable in
		 * one place; each `id` after the first names the shell slot
		 * `tab-<id>`; the first tab is the default slot.
		 *
		 * @spec openspec/changes/admin-group-management/tasks.md#task-1
		 * @spec openspec/specs/admin-settings/spec.md#requirement-the-administration-shows-the-twelve-drawn-tabs-req-adm-032
		 * @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/specs/admin-settings/spec.md#requirement-the-admin-page-lives-in-nextclouds-settings-framework-req-adm-036
		 * @return {Array<{id: string, label: string}>}
		 */
		beheerTabs() {
			const labels = {
				general: this.t('launchpad', 'General'),
				announcements: this.t('launchpad', 'Announcements'),
				templates: this.t('launchpad', 'Templates'),
				'roles-permissions': this.t('launchpad', 'Roles and permissions'),
				sharing: this.t('launchpad', 'Sharing'),
				kiosk: this.t('launchpad', 'Kiosk'),
				'versions-analytics': this.t('launchpad', 'Versions and analytics'),
				controls: this.t('launchpad', 'Controls'),
				'demo-data': this.t('launchpad', 'Demo data'),
				'group-dashboards': this.t('launchpad', 'Group dashboards'),
				'detail-fields': this.t('launchpad', 'Detail fields'),
				'profile-fields': this.t('launchpad', 'Profile fields'),
			}
			const held = Array.isArray(this.heldTabs) ? this.heldTabs : ADMIN_TABS
			return ADMIN_TABS
				.filter((id) => held.includes(id))
				.map((id) => {
					const count = this.tabCounts?.[id]
					return Number.isInteger(count) ? { id, label: labels[id], count } : { id, label: labels[id] }
				})
		},

		/**
		 * The version card shows on General, so only to a viewer who holds
		 * the whole page; an announcements manager sees none (REQ-ADM-034).
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/specs/admin-settings/spec.md#requirement-delegated-admin-settings-per-area-req-adm-034
		 */
		showsVersionCard() {
			return !Array.isArray(this.heldTabs) || this.heldTabs.includes('general')
		},
	},

	/** @spec openspec/specs/admin-settings/spec.md */
	watch: {
		/**
		 * Open the tab the address names when it changes (Back, Forward).
		 *
		 * @param {string} tab The tab the address names.
		 * @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/specs/admin-settings/spec.md#requirement-the-admin-page-lives-in-nextclouds-settings-framework-req-adm-036
		 */
		tab(tab) {
			this.showTab(adminTab(tab))
		},

		/**
		 * Scroll to a former tab's section when the fragment names one.
		 *
		 * @param {string} section The section.
		 * @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/specs/admin-settings/spec.md#requirement-the-admin-page-lives-in-nextclouds-settings-framework-req-adm-036
		 */
		section(section) {
			this.revealSection(section)
		},

		/**
		 * Mount the admin tour once it is ready, and keep it mounted when the
		 * tab changes so a running tour continues (REQ-SHELL-011).
		 *
		 * @param {boolean} ready Whether the tour may be mounted.
		 * @spec openspec/changes/record-parity-requirements/specs/runtime-shell/spec.md#requirement-the-admin-area-has-its-own-first-visit-tour-req-shell-011
		 */
		adminTourReady: {
			immediate: true,
			handler(ready) {
				if (ready) {
					this.adminTourMounted = true
				}
			},
		},
	},

	/**
	 * Load the admin tour, the settings, the group dashboards and the wizard state.
	 *
	 * @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/specs/admin-settings/spec.md#requirement-the-admin-page-lives-in-nextclouds-settings-framework-req-adm-036
	 */
	async created() {
		this.loadAdminTour()
		// The three reads do not depend on each other: ask together, so the
		// wizard banner is not the third round trip of the page.
		await Promise.all([this.loadData(), this.loadGroupSharedDashboards(), this.loadWizardState()])
	},

	/**
	 * @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/specs/admin-settings/spec.md#requirement-the-admin-page-lives-in-nextclouds-settings-framework-req-adm-036
	 * @spec openspec/specs/admin-settings/spec.md#requirement-the-administration-shows-the-twelve-drawn-tabs-req-adm-032
	 */
	mounted() {
		this.showTab(this.activeTab)
		this.revealSection(this.section)
	},

	/**
	 * Stop following a section that is still being revealed.
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-the-administration-shows-the-twelve-drawn-tabs-req-adm-032
	 */
	beforeUnmount() {
		if (typeof this.stopReveal === 'function') {
			this.stopReveal()
		}
	},

	methods: {
		/**
		 * Switch the active admin tab, and tell the page so its address
		 * names the tab.
		 *
		 * @param {string} id The id of the newly opened tab.
		 * @spec openspec/specs/admin-settings/spec.md
		 * @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/specs/admin-settings/spec.md#requirement-the-admin-page-lives-in-nextclouds-settings-framework-req-adm-036
		 */
		onTabChange(id) {
			this.activeTab = id
			this.$emit('tabChange', id)
		},

		/**
		 * Scroll a folded section into view: the former tab an old address
		 * or link names (REQ-ADM-032).
		 *
		 * The tab's content mounts and reads its data after the first tick,
		 * so the cards above the section grow after it was scrolled to and
		 * push it out of view. For a short while (REVEAL_SETTLE_MS) the
		 * section is scrolled to again whenever it moved, until the
		 * administrator scrolls, clicks or types.
		 *
		 * @param {string} section A key of FOLDED_ADMIN_TABS, a `section-*` element id, or ''.
		 * @return {void}
		 * @spec openspec/specs/admin-settings/spec.md#requirement-the-administration-shows-the-twelve-drawn-tabs-req-adm-032
		 */
		revealSection(section) {
			if (typeof this.stopReveal === 'function') {
				this.stopReveal()
			}
			if (!section) {
				return
			}
			// A former tab's section, or an element id a settings link names.
			const selector = section.startsWith('section-') ? `#${section}` : `[data-admin-section="${section}"]`
			const topOf = (el) => (typeof el.getBoundingClientRect === 'function' ? el.getBoundingClientRect().top : null)
			let placedAt = null
			const reveal = () => {
				const target = this.$el?.querySelector?.(selector)
				if (!target || typeof target.scrollIntoView !== 'function') {
					return
				}
				const top = topOf(target)
				if (placedAt === null || top === null || Math.abs(top - placedAt) > 1) {
					target.scrollIntoView({ block: 'start' })
					placedAt = topOf(target)
				}
			}
			this.$nextTick(reveal)
			if (typeof window === 'undefined' || typeof window.setInterval !== 'function') {
				return
			}
			const events = ['wheel', 'touchstart', 'keydown', 'mousedown']
			let timer = null
			const stop = () => {
				window.clearInterval(timer)
				events.forEach((name) => window.removeEventListener(name, stop, true))
				if (this.stopReveal === stop) {
					this.stopReveal = null
				}
			}
			const started = Date.now()
			timer = window.setInterval(() => {
				if (Date.now() - started > REVEAL_SETTLE_MS) {
					stop()
					return
				}
				reveal()
			}, 100)
			events.forEach((name) => window.addEventListener(name, stop, true))
			this.stopReveal = stop
		},

		/**
		 * Open a tab without a click: the one the address names.
		 *
		 * @param {string} id The tab's id.
		 * @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/specs/admin-settings/spec.md#requirement-the-admin-page-lives-in-nextclouds-settings-framework-req-adm-036
		 */
		showTab(id) {
			this.activeTab = id
			const shell = this.$refs.shell
			if (shell && shell.chosenTabId !== id) {
				shell.chosenTabId = id
			}
		},

		/**
		 * Read whether this administrator finished the admin tour (REQ-SHELL-011).
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/record-parity-requirements/specs/runtime-shell/spec.md#requirement-the-admin-area-has-its-own-first-visit-tour-req-shell-011
		 */
		async loadAdminTour() {
			if (this.adminTour) {
				this.adminTourSeen = await loadAdminTourSeen('launchpad')
			}
		},

		/**
		 * Start the admin tour again from the version card's Tour button: on
		 * General, as if it had not been seen (REQ-ADM-032, REQ-SHELL-011).
		 *
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/specs/admin-settings/spec.md#requirement-the-admin-page-lives-in-nextclouds-settings-framework-req-adm-036
		 */
		startAdminTour() {
			this.adminTourMounted = false
			this.adminTourSeen = ''
			if (this.activeTab !== 'general') {
				this.onTabChange('general')
				this.showTab('general')
			}
			this.$nextTick(() => {
				restartAdminTour(this.adminTour)
				this.adminTourMounted = true
			})
		},

		/**
		 * Record the admin tour as finished, so it does not start again (REQ-SHELL-011).
		 *
		 * @return {void}
		 * @spec openspec/changes/record-parity-requirements/specs/runtime-shell/spec.md#requirement-the-admin-area-has-its-own-first-visit-tour-req-shell-011
		 */
		onAdminTourComplete() {
			this.adminTourSeen = String(this.adminTour.version || '')
			persistAdminTourSeen('launchpad', this.adminTourSeen)
		},

		/**
		 * Translate a tour title, body or task through LaunchPad's catalogue.
		 *
		 * @param {string} text The source string.
		 * @return {string}
		 */
		translateTour(text) {
			return this.t('launchpad', text)
		},

		/** @spec openspec/specs/admin-settings/spec.md */
		async loadData() {
			this.loading = true
			try {
				const settingsRes = await api.getAdminSettings()
				const data = settingsRes.data?.data ?? settingsRes.data
				if (data) {
					this.officeNetworksText = (Array.isArray(data.officeNetworks) ? data.officeNetworks : []).join('\n')
					this.settings = {
						...this.settings,
						...data,
						defaultPermissionLevel:
							this.permissionOptions.find(
								(p) => p.id === data.defaultPermissionLevel,
							) || this.permissionOptions[1],
					}
				}
			} catch (error) {
				logger.error('Failed to load admin data:', error)
			} finally {
				this.loading = false
			}
		},

		/**
		 * The 'Default settings' card's values as the settings PUT takes
		 * them (board LpBeheerAlgemeen: everything in the card but the
		 * default-app switch, which has its own card).
		 *
		 * @return {object} The payload.
		 * @spec openspec/specs/admin-settings/spec.md#requirement-admin-settings-ui-req-aset-008
		 */
		defaultsPayload() {
			return {
				defaultPermLevel: this.settings.defaultPermissionLevel?.id,
				allowUserDash: this.settings.allowUserDashboards,
				allowMultiDash: this.settings.allowMultipleDashboards,
				filterTelemetryEnabled:
					this.settings.filterTelemetryEnabled === true,

				defaultGridCols: this.settings.defaultGridColumns,
				// dashboard-quota-limits REQ-QUOTA-001 — sent as integers;
				// the server clamps into [0, 10000].
				maxDashboardsPerUser: this.clampQuota(
					this.settings.maxDashboardsPerUser,
				),

				maxWidgetsPerDashboard: this.clampQuota(
					this.settings.maxWidgetsPerDashboard,
				),
			}
		},

		/**
		 * Persist every General setting at once (both cards).
		 *
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		async saveSettings() {
			try {
				await api.updateAdminSettings({
					...this.defaultsPayload(),
					defaultAppEnabled: this.settings.defaultAppEnabled !== false,
				})
			} catch (error) {
				logger.error('Failed to save settings:', error)
			}
		},

		/**
		 * The 'Default settings' card's Save: stores that card's values only.
		 *
		 * @spec openspec/specs/admin-settings/spec.md#requirement-admin-settings-ui-req-aset-008
		 */
		async saveDefaults() {
			this.savingDefaults = true
			try {
				await api.updateAdminSettings(this.defaultsPayload())
				showSuccess(this.t('launchpad', 'Settings saved'))
			} catch (error) {
				logger.error('Failed to save settings:', error)
				showError(this.t('launchpad', 'The settings could not be saved'))
			} finally {
				this.savingDefaults = false
			}
		},

		/**
		 * The 'Launchpad as default app' card's Save (REQ-PSP-003).
		 *
		 * @spec openspec/specs/admin-settings/spec.md#requirement-admin-settings-ui-req-aset-008
		 */
		async saveDefaultApp() {
			this.savingDefaultApp = true
			try {
				await api.updateAdminSettings({
					defaultAppEnabled: this.settings.defaultAppEnabled !== false,
				})
				showSuccess(this.t('launchpad', 'Settings saved'))
			} catch (error) {
				logger.error('Failed to save settings:', error)
				showError(this.t('launchpad', 'The settings could not be saved'))
			} finally {
				this.savingDefaultApp = false
			}
		},


		/**
		 * Save the office networks, one range per line, and show the server's
		 * verdict on the administrator's own address. A malformed range is
		 * refused by the server and nothing is stored.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-19-launcher-tile-internal-address/specs/tiles/spec.md#requirement-administrators-declare-the-office-networks-req-tia-001
		 */
		async saveOfficeNetworks() {
			this.officeNetworksError = ''
			const ranges = this.officeNetworksText
				.split(/[\n,]+/)
				.map((range) => range.trim())
				.filter((range) => range !== '')
			try {
				await api.updateAdminSettings({ officeNetworks: ranges })
			} catch (error) {
				this.officeNetworksError = this.t('launchpad', 'This is not a valid network range')
				// The server names the range it refused after a colon; keep the
				// translated sentence and add that range to it.
				const detail = error?.response?.data?.error || error?.response?.data?.message
				const named = typeof detail === 'string' ? detail.match(/^This is not a valid network range: (.+)$/) : null
				if (named) {
					this.officeNetworksError += ': ' + named[1]
				}
				return
			}
			await this.loadData()
		},

		/**
		 * Write one setting and persist the whole set.
		 *
		 * @param {string} key Setting key to write.
		 * @param {string|number|boolean|object} value New value for that key.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		updateSetting(key, value) {
			this.settings[key] = value
			this.saveSettings()
		},

		/**
		 * Clamp an admin-entered quota into [0, 10000], coercing blank /
		 * non-numeric input to 0 (unlimited). Mirrors the server-side clamp
		 * so the UI never round-trips a value the backend would reject
		 * (dashboard-quota-limits REQ-QUOTA-001).
		 *
		 * @param {string|number} value the raw input value
		 * @return {number} the clamped non-negative integer
		 * @spec openspec/changes/dashboard-quota-limits/specs/dashboard-quota-limits/spec.md#req-quota-001-quota-admin-settings
		 */
		clampQuota(value) {
			const num = Number.parseInt(value, 10)
			if (Number.isNaN(num) || num < 0) {
				return 0
			}
			if (num > 10000) {
				return 10000
			}
			return num
		},

		/**
		 * Handle a numeric quota field edit: clamp into range, write back
		 * the normalised value (so the input reflects the clamp), and
		 * persist (dashboard-quota-limits REQ-QUOTA-001).
		 *
		 * @param {string} key the settings key (`maxDashboardsPerUser` | `maxWidgetsPerDashboard`)
		 * @param {string|number} value the raw input value
		 * @return {void}
		 * @spec openspec/changes/dashboard-quota-limits/specs/dashboard-quota-limits/spec.md#req-quota-001-quota-admin-settings
		 */
		onQuotaInput(key, value) {
			this.settings[key] = this.clampQuota(value)
		},

		/**
		 * Resolve the list of group ids the admin curates (REQ-DASH-015).
		 *
		 * @return {string[]} Group ids to render.
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		resolveAdminGroupIds() {
			const configured = Array.isArray(this.injectedConfiguredGroups)
				? this.injectedConfiguredGroups
				: []
			if (configured.length > 0) {
				return configured.includes('default')
					? configured
					: ['default', ...configured]
			}
			return ['default']
		},

		/**
		 * Fetch group-shared dashboards for every curated group (REQ-DASH-014).
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		async loadGroupSharedDashboards() {
			this.loadingGroupDashboards = true
			const groupIds = this.resolveAdminGroupIds()
			const next = {}
			await Promise.all(
				groupIds.map(async (groupId) => {
					try {
						const response = await api.listGroupDashboards(groupId)
						next[groupId] = Array.isArray(response.data)
							? response.data
							: []
					} catch (e) {
						logger.warn(
							`Failed to load group dashboards for ${groupId}:`,
							e,
						)
						next[groupId] = []
					}
				}),
			)
			this.groupSharedDashboards = next
			this.loadingGroupDashboards = false
		},

		/**
		 * Fetch the wizard state for the banner gate (REQ-WIZ-001).
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		async loadWizardState() {
			try {
				const { data } = await api.getSetupWizardState()
				this.wizardState = data || null
				this.offerWizardOnce()
			} catch (e) {
				logger.warn('Failed to load setup wizard state:', e)
				this.wizardState = null
			}
		},

		/**
		 * Open the setup wizard by itself on the first visit of the settings
		 * page while setup is not done (ADR-042): once per browser session,
		 * and only for a viewer who holds General (REQ-ADM-032, D6).
		 *
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/specs/admin-settings/spec.md#requirement-the-admin-page-lives-in-nextclouds-settings-framework-req-adm-036
		 */
		offerWizardOnce() {
			if (!this.wizardState || this.wizardState.complete || !this.showsVersionCard) {
				return
			}
			const key = 'launchpad:setup-wizard-offered'
			try {
				if (globalThis.sessionStorage?.getItem(key)) {
					return
				}
				globalThis.sessionStorage?.setItem(key, '1')
			} catch {
				// Without storage the banner still offers the wizard.
				return
			}
			this.showWizard = true
		},

		/** @spec openspec/specs/admin-settings/spec.md */
		openWizard() {
			this.showWizard = true
		},

		/** @spec openspec/specs/admin-settings/spec.md */
		closeWizard() {
			this.showWizard = false
		},

		/** @spec openspec/specs/admin-settings/spec.md */
		async onWizardCompleted() {
			this.showWizard = false
			await Promise.all([
				this.loadData(),
				this.loadGroupSharedDashboards(),
				this.loadWizardState(),
			])
		},

		/**
		 * Promote a group-shared dashboard to the group default
		 * (REQ-DASH-015). Optimistic with rollback on failure.
		 *
		 * @param {string} groupId The group id from the row context.
		 * @param {string} uuid The dashboard uuid to promote.
		 * @return {Promise<void>}
		 * @spec openspec/specs/admin-settings/spec.md
		 */
		async setGroupDefault(groupId, uuid) {
			const rows = this.groupSharedDashboards[groupId] || []
			const snapshot = rows.map((d) => ({
				uuid: d.uuid,
				isDefault: d.isDefault,
			}))
			this.groupSharedDashboards = {
				...this.groupSharedDashboards,
				[groupId]: rows.map((d) => ({
					...d,
					isDefault: d.uuid === uuid ? 1 : 0,
				})),
			}
			this.settingGroupDefault = uuid
			try {
				await api.setGroupDashboardDefault(groupId, uuid)
			} catch (error) {
				this.groupSharedDashboards = {
					...this.groupSharedDashboards,
					[groupId]: rows.map((d) => {
						const prev = snapshot.find((s) => s.uuid === d.uuid)
						return prev ? { ...d, isDefault: prev.isDefault } : d
					}),
				}
				logger.error(
					this.t('launchpad', 'Failed to set the group default dashboard'),
					error,
				)
			} finally {
				this.settingGroupDefault = null
			}
		},
	},
}
</script>

<style scoped>
/* REQ-ADM-037: a section folded into another tab (App catalogue under
   Controls, Communities under Group dashboards) sits under that tab's cards
   with the same 20px gap the cards keep between them. */
.launchpad-admin__folded {
	margin-top: 20px;
}

/* Board LpBeheerAlgemeen: a Save button at the foot of a card, on the right. */
.launchpad-admin__card-actions {
	display: flex;
	flex-wrap: wrap;
	justify-content: flex-end;
	gap: 10px;
	margin-top: 12px;
}

/* Under the version card's buttons, one muted line on what a restart does. */
.launchpad-admin__restart-hint {
	flex-basis: 100%;
	margin: 2px 0 0;
	color: var(--color-text-maxcontrast);
	font-size: 14px;
}

.launchpad-admin__hint {
	color: var(--color-text-maxcontrast);
	margin-bottom: 16px;
}

.launchpad-admin__field {
	margin-bottom: 16px;
}

/* Board LpBeheerAlgemeen: the quota fields share one row, apart from the field above. */
.launchpad-admin__quota-row {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
	gap: 12px;
	margin-top: 16px;
}

.launchpad-admin__field label {
	display: block;
	margin-bottom: 4px;
	font-weight: 500;
}

.launchpad-admin__templates {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.launchpad-admin__template {
	display: flex;
	align-items: center;
	justify-content: space-between;
	padding: 16px;
	background: var(--color-background-dark);
	border-radius: var(--border-radius);
}

.launchpad-admin__template-info {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.launchpad-admin__badge {
	display: inline-block;
	padding: 2px 8px;
	background: var(--color-primary-element);
	color: var(--color-primary-text);
	border-radius: var(--border-radius-pill);
	font-size: 12px;
}

.launchpad-admin__template-actions {
	display: flex;
	gap: 8px;
}

.launchpad-admin__group {
	margin-bottom: 24px;
}

.launchpad-admin__group-title {
	margin: 16px 0 8px;
	font-size: 14px;
	font-weight: 600;
	color: var(--color-text-maxcontrast);
	text-transform: uppercase;
	letter-spacing: 0.04em;
}

.launchpad-admin__wizard-banner {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 16px;
	padding: 16px 20px;
	background: var(--color-primary-element-light);
	border-radius: 12px;
}

.launchpad-admin__wizard-banner p {
	margin: 4px 0 0;
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}

.launchpad-admin__label {
	display: block;
	margin-top: 8px;
	font-weight: bold;
}

.launchpad-admin__textarea {
	width: 100%;
	max-width: 480px;
	font-family: monospace;
}

.launchpad-admin__error {
	color: var(--color-error-text);
}
</style>

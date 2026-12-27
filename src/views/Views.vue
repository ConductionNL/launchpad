<template>
	<div
		id="launchpad-app"
		:class="{
			'launchpad-app--fill': fillsHeight,
			'launchpad-app--kiosk': kiosk,
		}">
		<!-- Ruben's review (27 Nov 2026) item 4: no left Dashboards panel any
		     more. Dashboards are switched in the More menu, whose Dashboards
		     column lists the favourites and unfolds in place into every
		     dashboard (DashboardMoreMenu). -->

		<!-- The page's top-right controls: the "Meer" menu, and the
		     acknowledgement count and hidden-widgets control when they apply. -->
		<!-- TELEPORTED FOR THE SAME REASON AS THE SIDEBAR, and specifically
		     because of it. These controls are `position: fixed` with
		     `z-index: 1000`, chosen to sit just above the backdrop's original
		     999 so that "click the hamburger again to close the sidebar"
		     works — the sidebar is open, the backdrop is up, and the toggle
		     has to stay reachable through it.

		     Teleporting the backdrop to body broke that pairing: the backdrop
		     became a body-level sibling and these controls stayed inside
		     `#app-content`, whose own z-index is auto, so the backdrop painted
		     over them whatever number they carried. `runtime-shell-canEdit`
		     caught it immediately, with the backdrop named as the interceptor
		     over a button the log calls visible, enabled and stable.

		     Both halves have to move for the ordering between them to mean
		     anything. -->
		<!-- On a dashboard with a greeting on the page ground, the controls
		     dock into that row (headerActionsDock.js); in edit mode they dock
		     at the end of the edit bar. -->
		<Teleport v-if="!kiosk" :to="controlsDock || 'body'">
			<div
				class="launchpad-floating-controls"
				:class="{
					'launchpad-floating-controls--docked': controlsDock !== null,
				}"
				data-testid="launchpad-top-controls">
				<!-- dashboard-acknowledgements REQ-ACK-002: dashboard-level count
			     of the user's outstanding mandatory-read items. Hidden entirely
			     when zero so dashboards without acknowledgement requirements are
			     visually unchanged. Before the status line and More, so More keeps
			     its place when the count arrives after the hand-over (REQ-FPS-003). -->
				<span
					v-if="outstandingAcknowledgementCount > 0"
					class="launchpad-ack-indicator"
					data-testid="acknowledgement-outstanding-count"
					:title="
						t('launchpad', 'You have items awaiting acknowledgement')
					">
					{{
						n(
							'launchpad',
							'%n item to acknowledge',
							'%n items to acknowledge',
							outstandingAcknowledgementCount,
						)
					}}
				</span>
				<!-- first-paint-skeleton REQ-FPS-005: the page's one status line,
				     beside More. The shell's role=status element moves in here
				     (firstPaintStatus.js); Vue renders no children of its own. -->
				<span
					ref="statusSlot"
					class="launchpad-status-slot"
					data-testid="launchpad-status-slot" />
				<!-- REQ-TTL-007: with the title widget the period control sits
				     beside More in it; without, in the page title row. -->
				<DashboardPeriodControl
					v-if="hasTitleWidget && showsPeriod && !isEditMode"
					:period="dashboardPeriod"
					@update:period="onPeriodChange" />
				<!-- Board LpMore: More is the page header's only control. -->
				<DashboardMoreMenu
					:dashboard="activeDashboard"
					:source="activeDashboardSource"
					:userDashboards="sidebarUserDashboards"
					:groupDashboards="sidebarGroupDashboards"
					:sharedDashboards="sharedWithMeDashboards"
					:defaultUuid="defaultDashboardUuid"
					:startUuid="startDashboardUuid"
					:canEdit="canEdit"
					:permissionLevel="permissionLevel"
					:screenView="kiosk"
					:canShare="canShareActiveDashboard"
					:canDuplicate="canDuplicateActiveDashboard"
					:canCreate="canCreatePersonalDashboard"
					:detailFields="detailFields"
					:isEditMode="isEditMode"
					:triggerKind="moreMenuTriggerKind"
					@switch="onSidebarSwitch"
					@download="downloadActiveDashboard"
					@toggleEdit="
						onRowToggleEdit(activeDashboard, activeDashboardSource)
					"
					@addWidget="openWidgetModal"
					@setDefault="
						onRowSetDefault(activeDashboard, activeDashboardSource)
					"
					@share="openShareDrawer"
					@copyLink="copyDashboardLink"
					@duplicate="onSidebarCreateDashboard"
					@delete="onSidebarDeleteDashboard(activeDashboard.id)"
					@newDashboard="createWorkspaceDashboard"
					@newFromTemplate="templateGalleryOpen = true"
					@expandDashboards="loadDetailFieldsOnce"
					@detailFilter="onDetailFilter" />
				<!-- dashboards-personal-hide-ui REQ-PERSUI-002: what this
				     person hid, with Show again and Reset my view. -->
				<HiddenWidgetsControl
					v-if="canHideForMe"
					:hiddenPlacements="personalLayer.hiddenPlacements"
					:availableWidgets="availableWidgets"
					@showAgain="onShowAgain"
					@reset="onResetPersonalView" />
			</div>
		</Teleport>

		<!-- Delete confirmation, with the number of dashboards under it. -->
		<DeleteDashboardDialog
			v-if="mountedModals.deleteDialog"
			:open="deleteTarget !== null"
			:name="deleteTarget?.name ?? ''"
			:childCount="deleteChildCount"
			@update:open="onDeleteDialog"
			@confirm="confirmDeleteDashboard" />

		<!-- REQ-VERSUI-003: Restore this version? from the version bar. -->
		<RestoreVersionDialog
			v-if="restorePrompt && viewedVersion"
			:open="true"
			:version="viewedVersion.version"
			:dashboardUuid="viewedVersion.dashboardUuid"
			@confirm="restoreViewedVersion"
			@update:open="restorePrompt = false" />

		<!-- REQ-EDIT-003/004: Save changes? / Discard changes? (board LpEdit), the kit's question. -->
		<CnPageLeaveDialog
			v-if="draftPrompt !== null"
			:open="true"
			:mode="draftPrompt.mode"
			:changes="draftChangeCount"
			:pageName="activeDashboard?.name || ''"
			:note="
				draftPrompt.mode === 'cancel'
					? t(
							'launchpad',
							'Discard puts the dashboard back the way it was before you started. This cannot be undone.',
						)
					: t(
							'launchpad',
							'You are leaving edit mode. Don\'t save puts the dashboard back the way it was before you started.',
						)
			"
			@choose="draftPrompt.resolve($event)" />

		<!-- Remove widget? / Remove tile? / Remove container? (board LpRemoveWidget). -->
		<!-- The shared question of every widget builder (nextcloud-vue, hydra shared-page-editor-kit). -->
		<CnRemoveWidgetDialog
			v-if="removalPrompt !== null"
			:open="true"
			:kind="removalPrompt.kind"
			:widgetName="removalPrompt.name"
			:pageName="activeDashboard?.name || ''"
			:children="removalPrompt.tiles"
			childKind="tile"
			:restoreHint="t('launchpad', 'the Versions tab in Dashboard settings')"
			@confirm="removalPrompt.resolve(true)"
			@close="removalPrompt.resolve(false)" />

		<!-- Main dashboard grid -->
		<!-- platform-dashboard-theme-and-css REQ-THM-001: the dashboard's own
		     look is drawn on this region only, as scoped CSS variables; the
		     header, the navigation and other dashboards keep the theme. -->
		<div
			class="launchpad-container launchpad-dashboard"
			:class="{
				'launchpad-edit-mode': isEditMode,
				'launchpad-container--fill': fillsHeight,
			}"
			:data-settling="gridSettled ? null : ''"
			:data-dashboard-uuid="activeDashboard?.uuid || null"
			:style="dashboardLookStyle"
			data-testid="launchpad-dashboard-region">
			<!-- REQ-VERSUI-006: an older version, read-only, with its bar (LpViewVersion). -->
			<VersionViewBar
				v-if="viewedVersion"
				:version="viewedVersion.version"
				:published="publishedVersionOfActive"
				:canRestore="
					viewedVersion.version.versionNumber !== viewedVersion.newest
				"
				:busy="restoringViewed"
				@back="backToCurrentVersion"
				@restore="restorePrompt = true" />
			<!-- Board LpEdit: the edit bar, with the edit actions; the kit's
			     shared CnPageEditBar (hydra shared-page-editor-kit). -->
			<CnPageEditBar
				v-if="isEditMode && activeDashboard"
				:pageName="activeDashboard.name || ''"
				:toolbarLabel="t('launchpad', 'Edit dashboard')"
				:columns="activeDashboard.gridColumns || 12"
				:showSettings="canConfigureActiveDashboard"
				:settingsLabel="t('launchpad', 'Dashboard settings')"
				:changeCount="draftChangeCount"
				:saving="savingDraft"
				undoable
				:canUndo="editHistory.canUndo"
				:canRedo="editHistory.canRedo"
				@undo="editUndo"
				@redo="editRedo"
				@setColumns="setGridColumns"
				@addWidget="openWidgetModal"
				@openSettings="openConfigModal"
				@cancel="onCancelEdit"
				@save="onSaveEdit"
				@leave="toggleEditMode"
				@dock="editBarDock = $event" />
			<!-- publication-is-a-version REQ-PUB-007: the draft bar (LpDraft),
			     under the edit bar in edit mode. -->
			<DraftBar
				v-if="activeDashboard && !kiosk && canEdit"
				:dashboard="activeDashboard"
				:inEditMode="isEditMode"
				:busy="savingDraft || publishingDraft"
				canView
				@viewPublished="viewVersion"
				@publish="onDraftPublish"
				@schedule="openPublicationTab"
				@saveAndPublish="onSaveEdit({ publish: true })" />
			<!-- A dashboard without a title widget or greeting row opens with
			     its name and the "Meer" menu (LpWorkspace, LpIntranet). With the
			     title widget, More is in it (REQ-TTL-007) and this row shows
			     only while an older version is open. -->
			<DashboardPageHeader
				v-if="
					activeDashboard
					&& !kiosk
					&& !isEditMode
					&& (hasTitleWidget
						? viewedVersionLabel !== ''
						: !hasGroundHeader)
				"
				:dashboard="activeDashboard"
				:titleInGrid="hasTitleWidget"
				:source="activeDashboardSource"
				:isDefault="activeDashboard.uuid === badgeDashboardUuid"
				:permissionLevel="permissionLevel"
				:showsPeriod="showsPeriod"
				:period="dashboardPeriod"
				:versionLabel="viewedVersionLabel"
				@update:period="onPeriodChange" />
			<!-- A greeting on the page ground (the today-first hero) is the
			     title row, so the language heading draws no name or
			     description above it, only the fallback note. -->
			<DashboardLanguageHeading
				:dashboard="activeDashboard"
				:titleInGrid="hasTitleWidget || hasGroundHeader"
				@resolved="dashboardTranslation = $event" />
			<DashboardBreadcrumb
				:dashboard="activeDashboard"
				@navigate="onBreadcrumbNavigate" />
			<!-- drill-down-cross-widget-filter REQ-CWF-006, REQ-CWF-007. -->
			<!-- A dashboard with an active-filters widget shows them there. -->
			<ActiveFiltersPanel
				v-if="activeDashboard && !hasFiltersWidget"
				:clauses="filterClauses"
				:labels="filterSession?.labels ?? {}"
				:widgetNames="filterWidgetNames"
				:valueNames="filterValueNames"
				@remove="onFilterRemove"
				@reset="onFilterReset" />
			<FilterBreadcrumb
				v-if="activeDashboard && filterSession && !hasFiltersWidget"
				:hierarchies="filterSession.bus.hierarchies"
				:clauses="filterClauses"
				:labels="filterSession.labels"
				:valueNames="filterValueNames"
				@pop="onFilterPop" />
			<p
				v-if="canManagePublication && publicationNote && isLegacyPublication"
				class="launchpad-publication-note"
				role="status"
				data-testid="publication-note">
				{{ publicationNote }}
			</p>
			<!-- building-edit-a-dashboard-together: no lock in edit mode; a
				refusal says so, and colleagues editing are shown. -->
			<!-- platform-baseline REQ-PLB-009: on a phone, the offer to put
			     LaunchPad on the home screen (board LpMobile). -->
			<!-- On a phone with a title widget both notices sit under the title,
			     inside its cell (board LpMobile); see phoneNoticesInTitle. -->
			<InstallBanner
				v-if="!kiosk && !isEditMode && !phoneNoticesInTitle"
				:kiosk="kiosk" />
			<!-- phone-hidden-widgets-named REQ-MRA-007: on a phone, the
			     widgets that need a larger screen are hidden and named. -->
			<PhoneHiddenNotice
				v-if="!kiosk && !phoneNoticesInTitle"
				:titles="phoneHiddenTitles" />
			<EditLockBanner :status="presence.state.status" />
			<CoEditorsBanner v-if="isEditMode" :editors="presence.state.editors" />
			<!-- The grid is built with its column count and does not follow a
			     later change of it, so a new count builds a new grid. In edit
			     mode it is the kit's page editor (REQ-EDIT-010): embedded, with
			     launchpad's own bar and widget menu; the read view stays the
			     plain grid. -->
			<component
				:is="isEditMode ? 'CnPageEditor' : 'CnDashboardGrid'"
				v-if="activeDashboard"
				:key="`grid-${isEditMode ? 'edit' : 'read'}-columns-${activeDashboard.gridColumns || 12}`"
				ref="dashboardGrid"
				v-bind="gridBindings"
				v-on="gridListeners"
				@vue:mounted="onGridMounted">
				<template #widget="{ item: cell }">
					<!-- The editor hands its cnPage widget; the cell renders the placement. -->
					<template
						v-for="item in [placementOf(cell)]"
						:key="placementItemKey(item)">
						<!-- tile-quick-search. Dimming is REACTIVE: the `search`
						     widget writes the current match set into the tileSearch
						     store and this binding renders the consequence, so no
						     component reaches in to toggle classes and nothing reads
						     the placement id back out of the DOM (ADR-004).
						     `data-placement-id` remains as the addressing mechanism
						     for the two things that must stay imperative — scrolling
						     a chosen tile into view and clicking its link — and as
						     the e2e suite's selector. -->
						<div
							:ref="(el) => rememberCard(el, item)"
							class="launchpad-grid-item"
							:class="{
								'launchpad-grid-item--dimmed': isTileDimmed(item),
								'launchpad-grid-item--hidden-for-viewers':
									item.hiddenForViewers === true,
								'launchpad-grid-item--motion': !isEditMode,
							}"
							:style="motionStyle(item)"
							:data-placement-id="item.id"
							@contextmenu="onWidgetRightClick($event, item)">
							<!-- REQ-VIS-013: the visibility rules hide this widget for its
							     viewers; the owner and editors still see it, dimmed. -->
							<span
								v-if="item.hiddenForViewers === true"
								class="launchpad-grid-item__hidden-badge"
								data-testid="hidden-for-viewers-badge">
								{{ t('launchpad', 'Hidden for viewers') }}
							</span>
							<!-- Tile placements render the launcher tile directly. -->
							<TileWidget
								v-if="isTilePlacement(item)"
								:tile="getTileData(item)"
								:editMode="isEditMode"
								:placementId="item.id"
								:content="item.content || null"
								:healthPingEnabled="
									item.content
									&& item.content.healthPingEnabled === true
								"
								:pingInterval="
									item.content && item.content.pingInterval
								"
								:linkTarget="
									(item.content && item.content.linkTarget) || null
								"
								:defaultLinkTarget="
									(activeDashboard
										&& activeDashboard.defaultLinkTarget)
									|| null
								"
								:removeLocked="!isRemovablePlacement(item)"
								:embedHref="placementEmbedHref(item)"
								:embedAsksFirst="isDraftDirty"
								@edit="openTileEditorForEdit(item)"
								@move="handleContextMenuMove(item)"
								@whoSees="handleContextMenuVisibilityRules(item)"
								@readConfirmation="readConfirmationPlacement = item"
								@duplicate="duplicateWidget(item.id)"
								@embed="openEmbedAfterDraft"
								@remove="removeWidget(item.id)" />
							<!-- All other placements render through the widget wrapper. -->
							<WidgetWrapper
								v-else
								:placement="item"
								:widget="getWidget(item.widgetId)"
								:availableWidgets="availableWidgets"
								:editMode="isEditMode"
								:outstandingAcknowledgement="
									isPlacementOutstanding(item)
								"
								:canHideForMe="canHideForMe"
								:embedHref="placementEmbedHref(item)"
								:embedAsksFirst="isDraftDirty"
								:removeLocked="!isRemovablePlacement(item)"
								:holdContent="awaitsSourceAnswer(item)"
								@duplicate="duplicateWidget"
								@embed="openEmbedAfterDraft"
								@remove="removeWidget(item.id)"
								@style="handleContextMenuEdit(item)"
								@edit="handleContextMenuEdit(item)"
								@move="handleContextMenuMove(item)"
								@whoSees="handleContextMenuVisibilityRules(item)"
								@readConfirmation="readConfirmationPlacement = item"
								@acknowledged="onWidgetAcknowledged"
								@hideForMe="onHideForMe"
								@addChild="onAddChild"
								@childLayout="onChildLayout" />
							<!-- Board LpMobile: on a phone the install offer and the
							     hidden-widgets notice follow the title widget. -->
							<template
								v-if="phoneNoticesInTitle && isTitleCell(item)">
								<InstallBanner :kiosk="kiosk" />
								<PhoneHiddenNotice :titles="phoneHiddenTitles" />
							</template>
						</div>
					</template>
				</template>
			</component>

			<!-- Loading shim. The empty-state below previously rendered
			     during the initial fetch because `activeDashboard` is
			     null until `loadDashboards()` resolves; the spinner
			     keeps the "No dashboard yet" CTA out of view while the
			     user is just waiting on data. -->
			<div v-else-if="loading" class="launchpad-loading">
				<NcLoadingIcon :size="48" />
			</div>

			<!-- Empty-state shell. The "Create dashboard" affordance is gated
			     by the admin `allow_user_dashboards` flag (REQ-ASET-003,
			     extended). When the flag is off the button MUST be hidden
			     and the description swapped for a localised explainer so
			     the workspace never offers an action that would 403. -->
			<div v-else class="launchpad-empty">
				<NcEmptyContent
					:name="t('launchpad', 'No dashboard yet')"
					:description="emptyStateDescription">
					<template #icon>
						<ViewDashboard :size="64" />
					</template>
					<template v-if="allowUserDashboards" #action>
						<NcButton variant="primary" @click="handleCreateDashboard">
							{{ t('launchpad', 'Create dashboard') }}
						</NcButton>
					</template>
				</NcEmptyContent>
			</div>
			<!-- reactions-bar-at-the-foot REQ-RXN-010: view mode, at the foot
			     of the dashboard under the last widget, over the full width. -->
			<DashboardReactions
				v-if="activeDashboard?.uuid && !isEditMode"
				:dashboardUuid="activeDashboard.uuid" />
		</div>

		<!-- REQ-WDG-051/052, board LpDragWidget: the drop outline while a
		     card from Add widget is dragged or placed by keyboard; the shared
		     CnWidgetDropOutline (adopt-shared-widget-gallery REQ-WDG-073).
		     The grid element it reads is the inner .grid-stack, which names no
		     row height or margin, so they are given here: 68px rows and an
		     8px item margin on every side (16 = both sides). -->
		<CnWidgetDropOutline
			:active="widgetDrag !== null"
			:title="widgetDrag?.title || ''"
			:size="widgetDrag?.size || { w: 4, h: 3 }"
			:columns="activeDashboard?.gridColumns || 12"
			:placements="widgetPlacements"
			:gridElement="dashboardGridElement"
			:keyboard="widgetDrag?.keyboard === true"
			:start="widgetDrag?.start || null"
			:rowHeight="68"
			:inset="16"
			@drop="onDropOutlineDrop"
			@cancel="onDropOutlineCancel" />

		<!-- adopt-shared-widget-gallery REQ-WDG-071: Add widget is the shared
		     CnWidgetPicker behind launchpad's adapter. -->
		<AddWidgetPicker
			v-if="mountedModals.widgetPicker"
			ref="widgetPicker"
			:open="isWidgetModalOpen"
			:columns="activeDashboard?.gridColumns || 12"
			:widgets="addTarget ? [] : availableWidgets"
			:placedWidgetIds="placedWidgetIds"
			:discoveredApps="addTarget ? [] : discoveredApps"
			:placedAppIds="placedDiscoveredAppIds"
			:catalogueApps="addTarget ? [] : catalogueApps"
			:customTypes="addTarget ? childWidgetTypes : customWidgetTypes"
			:dashboardName="
				addTarget
					? addTargetLabel
					: (activeDashboard && activeDashboard.name) || ''
			"
			:allowedWidgets="pickerAllowedWidgets"
			:requestAppFn="requestCatalogueApp"
			:foundServices="addTarget ? [] : foundServices"
			:officeTiles="addTarget ? [] : officeTiles"
			:placements="widgetPlacements"
			:resume="pickerResume"
			@close="onWidgetPickerClose"
			@spot="pendingSpot = $event"
			@dragCard="onPickerDragCard"
			@dragEnd="onPickerDragEnd"
			@chooseSpot="onPickerChooseSpot"
			@trayOpen="onDropOutlineCancel"
			@add="addWidget"
			@addCustom="onPickCustomWidget"
			@addApp="addDiscoveredApp"
			@addCatalogueApp="addCatalogueApp"
			@tileForm="loadTileFormLists"
			@tileSave="saveTileFromPicker"
			@addApps="addAppsFromPicker"
			@importBookmarks="onAddTilesImportBookmarks" />

		<!-- Custom widget add/edit modal — registry-driven host for label,
		     text, image, link-button, etc. (REQ-WDG-010..014). The modal does
		     no API calls itself; this view persists the emitted payload. -->
		<CnAddWidgetModal
			v-if="mountedModals.customWidget"
			:show="isCustomWidgetModalOpen"
			:preselectedType="customWidgetPreselectedType"
			:initialType="customWidgetInitialType"
			:typeSelect="false"
			:kicker="customWidgetKicker"
			:languages="activeDashboard?.languages || null"
			:notices="customWidgetNotices"
			:uploadFn="iconUploadFn"
			:fileUploadFn="imageFileUpload"
			:calendarsFetcher="fetchCalendars"
			:setReturnFocus="dialogReturnFocus"
			@cancel="customWidgetCancelPressed = true"
			@close="onCustomWidgetCancel"
			@submit="saveCustomWidget" />

		<!-- Dashboard configuration modal (also used for creating a new dashboard) -->
		<DashboardConfigModal
			v-if="mountedModals.config"
			:open="isConfigModalOpen"
			:dashboard="configModalMode === 'create' ? null : activeDashboard"
			:mode="configModalMode"
			:canDelete="dashboards.length > 1"
			:defaultUuid="defaultDashboardUuid"
			:initialTab="configModalInitialTab"
			:parentOptions="dashboards"
			:saveError="configSaveError"
			:canManagePublication="canManagePublication"
			:canScheduleExports="canEdit"
			:canViewVersions="canViewVersions"
			:exportSubjects="exportSubjects"
			:unsavedChanges="isEditMode ? draftChangeCount : 0"
			@close="closeConfigModal"
			@save="saveDashboardConfig"
			@delete="deleteCurrentDashboard"
			@setDefault="onModalSetDefault"
			@versionRestored="onVersionRestored"
			@saveDraft="onSaveEdit()"
			@viewVersion="viewVersion" />

		<!-- shared-page-editor-kit 2.3: the kit's one widget settings window
		     (board LpConfigureWidget) edits every placed widget: a registry
		     widget's Content form above its Appearance, a widget held by a
		     container likewise, a Nextcloud widget on the appearance alone. -->
		<!-- Board LpTitleWidget: the title's Configure opens its own window,
		     anchored under the title, not the shared settings modal. -->
		<TitleConfigureWindow
			v-if="titleWindow"
			:placement="titleWindow.placement"
			:anchor="titleWindow.anchor"
			:grid="titleWindow.grid"
			@cancel="closeTitleWindow"
			@apply="applyTitleWindow" />
		<CnWidgetSettingsModal
			v-if="editingPlacement"
			:open="isStyleEditorOpen"
			:widget="styleEditorWidget"
			:pageName="(activeDashboard && activeDashboard.name) || ''"
			:deletable="!editingPlacement.isCompulsory && !editingPlacement.childOf"
			:languages="activeDashboard?.languages || null"
			:notices="customWidgetNotices"
			:uploadFn="iconUploadFn"
			:fileUploadFn="imageFileUpload"
			:calendarsFetcher="fetchCalendars"
			@close="closeStyleEditor"
			@save="onStyleSaved"
			@delete="deleteWidget" />

		<!-- Tile editor modal -->
		<BookmarkImportModal
			v-if="mountedModals.bookmarkImport"
			:open="isBookmarkImportOpen"
			:importBookmarks="importChosenBookmarks"
			:initialFile="bookmarkInitialFile"
			@close="closeBookmarkImport" />

		<!-- organisation-default-is-a-normal-dashboard task 4: a template is a starting point. -->
		<TemplateGalleryModal
			v-if="templateGalleryOpen"
			:open="templateGalleryOpen"
			@close="templateGalleryOpen = false"
			@use="useTemplate" />

		<!-- app-link-tile-widget REQ-APPTILE-004: the App or link tile form;
		     its "Choose the app" list replaced the Add tiles dialog. -->
		<TileEditor
			v-if="mountedModals.tileEditor"
			:open="isTileEditorOpen"
			:tile="editingTile"
			:catalogueApps="catalogueApps"
			:discoveredApps="discoveredApps"
			:foundServices="foundServices"
			:officeTiles="officeTiles"
			:placements="widgetPlacements"
			:requestAppFn="requestCatalogueApp"
			:dashboardName="(activeDashboard && activeDashboard.name) || ''"
			:groupName="editingGroupTitle"
			:groupSort="editingGroupSort"
			:inGroup="editingGroupTile !== null"
			:groups="tileEditorGroups"
			@close="closeTileEditor"
			@save="saveTile"
			@addApps="addAppsFromForm"
			@importBookmarks="onAddTilesImportBookmarks"
			@delete="deleteTile" />

		<!-- Widget right-click context menu (REQ-WDG-015..017). The
		     popover renders only in edit mode, anchored at the cursor.
		     Clicking Edit reuses AddWidgetModal with the placement set
		     as `editingWidget`; Remove calls the placement-delete path
		     of REQ-WDG-005; Cancel is a no-op close. -->
		<WidgetContextMenu
			v-if="contextMenuVisible"
			:top="contextMenuTop"
			:left="contextMenuLeft"
			:removeLocked="!contextMenuCanRemove"
			:editLabel="contextMenuLabels.edit"
			:deleteLabel="contextMenuLabels.remove"
			:hideWhoSees="contextMenuOnTitle"
			:hideReadConfirmation="contextMenuOnTitle"
			:hideDuplicate="contextMenuOnTitle"
			:showEmbed="
				!contextMenuOnTitle
				&& placementEmbedHref(grid.state.selectedWidget) !== ''
			"
			:embedDisabled="contextMenuOnDraft"
			@edit="grid.triggerEdit()"
			@move="grid.triggerMove()"
			@remove="grid.triggerRemove()"
			@visibilityRules="grid.triggerVisibilityRules()"
			@readConfirmation="openReadConfirmation()"
			@duplicate="duplicateWidget(grid.state.selectedWidget?.id)"
			@embed="
				openEmbedAfterDraft(placementEmbedHref(grid.state.selectedWidget))
			"
			@close="grid.closeContextMenu()" />

		<!-- engagement-acknowledgement-toggle REQ-ACK-007: ask readers to
		     confirm they have read a widget. -->
		<ReadConfirmationDialog
			v-if="readConfirmationPlacement"
			:open="true"
			:placement="readConfirmationPlacement"
			@update:open="
				(v) => {
					if (!v) readConfirmationPlacement = null
				}
			"
			@save="saveReadConfirmation" />

		<!-- Keyboard-operable move/resize panel (WCAG 2.1 SC 2.1.1). The
		     pointer-only GridStack drag has no keyboard equivalent, so the
		     context menu's "Move" item opens this panel, which nudges the
		     placement through the same pure `nudgePlacement()` helper the
		     drag path's collision model uses. -->
		<WidgetMovePanel
			v-if="mountedModals.movePanel"
			:open="movePanelOpen"
			:placement="movePanelPlacement"
			:allPlacements="widgetPlacements"
			:gridColumns="activeDashboard?.gridColumns || 12"
			@save="handleMoveSave"
			@close="closeMovePanel" />

		<!-- "Who sees this widget?" (conditional-visibility-editor
		     REQ-CVUI-006/007). Opened from the widget's menu and its
		     right-click menu in edit mode. -->
		<VisibilityRulesModal
			v-if="mountedModals.visibility"
			:open="isVisibilityModalOpen"
			:placementId="visibilityPlacementId"
			:widgetTitle="visibilityWidgetTitle"
			:dashboardName="activeDashboard?.name || ''"
			:ruleMatch="visibilityRuleMatch"
			:draft="visibilityDraft"
			@close="closeVisibilityRules"
			@ruleAdded="onVisibilityRulesChanged"
			@ruleUpdated="onVisibilityRulesChanged"
			@ruleRemoved="onVisibilityRulesChanged"
			@ruleMatchChanged="onRuleMatchChanged" />
	</div>
</template>

<script>
import {
	CnDashboardGrid,
	CnPageEditBar,
	CnPageEditor,
	CnPageLeaveDialog,
	CnRemoveWidgetDialog,
	NcButton,
	NcEmptyContent,
	NcLoadingIcon,
} from '@conduction/nextcloud-vue'
import { showError, showInfo, showLoading, showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { mapActions, mapState } from 'pinia'
import {
	computed,
	defineAsyncComponent,
	nextTick,
	provide,
	reactive,
	ref,
	shallowRef,
} from 'vue'
// Icons
import ViewDashboard from 'vue-material-design-icons/ViewDashboard.vue'
// Components
import {
	IDLE_TIMEOUT_MS,
	LazyMountSupport,
	SETTLE_DELAY_MS,
} from '../components/LazyMount.vue'
import TileWidget from '../components/TileWidget.vue'
import WidgetContextMenu from '../components/Widgets/WidgetContextMenu.vue'
import WidgetWrapper from '../components/WidgetWrapper.vue'
import ActiveFiltersPanel from '../components/Workspace/ActiveFiltersPanel.vue'
import CoEditorsBanner from '../components/Workspace/CoEditorsBanner.vue'
import DashboardBreadcrumb from '../components/Workspace/DashboardBreadcrumb.vue'
import DashboardLanguageHeading from '../components/Workspace/DashboardLanguageHeading.vue'
import DashboardMoreMenu from '../components/Workspace/DashboardMoreMenu.vue'
import DashboardPageHeader from '../components/Workspace/DashboardPageHeader.vue'
import DashboardPeriodControl from '../components/Workspace/DashboardPeriodControl.vue'
import DashboardReactions from '../components/Workspace/DashboardReactions.vue'
import DraftBar from '../components/Workspace/DraftBar.vue'
import EditLockBanner from '../components/Workspace/EditLockBanner.vue'
import FilterBreadcrumb from '../components/Workspace/FilterBreadcrumb.vue'
import HiddenWidgetsControl from '../components/Workspace/HiddenWidgetsControl.vue'
import InstallBanner from '../components/Workspace/InstallBanner.vue'
import PhoneHiddenNotice from '../components/Workspace/PhoneHiddenNotice.vue'
import VersionViewBar from '../components/Workspace/VersionViewBar.vue'
import {
	addChildIn,
	childSubjectId,
	duplicateChildIn,
	findChildIn,
	patchChildIn,
	removeChildIn,
	withChildGeometry,
} from '../utils/containerChildren.js'
import { embedAdminHref, isOwnedDashboard } from '../utils/dashboardRows.js'
import { isDraftPlacement } from '../utils/editDraft.js'
import { printDashboard } from '../utils/printDashboard.js'
// The dialogs and modals load the first time they open, not with the page.
const DeleteDashboardDialog = defineAsyncComponent(
	() => import('../dialogs/DeleteDashboardDialog.vue'),
)
const RestoreVersionDialog = defineAsyncComponent(
	() => import('../dialogs/RestoreVersionDialog.vue'),
)
const ReadConfirmationDialog = defineAsyncComponent(
	() => import('../dialogs/ReadConfirmationDialog.vue'),
)
const BookmarkImportModal = defineAsyncComponent(
	() => import('../modals/BookmarkImportModal.vue'),
)
const TemplateGalleryModal = defineAsyncComponent(
	() => import('../modals/TemplateGalleryModal.vue'),
)

/** The content keys the tile form writes; every other key survives a save. */
const TILE_FORM_CONTENT_KEYS = Object.freeze([
	'healthPingEnabled',
	'healthUrl',
	'expectedStatus',
	'pingInterval',
	'internalUrl',
	'linkTarget',
	'colourToken',
	'remote',
	'sso',
	'mode',
	'textColour',
	'iconOnly',
	'pinned',
])
const DashboardConfigModal = defineAsyncComponent(
	() => import('../modals/DashboardConfigModal.vue'),
)
const TileEditor = defineAsyncComponent(() => import('../modals/TileEditor.vue'))
const VisibilityRulesModal = defineAsyncComponent(
	() => import('../modals/VisibilityRulesModal.vue'),
)
const WidgetMovePanel = defineAsyncComponent(
	() => import('../modals/WidgetMovePanel.vue'),
)
const AddWidgetPicker = defineAsyncComponent(
	() => import('../modals/AddWidgetPicker.vue'),
)
const CnWidgetDropOutline = defineAsyncComponent(
	() =>
		import('@conduction/nextcloud-vue/dist/esm/components/CnWidgetDropOutline/CnWidgetDropOutline.vue.js'),
)
// The add-widget dialog and the style editor load when they first open
// (split-workspace-bundle REQ-SHELL-022), not with the entry bundle.
const CnAddWidgetModal = defineAsyncComponent(
	() =>
		import('@conduction/nextcloud-vue/dist/esm/dialogs/CnAddWidgetModal.vue.js'),
)
const TitleConfigureWindow = defineAsyncComponent(
	() => import('../components/Widgets/TitleConfigureWindow.vue'),
)
const CnWidgetSettingsModal = defineAsyncComponent(
	() =>
		import('@conduction/nextcloud-vue/dist/esm/dialogs/CnWidgetSettingsModal.vue.js'),
)
import { createFilterTelemetry } from '../composables/filterTelemetry.js'
// Composables
import { useDashboardFilterSession } from '../composables/useDashboardFilterSession.js'
import { useDashboardPresence } from '../composables/useDashboardPresence.js'
import { useGridManager } from '../composables/useGridManager.js'
import {
	getWidgetTypeEntry,
	listWidgetTypes,
	offeredForViewer,
	shownForViewer,
} from '../constants/widgetRegistry.js'
import { api } from '../services/api.js'
import { canvasKey, foldIntoDraft, toEditPage } from '../services/editCanvas.js'
import { uploadDataUrl, uploadFile } from '../services/resourceService.js'
import {
	hidesWhenUnavailable,
	isSourceAvailable,
	sourceKey,
} from '../services/sourceAvailability.js'
// Stores
import { useCalculatedFieldsStore } from '../stores/calculatedFields.js'
import { useDashboardStore } from '../stores/dashboard.js'
import { usePersonalLayerStore } from '../stores/personalLayer.js'
import { useTileStore } from '../stores/tiles.js'
import { useTileSearchStore } from '../stores/tileSearch.js'
import { useWidgetStore } from '../stores/widgets.js'
import {
	appBase,
	bootHash,
	bootPath,
	dashboardUuidFromHash,
} from '../utils/bootPath.js'
import { applyCustomCss, DASHBOARD_STYLE_ID } from '../utils/customCss.js'
import { lookStyle } from '../utils/dashboardLook.js'
import { entranceSteps } from '../utils/dashboardMotion.js'
import {
	addressWithPeriod,
	namesPeriod,
	readPeriod,
} from '../utils/dashboardPeriod.js'
import {
	appTileFromDiscoveredApp,
	discoveredAppIdsOnDashboard,
	tileFromCatalogueApp,
} from '../utils/discoveredTile.js'
import { handOver } from '../utils/firstPaintHandover.js'
import { adoptStatusLine, countWaitingWidgets } from '../utils/firstPaintStatus.js'
import { preloadFirstViewportRenderers } from '../utils/firstViewport.js'
import { whenFitCellsSettle } from '../utils/fitCellsSettled.js'
import { gridItemLabel } from '../utils/gridItemLabel.js'
import {
	dashboardGroups,
	groupChildToTile,
	isGroupTileChild,
	parseTabGroupId,
	withGroupTileRemoved,
	withGroupTileSaved,
	withTileMovedIn,
	withTileMovedIntoTab,
} from '../utils/groupTiles.js'
import { resolveHeaderActionsTarget } from '../utils/headerActionsDock.js'
import { isKioskMode, KIOSK_REFRESH_MS, startKioskView } from '../utils/kioskMode.js'
import {
	isContentLinkTile,
	linkTileFieldContent,
	linkTileFields,
} from '../utils/linkTileFields.js'
import { loadInitialState, takeBootRead } from '../utils/loadInitialState.js'
import { logger } from '../utils/logger.js'
import {
	dashboardGridColumnOpts,
	PACKED_ROW_SPLIT,
} from '../utils/narrowGridLayout.js'
import { newWidgetSize } from '../utils/newWidgetSize.js'
import {
	hiddenWidgetTitle,
	isPhoneReady,
	isPhoneWidth,
	phoneHiddenPlacements,
} from '../utils/phoneHiddenWidgets.js'
import { publicationState } from '../utils/publication.js'
import { readerText } from '../utils/readerLanguage.js'
import { showRestored } from '../utils/restoredToast.js'
import { dialogReturnFocus, restoreLostFocus } from '../utils/returnFocus.js'
import { parseServerStamp } from '../utils/serverStamp.js'
import { isLaunchType, launchContent, launchFields } from '../utils/tileLaunch.js'
import {
	appTileAsTileContent,
	RETIRED_APP_TILE,
	tileMode,
} from '../utils/tileMode.js'
import { childTitle, textOf } from '../utils/tileSort.js'
import {
	isTitlePlacement,
	menuButtonKind,
	translatedDashboard,
	withTitlePlacement,
} from '../utils/titleWidget.js'
import {
	withoutClosingUp,
	withoutUnavailableNcWidgets,
} from '../utils/unavailableNcWidgets.js'
import { consumersPerDimension } from '../utils/widgetBusConsumption.js'
import { busNotices } from '../utils/widgetBusNotices.js'
import { resolveWidgetTitle } from '../utils/widgetTitle.js'

/** The workspace grid's row height in pixels; matches `:cellHeight` above. */
const GRID_ROW_HEIGHT = 68

/**
 * A pathname without the `/index.php` front controller or a trailing slash,
 * so an address and the canonical deep link compare as the same route
 * whether or not the instance rewrites URLs.
 *
 * @param {string} path The pathname.
 * @return {string} The bare pathname.
 */
function barePath(path) {
	return path.replace(/^\/index\.php(?=\/)/, '').replace(/\/+$/, '')
}

/**
 * Whether a placement is a tile: a launcher tile (`tile`, `tile-{id}`, or an
 * inline tile with a `tileType`) or an app tile.
 *
 * @param {object} placement The placement.
 * @return {boolean}
 * @spec openspec/specs/widgets/spec.md
 */
export function isTilePlacement(placement) {
	const id = String(placement?.widgetId ?? '')
	return (
		id === 'tile'
		|| id === 'app-tile'
		|| id.startsWith('tile-')
		|| Boolean(placement?.tileType)
	)
}

/**
 * Whether a placement is an App or link tile in app mode (or a retired app
 * tile), which the tile form edits.
 *
 * @param {object} placement The placement.
 * @return {boolean}
 * @spec openspec/changes/archive/2026-11-27-app-link-tile-widget/specs/app-tile-widget/spec.md#requirement-the-tile-form-starts-with-app-or-link-req-apptile-004
 */
export function isAppModeTile(placement) {
	const id = placement?.widgetId
	return (
		id === RETIRED_APP_TILE
		|| (id === 'tile' && tileMode(placement?.content) === 'app')
	)
}

/**
 * The tile form's data for an app-mode tile.
 *
 * @param {object} placement The placement.
 * @return {object} The form data.
 * @spec openspec/changes/archive/2026-11-27-app-link-tile-widget/specs/app-tile-widget/spec.md#requirement-the-tile-form-starts-with-app-or-link-req-apptile-004
 */
export function appTileFormData(placement) {
	const content = appTileAsTileContent(placement?.content)
	return {
		id: placement.id,
		mode: 'app',
		appId: content.appId || '',
		title: placement.customTitle || content.appId || '',
		colourToken: content.colourToken || '',
		textColour: content.textColour || '',
		showCount: content.showCount !== false,
		pinned: content.pinned === true,
		iconOnly: content.iconOnly === true,
	}
}

/**
 * The content a link tile stores from the form: its mode, text colour, what
 * is on it and its pin.
 *
 * @param {object} fields The form's fields or appearance.
 * @return {object} The content fields.
 * @spec openspec/changes/archive/2026-11-27-app-link-tile-widget/specs/app-tile-widget/spec.md#requirement-the-text-colour-is-the-tiles-own-and-is-checked-for-contrast-req-apptile-005
 */
export function linkTileContent(fields) {
	const content = { mode: 'link', textColour: fields?.textColour || 'white' }
	if (fields?.colourToken) {
		content.colourToken = fields.colourToken
	}
	if (fields?.iconOnly === true) {
		content.iconOnly = true
	}
	if (fields?.pinned === true) {
		content.pinned = true
	}
	return content
}

/**
 * A placement with the minimum size its widget type registers, so the grid
 * lets a divider be one row and a tile one cell (one column, one row) while
 * other widgets keep the grid's minimum. Without the one-row minimum the
 * grid stretched a one-cell app tile to two rows (board LpMobile).
 *
 * @param {object} placement The placement.
 * @return {object} The placement, or a copy carrying `minHeight` / `minWidth`.
 * @spec openspec/specs/divider-widget/spec.md#requirement-req-div-006-default-widget-sizing
 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
 */
export function withTypeMinHeight(placement) {
	const entry = getWidgetTypeEntry(placement?.widgetId)
	const extra = {}
	const minHeight = isTilePlacement(placement) ? 1 : entry?.minHeight
	if (Number.isFinite(minHeight) && placement.minHeight === undefined) {
		extra.minHeight = minHeight
	}
	const minWidth = isTilePlacement(placement) ? 1 : entry?.minWidth
	if (Number.isFinite(minWidth) && placement.minWidth === undefined) {
		extra.minWidth = minWidth
	}
	return Object.keys(extra).length === 0 ? placement : { ...placement, ...extra }
}

/**
 * The update body of a dashboard settings save: the fields the modal sent.
 *
 * @param {object} config The modal's save.
 * @param {string} config.name Display name.
 * @param {string} config.description Short description.
 * @param {string} config.icon Icon key or URL.
 * @param {string} [config.parentUuid] Parent uuid, '' for none.
 * @param {string} [config.slug] Web address name.
 * @param {object} [config.look] The changed look fields (REQ-THM-001).
 * @param {string} [config.defaultLinkTarget] How tiles open, '' for the link-type rule.
 * @param {Array<object>} [config.hierarchies] The hierarchy descriptors, only when changed.
 * @return {object} The body for `api.updateDashboard`.
 * @spec openspec/specs/dashboards/spec.md
 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/specs/cross-widget-filter/spec.md#requirement-req-cwf-011-a-dashboard-stores-its-hierarchies
 */
function dashboardUpdateData({
	name,
	description,
	icon,
	parentUuid,
	slug,
	look,
	defaultLinkTarget,
	hierarchies,
}) {
	const data = { name, description, icon }
	// dashboard-tree-navigation: '' clears the parent; an
	// empty web address name leaves the stored one alone.
	if (parentUuid !== undefined) {
		data.parentUuid = parentUuid
	}
	if (slug) {
		data.slug = slug
	}
	// REQ-THM-001: only a changed look is sent, so a rename
	// stays a metadata edit.
	if (look) {
		Object.assign(data, look)
	}
	// launcher-tile-open-behaviour D2: '' clears the default.
	if (defaultLinkTarget !== undefined) {
		data.defaultLinkTarget = defaultLinkTarget
	}
	if (hierarchies !== undefined) {
		data.hierarchies = hierarchies
	}
	return data
}

/**
 * The placements this viewer may see, before the phone rule: visible ones,
 * and outside edit mode not those whose source is missing, whose type is
 * not offered to this viewer, or that are a Nextcloud widget whose app is
 * missing.
 *
 * @param {object} vm The Views instance.
 * @return {Array<object>} The placements.
 * @spec openspec/changes/archive/2026-11-24-phone-hidden-widgets-named/specs/launchpad-mobile-remote-access/spec.md#requirement-the-phone-notice-names-the-hidden-widgets-req-mra-007
 * @spec openspec/specs/widgets/spec.md#requirement-a-nextcloud-widget-whose-app-is-missing-is-left-out-outside-edit-mode-req-wdg-074
 */
function viewerPlacementsOf(vm) {
	const all = (vm.viewedVersion?.placements ?? vm.widgetPlacements ?? []).filter(
		(p) => p.isVisible !== 0 && p.isVisible !== false,
	)
	if (vm.isEditMode) {
		return all
	}
	const offered = all.filter((p) =>
		shownForViewer(getWidgetTypeEntry(p.widgetId), vm.integrationApps),
	)
	const shown = withoutUnavailableSources(offered, vm.unavailableSources || {})
	// REQ-WDG-074: a Nextcloud widget whose app is missing is left out, and its row closes up.
	return withoutUnavailableNcWidgets(shown, vm.availableWidgets)
}

/**
 * Leaves out the placements whose source is unavailable and closes up their
 * rows, so the widget beside one does not sit next to an empty cell.
 *
 * @param {Array<object>} placements The placements offered to the viewer.
 * @param {object} unavailable Source key to `true` for each unavailable source.
 * @return {Array<object>} The placements left, rows closed up.
 * @spec openspec/specs/admin-templates/spec.md#requirement-req-tmpl-022-a-list-on-a-register-that-is-not-here-is-hidden
 */
function withoutUnavailableSources(placements, unavailable) {
	const hidden = placements.filter(
		(p) => hidesWhenUnavailable(p) && unavailable[sourceKey(p.content)] === true,
	)
	return withoutClosingUp(placements, new Set(hidden))
}

/**
 * Whether a placement is a greeting on the page ground (a header with
 * `ground`), the title row of dashboards from before the title widget.
 *
 * @param {object} placement A placement.
 * @return {boolean}
 * @spec openspec/specs/runtime-shell/spec.md#requirement-req-shell-009-no-navigation-panel-the-destinations-are-in-the-more-menu
 */
function isGroundHeader(placement) {
	// The today-first hero is the greeting of the page (board LpToday): it
	// opens the page, so no title row (the injected title widget or the page
	// header) goes above it. More stays in the floating top-right controls.
	return (
		placement?.widgetId === 'today-first'
		|| (placement?.widgetId === 'header' && placement?.content?.ground === true)
	)
}

/**
 * The viewer's placements with the title widget at the top when the
 * dashboard reaches the page without one (REQ-TTL-002). Not in edit mode,
 * where the draft holds what is stored, and not beside a greeting on the page
 * ground, which still carries the title until the upgrade converts it.
 *
 * @param {object} vm The Views instance.
 * @param {Array<object>} placements The viewer's placements.
 * @return {Array<object>}
 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-every-dashboard-has-exactly-one-title-widget-req-ttl-002
 */
function withViewerTitle(vm, placements) {
	if (!vm.activeDashboard || vm.isEditMode) {
		return placements
	}
	if (placements.some((placement) => placement?.widgetId === 'today-first')) {
		return withoutTitleAboveHero(placements)
	}
	if (placements.some(isGroundHeader)) {
		return placements
	}
	return withTitlePlacement(placements, vm.activeDashboard.gridColumns)
}

/**
 * The placements without a stored title widget, for a dashboard that opens
 * with the today-first hero: the hero is the page's title row, so a title an
 * install or seed stored before it (two rows above the hero) is left out of
 * the read view, and every widget below it moves up by its rows.
 *
 * @param {Array<object>} placements The viewer's placements.
 * @return {Array<object>}
 * @spec openspec/specs/today-first-widget/spec.md#requirement-req-tfw-010-nothing-stands-above-the-today-first-hero
 */
function withoutTitleAboveHero(placements) {
	const title = placements.find(isTitlePlacement)
	if (!title) {
		return placements
	}
	const top = Number(title.gridY) || 0
	const rows = Number(title.gridHeight) || 0
	return placements
		.filter((placement) => placement !== title)
		.map((placement) =>
			Number(placement.gridY) >= top + rows
				? { ...placement, gridY: Number(placement.gridY) - rows }
				: placement,
		)
}

export default {
	// Multi-word per vue/multi-word-component-names. This is the `name` option
	// (devtools / findComponent), NOT the registration key — parents still
	// register and stub it as `Views`.
	name: 'DashboardViews',
	components: {
		NcButton,
		NcEmptyContent,
		NcLoadingIcon,
		ViewDashboard,
		CnDashboardGrid,
		CnPageEditor,
		WidgetWrapper,
		TileWidget,
		AddWidgetPicker,
		CnWidgetDropOutline,
		CnWidgetSettingsModal,
		TitleConfigureWindow,
		BookmarkImportModal,
		TemplateGalleryModal,
		TileEditor,
		DashboardConfigModal,
		CnAddWidgetModal,
		WidgetContextMenu,
		WidgetMovePanel,
		VisibilityRulesModal,
		CnPageEditBar,
		DraftBar,
		RestoreVersionDialog,
		VersionViewBar,
		DashboardMoreMenu,
		DashboardReactions,
		ReadConfirmationDialog,
		DashboardLanguageHeading,
		DashboardPageHeader,
		DashboardPeriodControl,
		DashboardBreadcrumb,
		ActiveFiltersPanel,
		FilterBreadcrumb,
		DeleteDashboardDialog,
		CnPageLeaveDialog,
		CnRemoveWidgetDialog,
		CoEditorsBanner,
		EditLockBanner,
		HiddenWidgetsControl,
		InstallBanner,
		PhoneHiddenNotice,
	},

	// REQ-INIT-004 / REQ-ASET-003 / REQ-TMPL-012: pull typed initial-state
	// values down the tree. Defaults keep the UX safe when keys are missing.
	inject: {
		allowUserDashboards: {
			from: 'allowUserDashboards',
			default: false,
		},

		// Which apps behind the integration widgets are enabled for the
		// viewer (wiki-widget REQ-WIKI-004); the picker leaves out the rest.
		integrationApps: {
			from: 'integrationApps',
			default: () => ({}),
		},

		primaryGroupName: {
			from: 'primaryGroupName',
			default: '',
		},

		// Server-computed admin flag (PageController initial state); only
		// decides whether "Take over" is offered. The server checks again.
		isAdmin: {
			from: 'isAdmin',
			default: false,
		},

		// Canonical slug-chain path the server resolved for the active
		// dashboard. Empty string when no dashboard is active OR the
		// active one has no slug. Read once on mount to bring
		// `window.location.pathname` in line with what the server
		// rendered (handles renamed parents / stale bookmarks).
		injectedDeepLinkPath: {
			from: 'deepLinkPath',
			default: '',
		},

		// UUID of the dashboard the server resolved for this request; for a
		// slug address, the dashboard that address names (REQ-DDL-002).
		injectedActiveDashboardId: {
			from: 'activeDashboardId',
			default: '',
		},
	},

	/**
	 * A group (container) on this dashboard opens the tile form for a tile
	 * inside it through this opener (REQ-TILE-041).
	 *
	 * @return {object} the provided opener.
	 * @spec openspec/changes/archive/2026-11-25-tile-form-board-sync/specs/tiles/spec.md#requirement-a-tiles-group-and-the-groups-order-req-tile-041
	 */
	provide() {
		return {
			openGroupTileEditor: (target) => this.openGroupTileEditor(target),
			// REQ-CWF-007: what the active-filters widget shows and does.
			launchpadFilterPanel: this.filterPanel(),
			// REQ-TTL-007: the title widget shows the open dashboard's name.
			dashboardTitleContext: computed(() => ({
				dashboard: translatedDashboard(
					this.activeDashboard,
					this.dashboardTranslation,
				),
				source: this.activeDashboardSource,
				isDefault: this.activeDashboard?.uuid === this.badgeDashboardUuid,
				permissionLevel: this.permissionLevel,
			})),

			// dashboard-discussion-widget REQ-LEAF-002: the discussion widget
			// shows the open dashboard's conversation; the access chain is
			// documented in DiscussionWidget.
			dashboardDiscussionContext: computed(() => ({
				dashboard: this.activeDashboard,
				sharedWithMe: this.sharedWithMeDashboards,
				currentUserId: this.currentUserId,
			})),

			// REQ-WDG-050: the edit menu of a widget inside a well or tabs widget.
			launchpadChildActions: {
				embedHref: (owner, child) => this.childEmbedHref(owner, child),
				asksFirst: () => this.isDraftDirty,
				openEmbed: (href) => this.openEmbedAfterDraft(href),
				duplicate: (ownerId, key) =>
					this.changeChild(ownerId, key, duplicateChildIn),

				remove: (ownerId, key) => this.removeChild(ownerId, key),
				canConfigure: (child) =>
					this.resolveWidgetType({ widgetId: child?.type }) !== null,

				configure: (ownerId, key) => this.configureChild(ownerId, key),
			},
		}
	},

	// Inject the typed initial-state snapshot pushed from `src/main.js`
	// (REQ-INIT-003..005). Defaults match the reader contract so the
	// sidebar still mounts when running under tests that don't set a
	// provider (e.g. Vitest harness) — see DashboardSwitcherSidebar specs.
	// (Inject keys are defined once below; this comment block was kept
	// as the historical anchor for the provide/inject contract.)
	/** @spec openspec/specs/dashboards/spec.md */
	setup() {
		// Reactive `canEdit` proxy handed to the grid manager composable.
		// Wrapped in Vue.observable so the composable's
		// `onWidgetRightClick` early-return tracks the live value without
		// re-creating the composable on every edit-mode toggle. When the
		// runtime-shell capability ships, this will be replaced by the
		// typed provide/inject contract and removed from local state.
		const canEditRef = reactive({ value: false })

		// `selectedWidget` from the popover may live in either of two
		// edit paths. The host-side callbacks resolve which one to use
		// (custom-type widgets → AddWidgetModal; nextcloud-widget tiles →
		// CnWidgetSettingsModal) and the placement-delete path is the same
		// `removeWidgetFromDashboard` action used by the existing remove
		// flow. The host wires these via methods after instantiation so
		// `this` is bound to the component when the callbacks fire.
		const grid = useGridManager({
			canEdit: canEditRef,
			/**
			 * Context-menu "Edit" — open the content editor for a placement.
			 *
			 * @param {object} widget Placement the context menu was opened on.
			 * @spec openspec/specs/dashboards/spec.md
			 */
			onEdit(widget) {
				// `this` is the Vue instance once we bind in `created()`.
				grid._host?.handleContextMenuEdit(widget)
			},
			/**
			 * Context-menu "Remove" — delete a placement from the dashboard.
			 *
			 * @param {object} widget Placement the context menu was opened on.
			 * @spec openspec/specs/dashboards/spec.md
			 */
			onRemove(widget) {
				grid._host?.handleContextMenuRemove(widget)
			},
			/**
			 * Context-menu "Move" — open the keyboard move/resize panel.
			 *
			 * @param {object} widget Placement the context menu was opened on.
			 * @spec openspec/specs/grid-layout/spec.md
			 */
			onMove(widget) {
				grid._host?.handleContextMenuMove(widget)
			},
			/**
			 * Context-menu "Visibility rules…" — open the conditional
			 * visibility editor for a placement.
			 *
			 * @param {object} widget Placement the context menu was opened on.
			 * @spec openspec/specs/conditional-visibility/spec.md
			 */
			onVisibilityRules(widget) {
				grid._host?.handleContextMenuVisibilityRules(widget)
			},
		})

		// nc-vue's CnNcDashboardWidgetForm (the `nc-widget` sub-form mounted by
		// CnAddWidgetModal) injects a `widgets` catalog to populate its
		// CnNcWidgetGridPicker — the same Nextcloud-native dashboard-widget
		// list already fetched into the widget store (`loadAvailableWidgets`,
		// whose own comment notes it feeds `CnNcWidgetWidget`'s runtime
		// renderer via `widgetBridge.setWidgetMetadata`). Nothing previously
		// provided it down this component's tree, so the picker always saw
		// nc-vue's inject default (`[]`) and rendered permanently empty.
		// `computed` keeps it reactive to the store across the fetch.
		provide(
			'widgets',
			computed(() => useWidgetStore().availableWidgets),
		)

		// dashboards-personal-hide-ui: this person's own layer.
		const personalLayer = usePersonalLayerStore()

		// drill-down-cross-widget-filter: the open dashboard's filter session.
		// Its bus is provided to the widgets below, which publish clicks into
		// it and read the clauses they consume (REQ-CWF-001, REQ-CWF-002).
		const filterSession = shallowRef(null)
		provide(
			'dashboardFilterBus',
			computed(() => filterSession.value?.bus ?? null),
		)

		// dashboard-period-and-download REQ-DPD-002: the period the dated
		// widgets follow, from the address; read-only, never stored.
		const dashboardPeriod = ref(
			readPeriod(typeof window === 'undefined' ? '' : window.location.search),
		)
		provide('dashboardPeriod', dashboardPeriod)
		// The widget forms offer "Date field for the period" on their register
		// source here, because this dashboard has a period (nextcloud-vue
		// period-field-on-register-forms; REQ-DPD-002).
		provide('cnOffersPeriodField', true)

		// dashboard-connections-widget REQ-LP-CONN-005: the open dashboard's
		// placements, for the connections widget that lists what they use.
		const dashboardPlacements = shallowRef([])
		provide('dashboardPlacements', dashboardPlacements)

		return {
			canEditRef,
			grid,
			personalLayer,
			filterSession,
			dashboardPeriod,
			dashboardPlacements,
		}
	},

	data() {
		return {
			/** REQ-KIOSK-001: opened with `?kiosk=1`. */
			kiosk: isKioskMode(),
			stopKiosk: null,
			kioskRefresh: null,
			/**
			 * REQ-WDG-051/052: where the next widget from Add widget lands,
			 * `{x, y, w, h, makeRoom}`, set by a drop or an Add at… choice and
			 * taken by the add that follows; null places it as before.
			 */
			pendingSpot: null,
			/** REQ-WDG-051/052: the card being dragged or placed by keyboard, `{card, title, size, keyboard, start}`. */
			widgetDrag: null,
			/** REQ-WDG-051: the Add widget window has stepped aside into its tray. */
			pickerTray: false,
			isEditMode: false,
			/** REQ-EDIT-003/004: the open leave or cancel question, with its answer callback. */
			draftPrompt: null,
			removalPrompt: null,
			/** REQ-EDIT-002: a Save of the draft is under way. */
			savingDraft: false,
			publishingDraft: false,
			/** #3482: New dashboard is being made; a second click waits for it. */
			creatingDashboard: false,
			/** Task 4 (organisation-default-is-a-normal-dashboard): the template gallery is open. */
			templateGalleryOpen: false,
			// REQ-VERSUI-006: the version shown read-only, `{version, placements, newest}`.
			viewedVersion: null,
			restorePrompt: false,
			restoringViewed: false,
			/**
			 * first-paint-skeleton REQ-FPS-003: false until the grid has been on
			 * screen for two frames. Until then GridStack's slide is off, so the
			 * first layout (the breakpoint applied while the page is still
			 * hidden behind the shell) lands in place instead of sliding in.
			 */
			gridSettled: false,
			/** What the page editor's undo and redo can do (REQ-EDIT-010). */
			editHistory: { canUndo: false, canRedo: false, changes: 0 },
			/** The viewport width, for the phone rule (REQ-MRA-007). */
			viewportWidth: typeof window === 'undefined' ? 0 : window.innerWidth,
			/** The dialogs and modals opened at least once, which stay mounted from then on. */
			mountedModals: {},
			/**
			 * The greeting row's actions element the top-right controls are
			 * teleported into, or null while they float (headerActionsDock.js).
			 */
			headerActionsTarget: null,
			/**
			 * The open dashboard's name and description in the reader's
			 * language (DashboardLanguageHeading), for the title widget.
			 */
			dashboardTranslation: null,
			// The edit bar's end, where the controls dock in edit mode.
			editBarDock: null,
			/**
			 * Sources (`register/schema`) OpenRegister said are not here,
			 * keyed by source (REQ-TMPL-022).
			 */
			unavailableSources: {},
			/**
			 * Sources (`register/schema`) OpenRegister has answered for, keyed
			 * by source: until then a list or number reading one waits in its
			 * placeholder (REQ-TMPL-022).
			 */
			answeredSources: {},
			isWidgetModalOpen: false,
			// The open set-up form came from the Add widget picker: Cancel goes
			// back to it (#3500).
			customWidgetFromPicker: false,
			/** Whether the set-up form was left with its Cancel button (not its close button or Escape), #3500. */
			customWidgetCancelPressed: false,
			// Add widget opens where it was left: back from a set-up form's Cancel (#3500).
			pickerResume: false,
			discoveredApps: [],
			// Services an administrator allowed for discovery that answered (REQ-TILE-044).
			foundServices: [],
			catalogueApps: [],
			isConfigModalOpen: false,
			configModalMode: 'edit',
			// Tab the config drawer lands on when opened (dashboard-sharing
			// spec). The top-bar share action sets this to 'sharing'.
			configModalInitialTab: 'general',
			isStyleEditorOpen: false,
			// Board LpTitleWidget: the open Configure title window, or null:
			// { placement, anchor, grid } with the boxes it stands by.
			titleWindow: null,
			// REQ-CONT-010 / REQ-TABS-006: the container (and tab) Add widget
			// here is filling: { ownerId, tabKey, title }; null for the page.
			addTarget: null,
			editingPlacement: null,
			// Deep clone of editingPlacement handed to CnWidgetSettingsModal,
			// which mutates its `widget` prop in place on Save. Editing the clone
			// keeps the live store placement untouched until the patch persists.
			styleEditorWidget: null,
			isTileEditorOpen: false,
			isBookmarkImportOpen: false,
			bookmarkInitialFile: null,
			officeTiles: [],
			editingTile: null,
			// REQ-TILE-041: `{containerId, index}` of the tile in a group the
			// tile form edits; null for a tile on the dashboard itself.
			editingGroupTile: null,
			// Custom widget add modal state (editing a placed widget opens
			// the settings window); `customWidgetPreselectedType` non-null =
			// type-specific deep-link from the toolbar.
			isCustomWidgetModalOpen: false,
			customWidgetPreselectedType: null,
			// The type picked in the widget picker: the form opens on it and
			// keeps its type select.
			customWidgetInitialType: null,
			// The element focused when a widget dialog opened (REQ-WDG-013).
			widgetDialogOpener: null,
			// Per-widget conditional-visibility editor state. Non-null
			// `visibilityPlacementId` + `isVisibilityModalOpen` opens the
			// modal for that placement (conditional-visibility spec).
			isVisibilityModalOpen: false,
			visibilityPlacementId: null,
			// Keyboard move/resize panel state (WCAG 2.1 SC 2.1.1). Opened
			// from the context menu's "Move" item for the placement in
			// `movePanelPlacement`.
			movePanelOpen: false,
			movePanelPlacement: null,
			// REQ-ANLT-011 — per-uuid debounce ledger. Maps dashboard
			// UUID → last-send millisecond timestamp so two near-
			// simultaneous mounts of the same dashboard (multi-tab,
			// fast-tab-switch) collapse into a single view-event POST.
			// Different uuids are tracked independently per spec
			// scenario "Different dashboards are not debounced".
			viewEventLastSent: Object.create(null),
			// Whether the boot (stored active dashboard, then the deep-linked
			// one) is over; until then a dashboard change replaces the address
			// instead of pushing a history entry.
			historyBooted: false,

			// Wave3.7 — UUID of the user's pinned default dashboard, or
			// '' when no pin is set. Fetched once on mount via
			// `GET /api/dashboards/default` and refreshed locally
			// whenever the user picks a new default via the cog menu.
			defaultDashboardUuid: '',
			// REQ-DASH-040: the dashboard /apps/launchpad opens, pinned or not.
			startDashboardUuid: '',
			// dashboard-acknowledgements REQ-ACK-004: admin read-receipt
			// report modal state.
			// engagement-acknowledgement-toggle: the placement whose read
			// confirmation is being set up.
			readConfirmationPlacement: null,
			// dashboard-language-and-details-tabs: detail field definitions
			// for "Filter by detail", and the uuids the filter keeps (null
			// when no filter is set).
			detailFields: [],
			detailFieldsRequested: false,
			detailFilterUuids: null,
			// dashboard-tree-navigation: the delete confirmation and, once
			// the server has answered 409, how many dashboards go with it.
			deleteTarget: null,
			deleteChildCount: 0,
			// Why the dashboard configuration could not be saved.
			configSaveError: '',
			// building-edit-a-dashboard-together: who else edits the active
			// dashboard; edit mode no longer takes a lock.
			presence: useDashboardPresence({
				onRefused: () => this.onPresenceRefused(),
			}),
		}
	},

	computed: {
		/**
		 * Where the default badge goes: the pinned dashboard, else the one
		 * `/apps/launchpad` opens (REQ-DASH-040).
		 *
		 * @return {string} The uuid, or '' when there is none.
		 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/specs/dashboards/spec.md#requirement-req-dash-040-one-resolution-order-for-the-page-and-the-api
		 */
		badgeDashboardUuid() {
			return this.defaultDashboardUuid || this.startDashboardUuid
		},

		/**
		 * The line above the widget configure window's title: the name of the
		 * dashboard the widget is set up on (board LpConfigureWidget).
		 *
		 * @return {string} the dashboard name, or '' without an active dashboard.
		 * @spec openspec/specs/widgets/spec.md#requirement-widget-picker-req-wdg-010
		 */
		customWidgetKicker() {
			return this.activeDashboard?.name || ''
		},

		/**
		 * The group (container placement) whose tile the tile form edits.
		 *
		 * @return {object|null}
		 * @spec openspec/changes/archive/2026-11-25-tile-form-board-sync/specs/tiles/spec.md#requirement-a-tiles-group-and-the-groups-order-req-tile-041
		 */
		editingGroup() {
			const target = this.editingGroupTile
			if (target === null) {
				return null
			}
			return (
				(this.widgetPlacements || []).find(
					(placement) => placement.id === target.containerId,
				) || null
			)
		},

		/**
		 * The groups on the dashboard the tile being edited can move into.
		 *
		 * @return {Array<{id: number, title: string, sortBy: string}>}
		 * @spec openspec/changes/archive/2026-11-25-tile-form-board-sync/specs/tiles/spec.md#requirement-a-tiles-group-and-the-groups-order-req-tile-041
		 */
		tileEditorGroups() {
			return dashboardGroups(this.widgetPlacements)
		},

		/** @spec openspec/changes/archive/2026-11-25-tile-form-board-sync/specs/tiles/spec.md#requirement-a-tiles-group-and-the-groups-order-req-tile-041 */
		editingGroupTitle() {
			const title = this.editingGroup?.content?.title
			return typeof title === 'string' ? title : ''
		},

		/** @spec openspec/changes/archive/2026-11-25-tile-form-board-sync/specs/tiles/spec.md#requirement-a-tiles-group-and-the-groups-order-req-tile-041 */
		editingGroupSort() {
			const sortBy = this.editingGroup?.content?.sortBy
			return typeof sortBy === 'string' ? sortBy : ''
		},

		/**
		 * Whether each lazily mounted dialog or modal is open now.
		 *
		 * @spec exclude load-time split of the dialogs, no behaviour of its own
		 * @return {object} Open flags keyed like `mountedModals`.
		 */
		openModals() {
			return {
				deleteDialog: this.deleteTarget !== null,
				widgetPicker: this.isWidgetModalOpen,
				config: this.isConfigModalOpen,
				bookmarkImport: this.isBookmarkImportOpen,
				tileEditor: this.isTileEditorOpen,
				movePanel: this.movePanelOpen,
				visibility: this.isVisibilityModalOpen,
				customWidget: this.isCustomWidgetModalOpen,
			}
		},

		/**
		 * The active dashboard's own look as scoped CSS variables, or no style
		 * for a dashboard that follows the theme (REQ-THM-001).
		 *
		 * @return {object} the inline style for the dashboard region.
		 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-each-dashboard-can-have-its-own-look-req-thm-001
		 */
		dashboardLookStyle() {
			return lookStyle(this.activeDashboard)
		},

		/**
		 * The open dashboard's filter clauses, for the active-filters panel.
		 *
		 * @return {object[]}
		 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/specs/cross-widget-filter/spec.md#requirement-req-cwf-007-filter-stack-ui-shows-every-active-clause-with-its-source
		 */
		/**
		 * What the widget dialog says about the edited widget's filter
		 * declarations on this dashboard (REQ-CWF-008).
		 *
		 * @return {Array<{id: string, type: string, text: string}>}
		 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/tasks.md#task-9
		 */
		customWidgetNotices() {
			const content = this.editingPlacement?.content ?? null
			const bus = this.filterSession ? this.filterSession.bus : null
			return busNotices(content, bus ? bus.hierarchies : [])
		},

		filterClauses() {
			return this.filterSession ? this.filterSession.clauses.value : []
		},

		/**
		 * Whether the dashboard shows its active filters in an
		 * `active-filters` widget, so the page draws no panel of its own.
		 *
		 * @return {boolean}
		 * @spec openspec/specs/cross-widget-filter/spec.md#requirement-req-cwf-007-filter-stack-ui-shows-every-active-clause-with-its-source
		 */
		hasFiltersWidget() {
			return (this.shownPlacements || []).some(
				(p) => p?.widgetId === 'active-filters',
			)
		},

		/**
		 * The names of filter values, per dimension, from the charts that
		 * group by it and name their keys (`dataSource.groupBy.labels`), so a
		 * chip reads "Gemeente: Zeist" where the chart reads Zeist.
		 *
		 * @return {{[dimension: string]: {[value: string]: string}}}
		 * @spec openspec/specs/cross-widget-filter/spec.md#requirement-req-cwf-007-filter-stack-ui-shows-every-active-clause-with-its-source
		 */
		filterValueNames() {
			const names = {}
			for (const placement of this.widgetPlacements || []) {
				const groupBy = placement?.content?.dataSource?.groupBy
				if (
					groupBy
					&& typeof groupBy.field === 'string'
					&& groupBy.labels
					&& typeof groupBy.labels === 'object'
				) {
					names[groupBy.field] = {
						...(names[groupBy.field] || {}),
						...groupBy.labels,
					}
				}
			}
			return names
		},

		/**
		 * What the Exports tab of the settings can export: the active
		 * dashboard and its widgets.
		 *
		 * @return {object[]} `{type, id, label}` per subject.
		 * @spec openspec/specs/scheduled-exports/spec.md#requirement-req-sch-011-scheduled-exports-live-in-the-dashboard-settings
		 */
		exportSubjects() {
			const dashboard = this.activeDashboard
			const dashboards = dashboard?.uuid
				? [
						{
							type: 'dashboard',
							id: dashboard.uuid,
							label: dashboard.name || dashboard.uuid,
						},
					]
				: []
			const widgets = (this.widgetPlacements || []).map((placement) => ({
				type: 'widget',
				id: String(placement.id),
				label: resolveWidgetTitle(placement, this.availableWidgets),
			}))
			return [...dashboards, ...widgets]
		},

		/**
		 * The signed-in user's id, for the discussion widget.
		 *
		 * @return {string}
		 * @spec openspec/changes/dashboard-discussion-widget/specs/dashboard-talk-leaf/spec.md#requirement-req-leaf-002-the-discussion-is-a-widget-on-shared-dashboards
		 */
		currentUserId() {
			return typeof window.OC?.currentUser === 'string'
				? window.OC.currentUser
				: ''
		},

		/**
		 * How many widgets on the dashboard consume each filter dimension, for
		 * the active-filters card's Management look.
		 *
		 * @return {{[dimension: string]: number}}
		 * @spec openspec/specs/cross-widget-filter/spec.md#requirement-req-cwf-007-filter-stack-ui-shows-every-active-clause-with-its-source
		 */
		filterFollowers() {
			return consumersPerDimension(this.widgetPlacements || [])
		},

		/**
		 * Each placement's title by placement id, so a chip names the widget
		 * a clause was clicked in.
		 *
		 * @return {{[key: string]: string}}
		 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/specs/cross-widget-filter/spec.md#requirement-req-cwf-007-filter-stack-ui-shows-every-active-clause-with-its-source
		 */
		filterWidgetNames() {
			const names = {}
			for (const placement of this.widgetPlacements || []) {
				names[placement.id] = resolveWidgetTitle(
					placement,
					this.availableWidgets,
				)
			}
			return names
		},

		/**
		 * The placements the grid shows. A placement with `isVisible` 0 never
		 * renders (REQ-WDG-009; the server sets it for a widget the viewer's
		 * role does not permit, REQ-RFP-001). Of the rest: every placement in
		 * edit mode, and outside it every placement but an object-list that
		 * asked to be hidden when its register is not on this instance
		 * (REQ-TMPL-022), and every widget that reads through an app that is
		 * not enabled for the viewer (REQ-CASES-004). In edit mode they stay,
		 * so whoever edits sees they are there.
		 *
		 * @return {object[]} the placements to lay out.
		 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-022
		 * @spec openspec/specs/widgets/spec.md
		 * @spec openspec/changes/assigned-cases-widget/specs/assigned-cases-widget/spec.md#requirement-the-widget-is-offered-only-with-dossiq-req-cases-004
		 */
		shownPlacements() {
			const viewer = withViewerTitle(this, viewerPlacementsOf(this))
			if (this.isEditMode || !isPhoneWidth(this.viewportWidth)) {
				return viewer
			}
			return viewer.filter((p) => isPhoneReady(getWidgetTypeEntry(p.widgetId)))
		},

		/**
		 * The titles of the widgets a phone hides, for the notice above the
		 * grid. Empty in edit mode and on a larger screen (board LpMobile).
		 *
		 * @return {Array<string>}
		 * @spec openspec/changes/archive/2026-11-24-phone-hidden-widgets-named/specs/launchpad-mobile-remote-access/spec.md#requirement-the-phone-notice-names-the-hidden-widgets-req-mra-007
		 */
		phoneHiddenTitles() {
			if (this.isEditMode || !isPhoneWidth(this.viewportWidth)) {
				return []
			}
			return phoneHiddenPlacements(
				viewerPlacementsOf(this),
				getWidgetTypeEntry,
			).map((p) => hiddenWidgetTitle(p, getWidgetTypeEntry(p.widgetId)))
		},

		/**
		 * Whether a shown widget names a period field, so the header offers
		 * the period choice (REQ-DPD-002).
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-11-25-dashboard-period-and-download/specs/dashboards/spec.md#requirement-a-dashboard-can-have-a-period-that-its-figures-follow-req-dpd-002
		 */
		showsPeriod() {
			return namesPeriod(this.shownPlacements)
		},

		/**
		 * Whether the dashboard opens with a greeting on the page ground (a
		 * header widget with `ground`), which then carries the page title.
		 *
		 * @return {boolean}
		 * @spec openspec/specs/runtime-shell/spec.md#requirement-req-shell-009-no-navigation-panel-the-destinations-are-in-the-more-menu
		 * @spec openspec/changes/archive/2026-11-24-start-page-board-sync/specs/lpvandaag-start-page/spec.md#requirement-the-start-page-greets-the-reader
		 */
		hasGroundHeader() {
			return this.shownPlacements.some(isGroundHeader)
		},

		/**
		 * Whether the title is a widget in the grid (REQ-TTL-007): the row
		 * above the grid then holds the page's actions only.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-every-route-renders-the-title-widget-the-same-req-ttl-007
		 */
		hasTitleWidget() {
			return this.shownPlacements.some(isTitlePlacement)
		},

		/**
		 * How the More menu's button reads: 'customize' when the title widget
		 * asks for it (`content.menuButton`), else 'more'.
		 *
		 * @return {string}
		 * @spec openspec/changes/title-menu-button-customize/specs/dashboard-title-widget/spec.md
		 */
		moreMenuTriggerKind() {
			return menuButtonKind(this.shownPlacements)
		},

		/**
		 * Whether the grid packs its cards upward: in view mode, on a dashboard
		 * with a card that keeps its content's height (`content.sizeToContent`),
		 * unless the dashboard fills the screen (`fillsHeight`). Such a card is
		 * shorter than its authored rows; without packing the cards under it
		 * keep their row and a band of empty space stays. Every
		 * other dashboard, and every dashboard in edit mode, keeps its cards on
		 * their rows as before.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/size-to-content-cards-pack-up/specs/grid-layout/spec.md
		 */
		packsCardsUp() {
			return (
				!this.isEditMode
				&& (this.phoneNoticesInTitle
					|| (!this.fillsHeight
						&& this.shownPlacements.some(
							(p) => p?.content?.sizeToContent === true,
						)))
			)
		},

		/**
		 * Whether the phone notices (the install offer, REQ-PLB-009, and the
		 * hidden-widgets notice, REQ-MRA-007) render inside the title widget's
		 * cell, under the title, as board LpMobile draws them: in view mode on
		 * a phone, on a dashboard with a title widget, outside kiosk. The title
		 * cell then keeps the height of its content so the notices fit.
		 *
		 * @return {boolean}
		 * @spec openspec/specs/platform-baseline/spec.md#requirement-a-phone-offers-to-put-launchpad-on-the-home-screen-req-plb-009
		 * @spec openspec/specs/launchpad-mobile-remote-access/spec.md#requirement-the-phone-notice-names-the-hidden-widgets-req-mra-007
		 */
		phoneNoticesInTitle() {
			return (
				!this.kiosk
				&& !this.isEditMode
				&& this.hasTitleWidget
				&& isPhoneWidth(this.viewportWidth)
			)
		},

		/**
		 * Whether the dashboard fills the height below the top bar instead
		 * of scrolling (LpToday): a placement asks for it with
		 * `content.fillHeight: true`. The grid then divides its height over
		 * the rows, and long widgets scroll inside their card.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/lpvandaag-start-page/specs/lpvandaag-start-page/spec.md#requirement-the-start-page-fits-the-screen
		 */
		fillsHeight() {
			return this.shownPlacements.some((p) => p?.content?.fillHeight === true)
		},

		/**
		 * The layout the grid draws: the shown placements, each carrying the
		 * minimum height its widget type registers (a divider may be one row),
		 * and outside edit mode a placement with `content.fitRows: true`
		 * marked so its rows take its content's height on a filled grid, and
		 * one with `content.sizeToContent: true` marked so its card keeps the
		 * height of its content instead of its authored rows, and one with
		 * `content.clear: true` marked so it starts below every card of the
		 * earlier rows, in any column (a row of cards starts level).
		 *
		 * @return {Array<object>}
		 * @spec openspec/changes/lpvandaag-start-page/specs/lpvandaag-start-page/spec.md#requirement-the-start-page-fits-the-screen
		 * @spec openspec/specs/divider-widget/spec.md#requirement-req-div-006-default-widget-sizing
		 * @spec openspec/changes/archive/2026-12-04-cards-own-height/specs/widgets/spec.md#requirement-a-card-can-keep-the-height-of-its-content
		 * @spec openspec/changes/archive/2026-12-04-dashboard-row-clears/specs/grid-layout/spec.md
		 */
		/**
		 * The grid's props: the read view's `CnDashboardGrid`, or in edit mode
		 * the kit's `CnPageEditor` embedded over the draft (REQ-EDIT-010) with
		 * the same look passed through `gridProps`. Launchpad keeps its bar,
		 * its widget menu and its add, duplicate and remove flows; those land
		 * in the draft and come back as an undoable page (`hostHistory`).
		 *
		 * @return {object}
		 * @spec openspec/changes/archive/2026-12-09-edit-mode-on-the-shared-page-editor/specs/dashboards/spec.md#requirement-edit-mode-runs-on-the-shared-page-editor-req-edit-010
		 */
		gridBindings() {
			const columns = this.activeDashboard?.gridColumns || 12
			const look = {
				fillHeight: this.fillsHeight,
				float: !this.packsCardsUp,
				margin: 8,
				columnOpts: this.dashboardColumnOpts,
				cellHeightCssVar: '--launchpad-cell-height',
				itemKey: this.placementItemKey,
				itemLabel: this.placementItemLabel,
			}
			if (!this.isEditMode) {
				return {
					...look,
					layout: this.gridLayout,
					editable: false,
					columns,
					cellHeight: 68,
				}
			}
			return {
				page: this.editPage,
				editing: true,
				embedded: true,
				hostAdds: true,
				hostHistory: true,
				bar: false,
				widgetMenu: false,
				includeRegistry: false,
				columnChoices: [],
				pageName: this.activeDashboard?.name || '',
				cellHeight: 68,
				gridProps: look,
				canRemove: (cell) =>
					this.isRemovablePlacement(this.placementOf(cell)),
			}
		},

		/**
		 * The grid's listeners, by the component it is.
		 *
		 * @return {object}
		 * @spec openspec/changes/archive/2026-12-09-edit-mode-on-the-shared-page-editor/specs/dashboards/spec.md#requirement-edit-mode-runs-on-the-shared-page-editor-req-edit-010
		 */
		gridListeners() {
			// The read view cannot be dragged: what its grid reports is its own
			// measuring, never an arrangement to save (view-mode-layout-not-saved).
			if (!this.isEditMode) {
				return {}
			}
			// `contextmenu` falls through onto the editor's root element: the
			// keyboard's Enter/Space menu reaches launchpad there (onEditCellContextMenu).
			return {
				change: this.onEditPageChange,
				history: this.onEditHistory,
				contextmenu: this.onEditCellContextMenu,
			}
		},

		/**
		 * The draft as the page editor's `cnPage` v1 page: the grid's layout
		 * in edit mode (shown placements with their type's minimum size).
		 *
		 * @return {{version: number, columns: number, widgets: Array<object>}}
		 * @spec openspec/changes/archive/2026-12-09-edit-mode-on-the-shared-page-editor/specs/dashboards/spec.md#requirement-edit-mode-runs-on-the-shared-page-editor-req-edit-010
		 */
		editPage() {
			return toEditPage(
				this.gridLayout,
				this.activeDashboard?.gridColumns || 12,
			)
		},

		/**
		 * Each card's entrance step in view mode (REQ-MOT-001).
		 *
		 * @return {Map<string, number>}
		 * @spec openspec/changes/conduction-dashboard-seed/specs/dashboard-motion/spec.md#requirement-req-mot-001-cards-enter-once-in-reading-order
		 */
		entranceStepById() {
			return this.isEditMode ? new Map() : entranceSteps(this.gridLayout)
		},

		/**
		 * @spec openspec/specs/dashboards/spec.md
		 */
		gridLayout() {
			const placements = this.shownPlacements.map(withTypeMinHeight)
			if (this.isEditMode) {
				return placements
			}
			return placements.map((p) => {
				let item = p
				if (this.fillsHeight && p?.content?.fitRows === true) {
					item = { ...item, fitRows: true }
				}
				// A card that keeps its own height: the grid sizes the cell to its content.
				// Not on a dashboard that fills the screen: there every card in a row
				// shares the row's height and long content scrolls inside its card, so
				// a stored sizeToContent (Mijn taken on boards seeded before
				// launchpad#4561) would leave that one card short of its neighbours.
				if (
					(p?.content?.sizeToContent === true && !this.fillsHeight)
					|| (this.phoneNoticesInTitle && isTitlePlacement(p))
					// The today-first hero stacks its card under the greeting on a
					// phone: its cell grows with it so the priorities stay visible.
					|| (p?.widgetId === 'today-first'
						&& isPhoneWidth(this.viewportWidth))
				) {
					item = { ...item, sizeToContent: true }
				}
				// A card that starts below every card of the rows above it.
				if (p?.content?.clear === true) {
					item = { ...item, clear: true }
				}
				return item
			})
		},

		/**
		 * tile-quick-search REQ-QSEARCH-002 — whether a given placement is
		 * currently de-emphasised by an active quick-search query.
		 *
		 * Returns `false` for every placement when no query is running, which
		 * is why a dashboard with no `search` widget never dims anything.
		 *
		 * A `search` placement NEVER dims itself. It is a placement like any
		 * other, so without this it de-emphasises the very bar the user is
		 * typing into the moment their query stops matching the word
		 * "Search" — the control fades out from under the cursor.
		 *
		 * Keyed on the widget type rather than on a single remembered id so a
		 * dashboard carrying more than one search widget behaves the same.
		 *
		 * @return {(placement: object) => boolean} the predicate.
		 * @spec openspec/specs/tile-quick-search/spec.md#req-qsearch-002
		 */
		isTileDimmed() {
			const { isDimmed } = useTileSearchStore()
			return (placement) => {
				if (placement?.widgetId === 'search') {
					return false
				}
				return isDimmed(placement?.id)
			}
		},

		/**
		 * The placement whose "Who sees this widget?" dialog is open.
		 *
		 * @return {object|null} The placement, null when none is open.
		 * @spec openspec/changes/archive/2026-11-24-visibility-dialog-board-sync/specs/conditional-visibility-editor/spec.md#requirement-the-rules-dialog-as-lpzichtbaarheid-draws-it-req-cvui-006
		 */
		visibilityPlacement() {
			return (
				(this.widgetPlacements || []).find(
					(p) => p.id === this.visibilityPlacementId,
				) || null
			)
		},

		/**
		 * The title of the widget whose visibility dialog is open.
		 *
		 * @return {string} The widget title, '' when none is open.
		 * @spec openspec/changes/archive/2026-11-24-visibility-dialog-board-sync/specs/conditional-visibility-editor/spec.md#requirement-the-rules-dialog-as-lpzichtbaarheid-draws-it-req-cvui-006
		 */
		visibilityWidgetTitle() {
			return this.visibilityPlacement
				? resolveWidgetTitle(this.visibilityPlacement, this.availableWidgets)
				: ''
		},

		/**
		 * How the open widget's include rules combine.
		 *
		 * @return {string} `all` or `any`.
		 * @spec openspec/changes/archive/2026-11-24-visibility-dialog-board-sync/specs/conditional-visibility/spec.md#requirement-all-or-one-rule-must-match-req-vis-014
		 */
		visibilityRuleMatch() {
			return this.visibilityPlacement?.ruleMatch === 'all' ? 'all' : 'any'
		},

		/**
		 * Responsive breakpoint options for CnDashboardGrid (REQ-GRID-007):
		 * the shared nc-vue helper's reflow, with a reading-order flow on a
		 * phone so app tiles sit four to a row (board LpMobile).
		 *
		 * @return {object} the GridStack `columnOpts` bag.
		 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
		 */
		dashboardColumnOpts() {
			// A packing grid in view mode draws each row as PACKED_ROW_SPLIT rows.
			return dashboardGridColumnOpts(
				this.activeDashboard?.gridColumns || 12,
				this.packsCardsUp ? PACKED_ROW_SPLIT : 1,
			)
		},

		/**
		 * REQ-EDIT-001: while edit mode keeps a draft, the rules dialog
		 * writes the draft: the widget's rules in it, and how they combine.
		 *
		 * @return {object|null}
		 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/dashboards/spec.md#requirement-the-edit-bar-holds-a-draft-req-edit-001
		 */
		visibilityDraft() {
			const store = useDashboardStore()
			const id = this.visibilityPlacementId
			if (store.draft === null || id === null || id === undefined) {
				return null
			}
			return {
				rules: store.draft.rules?.[String(id)] ?? null,
				setRules: (rules) => store.setDraftRules(id, rules),
				setMatch: (mode) =>
					store.updateWidgetPlacement(id, { ruleMatch: mode }),
			}
		},

		...mapState(useDashboardStore, [
			'dashboards',
			'activeDashboard',
			'widgetPlacements',
			'permissionLevel',
			'loading',
			'userDashboards',
			'groupSharedDashboards',
			'defaultGroupDashboards',
			'sharedWithMeDashboards',
			// dashboard-quota-limits REQ-QUOTA-006: New dashboard and
			// Duplicate are offered only under the quota.
			'dashboardQuotaReached',
			// dashboard-acknowledgements REQ-ACK-002: outstanding count +
			// per-placement outstanding predicate for the forced-delivery gate.
			'outstandingAcknowledgementCount',
			'isPlacementOutstanding',
			// edit-mode-draft-and-save REQ-EDIT-001: the draft pill and the leave prompt.
			'draftChangeCount',
			'isDraftDirty',
		]),

		...mapState(useWidgetStore, ['availableWidgets']),
		/*
		 * `tiles` is deliberately NOT mapped: `getTileData()` builds a tile
		 * from the placement row itself, so nothing here reads the store list.
		 */

		/** @spec openspec/specs/dashboards/spec.md */
		canEdit() {
			return (
				this.permissionLevel !== 'view_only' && this.viewedVersion === null
			)
		},

		/**
		 * Whether "Hide for me" and "Hidden (n)" are offered: a dashboard
		 * this person does not own (REQ-PERSUI-001). An admin template shown
		 * as itself (personal dashboards off, REQ-TMPL-019) is not one of the
		 * reader's dashboards, so it carries no personal layer: asking for one
		 * only answered 404 on every page load.
		 *
		 * @return {boolean}
		 * @spec openspec/specs/dashboards/spec.md
		 */
		canHideForMe() {
			return (
				!!this.activeDashboard
				&& this.activeDashboard.isOwner !== true
				&& this.activeDashboard.type !== 'admin_template'
			)
		},

		/**
		 * Whether the top-bar share action should be shown (dashboard-sharing
		 * spec). Requires an active dashboard the user owns (only owners can
		 * manage shares — mirrors `DashboardConfigModal.canManageShares`).
		 *
		 * @return {boolean}
		 * @spec openspec/specs/dashboard-sharing/spec.md
		 */
		canShareActiveDashboard() {
			const dash = this.activeDashboard
			return !!dash && dash.isOwner !== false && (dash.id ?? null) !== null
		},

		/**
		 * Publish, unpublish and schedule are for the owner or an
		 * administrator (REQ-SCHEDUI-001); the server checks again.
		 *
		 * @return {boolean}
		 * @spec openspec/specs/dashboards/spec.md
		 */
		canManagePublication() {
			const dash = this.activeDashboard
			return !!dash?.uuid && (dash.isOwner === true || this.isAdmin === true)
		},

		/**
		 * The Versions tab is for the owner, an administrator and whoever may
		 * change the dashboard (REQ-VERSUI-001); the server checks again.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-the-owner-sees-the-version-history-req-versui-001
		 */
		canViewVersions() {
			return (
				this.canManagePublication
				|| (!!this.activeDashboard?.uuid
					&& ['add_only', 'full'].includes(this.permissionLevel))
			)
		},

		/**
		 * Where the top-right controls render: in the edit bar while editing,
		 * in the greeting row when there is one, else floating (null).
		 *
		 * @return {HTMLElement|null}
		 * @spec openspec/specs/dashboards/spec.md#requirement-the-edit-bar-holds-a-draft-req-edit-001
		 */
		controlsDock() {
			return this.isEditMode ? this.editBarDock : this.headerActionsTarget
		},

		/**
		 * Whether the dashboard settings open for this person: the owner, or
		 * whoever may manage the publication (the gate of the former
		 * "Settings" menu item).
		 *
		 * @return {boolean}
		 * @spec openspec/specs/dashboards/spec.md#requirement-the-edit-bar-holds-a-draft-req-edit-001
		 */
		canConfigureActiveDashboard() {
			return (
				isOwnedDashboard(this.activeDashboard, this.activeDashboardSource)
				|| this.canManagePublication
			)
		},

		/**
		 * Whether More offers "Duplicate as new dashboard": the gates of the
		 * switcher's create, personal dashboards allowed and the quota not
		 * reached (REQ-ASET-003, REQ-QUOTA-006).
		 *
		 * @return {boolean}
		 * @spec openspec/specs/runtime-shell/spec.md#requirement-req-shell-013-one-more-menu-the-same-on-every-page
		 */
		canDuplicateActiveDashboard() {
			return (
				Boolean(this.activeDashboard?.uuid)
				&& (this.allowUserDashboards === true || this.isAdmin === true)
				&& !this.dashboardQuotaReached
			)
		},

		/**
		 * Whether More's expanded Dashboards list offers New dashboard:
		 * personal dashboards allowed (an administrator always is, as the
		 * server's create gate says) and the quota not reached (REQ-SHELL-015,
		 * REQ-ASET-003, REQ-QUOTA-006).
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-11-28-more-menu-favourites/tasks.md#task-3
		 */
		canCreatePersonalDashboard() {
			return (
				(this.allowUserDashboards === true || this.isAdmin === true)
				&& !this.dashboardQuotaReached
			)
		},

		/**
		 * The version colleagues see, for the version bar.
		 *
		 * @return {object|null}
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-a-person-can-view-an-older-version-on-the-page-req-versui-006
		 */
		publishedVersionOfActive() {
			return publicationState(this.activeDashboard).published
		},

		/**
		 * "Version 12 of 15 · read-only" under the title while a version is shown.
		 *
		 * @return {string} The line, or empty.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-a-person-can-view-an-older-version-on-the-page-req-versui-006
		 */
		viewedVersionLabel() {
			if (this.viewedVersion === null) {
				return ''
			}
			return t('launchpad', 'Version {number} of {total}', {
				number: this.viewedVersion.version.versionNumber,
				total: this.viewedVersion.newest,
			})
		},

		/**
		 * Whether the server still sends the old publication status only;
		 * the draft bar and the Publication tab then take over the note.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-draft-bar-says-what-colleagues-see-req-pub-007
		 */
		isLegacyPublication() {
			return publicationState(this.activeDashboard).legacy
		},

		/**
		 * "Goes live on …" and/or "Comes down on …" for the active dashboard.
		 *
		 * @return {string} The note, or empty.
		 * @spec openspec/specs/dashboards/spec.md
		 */
		publicationNote() {
			const dash = this.activeDashboard
			const parts = []
			if (dash?.publicationStatus === 'scheduled' && dash.publishAt) {
				parts.push(
					t('launchpad', 'Goes live on {date}.', {
						date: this.formatStamp(dash.publishAt),
					}),
				)
			}
			if (dash?.unpublishAt) {
				parts.push(
					t('launchpad', 'Comes down on {date}.', {
						date: this.formatStamp(dash.unpublishAt),
					}),
				)
			}
			return parts.join(' ')
		},

		/**
		 * Whether the right-click context menu (REQ-WDG-015) should open
		 * for the current dashboard. Requires both the user permission
		 * gate and the workspace shell's edit-mode toggle. View mode
		 * intentionally falls through to the browser's native menu.
		 *
		 * @return {boolean}
		 * @spec openspec/specs/dashboards/spec.md
		 */
		canEditForContextMenu() {
			return this.canEdit && this.isEditMode
		},

		/*
		 * Reactive bridges to `grid.state.*` (from the `useGridManager`
		 * composable in `setup()`). Vue 2.7's template compiler does NOT
		 * track property reads on plain objects returned from `setup()` —
		 * binding `v-if="grid.state.contextMenuOpen"` directly captures
		 * the *initial* truthy/falsy value but never re-renders when the
		 * composable mutates the state. Wrapping each access in a computed
		 * forces Vue's dependency tracker to subscribe to the
		 * `reactive()` getter, so subsequent state changes (open via
		 * right-click, close via outside-click / Cancel) correctly mount
		 * and unmount the popover.
		 * @spec openspec/specs/dashboards/spec.md
		 */
		contextMenuVisible() {
			return this.grid.state.contextMenuOpen
		},

		/** @spec openspec/specs/dashboards/spec.md */
		contextMenuTop() {
			return this.grid.state.contextMenuPosition.y
		},

		/** @spec openspec/specs/dashboards/spec.md */
		contextMenuLeft() {
			return this.grid.state.contextMenuPosition.x
		},

		/**
		 * Whether the context menu offers Remove for the widget it opened on.
		 *
		 * @return {boolean}
		 * @spec openspec/specs/permissions/spec.md
		 */
		contextMenuCanRemove() {
			return this.isRemovablePlacement(this.grid.state.selectedWidget)
		},

		/**
		 * Whether the context menu is open on the title widget, which offers
		 * only Configure, Move and (never) Remove, as its ⋮ menu does
		 * (REQ-TTL-003, #3858).
		 *
		 * @return {boolean}
		 * @spec openspec/specs/widgets/spec.md#requirement-right-click-context-menu-in-edit-mode-req-wdg-015
		 */
		contextMenuOnTitle() {
			return isTitlePlacement(this.grid.state.selectedWidget)
		},

		/**
		 * Whether the context menu is open on a widget the draft added, which
		 * has no embed token yet (Create embed token disabled, #3858).
		 *
		 * @return {boolean}
		 * @spec openspec/specs/widgets/spec.md#requirement-right-click-context-menu-in-edit-mode-req-wdg-015
		 */
		contextMenuOnDraft() {
			return isDraftPlacement(this.grid.state.selectedWidget)
		},

		/**
		 * The edit and delete labels of the context menu, the ones the
		 * widget's ⋮ menu uses: a tile's own, the title's Configure, else
		 * the shared names ('' keeps them) (#3858).
		 *
		 * @return {{edit: string, remove: string}}
		 * @spec openspec/specs/widgets/spec.md#requirement-right-click-context-menu-in-edit-mode-req-wdg-015
		 */
		contextMenuLabels() {
			const selected = this.grid.state.selectedWidget
			if (selected && this.isTilePlacement(selected)) {
				return {
					edit: t('launchpad', 'Edit tile'),
					remove: t('launchpad', 'Remove tile'),
				}
			}
			if (this.contextMenuOnTitle) {
				return { edit: t('launchpad', 'Configure'), remove: '' }
			}
			return { edit: '', remove: '' }
		},

		/**
		 * The widget ids the viewer's role may add, for the picker's grey
		 * cards (REQ-RFP-010); `null` when the role sets no limit.
		 *
		 * @return {Array<string>|null}
		 * @spec openspec/specs/widgets/spec.md#requirement-widgets-the-role-may-not-add-req-wdg-043
		 */
		pickerAllowedWidgets() {
			const allowed = loadInitialState('workspace').allowedWidgets
			return Array.isArray(allowed) ? allowed : null
		},

		/**
		 * The widget types Launchpad builds itself, as the picker lists them.
		 *
		 * @return {Array<{type: string, title: string}>}
		 * @spec openspec/specs/widgets/spec.md#requirement-widget-picker-req-wdg-010
		 */
		/**
		 * REQ-CONT-010: the types Add widget here offers: the Launchpad widget
		 * types a container renders (a child is drawn by its registry type);
		 * the App or link tile has its own form and stays on the page.
		 *
		 * @return {Array<{type: string, title: string}>}
		 * @spec openspec/specs/container-widget/spec.md#requirement-req-cont-010-add-widget-here
		 */
		childWidgetTypes() {
			return this.customWidgetTypes.filter((entry) => entry.type !== 'tile')
		},

		/**
		 * REQ-CONT-010: "Add to: <container or tab>", the picker's kicker.
		 *
		 * @return {string}
		 * @spec openspec/specs/container-widget/spec.md#requirement-req-cont-010-add-widget-here
		 */
		addTargetLabel() {
			return t('launchpad', 'Add to: {name}', {
				name: this.addTarget?.title || t('launchpad', 'Container'),
			})
		},

		customWidgetTypes() {
			return listWidgetTypes()
				.filter((type) =>
					offeredForViewer(getWidgetTypeEntry(type), this.integrationApps),
				)
				.map((type) => ({
					type,
					title: getWidgetTypeEntry(type)?.displayName || type,
					icon: getWidgetTypeEntry(type)?.icon || '',
				}))
				.sort((left, right) => left.title.localeCompare(right.title))
		},

		/** @spec openspec/specs/dashboards/spec.md */
		placedWidgetIds() {
			return this.widgetPlacements.map((p) => p.widgetId)
		},

		/** @spec openspec/changes/archive/2026-11-19-launcher-discover-server-services/specs/tiles/spec.md#requirement-one-click-turns-a-discovered-app-into-a-tile-req-disc-002 */
		placedDiscoveredAppIds() {
			return discoveredAppIdsOnDashboard(
				this.widgetPlacements,
				this.discoveredApps,
			)
		},

		/**
		 * Combined input for the sidebar's `groupDashboards` prop —
		 * primary-group + default-group + shared-with-me rows, each carrying
		 * their `source` discriminator from `/api/dashboards/visible`
		 * (REQ-DASH-013, REQ-SHARE-002). The sidebar re-splits them by
		 * `source` into its own sections; anything omitted here is dropped
		 * from the switcher entirely, which is how `shared` rows went
		 * missing once the store refreshed over the server-rendered
		 * initial state.
		 *
		 * @return {Array<object>} Concatenated group + default + shared dashboards.
		 * @spec openspec/specs/dashboards/spec.md
		 */
		sidebarGroupDashboards() {
			return this.applyDetailFilter([
				...this.groupSharedDashboards,
				...this.defaultGroupDashboards,
				...this.sharedWithMeDashboards,
			])
		},

		/**
		 * Section discriminator for the currently active dashboard, so the
		 * start page's "Meer" menu (DashboardMoreMenu) gates its
		 * owner-only entries (Configure / Delete) exactly like the matching
		 * sidebar row. Resolved by locating the active id in the same buckets
		 * the sidebar renders; falls back to the dashboard's own `isOwner`
		 * flag when the record is not in any bucket yet.
		 *
		 * @return {'group'|'default'|'user'|'shared'} The active dashboard's source.
		 * @spec openspec/specs/runtime-shell/spec.md
		 */
		activeDashboardSource() {
			const id = this.activeDashboard?.id
			if (id !== null && id !== undefined) {
				if (this.userDashboards?.some((d) => d.id === id)) {
					return 'user'
				}
				if (this.defaultGroupDashboards?.some((d) => d.id === id)) {
					return 'default'
				}
				if (this.groupSharedDashboards?.some((d) => d.id === id)) {
					return 'group'
				}
				// REQ-SHARE-002: a dashboard reached through a share is not
				// the caller's own, so the cog must gate its owner-only
				// entries exactly as it does for a group row.
				if (this.sharedWithMeDashboards?.some((d) => d.id === id)) {
					return 'shared'
				}
			}
			return this.activeDashboard?.isOwner === false ? 'group' : 'user'
		},

		/**
		 * Personal dashboards for the sidebar's `userDashboards` prop.
		 * Aliased so the sidebar's prop name reads naturally in the
		 * template even if the store getter is renamed later.
		 *
		 * @return {Array<object>} Dashboards with `source === 'user'`.
		 * @spec openspec/specs/dashboards/spec.md
		 */
		sidebarUserDashboards() {
			return this.applyDetailFilter(this.userDashboards)
		},

		/**
		 * Empty-state copy. When personal dashboards are disabled by the
		 * admin we swap the friendly "create one" prompt for a localised
		 * explainer (REQ-ASET-003). The translatable English source is
		 * kept short so the layout doesn't wrap awkwardly.
		 *
		 * @return {string}
		 * @spec openspec/specs/dashboards/spec.md
		 */
		emptyStateDescription() {
			if (this.allowUserDashboards) {
				return this.t(
					'launchpad',
					'Create your first dashboard to get started',
				)
			}
			return this.t(
				'launchpad',
				'Personal dashboards are not enabled by your administrator',
			)
		},
	},

	watch: {
		/**
		 * Fetch the renderers of the widgets on the first screen as soon as
		 * the placements are known, so they are there when the grid mounts them.
		 *
		 * @param {object[]} placements The shown placements.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-27-first-viewport-widgets/specs/widgets/spec.md#requirement-the-widgets-on-the-first-screen-render-in-the-first-pass-req-wdg-047
		 */
		shownPlacements: {
			immediate: true,
			/**
			 * Start the first-screen renderer loads.
			 *
			 * @param {object[]} placements The shown placements.
			 * @return {void}
			 * @spec openspec/changes/archive/2026-11-27-first-viewport-widgets/specs/widgets/spec.md#requirement-the-widgets-on-the-first-screen-render-in-the-first-pass-req-wdg-047
			 */
			handler(placements) {
				preloadFirstViewportRenderers(placements, getWidgetTypeEntry)
			},
		},

		openModals: {
			immediate: true,
			/**
			 * Mount a dialog or modal when it first opens.
			 *
			 * @spec exclude load-time split of the dialogs, no behaviour of its own
			 * @param {object} open The open flags.
			 */
			handler(open) {
				for (const [key, isOpen] of Object.entries(open)) {
					if (isOpen) {
						this.mountedModals[key] = true
					}
				}
			},
		},

		/**
		 * The calculated fields re-evaluate when the dashboard's filters change (REQ-CALC-003).
		 *
		 * @spec openspec/changes/widget-calculated-fields/tasks.md#task-19
		 */
		filterClauses: {
			immediate: true,
			/**
			 * @param {object[]} clauses The active filter clauses.
			 * @spec openspec/changes/widget-calculated-fields/tasks.md#task-19
			 */
			handler(clauses) {
				useCalculatedFieldsStore().setFilters(clauses || [])
			},
		},

		/**
		 * The administrator CSS of the dashboard on screen, already scoped to
		 * its region by the server, inserted as text (REQ-THM-003, D4).
		 *
		 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-administrators-add-custom-css-cleaned-and-scoped-req-thm-003
		 */
		'activeDashboard.customCss': {
			immediate: true,
			/**
			 * @param {string|null} css The scoped CSS of the dashboard on screen.
			 * @spec openspec/changes/archive/2026-11-19-platform-dashboard-theme-and-css/specs/dashboards/spec.md#requirement-administrators-add-custom-css-cleaned-and-scoped-req-thm-003
			 */
			handler(css) {
				applyCustomCss(DASHBOARD_STYLE_ID, css)
			},
		},

		/**
		 * Editing makes the greeting row a draggable grid item: the controls
		 * float while editing and dock again after.
		 *
		 * @spec openspec/specs/runtime-shell/spec.md#requirement-req-shell-009-no-navigation-panel-the-destinations-are-in-the-more-menu
		 */
		isEditMode() {
			this.$nextTick(() => this.dockHeaderActions())
		},

		/**
		 * Ask, once per source, whether the registers the hideable lists read
		 * are on this instance (REQ-TMPL-022), and hand the placements to the
		 * calculated fields (widget-calculated-fields REQ-CALC-003).
		 *
		 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-022
		 */
		widgetPlacements: {
			immediate: true,
			/**
			 * @param {object[]} placements The open dashboard's placements.
			 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-022
			 * @spec openspec/changes/widget-calculated-fields/tasks.md#task-19
			 * @spec openspec/changes/archive/2026-11-25-dashboard-connections-widget/specs/app-connections/spec.md#requirement-req-lp-conn-005-a-dashboard-shows-the-state-of-its-own-connections
			 */
			handler(placements) {
				this.probeHideableSources()
				useCalculatedFieldsStore().setWidgets(placements || [])
				this.dashboardPlacements = placements || []
			},
		},

		/**
		 * Read this person's layer whenever another shared dashboard
		 * becomes active, so "Hidden (n)" is right from the start.
		 *
		 * @param {number|string|null} id Active dashboard id.
		 * @spec openspec/specs/dashboards/spec.md
		 */
		'activeDashboard.id': {
			immediate: true,
			/**
			 * @param {number|string|null} id Active dashboard id.
			 * @spec openspec/specs/dashboards/spec.md
			 */
			handler(id) {
				if (id !== undefined && id !== null && this.canHideForMe) {
					this.personalLayer.load(id).catch(() => {})
				}
			},
		},

		/**
		 * Mirror the combined edit-mode / permission gate into the
		 * Vue.observable proxy the grid manager composable owns. The
		 * proxy is the only thing the composable reads, so this watcher
		 * is what keeps the right-click guard live.
		 *
		 * @param {boolean} value the new combined edit/permission value
		 */
		canEditForContextMenu: {
			immediate: true,
			/**
			 * Mirror the computed edit permission into the ref the grid
			 * manager closes over.
			 *
			 * @param {boolean} value Whether the user may currently edit.
			 * @spec openspec/specs/dashboards/spec.md
			 */
			handler(value) {
				if (this.canEditRef) {
					this.canEditRef.value = !!value
				}
			},
		},

		/**
		 * REQ-ANLT-011 — fire a view-event whenever the active
		 * dashboard switches (and on initial render once the active
		 * dashboard hydrates). Per-uuid debouncing in
		 * `recordViewEventDebounced` collapses near-simultaneous
		 * mounts of the same dashboard into one network call.
		 *
		 * @param {object|null} dashboard the freshly-active dashboard
		 */
		'activeDashboard.uuid': {
			immediate: true,
			/**
			 * Fire a view-event when the active dashboard changes.
			 *
			 * @param {string|null} uuid UUID of the newly-active dashboard.
			 * @spec openspec/specs/dashboards/spec.md
			 */
			handler(uuid) {
				// REQ-VERSUI-006: another dashboard ends the view of a version.
				// It lives here because a second watcher on the same key was silently dropped (#3479).
				if (
					this.viewedVersion
					&& this.viewedVersion.dashboardUuid !== uuid
				) {
					this.backToCurrentVersion()
				}
				if (!uuid) {
					return
				}
				// Filters belong to a dashboard: a switch starts a fresh
				// session. Every session of the boot reads a bookmarked
				// `?f=`: the boot can pass through more than one uuid (the
				// stored active dashboard, then the one the address names).
				this.openFilterSession(!this.historyBooted)
				if (this.historyBooted) {
					this.recordViewEventDebounced(uuid)
				} else {
					this.recordViewEventAfterLoad(uuid)
				}
				// Outbound URL sync — every uuid change after the boot pushes
				// a new history entry so back/forward navigates between
				// dashboards. The boot's changes (the stored active
				// dashboard, then the one the address names) are covered by
				// `replaceState` in mounted, so they add no entry.
				if (this.historyBooted) {
					this.pushUrlForActiveDashboard()
				}
			},
		},
	},

	/** @spec openspec/specs/dashboards/spec.md */
	async created() {
		// Card element -> placement id, filled by the cards' function refs.
		// A WeakMap outside data(): not reactive, and an unmounted card's
		// entry goes with its element.
		this.cardPlacementIds = new WeakMap()

		// Bind the host onto the grid composable so its onEdit / onRemove
		// callbacks can delegate to component methods. The composable was
		// instantiated in `setup()` which has no access to `this`.
		this.grid._host = this

		// `?edit=1` opens the start page in edit mode: the "Startpagina
		// aanpassen" button of Mijn werkdag (LpStart) is a link in the
		// greeting, and a link can only carry its wish in the address.
		// Read now, because mounted() rewrites the address.
		const editFromAddress =
			new URLSearchParams(window.location.search).get('edit') === '1'
		// REQ-VERSUI-006: `?version=12` opens that version read-only.
		const versionFromAddress =
			Number(new URLSearchParams(window.location.search).get('version'))
			|| null

		const dashboardStore = useDashboardStore()
		const widgetStore = useWidgetStore()
		const tileStore = useTileStore()

		// dashboard-acknowledgements REQ-ACK-002: the user's outstanding
		// mandatory-read items, so the forced-delivery gate and the outstanding
		// count reflect reality on first render. Wave3.7: the pinned
		// default-dashboard UUID, for the "Set as default" / "Default
		// dashboard" state. Neither depends on the loads below, so all go out
		// together. Both are non-fatal on failure.
		dashboardStore.fetchPendingAcknowledgements()
		const defaultPreference = this.loadDefaultDashboardPreference()

		try {
			await Promise.all([
				dashboardStore.loadDashboards(),
				widgetStore.loadAvailableWidgets(),
				tileStore.loadTiles(),
			])
		} finally {
			// first-paint-skeleton D4: without a dashboard there is no grid to
			// wait for, so the page takes over from any shell at once. Asked once
			// the dashboards are read: at mount they are often still on their way.
			if (!this.activeDashboard) {
				handOver()
			}
		}
		await this.openDeepLinkedDashboard(bootPath())
		await this.openHashLinkedDashboard(bootHash())
		await this.replaceUrlAfterBoot()
		// After the watcher has seen the deep-linked switch.
		await nextTick()
		this.historyBooted = true
		await defaultPreference

		if (editFromAddress && this.canEdit) {
			await this.enterEditMode()
		} else if (versionFromAddress !== null) {
			await this.viewVersion(versionFromAddress)
		}
	},

	/** @spec openspec/specs/dashboards/spec.md */
	mounted() {
		// REQ-EDIT-003: a reload or closing the tab with unsaved changes warns.
		window.addEventListener('beforeunload', this.onBeforeUnloadDraft)
		if (this.kiosk) {
			this.stopKiosk = startKioskView(window)
			// REQ-KIOSK-004: a kiosk view re-reads its widgets in place.
			this.kioskRefresh = setInterval(
				() => useDashboardStore().reloadPlacements(),
				KIOSK_REFRESH_MS,
			)
		}
		// Attach the document-level click listener (REQ-WDG-016 outside-
		// click closes popover). Detached in beforeDestroy so we never
		// leak a listener across mounts.
		this.grid.attach()

		// Deep-link URL sync — replace the URL in-place so the address
		// bar reflects whichever dashboard the server actually rendered
		// (handles renamed parents and stale bookmarked paths). Uses
		// replaceState rather than pushState so the bootstrap entry
		// doesn't pollute the back-button history.
		this.replaceUrlFromInitialState()

		// Browser back / forward → re-resolve the URL and switch.
		window.addEventListener('popstate', this.handleHistoryPopState)
		// A search result opened while LaunchPad is already showing.
		window.addEventListener('hashchange', this.onDashboardHashChange)
		window.addEventListener('resize', this.onViewportResize)

		// The greeting row mounts with the grid, after this view; watch the
		// container so the controls dock once it is there, and move again
		// when another dashboard (with or without a greeting) replaces it.
		this.dockHeaderActions()
		const container = document.querySelector('.launchpad-container')
		if (container && typeof MutationObserver !== 'undefined') {
			this.headerActionsObserver = new MutationObserver(() =>
				this.dockHeaderActions(),
			)
			this.headerActionsObserver.observe(container, {
				childList: true,
				subtree: true,
			})
		}
	},

	/** @spec openspec/specs/dashboards/spec.md */
	beforeUnmount() {
		window.removeEventListener('beforeunload', this.onBeforeUnloadDraft)
		this.statusLineGone = true
		this.stopStatusLine?.()
		this.stopKiosk?.()
		clearInterval(this.kioskRefresh)
		applyCustomCss(DASHBOARD_STYLE_ID, '')
		this.filterSession?.stop()
		this.grid.detach()
		// Drop the host pointer to avoid retaining the Vue instance.
		this.grid._host = null

		window.removeEventListener('popstate', this.handleHistoryPopState)
		window.removeEventListener('hashchange', this.onDashboardHashChange)
		window.removeEventListener('resize', this.onViewportResize)
		this.headerActionsObserver?.disconnect()
		this.headerActionsObserver = null
		// Leaving the page while editing withdraws the presence.
		this.presence.stop()
		const flushViewEvent = this.flushBootViewEvent
		this.cancelBootViewEvent?.()
		flushViewEvent?.()
	},

	methods: {
		/**
		 * Close the bookmark import dialog and forget the file it was opened with.
		 *
		 * @return {void}
		 * @spec openspec/changes/launcher-bookmark-import/specs/tiles/spec.md
		 */
		closeBookmarkImport() {
			this.isBookmarkImportOpen = false
			this.bookmarkInitialFile = null
		},

		/**
		 * Whether a grid cell holds the title widget (template helper).
		 *
		 * @param {object} item The placement.
		 * @return {boolean}
		 * @spec openspec/specs/launchpad-mobile-remote-access/spec.md#requirement-the-phone-notice-names-the-hidden-widgets-req-mra-007
		 */
		/**
		 * The card's entrance step as a custom property; a card that does not
		 * enter gets none and is in place at once.
		 *
		 * @param {object} item The placement.
		 * @return {object}
		 * @spec openspec/changes/conduction-dashboard-seed/specs/dashboard-motion/spec.md#requirement-req-mot-001-cards-enter-once-in-reading-order
		 */
		motionStyle(item) {
			const step = this.entranceStepById.get(String(item?.id))
			return step === undefined
				? { animation: 'none' }
				: { '--lp-motion-step': String(step) }
		},

		isTitleCell(item) {
			return isTitlePlacement(item)
		},

		/**
		 * Follow the viewport width for the phone rule.
		 *
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-24-phone-hidden-widgets-named/specs/launchpad-mobile-remote-access/spec.md#requirement-the-phone-notice-names-the-hidden-widgets-req-mra-007
		 */
		onViewportResize() {
			this.viewportWidth = window.innerWidth
		},

		dialogReturnFocus,

		/**
		 * The Beheer ▸ Embeds link that creates an embed token for one widget
		 * of the active dashboard; '' for a non-administrator, or without a
		 * saved dashboard and placement.
		 *
		 * @param {object} placement The widget placement.
		 * @return {string}
		 * @spec openspec/changes/embedded-analytics/tasks.md#task-40
		 */
		placementEmbedHref(placement) {
			if (
				this.isAdmin !== true
				|| !this.activeDashboard?.id
				|| !placement?.id
			) {
				return ''
			}
			return embedAdminHref(this.activeDashboard, placement)
		},

		/**
		 * Dock the top-right controls into the greeting row when the page
		 * has one and is not being edited; float them otherwise.
		 *
		 * @spec openspec/specs/runtime-shell/spec.md#requirement-req-shell-009-no-navigation-panel-the-destinations-are-in-the-more-menu
		 */
		dockHeaderActions() {
			const container = document.querySelector('.launchpad-container')
			const target = resolveHeaderActionsTarget(container, this.isEditMode)
			if (target !== this.headerActionsTarget) {
				this.headerActionsTarget = target
			}
		},

		/**
		 * Whether a placement waits for the answer about its source: a list or
		 * number that hides when its source is not here keeps its placeholder
		 * until OpenRegister answered (REQ-TMPL-022), so it never shows before
		 * it is hidden. It reads meanwhile, beside the question (REQ-TMPL-022b).
		 * Edit mode shows every widget, so nothing waits there.
		 *
		 * @param {object} placement A widget placement.
		 * @return {boolean} True while the answer is outstanding.
		 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-022
		 * @spec openspec/changes/archive/2026-12-04-hideable-widgets-read-with-the-question/tasks.md#task-1
		 */
		awaitsSourceAnswer(placement) {
			return (
				!this.isEditMode
				&& hidesWhenUnavailable(placement)
				&& this.answeredSources[sourceKey(placement.content)] !== true
			)
		},

		/**
		 * For every object-list that asked to be hidden when its source is
		 * not here, ask OpenRegister once and remember a "not here"
		 * (REQ-TMPL-022). A source that is there, or that could not be
		 * asked, is left alone: the list renders.
		 *
		 * @return {Promise<void>} resolves when every source was asked.
		 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-022
		 */
		async probeHideableSources() {
			const keys = new Set()
			for (const placement of this.widgetPlacements || []) {
				if (hidesWhenUnavailable(placement)) {
					keys.add(sourceKey(placement.content))
				}
			}
			await Promise.all(
				[...keys].map(async (key) => {
					const [register, schema] = key.split('/')
					const available = await isSourceAvailable(register, schema)
					if (this.answeredSources[key] !== true) {
						this.answeredSources = {
							...this.answeredSources,
							[key]: true,
						}
					}
					if (available === false) {
						this.unavailableSources = {
							...this.unavailableSources,
							[key]: true,
						}
					}
				}),
			)
		},

		t,

		/**
		 * Per-item render key for CnDashboardGrid.
		 *
		 * The key is the placement id and NOTHING else. It previously also
		 * folded in `updatedAt` and a JSON dump of `styleConfig` to force a
		 * re-render after an edit — but that made the key change on every
		 * persist, so Vue tore down and recreated the grid item's DOM node.
		 * Any element focused inside it lost focus, which breaks keyboard
		 * move/resize outright (WCAG 2.1 SC 2.1.1): after one arrow-key move
		 * the user's focus was thrown back to the document and a second move
		 * was impossible without re-navigating the whole grid.
		 *
		 * Re-rendering on content change does not need a key change — the
		 * placement objects are replaced wholesale by the store, so the
		 * bound props update and the child re-renders normally.
		 *
		 * Spec: "The placement key stays stable for the placement's lifetime"
		 * under REQ-GRID-KBD-002 in openspec/specs/grid-layout/spec.md.
		 *
		 * @spec openspec/specs/grid-layout/spec.md#req-grid-008
		 * @param {object} placement the placement (CnDashboardGrid layout item).
		 * @return {string} the render key — stable for the placement's lifetime.
		 */
		/**
		 * The placement a grid cell draws: in edit mode the editor hands its
		 * `cnPage` widget, which is looked up by its canvas key; in the read
		 * view the cell is the placement.
		 *
		 * @param {object} cell The grid cell's item.
		 * @return {object} The placement.
		 * @spec openspec/changes/archive/2026-12-09-edit-mode-on-the-shared-page-editor/specs/dashboards/spec.md#requirement-edit-mode-runs-on-the-shared-page-editor-req-edit-010
		 */
		placementOf(cell) {
			if (!this.isEditMode || !cell) {
				return cell
			}
			const key = String(cell.id)
			const shown = this.gridLayout
			const index = shown.findIndex(
				(placement, at) => canvasKey(placement, at) === key,
			)
			return index >= 0 ? shown[index] : cell
		},

		/**
		 * A change the page editor made (a move, a resize, an undo or a redo)
		 * lands in the draft only: geometry for a move, the rest of each
		 * placement as it was (REQ-EDIT-010, REQ-EDIT-001).
		 *
		 * @param {{widgets: Array<object>}} page The page the editor emitted.
		 * @return {Promise<void>|undefined}
		 * @spec openspec/changes/archive/2026-12-09-edit-mode-on-the-shared-page-editor/specs/dashboards/spec.md#requirement-edit-mode-runs-on-the-shared-page-editor-req-edit-010
		 */
		onEditPageChange(page) {
			if (!this.isEditMode) {
				return undefined
			}
			const { placements, moved, configured, removed, added } = foldIntoDraft(
				this.widgetPlacements,
				page,
			)
			if (
				moved.length + configured.length + removed.length + added.length
				=== 0
			) {
				return undefined
			}
			return this.updatePlacements(placements)
		},

		/**
		 * @param {{canUndo: boolean, canRedo: boolean, changes: number}} history What the editor's undo and redo can do.
		 * @spec openspec/changes/archive/2026-12-09-edit-mode-on-the-shared-page-editor/specs/dashboards/spec.md#requirement-edit-mode-runs-on-the-shared-page-editor-req-edit-010
		 */
		onEditHistory(history) {
			this.editHistory = { ...history }
		},

		/**
		 * Undo on the edit bar: the page editor takes its last change back.
		 *
		 * @spec openspec/changes/archive/2026-12-09-edit-mode-on-the-shared-page-editor/specs/dashboards/spec.md#requirement-edit-mode-runs-on-the-shared-page-editor-req-edit-010
		 */
		editUndo() {
			this.$refs.dashboardGrid?.undo?.()
		},

		/**
		 * Redo on the edit bar.
		 *
		 * @spec openspec/changes/archive/2026-12-09-edit-mode-on-the-shared-page-editor/specs/dashboards/spec.md#requirement-edit-mode-runs-on-the-shared-page-editor-req-edit-010
		 */
		editRedo() {
			this.$refs.dashboardGrid?.redo?.()
		},

		placementItemKey(placement) {
			return String(placement.id)
		},

		/**
		 * Accessible name of a grid item: "Widget: {title}", plus the position
		 * and size in edit mode.
		 *
		 * @spec openspec/specs/grid-layout/spec.md#req-grid-008
		 * @param {object} placement the placement (CnDashboardGrid layout item).
		 * @return {string} the accessible name.
		 */
		placementItemLabel(placement) {
			return gridItemLabel(placement, {
				editing: this.isEditMode,
				columns: this.activeDashboard?.gridColumns || 12,
				availableWidgets: this.availableWidgets,
			})
		},

		/**
		 * Resolve the available-widget definition for a placement's widgetId.
		 *
		 * @param {string} widgetId the placement's widget id.
		 * @return {object|undefined} the widget definition, if registered.
		 */
		getWidget(widgetId) {
			return this.availableWidgets.find((w) => w.id === widgetId)
		},

		/**
		 * Whether a placement renders as a launcher tile (custom tile type).
		 *
		 * @param {object} placement the placement.
		 * @return {boolean} true for tile placements.
		 */
		isTilePlacement(placement) {
			return placement.tileType === 'custom' || isContentLinkTile(placement)
		},

		/**
		 * Project a tile placement's flat `tile*` columns into the tile shape
		 * TileWidget expects.
		 *
		 * @spec openspec/specs/grid-layout/spec.md#req-grid-009
		 * @param {object} placement the tile placement.
		 * @return {object|null} the tile data, or null when not a tile.
		 */
		getTileData(placement) {
			if (!this.isTilePlacement(placement)) return null
			const fields = linkTileFields(placement)
			return {
				id: placement.id,
				// REQ-TILE-PLACEMENT: a link tile made with the form keeps these in content.
				...fields,
				// REQ-WTL-003: the workspace payload sends the title as a language map.
				title: readerText(fields.title),
				// launcher-tile-internal-address REQ-TIA-002: the office-network address, in `content`.
				internalUrl:
					(placement.content && placement.content.internalUrl) || '',
			}
		},

		// dashboard-acknowledgements REQ-ACK-002: after a recipient signs off
		// on a widget, refresh the outstanding set so the dashboard-level
		// count stays accurate. The store already dropped the acknowledged
		// item optimistically; the re-fetch reconciles with the server.
		/** @spec openspec/changes/dashboard-acknowledgements/specs/dashboard-acknowledgements/spec.md */
		onWidgetAcknowledged() {
			const dashboardStore = useDashboardStore()
			dashboardStore.fetchPendingAcknowledgements()
		},

		/**
		 * The grid has laid out (GridStack lays out in its mounted hook): the
		 * page takes over from the server's first-paint shell in one frame,
		 * on a phone with a title widget once the title's cell has its
		 * content's height.
		 *
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-page-takes-over-without-a-layout-shift-req-fps-003
		 * @spec openspec/changes/archive/2026-12-12-first-paint-phone-notices-in-title/specs/first-paint-shell/spec.md
		 */
		onGridMounted() {
			this.startStatusLine()
			const takeOver = () => {
				handOver()
				this.settleGridAfterHandOver()
			}
			// Board LpMobile: the title's cell grows to its notices a few frames after
			// the grid mounts; the page takes over once it has, so the cards under it
			// do not slide on screen.
			if (this.phoneNoticesInTitle) {
				whenFitCellsSettle(this.$refs.dashboardGrid?.$el, takeOver)
				return
			}
			takeOver()
		},

		/**
		 * Two frames after the hand-over, the grid's own slide comes back
		 * (dragging and resizing in edit mode): by then its first layout is on
		 * screen. GridStack applies the breakpoint for this width while the
		 * page is hidden behind the shell, and its 0.3 s transition only runs
		 * once the page shows, so the cards slid from the dashboard's wide
		 * layout into the narrow one after the hand-over (live 28 Nov: CLS
		 * 0.08 at 390 px, 0.007 at 1100 px). Once per page.
		 *
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-page-takes-over-without-a-layout-shift-req-fps-003
		 */
		settleGridAfterHandOver() {
			if (this.gridSettled) {
				return
			}
			const frame =
				globalThis.requestAnimationFrame?.bind(globalThis)
				|| ((fn) => setTimeout(fn, 0))
			frame(() =>
				frame(() => {
					this.gridSettled = true
				}),
			)
		},

		/**
		 * Take over the shell's status line (same element) before the shell
		 * goes, and count down the first-screen widgets still waiting on it.
		 * Once per page: a grid rebuilt for a new column count keeps counting.
		 *
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-loading-state-is-calm-and-accessible-req-fps-005
		 */
		startStatusLine() {
			const slot = this.$refs.statusSlot
			const root = this.$refs.dashboardGrid?.$el
			if (this.stopStatusLine || !slot || !(root instanceof HTMLElement)) {
				return
			}
			const node = adoptStatusLine(slot)
			// The grid lays out in this frame: count once it has.
			const frame =
				globalThis.requestAnimationFrame?.bind(globalThis)
				|| ((fn) => setTimeout(fn, 0))
			this.stopStatusLine = () => {}
			frame(() => {
				if (this.statusLineGone) {
					return
				}
				this.stopStatusLine = countWaitingWidgets({ root, node })
			})
		},

		...mapActions(useDashboardStore, [
			'switchDashboard',
			'createDashboard',
			'forkDashboard',
			'loadDashboards',
			'refreshSavedDashboard',
			'updatePlacements',
			'setGridColumns',
			'addWidgetToDashboard',
			'addTileToDashboard',
			'importBookmarks',
			'removeWidgetFromDashboard',
			'updateWidgetPlacement',
			'recordViewEvent',
			'beginDraft',
			'discardDraft',
			'saveDraft',
		]),

		/**
		 * Record the view of the dashboard the page opened with once the page
		 * has settled, so the analytics write is not one of the requests the
		 * first paint waits behind. Leaving the page before then sends it at
		 * once.
		 *
		 * @param {string} uuid The dashboard UUID to record.
		 * @return {void}
		 * @spec openspec/specs/dashboard-view-analytics/spec.md
		 */
		recordViewEventAfterLoad(uuid) {
			this.cancelBootViewEvent?.()
			const send = () => {
				this.cancelBootViewEvent = null
				this.flushBootViewEvent = null
				this.recordViewEventDebounced(uuid)
			}
			this.flushBootViewEvent = send
			this.cancelBootViewEvent = LazyMountSupport.whenSettled(
				send,
				SETTLE_DELAY_MS,
				IDLE_TIMEOUT_MS,
			)
		},

		/**
		 * REQ-ANLT-011 — per-uuid 1-second debounce wrapping the
		 * fire-and-forget store action. The ledger lives on
		 * `data.viewEventLastSent` (Object.create(null)) so different
		 * dashboards are tracked independently per spec scenario
		 * "Different dashboards are not debounced against each other".
		 * Across the tabs of one browser, the tab that sends holds a Web
		 * Lock named after the dashboard for a second; another tab that
		 * finds it held sends nothing ("Debouncing prevents multi-tab
		 * double-counting"). A reload drops the lock with the page, so it
		 * counts again. Without the Locks API every tab sends.
		 *
		 * @param {string} uuid The dashboard UUID to record.
		 * @spec openspec/specs/dashboard-view-analytics/spec.md
		 */
		recordViewEventDebounced(uuid) {
			// With analytics switched off the page sends no view-event at all.
			if (!uuid || loadInitialState('workspace').analyticsEnabled === false) {
				return
			}
			const now = Date.now()
			const last = this.viewEventLastSent[uuid] || 0
			if (now - last < 1000) {
				return
			}
			this.viewEventLastSent[uuid] = now
			const locks = globalThis.navigator?.locks
			if (typeof locks?.request !== 'function') {
				this.recordViewEvent(uuid)
				return
			}
			let sent = false
			locks
				.request(
					`launchpad-view-event:${uuid}`,
					{ ifAvailable: true },
					(lock) => {
						if (!lock) {
							return undefined
						}
						sent = true
						this.recordViewEvent(uuid)
						return new Promise((resolve) => setTimeout(resolve, 1000))
					},
				)
				.catch((e) => {
					logger.debug('[Views] view-event lock unavailable:', e)
					if (!sent) {
						this.recordViewEvent(uuid)
					}
				})
		},

		/*
		 * The tile-store actions are deliberately NOT mapped. `createTile` and
		 * `updateTile` had no caller, and the mapped `deleteTile` was SHADOWED
		 * by the local `deleteTile()` defined later in this same object — a
		 * later key wins, so the store action could never run. The local one
		 * (which delegates to `removeWidget`) is what `@delete` invokes.
		 */

		/**
		 * Read the detail fields once, the first time More's full Dashboards
		 * list is expanded: Filter by detail lives there (REQ-SHELL-019), so
		 * the page does not ask for them while it loads.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboard-metadata-fields/spec.md
		 * @spec openspec/changes/archive/2026-11-28-more-menu-favourites/tasks.md#task-16
		 */
		loadDetailFieldsOnce() {
			if (this.detailFieldsRequested) {
				return Promise.resolve()
			}
			this.detailFieldsRequested = true
			return this.loadDetailFields()
		},

		/**
		 * Read the detail fields, for Filter by detail.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboard-metadata-fields/spec.md
		 */
		async loadDetailFields() {
			try {
				const { data } = await api.getMetadataFieldDefinitions()
				this.detailFields = Array.isArray(data?.fields) ? data.fields : []
			} catch {
				this.detailFields = []
			}
		},

		/**
		 * Keep only the dashboards the detail filter kept.
		 *
		 * @param {Array<object>} list Dashboards of one section.
		 * @return {Array<object>} The filtered list, or the list itself.
		 * @spec openspec/specs/dashboard-metadata-fields/spec.md
		 */
		applyDetailFilter(list) {
			if (this.detailFilterUuids === null) {
				return list
			}
			return list.filter((d) => this.detailFilterUuids.includes(d.uuid))
		},

		/**
		 * Read the user's pinned default-dashboard UUID: the first time from
		 * the pin the page carries, otherwise from the API.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboards/spec.md
		 * @spec openspec/changes/archive/2026-11-25-workspace-boot-reads-from-initial-state/tasks.md#task-3
		 */
		async loadDefaultDashboardPreference() {
			const carried = takeBootRead('defaultDashboard')
			if (carried && typeof carried.uuid === 'string') {
				this.defaultDashboardUuid = carried.uuid
				this.startDashboardUuid = carried.startUuid ?? ''
				return
			}
			try {
				const res = await api.getDefaultDashboardPreference()
				this.defaultDashboardUuid = res?.data?.uuid ?? ''
				this.startDashboardUuid = res?.data?.startUuid ?? ''
			} catch (error) {
				logger.error(
					'[Views] Failed to load default-dashboard preference:',
					error,
				)
			}
		},

		/**
		 * Filter the switcher: ask the visible list with the filter and
		 * keep the uuids it returns; null clears the filter.
		 *
		 * @param {object|null} filter `{<key>: <value>}` or null.
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboard-metadata-fields/spec.md
		 */
		async onDetailFilter(filter) {
			if (!filter) {
				this.detailFilterUuids = null
				return
			}
			try {
				const { data } = await api.getVisibleDashboards(filter)
				const rows = Array.isArray(data) ? data : (data?.items ?? [])
				this.detailFilterUuids = rows.map((d) => d.uuid)
			} catch (error) {
				logger.error('Failed to filter dashboards:', error)
				this.detailFilterUuids = null
			}
		},

		/**
		 * "Hide for me" on a widget: save the layer, then read the dashboard
		 * again so the server applies it (REQ-PERSUI-001).
		 *
		 * @param {object} placement The widget's placement.
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboards/spec.md
		 */
		async onHideForMe(placement) {
			const id = this.activeDashboard?.id
			if (id === undefined || id === null) {
				return
			}
			try {
				await this.personalLayer.hide(id, placement.id)
			} catch (error) {
				showError(
					error?.compulsory
						? t(
								'launchpad',
								'{name} is compulsory on this dashboard and cannot be hidden.',
								{
									name: resolveWidgetTitle(
										placement,
										this.availableWidgets,
									),
								},
							)
						: t('launchpad', 'The widget could not be hidden.'),
				)
				return
			}
			await this.switchDashboard(id)
		},

		/**
		 * "Show again" in the hidden list (REQ-PERSUI-002).
		 *
		 * @param {number} placementId The placement to bring back.
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboards/spec.md
		 */
		async onShowAgain(placementId) {
			const id = this.activeDashboard?.id
			try {
				await this.personalLayer.showAgain(id, placementId)
			} catch {
				showError(t('launchpad', 'The widget could not be shown again.'))
				return
			}
			await this.switchDashboard(id)
		},

		/**
		 * "Reset my view", confirmed (REQ-PERSUI-002).
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboards/spec.md
		 */
		async onResetPersonalView() {
			const id = this.activeDashboard?.id
			try {
				await this.personalLayer.reset(id)
			} catch {
				showError(t('launchpad', 'Your view could not be reset.'))
				return
			}
			await this.switchDashboard(id)
		},

		/**
		 * Show a stored timestamp in the viewer's locale.
		 *
		 * @param {string} value Timestamp from the server.
		 * @return {string} Formatted date and time.
		 * @spec openspec/specs/dashboards/spec.md
		 */
		formatStamp(value) {
			const parsed = parseServerStamp(value)
			return parsed === null
				? String(value)
				: parsed.toLocaleString(undefined, {
						dateStyle: 'medium',
						timeStyle: 'short',
					})
		},

		/**
		 * A version was restored: read the dashboard again from the server
		 * rather than patching local state from the snapshot.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboard-versioning/spec.md
		 */
		async onVersionRestored() {
			// Restore without saving (board LpRestoreVersion): the open draft is dropped, not asked about again.
			if (this.isEditMode) {
				this.discardDraft()
				this.leaveEditMode()
				await this.presence.stop()
			}
			const id = this.activeDashboard?.id
			if (id !== undefined && id !== null) {
				await this.switchDashboard(id)
			}
		},

		/**
		 * The widget menu's "Read confirmation…": open the dialog for the
		 * widget the menu was opened on.
		 *
		 * @spec openspec/specs/dashboard-acknowledgements/spec.md
		 */
		openReadConfirmation() {
			// The menu emits `close` right after this event, so the selected
			// widget is read first.
			const widget = this.grid.state.selectedWidget
			if (widget) {
				this.readConfirmationPlacement = widget
			}
		},

		/**
		 * Save the read confirmation on the placement; the prompt then
		 * shows for readers who have not confirmed (REQ-ACK-002).
		 *
		 * @param {object} payload `{requiresAcknowledgement, acknowledgementPrompt, acknowledgementDeadline}`.
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboard-acknowledgements/spec.md
		 */
		async saveReadConfirmation(payload) {
			const placement = this.readConfirmationPlacement
			this.readConfirmationPlacement = null
			if (!placement) {
				return
			}
			await this.updateWidgetPlacement(placement.id, payload)
			this.onWidgetAcknowledged()
		},

		/**
		 * Enter or leave edit mode. Entering announces this person as an
		 * editor of the dashboard; leaving withdraws it
		 * (building-edit-a-dashboard-together, task 1.4).
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-19-building-edit-a-dashboard-together/tasks.md#task-1.4
		 */
		async toggleEditMode() {
			if (!this.isEditMode) {
				await this.enterEditMode()
				return
			}
			// REQ-EDIT-003: leaving edit mode another way than Save asks first.
			if (!(await this.confirmLeaveDraft())) {
				return
			}
			this.leaveEditMode()
			await this.presence.stop()
		},

		/**
		 * REQ-EDIT-002: Save stores the draft in one request and leaves edit
		 * mode; a refused or conflicting save keeps the draft and edit mode.
		 *
		 * The draft bar's Save and publish passes `{publish: true}`.
		 *
		 * @param {{publish?: boolean}} [options] Whether to publish as well.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/dashboards/spec.md#requirement-save-stores-the-whole-draft-at-once-req-edit-002
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-draft-bar-says-what-colleagues-see-req-pub-007
		 */
		async onSaveEdit(options) {
			if (this.savingDraft) {
				return
			}
			this.savingDraft = true
			try {
				const result = await this.saveDraft({
					publish: options?.publish === true,
				})
				if (!result.saved) {
					return
				}
			} finally {
				this.savingDraft = false
			}
			this.leaveEditMode()
			await this.presence.stop()
		},

		/**
		 * REQ-EDIT-004: Cancel leaves edit mode without storing anything,
		 * asking "Discard changes?" first when the draft has changes.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/dashboards/spec.md#requirement-cancel-discards-the-draft-req-edit-004
		 */
		async onCancelEdit() {
			if (this.isDraftDirty && (await this.askDraft('cancel')) !== 'discard') {
				return
			}
			this.discardDraft()
			this.leaveEditMode()
			await this.presence.stop()
		},

		/**
		 * REQ-EDIT-003: before edit mode or the dashboard is left another way
		 * than Save or Cancel, ask "Save changes?" when the draft has changes.
		 * Don't save drops the draft, Save stores it; either goes on. Keep
		 * editing stays.
		 *
		 * @return {Promise<boolean>} Whether to go on leaving.
		 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/dashboards/spec.md#requirement-leaving-with-unsaved-changes-asks-first-req-edit-003
		 */
		async confirmLeaveDraft() {
			if (!this.isEditMode || !this.isDraftDirty) {
				this.discardDraft()
				return true
			}
			const choice = await this.askDraft('leave')
			if (choice === 'discard') {
				this.discardDraft()
				return true
			}
			if (choice === 'save') {
				this.savingDraft = true
				try {
					return (await this.saveDraft()).saved
				} finally {
					this.savingDraft = false
				}
			}
			return false
		},

		/**
		 * Open the leave or cancel question and wait for the answer.
		 *
		 * @param {'leave'|'cancel'} mode Which question.
		 * @return {Promise<'discard'|'keep'|'save'>}
		 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/dashboards/spec.md#requirement-leaving-with-unsaved-changes-asks-first-req-edit-003
		 */
		askDraft(mode) {
			return new Promise((resolve) => {
				this.draftPrompt = {
					mode,
					resolve: (choice) => {
						this.draftPrompt = null
						resolve(choice)
					},
				}
			})
		},

		/**
		 * Ask before something leaves the dashboard (board LpRemoveWidget).
		 *
		 * @param {{kind: 'widget'|'tile'|'container', name: string, tiles?: Array<string>}} subject What is removed.
		 * @return {Promise<boolean>} Whether to remove it.
		 * @spec openspec/specs/dashboards/spec.md
		 */
		askRemoval(subject) {
			return new Promise((resolve) => {
				this.removalPrompt = {
					kind: subject.kind,
					name: subject.name || '',
					tiles: subject.tiles || [],
					resolve: (remove) => {
						this.removalPrompt = null
						resolve(remove === true)
					},
				}
			})
		},

		/**
		 * What a removal question names for a placement on the dashboard.
		 *
		 * @param {object} placement The placement.
		 * @return {{kind: 'widget'|'tile'|'container', name: string, tiles: Array<string>}}
		 * @spec openspec/specs/dashboards/spec.md
		 */
		removalSubject(placement) {
			if (this.isTilePlacement(placement)) {
				return {
					kind: 'tile',
					name: this.getTileData(placement)?.title || '',
					tiles: [],
				}
			}
			if (placement?.widgetId === 'container') {
				const children = Array.isArray(placement.content?.placements)
					? placement.content.placements
					: []
				return {
					kind: 'container',
					name:
						placement.customTitle
						|| placement.content?.title
						|| resolveWidgetTitle(placement, this.availableWidgets),

					tiles: children
						.map((child) => childTitle(child))
						.filter((name) => name !== ''),
				}
			}
			return {
				kind: 'widget',
				name: resolveWidgetTitle(placement, this.availableWidgets),
				tiles: [],
			}
		},

		/**
		 * REQ-EDIT-003: the browser's own leave warning while the draft has
		 * changes.
		 *
		 * @param {BeforeUnloadEvent} event The event.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/dashboards/spec.md#requirement-leaving-with-unsaved-changes-asks-first-req-edit-003
		 */
		onBeforeUnloadDraft(event) {
			if (this.isEditMode && this.isDraftDirty) {
				event.preventDefault()
				event.returnValue = ''
			}
		},

		/**
		 * Enter edit mode, also while colleagues edit the same dashboard:
		 * every change is saved per widget, so nobody's change is lost. Only a
		 * refusal (no edit rights, or an unknown dashboard) keeps the page
		 * read-only, and the banner says why.
		 *
		 * @return {Promise<boolean>} Whether the page is in edit mode now.
		 * @spec openspec/changes/archive/2026-11-19-building-edit-a-dashboard-together/tasks.md#task-1.4
		 */
		async enterEditMode() {
			if (this.kiosk) {
				return false
			}
			if (this.isEditMode) {
				return true
			}
			const uuid = this.activeDashboard?.uuid ?? this.activeDashboard?.id
			if (!uuid) {
				return false
			}
			const allowed = await this.presence.start(String(uuid))
			if (allowed) {
				// REQ-EDIT-001: changes from here on go into a draft.
				this.beginDraft()
				this.isEditMode = true
			}
			return allowed
		},

		/**
		 * Drop edit mode and every edit-only surface. The presence itself is
		 * withdrawn by the caller.
		 *
		 * @spec openspec/specs/dashboards/spec.md
		 */
		leaveEditMode() {
			// A draft left by any other way (edit rights gone) is dropped.
			this.discardDraft()
			this.isEditMode = false
			this.closeWidgetModal()
			this.closeStyleEditor()
			// Leaving edit mode also dismisses any open right-click
			// popover so view mode never carries an edit-only surface.
			this.grid.closeContextMenu()
		},

		/**
		 * A renewal was refused (edit rights gone, or the dashboard deleted):
		 * back to view mode; the banner says why.
		 *
		 * @spec openspec/changes/archive/2026-11-19-building-edit-a-dashboard-together/tasks.md#task-1.4
		 */
		onPresenceRefused() {
			if (this.isEditMode) {
				this.leaveEditMode()
			}
		},

		/**
		 * Before another dashboard becomes active: leave edit mode, withdraw
		 * the presence and clear a banner that was about the previous one.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-19-building-edit-a-dashboard-together/tasks.md#task-1.4
		 */
		async dropEditLock() {
			if (this.isEditMode) {
				this.leaveEditMode()
			}
			await this.presence.stop()
		},

		/**
		 * DashboardGrid forwards every right-click on a placement here
		 * (REQ-WDG-015). The composable owns the early-return + viewport
		 * clamp + state mutation; we just forward the event so view mode
		 * never calls `preventDefault()`.
		 *
		 * @param {MouseEvent} event the contextmenu event
		 * @param {object} placement the placement under the cursor
		 * @spec openspec/specs/dashboards/spec.md
		 */
		onWidgetRightClick(event, placement) {
			if (this.kiosk) {
				return
			}
			this.grid.onWidgetRightClick(event, placement)
		},

		/**
		 * Remember which placement a rendered card shows, so the edit grid's
		 * cell handler can find it without reading the id back out of the
		 * DOM (hydra gate-10, ADR-004). Called by the card's function ref;
		 * Vue passes null on unmount, which needs nothing (WeakMap).
		 *
		 * @param {HTMLElement|null} el the card element
		 * @param {object} item the placement the card renders
		 * @return {void}
		 * @spec openspec/specs/dashboards/spec.md
		 */
		rememberCard(el, item) {
			if (el && this.cardPlacementIds) {
				this.cardPlacementIds.set(el, String(item?.id))
			}
		},

		/**
		 * The keyboard's way into the widget menu in edit mode (REQ-WDG-015).
		 * Enter or Space on a focused card makes the grid dispatch a
		 * `contextmenu` from the first element of the card's content, which in
		 * edit mode is the page editor's own cell wrapper AROUND launchpad's
		 * `.launchpad-grid-item`, so the card's own listener never hears it.
		 * This listener sits on the editor's root and opens the menu for the
		 * card in that cell. A right-click on the card itself was already
		 * handled by the card's listener and is left alone here.
		 *
		 * @param {MouseEvent} event the contextmenu event
		 * @return {void}
		 * @spec openspec/specs/dashboards/spec.md
		 */
		onEditCellContextMenu(event) {
			const target = event?.target
			if (
				!target
				|| typeof target.closest !== 'function'
				|| target.closest('.launchpad-grid-item')
			) {
				return
			}
			const card = target
				.closest('.grid-stack-item')
				?.querySelector('.launchpad-grid-item')
			if (!card || !this.cardPlacementIds?.has(card)) {
				return
			}
			const id = this.cardPlacementIds.get(card)
			const placement = (this.shownPlacements || []).find(
				(p) => String(p?.id) === id,
			)
			if (placement) {
				this.onWidgetRightClick(event, placement)
			}
		},

		/**
		 * Edit click from the popover (REQ-WDG-015 edit scenario). Custom-
		 * type placements (label, text, image, link-button, …) reuse the
		 * unified AddWidgetModal with `editingWidget` set (REQ-WDG-010);
		 * all other placements fall through to the legacy style editor so
		 * the popover is useful for stock Nextcloud widgets too.
		 *
		 * @param {object} placement the placement to edit
		 * @spec openspec/specs/dashboards/spec.md
		 */
		handleContextMenuEdit(placement) {
			// Placements only carry `widgetId` — never a `type` field. For
			// registry-driven custom widgets (label, text, image, link, …)
			// the `widgetId` IS the registry type key, so resolve the type
			// from the registry and open the content editor (AddWidgetModal)
			// with `type` set so `loadEditingWidget` can pre-fill the form.
			// Every tile placement opens TileEditor instead. Stock Nextcloud-widget placements still have no registry entry and
			// fall through to the legacy style editor.
			// Board LpTitleWidget: the title opens its own anchored window.
			if (isTitlePlacement(placement) && placement.id && !placement.childOf) {
				this.openTitleWindow(placement)
				return
			}
			// REQ-APPTILE-004: an App or link tile in app mode opens the tile form.
			if (isAppModeTile(placement)) {
				this.openTileEditor(appTileFormData(placement))
				return
			}
			// Board LpEditTile: a link tile opens the same tile form as its
			// pencil, not the generic widget window with a second Appearance block.
			if (isTilePlacement(placement)) {
				this.openTileEditorForEdit(placement)
				return
			}
			const resolvedType = this.resolveWidgetType(placement)
			if (resolvedType) {
				this.openCustomWidgetEdit({ ...placement, type: resolvedType })
				return
			}
			this.openStyleEditor(placement)
		},

		/**
		 * Resolve the registry type key for a placement from its `widgetId`.
		 * Returns the type string for registry-driven custom widgets (the
		 * `widgetId` is the type key) or `null` when the placement is not a
		 * custom widget (stock NC widget, tile, …) so the caller can fall
		 * back to the style editor.
		 *
		 * @param {object} placement the placement under the cursor
		 * @return {string|null} the resolved widget type, or null
		 * @spec openspec/specs/dashboards/spec.md
		 */
		resolveWidgetType(placement) {
			const widgetId = placement?.widgetId
			if (typeof widgetId !== 'string' || widgetId === '') {
				return null
			}
			const entry = getWidgetTypeEntry(widgetId)
			// Only types with a configurable form can be content-edited; the
			// renderer-only `nc-widget` proxy stays on the style-editor path.
			if (!entry || !entry.form) {
				return null
			}
			return widgetId
		},

		/**
		 * Remove click from the popover (REQ-WDG-015 remove scenario).
		 * Routes through the same store action as the existing remove
		 * flow so the placement-delete path of REQ-WDG-005 (DELETE
		 * `/api/placements/{id}`) remains the single source of truth.
		 *
		 * @param {object} placement the placement to delete
		 * @spec openspec/specs/dashboards/spec.md
		 */
		async handleContextMenuRemove(placement) {
			if (!placement?.id) {
				return
			}
			try {
				await this.removeWidget(placement.id)
			} catch (error) {
				logger.error(
					'[Views] Failed to remove widget via context menu:',
					error,
				)
			}
		},

		/**
		 * "Who sees this widget?" from the widget's menu or its right-click
		 * menu (conditional-visibility spec). Stores the target placement id
		 * and opens the editor modal. Both menus show only in edit mode,
		 * which needs `canEdit`, so no extra gate is needed here.
		 *
		 * @param {object} placement the placement whose rules to edit
		 * @spec openspec/specs/conditional-visibility/spec.md
		 * @spec openspec/changes/archive/2026-11-24-visibility-dialog-board-sync/specs/conditional-visibility-editor/spec.md#requirement-the-dialog-is-in-the-widgets-menu-req-cvui-007
		 */
		handleContextMenuVisibilityRules(placement) {
			if (!placement?.id) {
				return
			}
			// REQ-EDIT-001: rules belong to a stored widget; one this draft
			// added gets them once the draft is saved.
			if (isDraftPlacement(placement)) {
				showInfo(
					t(
						'launchpad',
						'Save your changes first to choose who sees this new widget.',
					),
				)
				return
			}
			this.visibilityPlacementId = placement.id
			this.isVisibilityModalOpen = true
		},

		/** @spec openspec/specs/conditional-visibility/spec.md */
		closeVisibilityRules() {
			this.isVisibilityModalOpen = false
			this.visibilityPlacementId = null
		},

		/**
		 * Context-menu "Move" — open the keyboard move/resize panel for a
		 * placement. This is the WCAG 2.1 SC 2.1.1 keyboard equivalent of
		 * GridStack's pointer-only drag; reaching the menu already required
		 * `canEdit`, so no extra gate is needed here.
		 *
		 * @param {object} placement the placement to move or resize
		 * @spec openspec/specs/grid-layout/spec.md
		 */
		handleContextMenuMove(placement) {
			if (!placement?.id) {
				return
			}
			this.movePanelPlacement = placement
			this.movePanelOpen = true
		},

		/** @spec openspec/specs/grid-layout/spec.md */
		closeMovePanel() {
			this.movePanelOpen = false
			this.movePanelPlacement = null
		},

		/**
		 * Persist a confirmed keyboard move/resize. The panel hands back the
		 * clamped rectangle plus any placements `nudgePlacement()` had to
		 * push down to avoid overlap; both are folded into one
		 * `updatePlacements` call so the whole layout is written atomically
		 * on the same debounced path the drag handler uses.
		 *
		 * @param {{gridX: number, gridY: number, gridWidth: number, gridHeight: number, pushed: Array<{id: (number|string), gridY: number}>}} rect
		 *   Confirmed geometry emitted by `WidgetMovePanel`.
		 * @spec openspec/specs/grid-layout/spec.md
		 */
		async handleMoveSave(rect) {
			const movedId = this.movePanelPlacement?.id
			if (!movedId || !rect) {
				this.closeMovePanel()
				return
			}
			const pushedById = new Map(
				(rect.pushed || []).map((p) => [p.id, p.gridY]),
			)
			const next = (this.widgetPlacements || []).map((placement) => {
				if (placement.id === movedId) {
					return {
						...placement,
						gridX: rect.gridX,
						gridY: rect.gridY,
						gridWidth: rect.gridWidth,
						gridHeight: rect.gridHeight,
					}
				}
				if (pushedById.has(placement.id)) {
					return { ...placement, gridY: pushedById.get(placement.id) }
				}
				return placement
			})
			this.closeMovePanel()
			try {
				await this.updatePlacements(next)
			} catch (error) {
				logger.error('[Views] Failed to persist keyboard move:', error)
			}
		},

		/**
		 * The dialog saved how the rules combine: keep the placement in step
		 * and ask again which widgets the rules hide for viewers.
		 *
		 * @param {string} mode `all` or `any`.
		 * @spec openspec/changes/archive/2026-11-24-visibility-dialog-board-sync/specs/conditional-visibility/spec.md#requirement-all-or-one-rule-must-match-req-vis-014
		 */
		onRuleMatchChanged(mode) {
			const store = useDashboardStore()
			store.widgetPlacements = (store.widgetPlacements || []).map((p) =>
				p.id === this.visibilityPlacementId ? { ...p, ruleMatch: mode } : p,
			)
			store.refreshPlacementVisibility()
		},

		/** @spec openspec/specs/conditional-visibility/spec.md */
		onVisibilityRulesChanged() {
			// Rules are applied server-side when the dashboard renders, so
			// ask again which widgets they hide for viewers.
			useDashboardStore().refreshPlacementVisibility()
		},

		/** @spec openspec/specs/dashboards/spec.md */
		async openWidgetModal() {
			if (!(await this.enterEditMode())) {
				return
			}
			this.widgetDialogOpener = document.activeElement
			this.pickerResume = false
			this.isWidgetModalOpen = true
			this.loadDiscoveredApps()
			this.loadCatalogueApps()
		},

		/**
		 * Read the apps this server runs for the user, for the picker's
		 * "Discovered on this server" section. A failure leaves the section
		 * out; the rest of the picker works as before.
		 *
		 * @spec openspec/changes/archive/2026-11-19-launcher-discover-server-services/specs/tiles/spec.md#requirement-the-add-flow-lists-the-apps-this-server-runs-for-the-user-req-disc-001
		 */
		async loadDiscoveredApps() {
			try {
				const response = await api.discoverApps()
				this.discoveredApps = Array.isArray(response?.data?.apps)
					? response.data.apps
					: []
			} catch (error) {
				this.discoveredApps = []
				logger.warn('[Views] Could not discover the server apps:', error)
			}
		},

		/**
		 * Place a discovered app as a tile through the normal tile path.
		 *
		 * @param {{appId: string, name: string, href: string, icon: string}} app The discovered app.
		 * @spec openspec/changes/archive/2026-11-19-launcher-discover-server-services/specs/tiles/spec.md#requirement-one-click-turns-a-discovered-app-into-a-tile-req-disc-002
		 */
		/**
		 * Place a discovered app as its own app tile.
		 *
		 * @param {{appId: string}} app The discovered app.
		 * @return {Promise<void>}
		 * @spec openspec/changes/app-tile-widget/specs/app-tile-widget/spec.md#requirement-the-add-flow-offers-every-app-as-its-own-tile-req-apptile-001
		 */
		async addDiscoveredApp(app) {
			try {
				await this.addWidgetToDashboard(
					appTileFromDiscoveredApp(app),
					this.takeSpot(),
				)
			} catch (error) {
				logger.error('[Views] Failed to place a discovered app:', error)
			}
		},

		/**
		 * Read the app catalogue entries the user's groups may see, for the
		 * picker's "From the app catalogue" section. A failure leaves the
		 * section out; the rest of the picker works as before.
		 *
		 * @spec openspec/changes/archive/2026-11-19-launcher-app-catalogue/specs/app-catalogue/spec.md#requirement-users-add-catalogue-apps-as-tiles-from-the-add-flow-req-acat-002
		 */
		async loadCatalogueApps() {
			try {
				const response = await api.catalogueApps()
				this.catalogueApps = Array.isArray(response?.data?.apps)
					? response.data.apps
					: []
			} catch (error) {
				this.catalogueApps = []
				logger.warn('[Views] Could not load the app catalogue:', error)
			}
		},

		/**
		 * Place a catalogue entry as an ordinary tile through the normal tile path.
		 *
		 * @param {object} app The catalogue entry.
		 * @spec openspec/changes/archive/2026-11-19-launcher-app-catalogue/specs/app-catalogue/spec.md#requirement-users-add-catalogue-apps-as-tiles-from-the-add-flow-req-acat-002
		 * @spec openspec/specs/app-tile-widget/spec.md#requirement-the-tile-form-starts-with-app-or-link-req-apptile-004
		 */
		async addCatalogueApp(app) {
			try {
				// REQ-WDG-042: an app tile from the picker is one cell.
				await this.addTileToDashboard(
					tileFromCatalogueApp(app),
					this.takeSpot({ w: 1, h: 1 }),
				)
			} catch (error) {
				logger.error('[Views] Failed to place a catalogue app:', error)
			}
		},

		/**
		 * Open the App or link tile form for a new tile, with the catalogue,
		 * the found apps and services and the office pack loaded for its
		 * "Choose the app" list; a list that fails to load stays empty. It
		 * replaces the former Add tiles dialog.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-27-app-link-tile-widget/specs/app-tile-widget/spec.md#requirement-the-tile-form-starts-with-app-or-link-req-apptile-004
		 */
		async openAddTilesModal() {
			await this.openTileEditor(null)
			if (!this.isTileEditorOpen) {
				return
			}
			await Promise.all([
				this.loadDiscoveredApps(),
				this.loadFoundServices(),
				this.loadCatalogueApps(),
				this.loadOfficeTiles(),
			])
		},

		/**
		 * Read the services an administrator allowed for discovery that
		 * answered, for the Add tiles "Found on this server" section. A
		 * failure leaves them out.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-27-add-tiles-dialog/specs/tiles/spec.md#requirement-tiles-for-services-found-on-the-server-req-tile-044
		 */
		async loadFoundServices() {
			try {
				const response = await api.foundServices()
				this.foundServices = Array.isArray(response?.data?.services)
					? response.data.services
					: []
			} catch (error) {
				this.foundServices = []
				logger.warn('[Views] Could not read the found services:', error)
			}
		},

		/**
		 * Read the office tile pack for the Add tiles Office section.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-27-add-tiles-dialog/specs/tiles/spec.md#requirement-the-add-tiles-dialog-req-tile-043
		 */
		async loadOfficeTiles() {
			try {
				const response = await api.officeTilePack()
				this.officeTiles = Array.isArray(response?.data?.tiles)
					? response.data.tiles
					: []
			} catch (error) {
				this.officeTiles = []
				logger.warn('[Views] Could not load the office tiles:', error)
			}
		},

		/**
		 * Load the lists of the App or link tile's "Choose the app" when its
		 * form opens inside Add widget; a list that fails stays empty.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-27-add-widget-dialog-with-miniatures/specs/widgets/spec.md#requirement-the-widget-picker-as-lpwidgetkiezen-draws-it-req-wdg-040
		 */
		async loadTileFormLists() {
			await Promise.all([
				this.loadDiscoveredApps(),
				this.loadFoundServices(),
				this.loadCatalogueApps(),
				this.loadOfficeTiles(),
			])
		},

		/**
		 * A link tile saved from the form inside Add widget: place it, then
		 * close Add widget.
		 *
		 * @param {object} tileData The form's result.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-27-add-widget-dialog-with-miniatures/specs/widgets/spec.md#requirement-the-widget-picker-as-lpwidgetkiezen-draws-it-req-wdg-040
		 */
		async saveTileFromPicker(tileData) {
			this.editingTile = null
			this.editingGroupTile = null
			await this.saveTile(tileData)
			this.closeWidgetModal()
		},

		/**
		 * The apps ticked in the form inside Add widget: place a tile each,
		 * then close Add widget.
		 *
		 * @param {{choices: Array<object>, appearance: object}} result The ticked apps and the appearance.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-27-add-widget-dialog-with-miniatures/specs/widgets/spec.md#requirement-the-widget-picker-as-lpwidgetkiezen-draws-it-req-wdg-040
		 */
		async addAppsFromPicker(result) {
			if (await this.addAppsFromForm(result)) {
				this.closeWidgetModal()
			}
		},

		/**
		 * Place the tiles chosen in the tile form, one after the other so each
		 * lands below the last: an app as an App or link tile in app mode, the
		 * rest as link tiles, all with the form's appearance.
		 *
		 * @param {Array<{kind: string, tile: object}>} choices The chosen tiles.
		 * @param {object} [appearance] Tile colour, text colour, count, pin.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-27-app-link-tile-widget/specs/app-tile-widget/spec.md#requirement-the-tile-form-starts-with-app-or-link-req-apptile-004
		 */
		async addChosenTiles(choices, appearance = {}) {
			for (const choice of choices) {
				if (choice.kind === 'app') {
					await this.addWidgetToDashboard(
						appTileFromDiscoveredApp(choice.tile, appearance),
					)
				} else {
					await this.createTile(choice.tile, linkTileContent(appearance))
				}
			}
		},

		/**
		 * The tile form's "An app" result: one tile per ticked app, then close
		 * the form. A failure says so and keeps the form open.
		 *
		 * @param {{choices: Array<object>, appearance: object}} result The ticked apps and the appearance.
		 * @return {Promise<boolean>} Whether every tile was placed.
		 * @spec openspec/changes/archive/2026-11-27-app-link-tile-widget/specs/app-tile-widget/spec.md#requirement-the-tile-form-starts-with-app-or-link-req-apptile-004
		 */
		async addAppsFromForm({ choices = [], appearance = {} } = {}) {
			try {
				await this.addChosenTiles(choices, appearance)
				this.closeTileEditor()
				return true
			} catch (error) {
				logger.error('[Views] Failed to add the chosen apps:', error)
				showError(t('launchpad', 'The tiles could not be added.'))
				return false
			}
		},

		/**
		 * A bookmarks file chosen in Add tiles: open the bookmark import on it.
		 *
		 * @param {File} file The bookmarks file.
		 * @spec openspec/changes/archive/2026-11-27-add-tiles-dialog/specs/tiles/spec.md#requirement-the-add-tiles-dialog-req-tile-043
		 */
		onAddTilesImportBookmarks(file) {
			this.closeTileEditor()
			this.isWidgetModalOpen = false
			this.bookmarkInitialFile = file
			this.isBookmarkImportOpen = true
		},

		/**
		 * Send a request for a missing app; the picker shows the outcome.
		 *
		 * @param {{appName: string, purpose: string}} request The request.
		 * @return {Promise} The API call.
		 * @spec openspec/changes/archive/2026-11-19-launcher-app-catalogue/specs/app-catalogue/spec.md#requirement-users-can-ask-for-a-missing-app-req-acat-003
		 */
		requestCatalogueApp(request) {
			return api.requestCatalogueApp(request)
		},

		/** @spec openspec/specs/dashboards/spec.md */
		closeWidgetModal() {
			this.isWidgetModalOpen = false
		},

		/**
		 * The picker was dismissed (Escape, its close button or the backdrop):
		 * close it and make sure focus does not fall to the page.
		 *
		 * @return {void}
		 * @spec openspec/specs/widgets/spec.md#requirement-modal-close-discipline-req-wdg-013
		 */
		onWidgetPickerClose() {
			this.pendingSpot = null
			this.addTarget = null
			this.closeWidgetModal()
			nextTick(() => restoreLostFocus(this.widgetDialogOpener))
		},

		/**
		 * A Launchpad widget type was picked: close the picker and open the
		 * custom widget form on that type, its type select still changeable.
		 *
		 * @param {string} type The registry key.
		 * @return {Promise<void>}
		 * @spec openspec/specs/widgets/spec.md#requirement-widget-picker-req-wdg-010
		 */
		async onPickCustomWidget(type) {
			this.closeWidgetModal()
			// REQ-APPTILE-004: the App or link tile opens its own form.
			if (type === 'tile') {
				await this.openAddTilesModal()
				return
			}
			this.customWidgetFromPicker = true
			await this.openCustomWidgetModal(null, type)
		},

		/**
		 * Open the registry-driven custom widget modal in create mode.
		 * Pass a `type` to deep-link to a specific sub-form (REQ-WDG-010
		 * preselected-type scenario); omit it for the type-picker flow.
		 *
		 * @param {string|null} type registry key, or null for picker flow
		 * @param {string|null} initialType registry key the form opens on; the
		 *   window never shows a type select (board LpConfigureWidget)
		 * @spec openspec/specs/widgets/spec.md#requirement-widget-picker-req-wdg-010
		 */
		async openCustomWidgetModal(type = null, initialType = null) {
			if (!(await this.enterEditMode())) {
				return
			}
			this.customWidgetPreselectedType = type
			this.customWidgetInitialType = initialType
			this.widgetDialogOpener = document.activeElement
			this.isCustomWidgetModalOpen = true
		},

		/**
		 * Open the kit's settings window for an existing registry widget
		 * (shared-page-editor-kit 2.3): its type's form under Content, the
		 * chrome under Appearance. The type stays as placed (REQ-WDG-010).
		 *
		 * @param {object} placement existing placement record with type+content
		 * @spec openspec/specs/dashboards/spec.md
		 */
		openCustomWidgetEdit(placement) {
			this.customWidgetFromPicker = false
			this.widgetDialogOpener = document.activeElement
			this.openStyleEditor(placement)
		},

		/** @spec openspec/specs/dashboards/spec.md */
		closeCustomWidgetModal() {
			// REQ-WDG-051: Cancel in the set-up form after a drop adds nothing.
			this.pendingSpot = null
			this.isCustomWidgetModalOpen = false
			this.customWidgetPreselectedType = null
			this.customWidgetInitialType = null
			this.customWidgetFromPicker = false
			nextTick(() => restoreLostFocus(this.widgetDialogOpener))
		},

		/**
		 * The set-up form was closed without saving. Its Cancel button (the
		 * kit's `cancel` event) goes back to the Add widget picker when the
		 * form came from it; the close button and Escape close everything
		 * (#3500). Nothing is added.
		 *
		 * @return {void}
		 * @spec openspec/specs/widgets/spec.md#requirement-modal-close-discipline-req-wdg-013
		 */
		onCustomWidgetCancel() {
			const backToPicker =
				this.customWidgetFromPicker && this.customWidgetCancelPressed
			this.customWidgetCancelPressed = false
			this.closeCustomWidgetModal()
			if (backToPicker) {
				// Add widget comes back with its kind, search and chosen card (#3500).
				this.pickerResume = true
				this.isWidgetModalOpen = true
			} else {
				this.addTarget = null
			}
		},

		/**
		 * REQ-CONT-010 / REQ-TABS-006: Add widget here in a container or in a
		 * tabs widget's open tab: the Add widget picker opens for that holder,
		 * "Add to: <title>", with the widget types a container can hold.
		 *
		 * @param {object} placement The container or tabs placement on the dashboard.
		 * @param {{tabKey?: string}} [target] The open tab, for a tabs widget.
		 * @return {Promise<void>}
		 * @spec openspec/specs/container-widget/spec.md#requirement-req-cont-010-add-widget-here
		 */
		async onAddChild(placement, target = {}) {
			if (!placement || placement.id === undefined || placement.id === null) {
				return
			}
			const tabKey =
				target && target.tabKey !== undefined ? target.tabKey : null
			const tab =
				tabKey === null
					? null
					: (placement.content?.tabs || []).find(
							(entry) => entry && String(entry.id) === String(tabKey),
						)
			const title = tab
				? textOf(tab.title)
				: textOf(placement.customTitle) || textOf(placement.content?.title)
			this.addTarget = {
				ownerId: placement.id,
				tabKey,
				title: String(title || '').trim(),
			}
			await this.openWidgetModal()
		},

		/**
		 * REQ-CONT-010: the set-up form saved a new widget for Add widget here:
		 * it joins the holder's placements at the inner grid's first free spot,
		 * in the draft; nothing else on the page moves.
		 *
		 * @param {{type: string, content: object, chrome?: object}} payload The form's payload.
		 * @return {Promise<void>}
		 * @spec openspec/specs/container-widget/spec.md#requirement-req-cont-010-add-widget-here
		 */
		async addChildWidget(payload) {
			const target = this.addTarget
			const store = useDashboardStore()
			const owner = store.widgetPlacements.find(
				(p) => String(p.id) === String(target.ownerId),
			)
			const chrome = this.chromePatch(payload.chrome || {}, null)
			const child = {
				type: payload.type,
				content: payload.content ?? {},
				...chrome,
			}
			const content = owner
				? addChildIn(owner.content ?? {}, { child, tabKey: target.tabKey })
				: null
			if (content !== null) {
				await store.updateWidgetPlacement(owner.id, { content })
			}
			this.addTarget = null
		},

		/**
		 * Persist the `{type, content}` payload of a new widget emitted by
		 * the add modal: into the holder for Add widget here, otherwise onto
		 * the dashboard through `addWidgetToDashboard`. Editing a placed
		 * widget goes through the settings window (`onStyleSaved`).
		 *
		 * @param {{type: string, content: object}} payload the new widget's payload from the add modal
		 * @spec openspec/specs/dashboards/spec.md
		 */
		async saveCustomWidget(payload) {
			try {
				const chrome = payload.chrome || {}
				if (this.addTarget) {
					await this.addChildWidget(payload)
				} else {
					// Create the placement, then apply the chrome (title /
					// background / icon) from the same modal as a follow-up
					// patch against the new id.
					// REQ-WDG-051: a widget set up after a drop lands where it was dropped.
					const created = await this.addWidgetToDashboard(
						{
							type: payload.type,
							content: payload.content,
						},
						this.takeSpot(
							newWidgetSize(
								payload,
								this.activeDashboard?.gridColumns,
								GRID_ROW_HEIGHT,
							),
						),
					)
					if (created?.id) {
						await this.updateWidgetPlacement(
							created.id,
							this.chromePatch(chrome, created.styleConfig),
						)
					}
				}
				this.closeCustomWidgetModal()
			} catch (error) {
				logger.error('[Views] Failed to save custom widget:', error)
			}
		},

		/**
		 * Upload transport for the shared CnAddWidgetModal's Appearance icon
		 * picker — rounds a custom icon data URL through LaunchPad's resource
		 * service so it isn't embedded inline.
		 *
		 * @param {File} file the file to upload.
		 * @return {Promise<string>} the resulting URL/data URL.
		 * @spec openspec/specs/dashboards/spec.md
		 */
		iconUploadFn(file) {
			return uploadDataUrl(file)
		},

		/**
		 * Raw-file upload transport for the shared CnAddWidgetModal's image
		 * widget sub-form. Streams the picked file to LaunchPad's resource
		 * service as multipart (no base64) on submit and returns the hosted
		 * URL in the `{ url }` shape the sub-form's uploadFn expects.
		 *
		 * @param {File} file the picked image file.
		 * @return {Promise<{url: string}>} the hosted resource URL.
		 * @spec openspec/specs/resource-uploads/spec.md
		 */
		imageFileUpload(file) {
			return uploadFile(file).then((result) => ({ url: result.url }))
		},

		/**
		 * Calendar list fetcher for the shared CnAddWidgetModal's calendar
		 * widget picker — returns the user's calendars so authors select them
		 * instead of typing principal URIs (REQ-CAL-002).
		 *
		 * @return {Promise<Array<{key: string, name: string, color: string}>>}
		 * @spec openspec/specs/calendar-widget/spec.md
		 */
		async fetchCalendars() {
			const res = await api.getCalendarWidgetCalendars()
			return res?.data?.calendars || []
		},

		/**
		 * Build the chrome patch (title / background / icon) from the unified
		 * add/edit modal payload, preserving any existing styleConfig keys and
		 * folding the background colour into styleConfig.backgroundColor — the
		 * same shape the legacy style editor persisted (see onStyleSaved).
		 *
		 * @param {{showTitle?: boolean, customTitle?: string, customIcon?: string, backgroundColor?: string}} chrome the modal chrome payload
		 * @param {object} [existingStyleConfig] the placement's current styleConfig, if any
		 * @return {object} the placement patch
		 * @spec openspec/specs/dashboards/spec.md
		 */
		chromePatch(chrome, existingStyleConfig) {
			return {
				showTitle: chrome.showTitle,
				customTitle: chrome.customTitle,
				customIcon: chrome.customIcon,
				styleConfig: {
					...(existingStyleConfig || {}),
					backgroundColor: chrome.backgroundColor || '',
				},
			}
		},

		/** @spec openspec/specs/dashboards/spec.md */
		openConfigModal() {
			this.configModalMode = 'edit'
			this.configModalInitialTab = 'general'
			this.isConfigModalOpen = true
		},

		/**
		 * Show one version of the active dashboard read-only (REQ-VERSUI-006):
		 * edit mode and the settings close, the address carries `?version=`.
		 * The server answers 403 for whoever may not see versions; the page
		 * then stays on the current version.
		 *
		 * @param {number} versionNumber The version.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-a-person-can-view-an-older-version-on-the-page-req-versui-006
		 */
		async viewVersion(versionNumber) {
			const uuid = this.activeDashboard?.uuid
			if (!uuid || !versionNumber) {
				return
			}
			if (this.isEditMode) {
				if (!(await this.confirmLeaveDraft())) {
					return
				}
				this.leaveEditMode()
				await this.presence.stop()
			}
			this.closeConfigModal()
			const loaded = await this.loadVersionForView(uuid, versionNumber)
			if (loaded === null || this.activeDashboard?.uuid !== uuid) {
				return
			}
			this.viewedVersion = { dashboardUuid: uuid, ...loaded }
			this.writeVersionToAddress(versionNumber)
		},

		/**
		 * Read a version, its snapshot's widgets and the newest number; a
		 * refusal (403 for a plain reader, 404 for a pruned number) says so.
		 *
		 * @param {string} uuid The dashboard.
		 * @param {number} versionNumber The version.
		 * @return {Promise<{version: object, placements: Array<object>, newest: number}|null>}
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-a-person-can-view-an-older-version-on-the-page-req-versui-006
		 */
		async loadVersionForView(uuid, versionNumber) {
			try {
				const [{ data }, list] = await Promise.all([
					api.fetchVersion(uuid, versionNumber),
					api.listVersions(uuid),
				])
				const snapshot =
					typeof data?.snapshot === 'string'
						? JSON.parse(data.snapshot)
						: data?.snapshot
				const numbers = (list?.data?.versions ?? []).map(
					(row) => Number(row.versionNumber) || 0,
				)
				if (!data?.version) {
					return null
				}
				return {
					version: data.version,
					placements: Array.isArray(snapshot?.placements)
						? snapshot.placements
						: [],

					newest: Math.max(versionNumber, ...numbers),
				}
			} catch (error) {
				logger.warn('The version could not be opened:', error)
				showError(t('launchpad', 'This version could not be opened.'))
				return null
			}
		},

		/**
		 * Back to the current version: nothing is written.
		 *
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-a-person-can-view-an-older-version-on-the-page-req-versui-006
		 */
		backToCurrentVersion() {
			this.viewedVersion = null
			this.restorePrompt = false
			this.writeVersionToAddress(null)
		},

		/**
		 * Restore the shown version as a draft, then show the current version.
		 *
		 * @param {{keptAs?: (number|null)}} [answer] The dialog's answer: the version the current layout stays as.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-a-person-can-view-an-older-version-on-the-page-req-versui-006
		 */
		async restoreViewedVersion({ keptAs = null } = {}) {
			const viewed = this.viewedVersion
			this.restorePrompt = false
			if (viewed === null || this.restoringViewed) {
				return
			}
			this.restoringViewed = true
			try {
				await api.restoreVersion(
					viewed.dashboardUuid,
					viewed.version.versionNumber,
				)
			} catch (error) {
				logger.warn('The version could not be restored:', error)
				showError(t('launchpad', 'The version could not be restored.'))
				return
			} finally {
				this.restoringViewed = false
			}
			this.backToCurrentVersion()
			showRestored(viewed.version.versionNumber, keptAs, (previous) =>
				this.undoRestore(viewed.dashboardUuid, previous),
			)
			await this.onVersionRestored()
		},

		/**
		 * Undo in the message after a restore: restore the version holding the
		 * layout from before it, then read the dashboard again.
		 *
		 * @param {string} uuid The dashboard.
		 * @param {number} previous The version the earlier layout was kept as.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-restoring-asks-first-and-can-be-undone-req-versui-003
		 */
		async undoRestore(uuid, previous) {
			try {
				await api.restoreVersion(uuid, previous)
			} catch (error) {
				logger.warn('The restore could not be undone:', error)
				showError(t('launchpad', 'The version could not be restored.'))
				return
			}
			await this.onVersionRestored()
		},

		/**
		 * Put `?version=` in the address, or take it out, without a new history entry.
		 *
		 * @param {number|null} versionNumber The version, or null.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-a-person-can-view-an-older-version-on-the-page-req-versui-006
		 */
		writeVersionToAddress(versionNumber) {
			const url = new URL(window.location.href)
			if (versionNumber === null) {
				url.searchParams.delete('version')
			} else {
				url.searchParams.set('version', String(versionNumber))
			}
			window.history.replaceState(
				window.history.state,
				'',
				url.pathname + url.search + url.hash,
			)
		},

		/**
		 * The draft bar's Schedule and Change schedule: the dashboard settings
		 * on the Publication tab.
		 *
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-draft-bar-says-what-colleagues-see-req-pub-007
		 */
		openPublicationTab() {
			this.configModalMode = 'edit'
			this.configModalInitialTab = 'publication'
			this.isConfigModalOpen = true
		},

		/**
		 * The draft bar's Publish now: the draft becomes the published version.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-draft-bar-says-what-colleagues-see-req-pub-007
		 */
		async onDraftPublish() {
			const uuid = this.activeDashboard?.uuid
			if (!uuid || this.publishingDraft) {
				return
			}
			this.publishingDraft = true
			try {
				await useDashboardStore().publishDashboard(uuid)
			} finally {
				this.publishingDraft = false
			}
		},

		/**
		 * Top-bar share action (dashboard-sharing spec). Opens the config
		 * drawer for the active dashboard pre-selected to the Sharing tab.
		 *
		 * @return {void}
		 * @spec openspec/specs/dashboard-sharing/spec.md
		 */
		openShareDrawer() {
			this.configModalMode = 'edit'
			this.configModalInitialTab = 'sharing'
			this.isConfigModalOpen = true
		},

		/**
		 * More's "Copy link to this dashboard": the open dashboard's own
		 * address (its slug path, else `/dashboards/:id`) on the clipboard.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/runtime-shell/spec.md#requirement-req-shell-013-one-more-menu-the-same-on-every-page
		 */
		async copyDashboardLink() {
			const dash = this.activeDashboard
			if (!dash) {
				return
			}
			let path = ''
			try {
				const res = dash.uuid ? await api.getDashboardPath(dash.uuid) : null
				path = res?.data?.path ?? ''
			} catch (error) {
				logger.warn('[Views] no path for the dashboard link:', error)
			}
			const url =
				window.location.origin
				+ this.buildDeepLinkUrl(path || `/dashboards/${dash.id}`)
			try {
				await navigator.clipboard.writeText(url)
				showSuccess(t('launchpad', 'Link copied'))
			} catch (error) {
				logger.warn('[Views] could not copy the dashboard link:', error)
				showError(t('launchpad', 'The link could not be copied.'))
			}
		},

		/** @spec openspec/specs/dashboards/spec.md */
		openCreateDashboardModal() {
			this.configModalMode = 'create'
			this.isConfigModalOpen = true
		},

		/** @spec openspec/specs/dashboards/spec.md */
		closeConfigModal() {
			this.isConfigModalOpen = false
			this.configSaveError = ''
		},

		/**
		 * Place a widget on the active dashboard.
		 *
		 * @param {string} widgetId Registry key or Nextcloud widget id to add.
		 * @spec openspec/specs/dashboards/spec.md
		 */
		async addWidget(widgetId) {
			await this.addWidgetToDashboard(widgetId, this.takeSpot())
		},

		/**
		 * The dashboard grid's element, for the drop outline's cells.
		 *
		 * @return {HTMLElement|null}
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
		 */
		dashboardGridElement() {
			const root = this.$refs.dashboardGrid?.$el
			return root?.querySelector?.('.grid-stack') ?? root ?? null
		},

		/**
		 * A card is dragged out of Add widget: show the outline and, a frame
		 * later (so the browser keeps the drag), collapse the window to its tray.
		 *
		 * @param {{card: object, title: string, size: {w: number, h: number}}} drag The card.
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
		 */
		onPickerDragCard(drag) {
			this.widgetDrag = { ...drag, keyboard: false, start: null }
			setTimeout(() => {
				if (this.widgetDrag !== null) {
					this.pickerTray = true
				}
			}, 0)
		},

		/**
		 * The drag ended (after a drop, or cancelled by Escape or a drop
		 * outside): the window comes back.
		 *
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
		 */
		onPickerDragEnd() {
			setTimeout(() => {
				if (this.widgetDrag?.keyboard !== true) {
					this.widgetDrag = null
					this.pickerTray = false
				}
			}, 0)
		},

		/**
		 * Add at… > Choose column and row: the outline appears at the first
		 * free spot and follows the arrow keys; the window steps aside.
		 *
		 * @param {{card: object, title: string, size: object, start: object}} drag The card and where the outline starts.
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-add-at-places-a-widget-without-a-mouse-req-wdg-052
		 */
		onPickerChooseSpot(drag) {
			this.widgetDrag = { ...drag, keyboard: true }
			this.pickerTray = true
		},

		/**
		 * Dropped (or Enter in keyboard mode) on the outlined cells: the
		 * window comes back and the card is placed there, into the draft.
		 *
		 * @param {{x: number, y: number, w: number, h: number, makeRoom: boolean}} spot Where it goes.
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
		 */
		onDropOutlineDrop(spot) {
			const card = this.widgetDrag?.card ?? null
			this.widgetDrag = null
			this.pickerTray = false
			if (card !== null) {
				// REQ-WDG-051: after a drop the window is back, ready for the next card.
				this.$refs.widgetPicker?.placeAt(card, spot, true)
			}
		},

		/**
		 * Escape, a drop outside the grid or Open window: nothing is added
		 * and the window comes back.
		 *
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
		 */
		onDropOutlineCancel() {
			const wasDragging = this.widgetDrag !== null
			this.widgetDrag = null
			this.pickerTray = false
			// The shared picker brings its window back from the tray.
			if (wasDragging) {
				this.$refs.widgetPicker?.endDrag?.()
			}
		},

		/**
		 * The spot a drop or an Add at… choice set for the next widget, once:
		 * it is cleared as it is taken. A size given (a set-up form's) wins
		 * over the spot's default size; the corner stays where it was dropped.
		 *
		 * @param {{w: number, h: number}|null} [size] The widget's own size.
		 * @return {object|null} The position for the store, or the size alone, or null.
		 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
		 */
		takeSpot(size = null) {
			const spot = this.pendingSpot
			this.pendingSpot = null
			if (!spot) {
				return size
			}
			return { ...spot, ...(size ? { w: size.w, h: size.h } : {}) }
		},

		/**
		 * REQ-WDG-050: Duplicate in a widget's edit menu places a copy below
		 * the other widgets, in the draft.
		 *
		 * @param {number|string} placementId The widget to copy.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/widgets/spec.md#requirement-the-widget-action-menu-follows-the-mode-req-wdg-050
		 */
		async duplicateWidget(placementId) {
			await useDashboardStore().duplicatePlacement(placementId)
		},

		/**
		 * REQ-WDG-050: the embed link of a widget inside a well or tabs widget;
		 * '' for someone who may not create embed tokens, or a child that
		 * cannot be named yet (its holder or its key is not stored).
		 *
		 * @param {object|null} owner The widget on the dashboard that holds the child.
		 * @param {object|null} child The child.
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/widgets/spec.md#requirement-the-widget-action-menu-follows-the-mode-req-wdg-050
		 */
		childEmbedHref(owner, child) {
			if (this.isAdmin !== true || !this.activeDashboard?.id) {
				return ''
			}
			const subject = childSubjectId(owner?.id, child)
			return subject === ''
				? ''
				: embedAdminHref(this.activeDashboard, { id: subject })
		},

		/**
		 * Remove in a child's edit menu asks first (board LpRemoveWidget),
		 * then takes the child out of the widget that holds it.
		 *
		 * @param {number|string} ownerId The widget that holds the child.
		 * @param {string} key The child's key.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/widgets/spec.md#requirement-the-widget-action-menu-follows-the-mode-req-wdg-050
		 */
		async removeChild(ownerId, key) {
			const owner = useDashboardStore().widgetPlacements.find(
				(p) => String(p.id) === String(ownerId),
			)
			const child = owner ? findChildIn(owner.content, key) : null
			if (child === null) {
				return
			}
			const name =
				childTitle(child)
				|| resolveWidgetTitle(
					{ widgetId: child.type, content: child.content },
					this.availableWidgets,
				)
			if (await this.askRemoval({ kind: 'widget', name })) {
				await this.changeChild(ownerId, key, removeChildIn)
			}
		},

		/**
		 * REQ-WDG-050: Duplicate or Remove in a child's edit menu changes the
		 * content of the widget on the dashboard that holds it, in the draft.
		 *
		 * @param {number|string} ownerId The widget that holds the child.
		 * @param {string} key The child's key.
		 * @param {function(object, string): (object|null)} change Makes the new content.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/widgets/spec.md#requirement-the-widget-action-menu-follows-the-mode-req-wdg-050
		 */
		/**
		 * REQ-CONT-005: a child moved or resized inside a well's or tab's own
		 * grid changes the edit draft; only its grid fields are taken over.
		 *
		 * @param {object} placement The widget on the dashboard that holds the children.
		 * @param {object} reported The content its renderer reported.
		 * @return {Promise<void>}
		 * @spec openspec/specs/container-widget/spec.md
		 */
		async onChildLayout(placement, reported) {
			if (
				!this.isEditMode
				|| !placement
				|| placement.id === undefined
				|| placement.id === null
			) {
				return
			}
			const store = useDashboardStore()
			const owner = store.widgetPlacements.find(
				(p) => String(p.id) === String(placement.id),
			)
			const content = owner
				? withChildGeometry(owner.content ?? {}, reported)
				: null
			if (content === null) {
				return
			}
			await store.updateWidgetPlacement(owner.id, { content })
		},

		/**
		 * Apply a change to one child of a well or tabs widget and save the holder.
		 *
		 * @param {number|string} ownerId The widget on the dashboard that holds the child.
		 * @param {string} key The child's key.
		 * @param {function(object, string): (object|null)} change Takes the holder's content and the key, returns the new content or null.
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboards/spec.md
		 */
		async changeChild(ownerId, key, change) {
			const store = useDashboardStore()
			const owner = store.widgetPlacements.find(
				(p) => String(p.id) === String(ownerId),
			)
			const content = owner ? change(owner.content ?? {}, key) : null
			if (content === null) {
				return
			}
			await store.updateWidgetPlacement(owner.id, { content })
		},

		/**
		 * REQ-WDG-050: Configure in the edit menu of a widget inside a well or
		 * tabs widget opens the widget form with the child's content and look.
		 *
		 * @param {number|string} ownerId The widget on the dashboard that holds the child.
		 * @param {string} key The child's key.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/widgets/spec.md#requirement-the-widget-action-menu-follows-the-mode-req-wdg-050
		 */
		configureChild(ownerId, key) {
			const owner = useDashboardStore().widgetPlacements.find(
				(p) => String(p.id) === String(ownerId),
			)
			const child = owner ? findChildIn(owner.content, key) : null
			const type = this.resolveWidgetType({ widgetId: child?.type })
			if (type === null) {
				return
			}
			this.openCustomWidgetEdit({
				...child,
				id: undefined,
				widgetId: type,
				type,
				childOf: { ownerId: owner.id, key },
			})
		},

		/**
		 * REQ-WDG-050 / REQ-EDIT-003: Create embed token leaves the dashboard
		 * for the admin page, so with unsaved changes it asks "Save changes?"
		 * first; Keep editing stays, Save or Don't save go on.
		 *
		 * @param {string} href The embed token form of the admin page.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/widgets/spec.md#requirement-the-widget-action-menu-follows-the-mode-req-wdg-050
		 */
		async openEmbedAfterDraft(href) {
			if (
				typeof href !== 'string'
				|| href === ''
				|| !(await this.confirmLeaveDraft())
			) {
				return
			}
			window.location.assign(href)
		},

		/**
		 * Whether the user may remove a placement: not the title widget,
		 * which no one removes (REQ-TTL-003), and not a compulsory widget on a
		 * dashboard the user holds with less than full permission.
		 *
		 * @param {object|null} placement The placement.
		 * @return {boolean} True when it may be removed.
		 * @spec openspec/specs/permissions/spec.md
		 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-title-widget-cannot-be-removed-duplicated-or-hidden-req-ttl-003
		 */
		isRemovablePlacement(placement) {
			return (
				!isTitlePlacement(placement)
				&& !(
					Number(placement?.isCompulsory) === 1
					&& this.permissionLevel !== 'full'
				)
			)
		},

		/**
		 * Remove a placement from the active dashboard, after asking (board
		 * LpRemoveWidget).
		 *
		 * @param {number|string} placementId Id of the placement to remove.
		 * @return {Promise<boolean|undefined>} True when it was removed.
		 * @spec openspec/specs/dashboards/spec.md
		 */
		async removeWidget(placementId) {
			// A compulsory widget cannot be removed from a copy made from an
			// admin template unless the template allows everything; the
			// server answers 403 and the store does not even ask it. Say so
			// instead of doing nothing (#780, REQ-TMPL-023).
			const placement = (this.widgetPlacements || []).find(
				(p) => p.id === placementId,
			)
			if (!this.isRemovablePlacement(placement)) {
				showError(
					t(
						'launchpad',
						'"{title}" is part of the start page your administrator set for your group and cannot be removed.',
						{
							title:
								placement?.customTitle || placement?.widgetId || '',
						},
					),
				)
				return
			}
			if (!(await this.askRemoval(this.removalSubject(placement)))) {
				return false
			}
			await this.removeWidgetFromDashboard(placementId)
			return true
		},

		/**
		 * Open the per-widget style editor for a placement.
		 *
		 * @param {object} placement Placement whose chrome/styling to edit.
		 * @spec openspec/specs/dashboards/spec.md
		 */
		openStyleEditor(placement) {
			this.editingPlacement = placement
			// Hand the modal a deep clone — it mutates `widget` in place on Save;
			// the live store placement only changes once the patch persists.
			this.styleEditorWidget = JSON.parse(JSON.stringify(placement))
			this.isStyleEditorOpen = true
		},

		/**
		 * Open the title's Configure title window under the title widget
		 * (board LpTitleWidget), standing by the title's and the grid's boxes.
		 *
		 * @param {object} placement The title placement.
		 * @return {void}
		 * @spec openspec/specs/dashboard-title-widget/spec.md#requirement-the-subline-is-a-choice-per-dashboard-req-ttl-005
		 */
		openTitleWindow(placement) {
			this.widgetDialogOpener = document.activeElement
			const card = document.querySelector(
				`.launchpad-grid-item[data-placement-id="${CSS.escape(String(placement.id))}"]`,
			)
			const box = (element) => {
				const rect = element?.getBoundingClientRect?.()
				return rect
					? {
							top: rect.top,
							bottom: rect.bottom,
							left: rect.left,
							right: rect.right,
						}
					: null
			}
			this.titleWindow = {
				placement: JSON.parse(JSON.stringify(placement)),
				anchor: box(card),
				grid: box(card?.closest('.grid-stack')),
			}
		},

		/**
		 * Close the Configure title window without a change.
		 *
		 * @return {void}
		 * @spec openspec/specs/dashboard-title-widget/spec.md#requirement-the-subline-is-a-choice-per-dashboard-req-ttl-005
		 */
		closeTitleWindow() {
			this.titleWindow = null
			nextTick(() => restoreLostFocus(this.widgetDialogOpener))
		},

		/**
		 * Apply the Configure title window: the title's content, in the draft,
		 * keeping every key the window does not show.
		 *
		 * @param {object} content The content the window chose.
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboard-title-widget/spec.md#requirement-the-subline-is-a-choice-per-dashboard-req-ttl-005
		 */
		async applyTitleWindow(content) {
			const placement = this.titleWindow?.placement
			if (!placement?.id) {
				return
			}
			try {
				await this.updateWidgetPlacement(placement.id, {
					content: { ...(placement.content || {}), ...content },
				})
			} catch (error) {
				logger.error('[Views] Failed to save the title settings:', error)
				return
			}
			this.closeTitleWindow()
		},

		/** @spec openspec/specs/dashboards/spec.md */
		closeStyleEditor() {
			this.isStyleEditorOpen = false
			this.editingPlacement = null
			this.styleEditorWidget = null
			nextTick(() => restoreLostFocus(this.widgetDialogOpener))
		},

		/**
		 * Bridge CnWidgetSettingsModal's mutate-in-place `@save(widget)` to
		 * launchpad's immutable store path: derive the patch from the
		 * (mutated) clone and persist it, in the draft. A registry widget
		 * (it carries `type`) also writes its content; a widget held by a
		 * container or tabs widget (REQ-WDG-050, `childOf`) goes back into
		 * the holder's content.
		 *
		 * @param {object} widget The clone the modal mutated on Save.
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboards/spec.md
		 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/widgets/spec.md#requirement-the-widget-action-menu-follows-the-mode-req-wdg-050
		 */
		async onStyleSaved(widget) {
			const placement = this.editingPlacement
			if (!placement || !widget) {
				return
			}
			const patch = {
				showTitle: widget.showTitle,
				customTitle: widget.customTitle,
				customIcon: widget.customIcon,
				styleConfig: widget.styleConfig,
			}
			if (placement.type) {
				patch.content = widget.content
			}
			Object.keys(patch).forEach(
				(key) => patch[key] === undefined && delete patch[key],
			)
			try {
				if (placement.childOf) {
					await this.changeChild(
						placement.childOf.ownerId,
						placement.childOf.key,
						(content, key) => patchChildIn(content, { key, patch }),
					)
				} else if (placement.id) {
					await this.updateWidgetPlacement(placement.id, patch)
				} else {
					return
				}
			} catch (error) {
				logger.error('[Views] Failed to save widget settings:', error)
				return
			}
			this.closeStyleEditor()
		},

		/** @spec openspec/specs/dashboards/spec.md */
		async deleteWidget() {
			if (
				this.editingPlacement?.id
				&& (await this.removeWidget(this.editingPlacement.id))
			) {
				this.closeStyleEditor()
			}
		},

		/**
		 * Open the launcher-tile editor, entering edit mode if needed.
		 *
		 * @param {object|null} [tile] Existing tile to edit; null opens the
		 *   editor for a brand-new tile.
		 * @spec openspec/specs/dashboards/spec.md
		 */
		async openTileEditor(tile = null) {
			if (!(await this.enterEditMode())) {
				return
			}
			this.editingTile = tile
			this.isTileEditorOpen = true
		},

		/**
		 * Open the tile editor pre-filled from an existing tile placement.
		 *
		 * @param {object} placement Tile placement whose `content` blob seeds
		 *   the editor form.
		 * @spec openspec/specs/dashboards/spec.md
		 * @spec openspec/specs/service-health-ping/spec.md
		 */
		openTileEditorForEdit(placement) {
			const content = placement.content || {}
			const fields = linkTileFields(placement)
			const tileData = {
				id: placement.id,
				// REQ-TILE-PLACEMENT: from content for a tile that keeps them there.
				...fields,
				internalUrl: content.internalUrl || '',
				// service-health-ping: config lives in the placement's
				// `content` JSON blob, no schema change (REQ-HPING-001).
				healthPingEnabled: content.healthPingEnabled === true,
				healthUrl: content.healthUrl || '',
				expectedStatus: content.expectedStatus || 200,
				pingInterval: content.pingInterval || 60,
				// Launcher-tile-open-behaviour D1: '' follows the dashboard.
				linkTarget: content.linkTarget || '',
				// icon-only-app-tiles REQ-ICT-004: the theme colour token.
				colourToken: content.colourToken || '',
				// app-link-tile-widget REQ-APPTILE-005: the text colour and what is on the tile.
				mode: 'link',
				textColour: content.textColour || '',
				iconOnly: content.iconOnly === true,
				pinned: content.pinned === true,
				// launcher-tile-launch-types: remote-desktop and sso settings.
				...(isLaunchType(fields.linkType) ? launchFields(content) : {}),
			}
			this.openTileEditor(tileData)
		},

		/** @spec openspec/specs/dashboards/spec.md */
		closeTileEditor() {
			this.isTileEditorOpen = false
			this.editingTile = null
			this.editingGroupTile = null
		},

		/**
		 * Open the tile form for a tile inside a group, or remove that tile.
		 *
		 * @param {{containerId: number, index: number, remove?: boolean}} target
		 *   The group placement and the tile's position in its children.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-25-tile-form-board-sync/specs/tiles/spec.md#requirement-a-tiles-group-and-the-groups-order-req-tile-041
		 */
		async openGroupTileEditor(target) {
			const container = (this.widgetPlacements || []).find(
				(placement) => placement.id === target?.containerId,
			)
			const child = container?.content?.placements?.[target.index]
			if (!isGroupTileChild(child)) {
				return
			}
			if (target.remove === true) {
				if (
					await this.askRemoval({ kind: 'tile', name: childTitle(child) })
				) {
					await this.writeGroupContent(
						container,
						withGroupTileRemoved(container.content, target.index),
					)
				}
				return
			}
			if (!(await this.enterEditMode())) {
				return
			}
			this.editingGroupTile = {
				containerId: container.id,
				index: target.index,
			}
			this.editingTile = groupChildToTile(child)
			this.isTileEditorOpen = true
		},

		/**
		 * Save the tile form's result into the group it came from, with the
		 * group's sort order.
		 *
		 * @param {object} tileData The tile form's result.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-25-tile-form-board-sync/specs/tiles/spec.md#requirement-a-tiles-group-and-the-groups-order-req-tile-041
		 */
		async saveGroupTile(tileData) {
			const container = this.editingGroup
			const content = container
				? withGroupTileSaved(
						container.content,
						this.editingGroupTile.index,
						tileData,
					)
				: null
			if (await this.writeGroupContent(container, content)) {
				this.closeTileEditor()
			}
		},

		/**
		 * Write a group's new content, telling the author when it failed.
		 *
		 * @param {object|null} container The group placement.
		 * @param {object|null} content Its new content; null when the tile is gone.
		 * @return {Promise<boolean>} whether the content was written.
		 * @spec openspec/changes/archive/2026-11-25-tile-form-board-sync/specs/tiles/spec.md#requirement-a-tiles-group-and-the-groups-order-req-tile-041
		 */
		async writeGroupContent(container, content) {
			if (!container || content === null) {
				showError(
					t(
						'launchpad',
						'This tile is no longer in its group. Reload the dashboard and try again.',
					),
				)
				return false
			}
			try {
				await this.updateWidgetPlacement(container.id, { content })
				return true
			} catch (error) {
				logger.error('[Views] Failed to save the group:', error)
				showError(t('launchpad', 'The group could not be saved.'))
				return false
			}
		},

		/**
		 * Create or update a launcher tile from the editor's form state.
		 *
		 * @param {object} tileData Assembled tile fields (title, icon, link
		 *   target, colours, health-ping config, …).
		 * @spec openspec/specs/dashboards/spec.md
		 * @spec openspec/specs/service-health-ping/spec.md
		 */
		async saveTile(tileData) {
			if (tileData.mode === 'app' && this.editingTile?.id) {
				await this.saveAppTile(tileData)
				return
			}
			if (this.editingGroupTile) {
				await this.saveGroupTile(tileData)
				return
			}
			// service-health-ping: config lives in the placement's `content`
			// JSON blob, no schema change (REQ-HPING-001).
			const healthPingContent = {
				healthPingEnabled: tileData.healthPingEnabled === true,
				healthUrl: tileData.healthUrl || '',
				expectedStatus: tileData.expectedStatus || 200,
				pingInterval: tileData.pingInterval || 60,
				// launcher-tile-internal-address REQ-TIA-002: validated by the server.
				internalUrl: tileData.internalUrl || '',
			}
			// Launcher-tile-open-behaviour D1: the link target rides in the
			// same content blob; absent means "follow the dashboard".
			if (tileData.linkTarget) {
				healthPingContent.linkTarget = tileData.linkTarget
			}
			// icon-only-app-tiles REQ-ICT-004: the theme colour rides along.
			if (tileData.colourToken) {
				healthPingContent.colourToken = tileData.colourToken
			}
			// app-link-tile-widget REQ-APPTILE-004, -005: a link tile with its
			// text colour, what is on it and its pin.
			Object.assign(healthPingContent, linkTileContent(tileData))
			// launcher-tile-launch-types: a remote-desktop or sso tile keeps its
			// settings in the same blob, checked by the server with the link.
			// What the form does not edit (icon-only, pin, count source) stays.
			const content = {
				...this.unformedTileContent(this.editingTile?.id),
				...healthPingContent,
				...launchContent(tileData),
			}
			if (
				this.editingTile?.id
				&& tileData.groupId !== undefined
				&& tileData.groupId !== null
			) {
				await this.moveTileIntoGroup(tileData, content)
				return
			}
			try {
				if (
					this.editingTile
					&& this.isContentLinkTileId(this.editingTile.id)
				) {
					// REQ-TILE-PLACEMENT: its fields stay in content.
					await this.updateWidgetPlacement(this.editingTile.id, {
						content: { ...content, ...linkTileFieldContent(tileData) },
					})
				} else if (this.editingTile) {
					await this.updateWidgetPlacement(this.editingTile.id, {
						tileTitle: tileData.title,
						tileIcon: tileData.icon,
						tileIconType: tileData.iconType,
						tileBackgroundColor: tileData.backgroundColor,
						tileTextColor: tileData.textColor,
						tileLinkType: tileData.linkType,
						tileLinkValue: tileData.linkValue,
						content,
					})
				} else {
					await this.createTile(tileData, content)
				}
				this.closeTileEditor()
			} catch (error) {
				this.reportTileSaveError(tileData, error)
			}
		},

		/**
		 * Save the appearance of an App or link tile in app mode: its colours,
		 * what is on it and its pin; the app stays.
		 *
		 * @param {object} tileData The tile form's result.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-27-app-link-tile-widget/specs/app-tile-widget/spec.md#requirement-the-tile-form-starts-with-app-or-link-req-apptile-004
		 */
		async saveAppTile(tileData) {
			const placement = (this.widgetPlacements || []).find(
				(candidate) => candidate.id === this.editingTile.id,
			)
			const content = {
				...(placement?.content || {}),
				mode: 'app',
				colourToken: tileData.colourToken || '',
				textColour: tileData.textColour || 'white',
				showCount: tileData.showCount !== false,
				pinned: tileData.pinned === true,
				iconOnly: tileData.iconOnly === true,
			}
			try {
				await this.updateWidgetPlacement(this.editingTile.id, { content })
				this.closeTileEditor()
			} catch (error) {
				this.reportTileSaveError(tileData, error)
			}
		},

		/**
		 * Move the tile being edited into a group on the dashboard: the group
		 * gains it as a tile node that keeps its launch, availability and
		 * office-network settings, then the tile's own placement goes. A tile
		 * the dashboard must keep (a compulsory one) does not move.
		 *
		 * @param {object} tileData The tile form's result, with `groupId`.
		 * @param {object} content The tile's content blob, as the save writes it.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-25-tile-form-board-sync/specs/tiles/spec.md#requirement-a-tiles-group-and-the-groups-order-req-tile-041
		 * @spec openspec/changes/archive/2026-11-27-layout-widgets-replace-multi-tile/specs/tabs-widget/spec.md#requirement-each-tab-holds-widgets-req-tabs-002
		 */
		async moveTileIntoGroup(tileData, content) {
			const placementId = this.editingTile.id
			const placement = (this.widgetPlacements || []).find(
				(candidate) => candidate.id === placementId,
			)
			if (!this.isRemovablePlacement(placement)) {
				showError(
					t(
						'launchpad',
						'This tile is part of the start page your administrator set for your group and cannot move into a group.',
					),
				)
				return
			}
			// A tab of a Tabs widget is a group too (REQ-TABS-002).
			const tab = parseTabGroupId(tileData.groupId)
			const container = (this.widgetPlacements || []).find(
				tab
					? (candidate) =>
							candidate.id === tab.placementId
							&& candidate.widgetId === 'tabs'
					: (candidate) =>
							candidate.id === tileData.groupId
							&& candidate.widgetId === 'container',
			)
			if (!container) {
				showError(
					t(
						'launchpad',
						'This group is no longer on the dashboard. Reload the dashboard and try again.',
					),
				)
				return
			}
			const moved = tab
				? withTileMovedIntoTab(
						container.content || {},
						tab.tabId,
						content,
						tileData,
					)
				: withTileMovedIn(container.content || {}, content, tileData)
			if (!(await this.writeGroupContent(container, moved))) {
				return
			}
			try {
				await this.removeWidgetFromDashboard(placementId)
			} catch (error) {
				logger.error(
					'[Views] The tile moved into its group but stayed on the dashboard:',
					error,
				)
				showError(
					t(
						'launchpad',
						'The tile was added to the group but could not be taken off the dashboard. Remove it from the dashboard yourself.',
					),
				)
			}
			this.closeTileEditor()
		},

		/**
		 * Create a launcher tile from the editor's form state.
		 *
		 * @param {object} tileData Assembled tile fields.
		 * @param {object} content The placement's content blob.
		 * @spec openspec/specs/service-health-ping/spec.md
		 * @spec openspec/changes/archive/2026-11-19-launcher-tile-launch-types/tasks.md#task-4
		 * @spec openspec/specs/tiles/spec.md#requirement-req-tile-placement-inline-content-placement-model-promoted-to-canonical
		 */
		async createTile(tileData, content) {
			// REQ-TILE-PLACEMENT: every tile the form makes is a `tile` widget
			// with its data in content, like an app-mode tile; the flat tile
			// columns stay empty. The server checks a launch tile's link (and
			// its link target and office address) on this path too.
			const placed = await this.addWidgetToDashboard(
				{
					type: 'tile',
					content: { ...content, ...linkTileFieldContent(tileData) },
				},
				{ w: 2, h: 2 },
			)
			if (!placed) {
				throw new Error('The tile could not be added.')
			}
		},

		/**
		 * The content keys of a tile placement the tile form does not edit
		 * (icon-only, pin, count source), so a save keeps them.
		 *
		 * @param {number|undefined} placementId The tile being edited.
		 * @return {object} the kept keys.
		 * @spec openspec/changes/archive/2026-11-25-icon-only-app-tiles/specs/tiles/spec.md#requirement-the-tile-colour-is-one-of-eight-theme-colours-req-ict-004
		 */
		unformedTileContent(placementId) {
			if (placementId === undefined || placementId === null) {
				return {}
			}
			const content =
				(this.widgetPlacements || []).find(
					(placement) => placement.id === placementId,
				)?.content || {}
			const kept = { ...content }
			for (const key of TILE_FORM_CONTENT_KEYS) {
				delete kept[key]
			}
			return kept
		},

		/**
		 * Whether the placement with this id is a link tile that keeps its
		 * fields in content.
		 *
		 * @param {number|undefined} placementId The placement.
		 * @return {boolean}
		 * @spec openspec/specs/tiles/spec.md#requirement-req-tile-placement-inline-content-placement-model-promoted-to-canonical
		 */
		isContentLinkTileId(placementId) {
			return isContentLinkTile(
				(this.widgetPlacements || []).find(
					(placement) => placement.id === placementId,
				),
			)
		},

		/**
		 * Log a failed tile save, and tell the author when the server refused a launch tile's settings.
		 *
		 * @param {object} tileData Assembled tile fields.
		 * @param {Error} error The failure.
		 * @spec openspec/changes/archive/2026-11-19-launcher-tile-launch-types/tasks.md#task-4
		 */
		reportTileSaveError(tileData, error) {
			logger.error('[Views] Failed to save tile:', error)
			if (isLaunchType(tileData.linkType) && error?.response?.status === 400) {
				showError(
					t(
						'launchpad',
						'The tile was not saved: check its address or settings.',
					),
				)
			}
		},

		/** @spec openspec/specs/dashboards/spec.md */
		async deleteTile() {
			if (this.editingGroupTile) {
				if (
					!(await this.askRemoval({
						kind: 'tile',
						name: this.editingTile?.title || '',
					}))
				) {
					return
				}
				const container = this.editingGroup
				const content = container
					? withGroupTileRemoved(
							container.content,
							this.editingGroupTile.index,
						)
					: null
				if (await this.writeGroupContent(container, content)) {
					this.closeTileEditor()
				}
				return
			}
			if (
				this.editingTile?.id
				&& (await this.removeWidget(this.editingTile.id))
			) {
				this.closeTileEditor()
			}
		},

		/** @spec openspec/specs/dashboards/spec.md */
		handleCreateDashboard() {
			this.openCreateDashboardModal()
		},

		/**
		 * Create or update a dashboard from the config modal's form state.
		 *
		 * @param {object} config Dashboard attributes from the modal.
		 * @param {number|null} config.id Dashboard id; null creates a new one.
		 * @param {string} config.name Display name.
		 * @param {string} config.description Short description.
		 * @param {string} config.icon Icon key or URL.
		 * @param {string} [config.parentUuid] Parent uuid, '' for none (edit only).
		 * @param {string} [config.slug] Web address name (edit only).
		 * @param {object} [config.look] The changed look fields (REQ-THM-001), edit only.
		 * @param {string} [config.defaultLinkTarget] How tiles open, '' for the link-type rule (edit only).
		 * @param {Array<object>} [config.hierarchies] The hierarchy descriptors, only when changed (edit only).
		 * @spec openspec/specs/dashboards/spec.md
		 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/specs/cross-widget-filter/spec.md#requirement-req-cwf-011-a-dashboard-stores-its-hierarchies
		 */
		async saveDashboardConfig(config) {
			const { id, name, description, icon, hierarchies } = config
			this.configSaveError = ''
			try {
				if (id === null || id === undefined) {
					await this.createDashboard({ name, description, icon })
				} else {
					await api.updateDashboard(id, dashboardUpdateData(config))
					// #3478: refresh only the saved dashboard, never swap the open one for the server's active one.
					await this.refreshSavedDashboard(id)
					// REQ-CWF-011: the open dashboard's bus is rebuilt on what it now stores.
					if (
						hierarchies !== undefined
						&& this.activeDashboard?.id === id
					) {
						this.openFilterSession(false)
					}
				}
				this.closeConfigModal()
			} catch (error) {
				logger.error('Failed to save dashboard:', error)
				this.configSaveError = this.treeSaveMessage(error)
			}
		},

		/**
		 * Say why a save was refused, for the tree fields in particular.
		 * The service's messages are English constants
		 * (DashboardTreeService::ERR_*), so they are mapped, not shown.
		 *
		 * @param {Error} error The failed request.
		 * @return {string} A translated message.
		 * @spec openspec/specs/dashboards/spec.md
		 */
		treeSaveMessage(error) {
			const message = error?.response?.data?.message ?? ''
			// REQ-THM-002: the server's measured ratio, in the user's language.
			if (error?.response?.data?.error === 'contrast_too_low') {
				return t(
					'launchpad',
					'Buttons in this color are hard to see (contrast {ratio} to 1, needs 3 to 1)',
					{ ratio: Number(error.response.data.ratio).toFixed(1) },
				)
			}
			if (message === 'Setting this parent would create a cycle') {
				return t(
					'launchpad',
					'That dashboard sits under this one, so it cannot be its parent.',
				)
			}
			if (message === 'Slug must be unique among siblings') {
				return t(
					'launchpad',
					'Another dashboard under the same parent already uses this web address name.',
				)
			}
			if (message === 'Parent dashboard not found') {
				return t(
					'launchpad',
					'The chosen parent dashboard no longer exists.',
				)
			}
			return t('launchpad', 'The dashboard could not be saved.')
		},

		/**
		 * Delete a dashboard after an explicit user confirmation.
		 *
		 * @param {object} dashboard Dashboard record to delete.
		 * @spec openspec/specs/dashboards/spec.md
		 */
		async deleteCurrentDashboard(dashboard) {
			this.deleteChildCount = 0
			this.deleteTarget = dashboard
		},

		/**
		 * Handle a switch emitted by `DashboardSwitcherSidebar`. The sidebar
		 * passes the row's `source` discriminator alongside the id so we
		 * can pick the correct API endpoint per REQ-DASH-013/REQ-DASH-014:
		 *
		 *   - `'user'`    → personal dashboard endpoint (already the
		 *                   default in `dashboardStore.switchDashboard`)
		 *   - `'group'`   → primary group endpoint
		 *   - `'default'` → default group endpoint
		 *
		 * The store currently fetches via `getDashboardById`, which works
		 * for every visible-to-user record regardless of source — the
		 * group/default branches stay identical for now and exist to make
		 * the source contract visible to readers (and to keep the fan-out
		 * easy when source-specific endpoints land).
		 *
		 * @param {string|number} id Dashboard id from the clicked row.
		 * @param {'group'|'default'|'user'} source Section discriminator.
		 * @spec openspec/specs/dashboards/spec.md
		 */

		// REQ-SWITCH-002 contract and is kept in the signature so per-source
		// endpoints can land without re-touching this view.
		async onSidebarSwitch(id, _source) {
			// `source` is currently informational — `switchDashboard`
			// resolves any visible dashboard via /api/dashboard/{id}. The
			// signature is kept explicit so per-source behaviour can land
			// without re-touching this view (and so the load-bearing
			// REQ-SWITCH-002 contract is visible at the call site).
			// REQ-EDIT-003: switching with unsaved changes asks first.
			if (!(await this.confirmLeaveDraft())) {
				return
			}
			await this.dropEditLock()
			await this.switchDashboard(id)
		},

		/**
		 * Compute the absolute URL for a slug-chain path, under the app
		 * prefix the page was opened on (`/index.php/apps/launchpad` or
		 * `/apps/launchpad`), which is the prefix the router is mounted on.
		 *
		 * @param {string} path Leading-slash slug-chain (e.g. `/finance/q1`).
		 * @return {string} Absolute pathname for `history.pushState`.
		 * @spec openspec/specs/dashboards/spec.md
		 */
		buildDeepLinkUrl(path) {
			if (!path) {
				return ''
			}
			const prefix = appBase()
			const cleanPath = path.startsWith('/') ? path : `/${path}`
			return `${prefix}${cleanPath}`
		},

		/**
		 * Open the dashboard a slug address names. The store loads the
		 * stored active dashboard, so without this a slug address showed
		 * whichever dashboard was open last. Only an address the server
		 * resolved to its canonical path counts: any other address (a stale
		 * slug, a router path) keeps what the store chose.
		 *
		 * @param {string} bootPath `window.location.pathname` at boot.
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboard-deeplinking/spec.md
		 */
		async openDeepLinkedDashboard(bootPath) {
			const uuid = this.injectedActiveDashboardId
			const canonical = this.buildDeepLinkUrl(this.injectedDeepLinkPath)
			if (!uuid || !canonical || this.activeDashboard?.uuid === uuid) {
				return
			}
			if (barePath(bootPath) !== barePath(canonical)) {
				return
			}
			const target = this.dashboards.find((d) => d.uuid === uuid)
			if (target) {
				await this.switchDashboard(target.id)
			}
		},

		/**
		 * Open the dashboard a `#dashboard/<uuid>` hash names: the link a
		 * unified search result carries. A uuid the user has no dashboard
		 * for keeps what the store chose.
		 *
		 * @param {string} hash The location hash.
		 * @return {Promise<void>}
		 * @spec openspec/specs/nc-unified-search-integration/spec.md#requirement-req-srch-011-nextcloud-search-ui-integration
		 */
		async openHashLinkedDashboard(hash) {
			const uuid = dashboardUuidFromHash(hash)
			if (!uuid || this.activeDashboard?.uuid === uuid) {
				return
			}
			const target = this.dashboards.find((d) => d.uuid === uuid)
			if (target) {
				await this.switchDashboard(target.id)
			}
		},

		/**
		 * Follow a `#dashboard/<uuid>` hash set after the page loaded.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/nc-unified-search-integration/spec.md#requirement-req-srch-011-nextcloud-search-ui-integration
		 */
		async onDashboardHashChange() {
			await this.openHashLinkedDashboard(window.location.hash)
		},

		/**
		 * Take the chosen period and keep it in the address, so a copied
		 * link opens with the same period; the stored dashboard is untouched.
		 *
		 * @param {string} period `month`, `quarter` or `year`.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-25-dashboard-period-and-download/specs/dashboards/spec.md#requirement-a-dashboard-can-have-a-period-that-its-figures-follow-req-dpd-002
		 */
		onPeriodChange(period) {
			this.dashboardPeriod = readPeriod(
				'?period=' + encodeURIComponent(period),
			)
			try {
				window.history.replaceState(
					window.history.state,
					'',
					addressWithPeriod(window.location.href, this.dashboardPeriod),
				)
			} catch (e) {
				logger.warn('[Views] history.replaceState failed:', e)
			}
		},

		/**
		 * Bring the browser URL in line with the deep-link path the
		 * server pushed via initial state. Runs once on mount; uses
		 * `replaceState` so the bootstrap entry doesn't pollute the
		 * back-button history.
		 *
		 * @spec openspec/specs/dashboards/spec.md
		 */
		replaceUrlFromInitialState() {
			const target = this.buildDeepLinkUrl(this.injectedDeepLinkPath)
			if (!target) {
				return
			}
			if (barePath(window.location.pathname) === barePath(target)) {
				return
			}
			try {
				// The query and hash stay: `?kiosk=1` must survive a reload.
				window.history.replaceState(
					{
						uuid: this.activeDashboard?.uuid ?? null,
						source: 'launchpad-deeplink',
					},
					'',
					target + window.location.search + window.location.hash,
				)
			} catch (e) {
				// SecurityError when running outside the page's origin
				// (jsdom test harnesses, sandboxed iframes). Failure is
				// non-fatal — the URL just stays out of sync.
				logger.warn('[Views] history.replaceState failed:', e)
			}
		},

		/**
		 * Outbound URL sync — fetch the canonical path for the active
		 * dashboard and `pushState` it. Called from the
		 * `activeDashboard.uuid` watcher AFTER the initial hydration
		 * (the bootstrap render uses `replaceUrlFromInitialState`
		 * instead). Failures are non-fatal; the URL just stays at its
		 * previous value while the active dashboard moves on.
		 *
		 * @spec openspec/specs/dashboards/spec.md
		 */
		/**
		 * Open the filter session of the active dashboard, stopping the
		 * previous one (drill-down-cross-widget-filter REQ-CWF-003).
		 *
		 * Drill-down performance (Task 35, measured 2026-11-21 by
		 * tests/e2e/cross-widget-filter-performance.spec.ts on a local stack:
		 * 50,000 OpenRegister objects, 12 provinces, 342 gemeenten, 3,073
		 * wijken, OpenRegister 2.2.0-dev, PostgreSQL 16; 12 gemeente-then-wijk
		 * clicks per run, median / p95):
		 * - OpenRegister time of a filtered aggregation: 113 / 125 ms
		 *   (gemeente step), 108 / 118 ms (wijk step); a consumer's request
		 *   leaves 5 / 9 ms after the press.
		 * - Click to every consumer showing the filtered data, `bar-list`
		 *   charts: 176 / 244 ms (wijk step 161 / 191 ms), inside 300 ms.
		 * - The same with ApexCharts bars: 9.8 / 13.6 s, almost all of it the
		 *   chart redraw after the response (ApexCharts measures each SVG text
		 *   with getComputedStyle and getBBox); the bus and the query are not
		 *   the cost. A consumer whose data lands over 200 ms after a filter
		 *   change logs a warning (`refetchClock` in widgetBusConsumption.js).
		 * - Non-consumers sent no request and did not redraw.
		 * - Heap of 110 charts on the bus over the same charts off it:
		 *   +0.32 MB (bound 1 MB).
		 *
		 * @param {boolean} readUrl Whether the URL's `f` seeds the bus.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/specs/cross-widget-filter/spec.md#requirement-req-cwf-003-url-encoding-makes-filtered-views-bookmarkable
		 */
		openFilterSession(readUrl) {
			this.filterSession?.stop()
			this.filterSession = useDashboardFilterSession({
				dashboard: this.activeDashboard,
				readUrl,
				// REQ-CWF-010: rows are written only when the organisation opted in.
				telemetry: createFilterTelemetry({
					enabled: () =>
						loadInitialState('workspace').filterTelemetryEnabled
						=== true,
					dashboardId: this.activeDashboard?.uuid ?? '',
					userId:
						typeof window.OC?.currentUser === 'string'
							? window.OC.currentUser
							: '',
				}),
			})
		},

		/**
		 * What the active-filters widget reads and calls: the session's
		 * clauses and names as live getters, and its remove, reset and pop.
		 *
		 * @return {object}
		 * @spec openspec/specs/cross-widget-filter/spec.md#requirement-req-cwf-007-filter-stack-ui-shows-every-active-clause-with-its-source
		 */
		filterPanel() {
			const live = (get) => ({ get, enumerable: true })
			return Object.defineProperties(
				{
					remove: (dimension) => this.onFilterRemove(dimension),
					reset: () => this.onFilterReset(),
					pop: (dimension) => this.onFilterPop(dimension),
				},
				{
					clauses: live(() => this.filterClauses),
					labels: live(() => this.filterSession?.labels ?? {}),
					widgetNames: live(() => this.filterWidgetNames),
					followers: live(() => this.filterFollowers),
					valueNames: live(() => this.filterValueNames),
					hierarchies: live(
						() => this.filterSession?.bus.hierarchies ?? [],
					),
				},
			)
		},

		/**
		 * Remove one clause from the active-filters panel.
		 *
		 * @param {string} dimension The clause's dimension.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/specs/cross-widget-filter/spec.md#requirement-req-cwf-007-filter-stack-ui-shows-every-active-clause-with-its-source
		 */
		onFilterRemove(dimension) {
			this.filterSession?.remove(dimension)
		},

		/**
		 * "Reset filters": clear every clause that is not pinned.
		 *
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/specs/cross-widget-filter/spec.md#requirement-req-cwf-006-reset-filters-clears-all-non-pinned-clauses
		 */
		onFilterReset() {
			this.filterSession?.reset()
		},

		/**
		 * A drill-down breadcrumb step was chosen: go back up to that level.
		 *
		 * @param {string} dimension The level's dimension.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/specs/cross-widget-filter/spec.md#requirement-req-cwf-004-drill-down-hierarchies-update-breadcrumb-and-descendant-filters
		 */
		onFilterPop(dimension) {
			this.filterSession?.popTo(dimension)
		},

		/**
		 * Write the address of the dashboard the boot ended on when it is not
		 * the one the server rendered. A `/dashboards/:id` route or a
		 * `#dashboard/<uuid>` hash opens another dashboard after mounted()
		 * wrote the server's dashboard's address, so without this the
		 * address named the wrong dashboard. Replaces rather than pushes, so
		 * the boot adds no history entry.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/manifest-routing/spec.md#requirement-req-route-003-a-dashboard-has-an-address
		 */
		async replaceUrlAfterBoot() {
			const uuid = this.activeDashboard?.uuid
			if (!uuid || uuid === this.injectedActiveDashboardId) {
				return
			}
			await this.pushUrlForActiveDashboard(true)
		},

		/**
		 * Write the active dashboard's canonical path to the address bar.
		 *
		 * @param {boolean} [replace] Replace the current entry, keeping the
		 *   query and hash, and fall back to `/dashboards/:id` for a dashboard
		 *   without a path. Otherwise push a new entry.
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboards/spec.md
		 */
		async pushUrlForActiveDashboard(replace = false) {
			const uuid = this.activeDashboard?.uuid
			if (!uuid) {
				return
			}
			try {
				const res = await api.getDashboardPath(uuid)
				const path =
					res?.data?.path
					|| (replace && this.activeDashboard.id !== undefined
						? `/dashboards/${this.activeDashboard.id}`
						: '')
				const target = this.buildDeepLinkUrl(path)
				if (!target) {
					return
				}
				if (barePath(window.location.pathname) === barePath(target)) {
					return
				}
				if (replace) {
					window.history.replaceState(
						{ uuid, source: 'launchpad-deeplink' },
						'',
						target + window.location.search + window.location.hash,
					)
					return
				}
				window.history.pushState(
					{ uuid, source: 'launchpad-deeplink' },
					'',
					target,
				)
			} catch (e) {
				logger.warn('[Views] failed to push URL for active dashboard:', e)
			}
		},

		/**
		 * Browser back / forward handler. Strips the launchpad route
		 * prefix off `window.location.pathname` and re-resolves the
		 * remaining slug-chain via the existing by-path API. The state
		 * payload's uuid is preferred when present (avoids the
		 * round-trip), but we fall back to path resolution so external
		 * navigations (manually pasted URLs that hit popstate) still
		 * route correctly.
		 *
		 * @param {PopStateEvent} event The popstate event.
		 * @spec openspec/specs/dashboards/spec.md
		 */
		async handleHistoryPopState(event) {
			const targetUuid = event?.state?.uuid ?? null
			if (targetUuid && targetUuid === this.activeDashboard?.uuid) {
				return
			}

			const prefix = appBase()
			const pathname = window.location.pathname
			let suffix = ''
			if (pathname.startsWith(prefix)) {
				suffix = pathname
					.slice(prefix.length)
					.replace(/^\/+/, '')
					.replace(/\/+$/, '')
			}
			if (!suffix) {
				return
			}

			try {
				const res = await api.getDashboardByPath(suffix)
				const dashboard = res?.data?.dashboard
				if (dashboard?.id !== undefined && dashboard?.id !== null) {
					await this.dropEditLock()
					await this.switchDashboard(dashboard.id)
				}
			} catch (e) {
				logger.warn('[Views] popstate path resolution failed:', e)
			}
		},

		/*
		 * Wave3.6 per-row action handlers. Each cog action emits the
		 * row's full dashboard payload (not just the active one), so
		 * we first switch to that dashboard (when not already active)
		 * and then apply the requested action. This lets the user
		 * Edit / Configure / Add-widget on any row without manually
		 * switching first.
		 *
		 * @param {object} dashboard Row payload (`id`, `name`, `isOwner`, …).
		 * @param {'group'|'default'|'user'} source Row section discriminator.
		 * @spec openspec/specs/dashboards/spec.md
		 */
		async onRowToggleEdit(dashboard, source) {
			await this.maybeSwitchTo(dashboard.id, source)
			this.toggleEditMode()
		},

		/**
		 * Download the open dashboard as a PDF: the browser prints the page
		 * as it is now. Moved from the page header into the More menu
		 * (Ruben's review item 8).
		 *
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-28-more-menu-favourites/tasks.md#task-5
		 */
		downloadActiveDashboard() {
			printDashboard(this.activeDashboard?.name ?? '')
		},

		/**
		 * Row cog "Configure" — switch to the row's dashboard, then open the
		 * dashboard config modal.
		 *
		 * @param {object} dashboard Row payload (`id`, `name`, `isOwner`, …).
		 * @param {'group'|'default'|'user'} source Row section discriminator.
		 * @spec openspec/specs/dashboards/spec.md
		 */
		async onRowOpenConfig(dashboard, source) {
			await this.maybeSwitchTo(dashboard.id, source)
			this.openConfigModal()
		},

		/**
		 * Row cog "Add widget": switch to the row's dashboard, then open the
		 * widget picker.
		 *
		 * @param {object} dashboard Row payload (`id`, `name`, `isOwner`, …).
		 * @param {'group'|'default'|'user'} source Row section discriminator.
		 * @spec openspec/specs/widgets/spec.md#requirement-widget-picker-req-wdg-010
		 */
		async onRowAddWidget(dashboard, source) {
			await this.maybeSwitchTo(dashboard.id, source)
			await this.openWidgetModal()
		},

		/**
		 * Open the bookmark import for the row's dashboard, switching to it
		 * first so the new containers and tiles land where the user looks
		 * (launcher-bookmark-import REQ-BMI-001).
		 *
		 * @param {object} dashboard Row payload.
		 * @param {'group'|'default'|'user'} source Row section discriminator.
		 * @spec openspec/changes/launcher-bookmark-import/specs/tiles/spec.md
		 */
		async onRowImportBookmarks(dashboard, source) {
			await this.maybeSwitchTo(dashboard.id, source)
			this.isBookmarkImportOpen = true
		},

		/**
		 * Send the chosen bookmarks for the active dashboard through the store.
		 *
		 * @param {{folders: Array<object>, bookmarks: Array<object>}} chosen The chosen items.
		 * @return {Promise<{placements: Array<object>, skipped: Array<object>}>}
		 * @spec openspec/changes/launcher-bookmark-import/specs/tiles/spec.md
		 */
		importChosenBookmarks(chosen) {
			return this.importBookmarks(chosen)
		},

		/**
		 * Wave3.7 — pin the row's dashboard as the user's default.
		 *
		 * Toggle semantics: clicking the already-pinned row clears the pin
		 * (so the cog shows "Set as default" again on next open); clicking
		 * any other row replaces the pin with that dashboard's UUID. The new
		 * preference takes effect on the next page load — visiting
		 * `/apps/launchpad/` resolves to this dashboard via the resolver's
		 * Step 0.
		 *
		 * @param {object} dashboard Row payload; only `uuid` is read.
		 * @param {'group'|'default'|'user'} source Row section discriminator,
		 *   accepted for signature parity with the other row handlers.
		 * @spec openspec/specs/dashboards/spec.md
		 */

		// but kept so every row-cog handler shares one signature.
		async onRowSetDefault(dashboard, _source) {
			const uuid = dashboard?.uuid ?? ''
			if (uuid === '') {
				return
			}
			try {
				if (this.defaultDashboardUuid === uuid) {
					await api.clearDefaultDashboardPreference()
					this.defaultDashboardUuid = ''
				} else {
					await api.setDefaultDashboardPreference(uuid)
					this.defaultDashboardUuid = uuid
				}
			} catch (error) {
				logger.error(
					'[Views] Failed to update default-dashboard preference:',
					error,
				)
			}
		},

		/*
		 * Wave3.8 — modal `set-default` handler. Honours the explicit
		 * boolean from the toggle (unlike the row-cog toggle which
		 * inverts based on current pin state). Lets the user clear
		 * the pin from the dashboard's own configuration without
		 * having to hunt for the same dashboard's row.
		 */
		/**
		 * @param {object} payload Emitted by the dashboard config modal.
		 * @param {string} payload.uuid UUID of the dashboard in the modal.
		 * @param {boolean} payload.isDefault True to pin it as the user's
		 *   default; false clears the pin when this dashboard held it.
		 * @spec openspec/specs/dashboards/spec.md
		 */
		async onModalSetDefault({ uuid, isDefault }) {
			if (!uuid) {
				return
			}
			try {
				if (isDefault) {
					await api.setDefaultDashboardPreference(uuid)
					this.defaultDashboardUuid = uuid
				} else if (this.defaultDashboardUuid === uuid) {
					await api.clearDefaultDashboardPreference()
					this.defaultDashboardUuid = ''
				}
			} catch (error) {
				logger.error(
					'[Views] Failed to update default-dashboard preference from modal:',
					error,
				)
			}
		},

		/**
		 * Switch the active dashboard only when the requested id differs
		 * from the current one. Avoids a redundant API round-trip when a
		 * per-row action targets the row that is already active.
		 *
		 * @param {string|number} id Dashboard id the row action targets.
		 * @param {'group'|'default'|'user'} source Row section discriminator.
		 * @spec openspec/specs/dashboards/spec.md
		 */
		async maybeSwitchTo(id, source) {
			if (this.activeDashboard?.id === id) {
				return
			}
			await this.onSidebarSwitch(id, source)
		},

		/**
		 * Sidebar `+ New Dashboard` handler — forks the active dashboard
		 * as a personal copy (REQ-DASH-020). The store action handles the
		 * 403 toast when personal dashboards are disabled (REQ-ASET-003)
		 * and pushes the new entry to `dashboards` on success.
		 *
		 * @spec openspec/specs/dashboards/spec.md
		 */
		async onSidebarCreateDashboard() {
			const sourceUuid = this.activeDashboard?.uuid
			if (!sourceUuid) {
				return
			}
			try {
				await this.forkDashboard(sourceUuid, null)
			} catch {
				// Error surfaces via the store's showError toast; nothing
				// additional to do here.
			}
		},

		/**
		 * New dashboard in More's expanded Dashboards list: create a personal
		 * dashboard named "My workspace" and open it (REQ-SHELL-015). The store
		 * shows the toast when the server refuses (REQ-ASET-003, quota).
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-28-more-menu-favourites/tasks.md#task-3
		 */
		async createWorkspaceDashboard() {
			if (this.creatingDashboard) {
				return
			}
			this.creatingDashboard = true
			// #3482: the menu closes on the click, so a toast says the dashboard is being made.
			const busy = showLoading(t('launchpad', 'Making a new dashboard'))
			try {
				await this.createDashboard(t('launchpad', 'My workspace'))
			} catch {
				// The store reported it.
			} finally {
				busy?.hideToast?.()
				this.creatingDashboard = false
			}
		},

		/**
		 * "Use this template" in the gallery: make a normal personal dashboard
		 * from the template, named after it, and open it. The store shows the
		 * toast when the server refuses (REQ-ASET-003, quota).
		 *
		 * @param {{uuid: string, name: string}} template The chosen template.
		 * @return {Promise<void>}
		 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/tasks.md#task-4
		 */
		async useTemplate(template) {
			try {
				await this.forkDashboard(template.uuid, template.name)
			} catch {
				// The store reported it.
			} finally {
				this.templateGalleryOpen = false
			}
		},

		/**
		 * Sidebar personal-row delete handler. Mirrors the topbar
		 * deletion flow (confirm → API → reload) but operates on an
		 * arbitrary id rather than the active dashboard.
		 *
		 * @param {string|number} id Personal dashboard id to delete.
		 * @spec openspec/specs/dashboards/spec.md
		 */
		async onSidebarDeleteDashboard(id) {
			this.deleteChildCount = 0
			this.deleteTarget = this.dashboards.find((d) => d.id === id) ?? {
				id,
				name: '',
			}
		},

		/**
		 * The delete dialog closed without confirming.
		 *
		 * @param {boolean} isOpen New open state.
		 * @spec openspec/specs/dashboards/spec.md
		 */
		onDeleteDialog(isOpen) {
			if (!isOpen) {
				this.deleteTarget = null
				this.deleteChildCount = 0
			}
		},

		/**
		 * Delete the confirmed dashboard. When it has dashboards under it
		 * the server answers 409 with `childCount`; the dialog then says how
		 * many go with it, and the next confirmation deletes them all.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboards/spec.md
		 */
		async confirmDeleteDashboard() {
			const target = this.deleteTarget
			if (!target) {
				return
			}
			try {
				await api.deleteDashboard(target.id, this.deleteChildCount > 0)
			} catch (error) {
				const data = error?.response?.data
				if (
					error?.response?.status === 409
					&& data?.error === 'dashboard_has_children'
				) {
					this.deleteChildCount = Number(data.childCount) || 1
					return
				}
				logger.error('Failed to delete dashboard:', error)
				return
			}
			this.deleteTarget = null
			this.deleteChildCount = 0
			await this.loadDashboards()
			this.closeConfigModal()
		},

		/**
		 * A breadcrumb was chosen: open that dashboard.
		 *
		 * @param {string} uuid The ancestor's uuid.
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboards/spec.md
		 */
		async onBreadcrumbNavigate(uuid) {
			const target = this.dashboards.find((d) => d.uuid === uuid)
			if (target) {
				await this.onSidebarSwitch(target.id, target.source)
			}
		},
	},
}
</script>

<style scoped>
/* The page scrolls in one place, the workspace grid around it: the app
   fills that height and the container grows with its content, so no inner
   scrollbar appears beside the page's. */
#launchpad-app {
	display: flex;
	flex-direction: column;
	width: 100%;
	min-height: 100%;
	background: transparent;
}

/* A dashboard that fills the height (LpToday): the page keeps the height
   below the top bar and the grid divides it, so nothing here scrolls. */
/* first-paint-skeleton REQ-FPS-003: no GridStack slide until the grid's
   first layout is on screen (see settleGridAfterHandOver). An attribute, not
   a class: Nextcloud's server.css has rules such as
   `button:not([class^="vs__"]) *`, so any class change restyles the whole
   subtree of the element it is on, here the entire dashboard. */
.launchpad-container[data-settling] :deep(.grid-stack-item) {
	transition: none !important;
}

#launchpad-app.launchpad-app--fill {
	height: 100%;
	display: flex;
	flex-direction: column;
}

.launchpad-container.launchpad-container--fill {
	display: flex;
	flex: 1 1 auto;
	flex-direction: column;
	min-height: 0;
	overflow: hidden;
}

.launchpad-container--fill > .cn-dashboard-grid {
	flex: 1 1 auto;
	min-height: 0;
}

/* Nextcloud insets the content area horizontally but not at the top, so the
   grid sat flush under the navbar (8px top gap from the grid margin vs 16px
   on the sides). Add a matching top inset so the dashboard breathes evenly.
   Note: the layout properties (flex, overflow, min-height) are consolidated
   in the single .launchpad-container rule further below. */

/* CnDashboardGrid renders a flat item background; restore launchpad's
   translucent tile look (was DashboardGrid's local style) by overriding
   the grid-item-content surface. :deep penetrates into CnDashboardGrid.
   No backdrop blur: the content area behind is already blurred, and each
   blurred item was blurred again on every repaint, which made a pointer
   move over the grid cost 100 ms or more. */
.launchpad-container :deep(.grid-stack-item-content) {
	background: var(--color-main-background-blur);
	border-radius: var(--border-radius-large);
	overflow: hidden;
}

/* In edit mode the whole grid item is a drag surface. Text-heavy chromeless
   widgets (esp. labels) are pure selectable text filling the cell, so a drag
   would start a text selection instead of a gridstack move. Suppress text
   selection + show the move cursor so dragging works anywhere on any widget.
   The edit cog stays clickable (pointer-events unaffected). */
.launchpad-container.launchpad-edit-mode :deep(.grid-stack-item-content) {
	cursor: move;
	user-select: none;
	-webkit-user-select: none;
}

/* Chromeless widgets (label/divider/header/tile) AND nc-dashboard card
   widgets opt out of the grid-item frosted surface: the former paint their
   own surface, and the latter now carry the shared CnWidgetWrapper
   `nc-dashboard` chrome (its own blur panel), so the grid item must be
   transparent to avoid a double background / mismatched radius. */
.launchpad-container
	:deep(.grid-stack-item-content:has(.cn-widget-wrapper--borderless)),
.launchpad-container
	:deep(.grid-stack-item-content:has(.cn-widget-wrapper--nc-dashboard)),
.launchpad-container :deep(.grid-stack-item-content:has(.tile-widget)) {
	background: transparent;
	backdrop-filter: none;
	-webkit-backdrop-filter: none;
}

.launchpad-grid-item {
	width: 100%;
	height: 100%;
	transition: opacity 0.15s ease;
}

/* tile-quick-search REQ-QSEARCH-002 "Typing filters tiles by label":
   non-matching tiles are de-emphasised, NOT removed from the grid layout,
   so the grid never reflows while the user types. The class is bound
   reactively from the tileSearch store in this component's own template
   (see `isTileDimmed`) — no other component reaches in to set it. */
.launchpad-grid-item--dimmed {
	opacity: 0.35;
}

.launchpad-grid-item--hidden-for-viewers {
	position: relative;
}

.launchpad-grid-item--hidden-for-viewers > :not(.launchpad-grid-item__hidden-badge) {
	opacity: 0.5;
}

.launchpad-grid-item__hidden-badge {
	position: absolute;
	top: calc(var(--default-grid-baseline) * 2);
	inset-inline-start: calc(var(--default-grid-baseline) * 2);
	z-index: 2;
	padding: 0 calc(var(--default-grid-baseline) * 2);
	border-radius: var(--border-radius-pill);
	background-color: var(--color-main-background);
	color: var(--color-main-text);
	border: 1px solid var(--color-border-dark);
	font-size: var(--font-size-small, 13px);
	line-height: 24px;
	pointer-events: none;
}

@media (prefers-reduced-motion: reduce) {
	.launchpad-grid-item {
		transition: none;
	}
}

/* first-paint-skeleton REQ-FPS-005: the status line the shell printed,
 * moved in by firstPaintStatus.js (so it carries no scoped attribute). */
.launchpad-status-slot {
	display: inline-flex;
	align-items: center;
	/* firstPaintStatus.js holds the slot at the shell line's width: a longer
	   text runs out to the left, a shorter or empty one leaves the space, so
	   More never moves (REQ-FPS-003). */
	justify-content: flex-end;
}

.launchpad-status-slot :deep(.launchpad-status-line) {
	/* The line fills the held slot, its text at the end: a shorter text
	   leaves the line where it was (REQ-FPS-003). */
	box-sizing: border-box;
	min-width: 100%;
	/* A text longer than the held slot grows to the left: as a flex item
	   that does not shrink, the slot's flex-end puts its overflow at the
	   start. A shrinking line kept the slot's width and its text ran out
	   to the right, under More. */
	flex-shrink: 0;
	margin: 0;
	text-align: end;
	font-size: 13px;
	white-space: nowrap;
	color: var(--color-text-maxcontrast);
}

.launchpad-status-slot :deep(.launchpad-status-line:empty) {
	display: none;
}

.launchpad-floating-controls {
	position: fixed;
	top: 80px;
	right: 44px;
	display: flex;
	gap: 8px;
	align-items: center;
	/*
	 * Above the sidebar backdrop's 1450, which is what keeps "click the
	 * hamburger again to close" working while the sidebar is open. Only
	 * meaningful together with the Teleport in the template: inside
	 * `#app-content` no value here can beat a body-level sibling.
	 */
	z-index: 1460;
}

/* Docked in the greeting row (headerActionsDock.js): part of the row's
   flow, so nothing floats over the page and the row scrolls with it. */
.launchpad-floating-controls--docked {
	position: static;
	z-index: auto;
	gap: 10px;
}

/* On a phone the title row holds only the title and More (LpMobile): the
   loading status line is still announced, but takes no room. */
@media (max-width: 640px) {
	.launchpad-floating-controls--docked .launchpad-status-slot {
		position: absolute;
		width: 1px !important;
		min-width: 0 !important;
		height: 1px;
		overflow: hidden;
		clip-path: inset(50%);
		white-space: nowrap;
	}
}

.launchpad-ack-indicator {
	/* dashboard-acknowledgements REQ-ACK-002 outstanding-count pill. */
	display: inline-flex;
	align-items: center;
	padding: 2px 10px;
	border-radius: var(--border-radius-pill, 100px);
	background: var(--color-warning, #d97706);
	color: var(--color-primary-text, #fff);
	font-size: 0.8em;
	font-weight: 600;
	white-space: nowrap;
}

/* Strip the visible text on the menu trigger button — we want icon-only.
   NcActions renders its aria-label as button text in this version. */
.launchpad-floating-controls :deep(.action-item__menutoggle .button-vue__text) {
	display: none;
}

.launchpad-floating-controls :deep(.action-item__menutoggle) {
	width: var(--default-clickable-area, 44px);
	min-width: var(--default-clickable-area, 44px);
	padding: 0;
}

.launchpad-container {
	flex: 1 0 auto;
	padding: 8px 0 0;
}

.launchpad-empty,
.launchpad-loading {
	display: flex;
	align-items: center;
	justify-content: center;
	height: 100%;
	min-height: calc(
		100vh - var(--header-height, 50px) - var(--body-container-margin, 8px)
	);
}

.launchpad-publication-note {
	margin: 0 8px 8px;
	color: var(--color-text-maxcontrast);
}
</style>

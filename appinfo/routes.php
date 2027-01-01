<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

// Every unversioned API route is also served under /api/v1/; see ApiPathAliases.
return \OCA\LaunchPad\Middleware\Support\ApiPathAliases::withVersionedAliases([
	'routes' => [
		// The OpenAPI document of launchpad's own API, public, served under /api/v1/ too.
		['name' => 'openApi#show', 'url' => '/api/openapi.json', 'verb' => 'GET'],
		// v2 runtime manifest (ADR-036 Decision 8). Registered FIRST so the
		// literal '/api/manifest' segment is matched before any wildcard.
		// First-time setup wizard (ADR-042) — the standard CnSetupWizard contract.
		['name' => 'setup#status',    'url' => '/api/setup/status',            'verb' => 'GET'],
		['name' => 'setup#runAction', 'url' => '/api/setup/action/{actionId}', 'verb' => 'POST', 'requirements' => ['actionId' => '[a-z0-9\\-]+']],
		['name' => 'setup#saveConfig', 'url' => '/api/setup/config',           'verb' => 'POST'],
		['name' => 'manifest#index', 'url' => '/api/manifest', 'verb' => 'GET'],

		// Metrics and health
		['name' => 'metrics#index', 'url' => '/api/metrics', 'verb' => 'GET'],
		['name' => 'health#index', 'url' => '/api/health', 'verb' => 'GET'],
		// The admin Health card's figures (REQ-ASET-026).
		['name' => 'adminHealth#show', 'url' => '/api/admin/health', 'verb' => 'GET'],

		// Store plane (ADR-080). LaunchPad declares a `type: "store"` page, which
		// renders CnStorePage, which calls the item routes on mount and on an install
		// click. Without them that page is in the navigation and 404s.
		//
		// Discovery is OpenRegister's `GenericStoreService`; install is ours,
		// because a dashboard lives in LaunchPad's tables and no engine install
		// op can write one. `store#*` therefore resolves to
		// `OCA\LaunchPad\Controller\StoreController`, which is also what keeps
		// the engine's alias off this app (see that class).
		//
		// The slug requirement matches the engine's, so a malformed slug fails
		// at the router rather than inside a registry URL.
		['name' => 'store#search', 'url' => '/api/store/items', 'verb' => 'GET'],
		['name' => 'store#getConfig', 'url' => '/api/store/config', 'verb' => 'GET'],
		['name' => 'store#updateConfig', 'url' => '/api/store/config', 'verb' => 'PUT'],
		// The weather provider an administrator sets on the admin page (#3790).
		['name' => 'weatherSettings#show', 'url' => '/api/admin/weather-provider', 'verb' => 'GET'],
		['name' => 'weatherSettings#update', 'url' => '/api/admin/weather-provider', 'verb' => 'PUT'],
		['name' => 'store#install', 'url' => '/api/store/items/{slug}/install', 'verb' => 'POST',
		 'requirements' => ['slug' => '[a-z0-9][a-z0-9\-]*[a-z0-9]']],
		// REQ-STORE-012: bring an installed item to the register's newer version in place.
		['name' => 'store#update', 'url' => '/api/store/items/{slug}/update', 'verb' => 'POST',
		 'requirements' => ['slug' => '[a-z0-9][a-z0-9\-]*[a-z0-9]']],

		// REQ-STORE-013: the publish dialog lists the dashboards and publishes one.
		['name' => 'store#publishable', 'url' => '/api/store/publishable', 'verb' => 'GET'],
		['name' => 'store#publish', 'url' => '/api/store/publish', 'verb' => 'POST'],

		// Generic per-user preferences (used by shared nextcloud-vue widgets, e.g. CnSupportDialog).
		['name' => 'preferences#getPreference', 'url' => '/api/preferences/{key}', 'verb' => 'GET'],
		['name' => 'preferences#setPreference', 'url' => '/api/preferences/{key}', 'verb' => 'PUT'],
		// The signed-in person's own analytics opt-out (REQ-ANLT-UI-001).
		['name' => 'analyticsOptOut#show', 'url' => '/api/analytics/me', 'verb' => 'GET'],
		['name' => 'analyticsOptOut#update', 'url' => '/api/analytics/me', 'verb' => 'PUT'],
		// Personal-settings REQ-PSET-002: the caller's own summary email choice.
		['name' => 'summaryMail#show', 'url' => '/api/summary-mail/me', 'verb' => 'GET'],
		['name' => 'summaryMail#update', 'url' => '/api/summary-mail/me', 'verb' => 'PUT'],

		// Main page
		['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],

		// The former administration address: a 303 to /settings/admin/launchpad#<tab>
		// (REQ-ADM-033). Registered before the `/{deepLink}` catch-all.
		['name' => 'adminPage#show', 'url' => '/admin/{tab}', 'verb' => 'GET',
		 'defaults' => ['tab' => 'general'], 'requirements' => ['tab' => '[a-z0-9\-]+']],

		// User dashboard endpoints (REQ-DASH-002..010).
		// NOTE: specific routes (`/visible`, `/group/...`, `/active`, `/{uuid}/fork`) MUST precede the
		// wildcard `{id}` routes — Symfony matches the first that fits and
		// would otherwise route them to the personal `getById` handler.
		['name' => 'dashboardApi#list', 'url' => '/api/dashboards', 'verb' => 'GET'],
		// Visible-to-user resolution endpoint (REQ-DASH-013).
		['name' => 'dashboardApi#visible', 'url' => '/api/dashboards/visible', 'verb' => 'GET'],
		// REQ-DASH-019: persist active-dashboard preference. Registered BEFORE
		// the group-scoped routes that share the /api/dashboards/ prefix so the
		// router matches the literal 'active' segment before any {groupId} wildcard.
		['name' => 'dashboardApi#setActiveDashboard', 'url' => '/api/dashboards/active', 'verb' => 'POST'],
		// Wave3.7: explicit default-dashboard pin. Distinct from the
		// `active` pref above which auto-overwrites on every switch.
		['name' => 'dashboardApi#setDefaultDashboard', 'url' => '/api/dashboards/default', 'verb' => 'POST'],
		['name' => 'dashboardApi#getDefaultDashboard', 'url' => '/api/dashboards/default', 'verb' => 'GET'],
		// REQ-DASH-020..022: fork a visible dashboard as a personal copy.
		// Registered BEFORE the group-scoped {groupId} wildcard routes to
		// prevent the literal 'fork' suffix being consumed by any wildcard.
		['name' => 'dashboardApi#fork', 'url' => '/api/dashboards/{uuid}/fork', 'verb' => 'POST',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],
		// REQ-DASH-032..034: publication-state actions on a single dashboard.
		// Registered alongside `fork` so the literal `publish` / `unpublish` /
		// `schedule` suffixes precede the group-scoped `{groupId}` wildcards.
		['name' => 'dashboardApi#publish', 'url' => '/api/dashboards/{uuid}/publish', 'verb' => 'POST',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],
		['name' => 'dashboardApi#unpublish', 'url' => '/api/dashboards/{uuid}/unpublish', 'verb' => 'POST',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],
		['name' => 'dashboardApi#schedule', 'url' => '/api/dashboards/{uuid}/schedule', 'verb' => 'POST',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],
		['name' => 'dashboardApi#cancelSchedule', 'url' => '/api/dashboards/{uuid}/schedule', 'verb' => 'DELETE',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],
		// REQ-DASH-038..044: per-language dashboard content variants.
		// All routes are anchored under `/api/dashboards/{uuid}/translations`
		// and registered BEFORE the wildcard / group-scoped routes so the
		// literal `translations` segment is never consumed by a wildcard.
		['name' => 'dashboardTranslationApi#list',
		 'url' => '/api/dashboards/{uuid}/translations', 'verb' => 'GET',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],
		['name' => 'dashboardTranslationApi#create',
		 'url' => '/api/dashboards/{uuid}/translations', 'verb' => 'POST',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],
		['name' => 'dashboardTranslationApi#update',
		 'url' => '/api/dashboards/{uuid}/translations/{lang}', 'verb' => 'PUT',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+', 'lang' => '[A-Za-z0-9_\-]+']],
		['name' => 'dashboardTranslationApi#destroy',
		 'url' => '/api/dashboards/{uuid}/translations/{lang}', 'verb' => 'DELETE',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+', 'lang' => '[A-Za-z0-9_\-]+']],
		['name' => 'dashboardTranslationApi#setPrimary',
		 'url' => '/api/dashboards/{uuid}/translations/{lang}/set-primary', 'verb' => 'POST',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+', 'lang' => '[A-Za-z0-9_\-]+']],
		// Read-side resolver — returns the dashboard payload plus the
		// matched translation envelope (REQ-DASH-039). Optional `?lang=`
		// query parameter overrides the user's Nextcloud locale.
		['name' => 'dashboardTranslationApi#resolved',
		 'url' => '/api/dashboards/{uuid}/resolved', 'verb' => 'GET',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],

		// REQ-ANLT-002: record a dashboard view event. Authed users only;
		// the controller short-circuits silently when the user has opted
		// out (REQ-ANLT-004) or analytics is globally disabled
		// (REQ-ANLT-005). Returns HTTP 204 on success, 404 when the
		// dashboard does not exist.
		['name' => 'dashboardApi#viewEvent', 'url' => '/api/dashboards/{uuid}/view-event', 'verb' => 'POST',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],

		// REQ-TANLT-002: record a tile click. Authed users only; the
		// controller short-circuits silently when the user has opted out
		// or analytics is globally disabled (same reused REQ-ANLT-003/004/005
		// gates as the dashboard view-event route above). Returns HTTP 204
		// on success, 404 when the placement does not exist. `placementId`
		// is constrained to digits so the router never confuses it with a
		// literal segment.
		['name' => 'tileAnalytics#recordClick', 'url' => '/api/tile-click/{placementId}', 'verb' => 'POST',
		 'requirements' => ['placementId' => '\d+']],
		// REQ-TANLT-003: lets the frontend hook know whether tracking is
		// currently active for the calling user, so it can suppress the
		// record call without re-implementing the gate logic client-side.
		['name' => 'tileAnalytics#config', 'url' => '/api/tile-analytics/config', 'verb' => 'GET'],

		// REQ-DASH-026: nested dashboard tree.
		['name' => 'dashboardApi#tree', 'url' => '/api/dashboards/tree', 'verb' => 'GET'],
		// REQ-DASH-027: slug-chain path resolution. The {path} placeholder
		// allows slashes so `/marketing/campaigns/q1` resolves verbatim.
		['name' => 'dashboardApi#byPath', 'url' => '/api/dashboards/by-path/{path}', 'verb' => 'GET',
		 'requirements' => ['path' => '.+']],

		// Group-shared dashboard CRUD (REQ-DASH-014). All five routes are
		// scoped to a single `groupId` (real Nextcloud group id or the
		// reserved literal `default`).
		['name' => 'dashboardApi#listGroup', 'url' => '/api/dashboards/group/{groupId}', 'verb' => 'GET',
		 'requirements' => ['groupId' => '[^/]+']],
		['name' => 'dashboardApi#createGroup', 'url' => '/api/dashboards/group/{groupId}', 'verb' => 'POST',
		 'requirements' => ['groupId' => '[^/]+']],
		// Default-flip endpoint (REQ-DASH-015). Body: {"uuid": "..."}.
		['name' => 'dashboardApi#setGroupDefault', 'url' => '/api/dashboards/group/{groupId}/default', 'verb' => 'POST',
		 'requirements' => ['groupId' => '[^/]+']],
		['name' => 'dashboardApi#getGroup', 'url' => '/api/dashboards/group/{groupId}/{uuid}', 'verb' => 'GET',
		 'requirements' => ['groupId' => '[^/]+', 'uuid' => '[A-Za-z0-9\-]+']],
		['name' => 'dashboardApi#updateGroup', 'url' => '/api/dashboards/group/{groupId}/{uuid}', 'verb' => 'PUT',
		 'requirements' => ['groupId' => '[^/]+', 'uuid' => '[A-Za-z0-9\-]+']],
		['name' => 'dashboardApi#deleteGroup', 'url' => '/api/dashboards/group/{groupId}/{uuid}', 'verb' => 'DELETE',
		 'requirements' => ['groupId' => '[^/]+', 'uuid' => '[A-Za-z0-9\-]+']],

		// Personal-scope endpoints (must come AFTER `/api/dashboards/...`
		// specific routes above to avoid wildcard hijack).
		['name' => 'dashboardApi#getActive', 'url' => '/api/dashboard', 'verb' => 'GET'],
		['name' => 'dashboardApi#create', 'url' => '/api/dashboard', 'verb' => 'POST'],
		['name' => 'dashboardApi#show', 'url' => '/api/dashboard/{id}', 'verb' => 'GET'],
		['name' => 'dashboardApi#update', 'url' => '/api/dashboard/{id}', 'verb' => 'PUT'],
		['name' => 'dashboardApi#delete', 'url' => '/api/dashboard/{id}', 'verb' => 'DELETE'],
		['name' => 'dashboardApi#activate', 'url' => '/api/dashboard/{id}/activate', 'verb' => 'POST'],

		// Dashboard editing-lock endpoints (REQ-LOCK-001..008).
		// Four verbs on a single lock resource URL plus the admin
		// `force-release` action. Registered BEFORE the personal-scope
		// `/api/dashboard/{id}` group so the literal `lock` segment
		// always wins against any wildcard. The `force-release` route
		// MUST precede the bare `lock` routes for the same reason.
		['name' => 'dashboardLockApi#forceRelease',
		 'url' => '/api/dashboards/{uuid}/lock/force-release', 'verb' => 'POST',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],
		['name' => 'dashboardLockApi#acquire', 'url' => '/api/dashboards/{uuid}/lock', 'verb' => 'POST',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],
		['name' => 'dashboardLockApi#heartbeat', 'url' => '/api/dashboards/{uuid}/lock', 'verb' => 'PUT',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],
		['name' => 'dashboardLockApi#release', 'url' => '/api/dashboards/{uuid}/lock', 'verb' => 'DELETE',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],
		['name' => 'dashboardLockApi#get', 'url' => '/api/dashboards/{uuid}/lock', 'verb' => 'GET',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],
		// Who edits a dashboard right now (building-edit-a-dashboard-together 1.1).
		['name' => 'dashboardPresenceApi#join', 'url' => '/api/dashboards/{uuid}/presence', 'verb' => 'POST',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],
		['name' => 'dashboardPresenceApi#leave', 'url' => '/api/dashboards/{uuid}/presence', 'verb' => 'DELETE',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],

		// Public-share management endpoints (REQ-PSHR-001..003). Owner-or-admin.
		// Registered BEFORE the wildcard `{id}` personal-scope routes above so the
		// literal `public-shares` segment wins in the router.
		['name' => 'publicShare#create',
		 'url' => '/api/dashboards/{uuid}/public-share', 'verb' => 'POST',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],
		['name' => 'publicShare#index',
		 'url' => '/api/dashboards/{uuid}/public-shares', 'verb' => 'GET',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],
		['name' => 'publicShare#destroy',
		 'url' => '/api/dashboards/{uuid}/public-shares/{id}', 'verb' => 'DELETE',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+', 'id' => '\d+']],
		// Public (anonymous) share render and unlock (REQ-PSHR-004, REQ-PSHR-005).
		// All #[PublicPage] + #[NoCSRFRequired] on the controller methods.
		// Registered BEFORE the deep-link catch-all at the bottom. `/s/{token}`
		// serves the anonymous read-only HTML page (page#publicShare); the SPA it
		// boots fetches its data from `/s/{token}/data` (publicShare#show). The
		// more-specific /data + /unlock segments are declared before the bare
		// token page route so they win in matching.
		['name' => 'publicShare#show', 'url' => '/s/{token}/data', 'verb' => 'GET',
		 'requirements' => ['token' => '[A-Za-z0-9]+']],
		['name' => 'publicShare#unlock', 'url' => '/s/{token}/unlock', 'verb' => 'POST',
		 'requirements' => ['token' => '[A-Za-z0-9]+']],
		// Public-live-widgets REQ-PSHR-011: a news, weather or live data widget's data on the shared page.
		['name' => 'publicWidget#share', 'url' => '/s/{token}/placements/{placementId}', 'verb' => 'GET',
		 'requirements' => ['token' => '[A-Za-z0-9]+', 'placementId' => '\d+']],
		['name' => 'page#publicShare', 'url' => '/s/{token}', 'verb' => 'GET',
		 'requirements' => ['token' => '[A-Za-z0-9]+']],
		// sharing-public-start-page REQ-PSP-002: the public start page signed-out
		// visitors land on. #[PublicPage]; falls back to the login form.
		['name' => 'page#start', 'url' => '/start', 'verb' => 'GET'],

		// Kiosk playlist management endpoints (REQ-KIOSK-002). Owner-or-admin,
		// `#[NoAdminRequired]` + service-layer per-dashboard guards. The literal
		// `kiosk/playlists` segments avoid any wildcard collision.
		['name' => 'kiosk#index', 'url' => '/api/kiosk/playlists', 'verb' => 'GET'],
		['name' => 'kiosk#create', 'url' => '/api/kiosk/playlists', 'verb' => 'POST'],
		['name' => 'kiosk#update', 'url' => '/api/kiosk/playlists/{id}', 'verb' => 'PUT',
		 'requirements' => ['id' => '\d+']],
		['name' => 'kiosk#destroy', 'url' => '/api/kiosk/playlists/{id}', 'verb' => 'DELETE',
		 'requirements' => ['id' => '\d+']],
		// Screen link of one dashboard, from its Sharing tab (REQ-KIOSK-006).
		// `#[NoAdminRequired]` + may-share guard in ScreenLinkController/KioskService.
		['name' => 'screenLink#show', 'url' => '/api/dashboards/{uuid}/screen-link', 'verb' => 'GET',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],
		['name' => 'screenLink#create', 'url' => '/api/dashboards/{uuid}/screen-link', 'verb' => 'POST',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],
		['name' => 'screenLink#destroy', 'url' => '/api/dashboards/{uuid}/screen-link', 'verb' => 'DELETE',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],
		// Public (anonymous) kiosk render (REQ-KIOSK-003). #[PublicPage] +
		// #[NoCSRFRequired] + shared `launchpad_share_access` throttle bucket.
		// Registered BEFORE the deep-link catch-all at the bottom.
		['name' => 'kiosk#render', 'url' => '/kiosk/{token}', 'verb' => 'GET',
		 'requirements' => ['token' => '[A-Za-z0-9]+']],
		// One entry, fetched by the player just before it shows it (REQ-KIOSK-004).
		['name' => 'kiosk#renderEntry', 'url' => '/kiosk/{token}/dashboards/{uuid}', 'verb' => 'GET',
		 'requirements' => ['token' => '[A-Za-z0-9]+', 'uuid' => '[A-Za-z0-9\-]+']],
		// Public-live-widgets REQ-PSHR-011: a news, weather or live data widget's data on the screen.
		['name' => 'publicWidget#kiosk', 'url' => '/kiosk/{token}/placements/{placementId}', 'verb' => 'GET',
		 'requirements' => ['token' => '[A-Za-z0-9]+', 'placementId' => '\d+']],

		// Dashboard sharing endpoints (REQ-SHARE-001..010).
		['name' => 'dashboardShareApi#index', 'url' => '/api/dashboard/{id}/shares', 'verb' => 'GET'],
		['name' => 'dashboardShareApi#create', 'url' => '/api/dashboard/{id}/shares', 'verb' => 'POST'],
		// Bulk replace — REQ-SHARE-009.
		['name' => 'dashboardShareApi#replace', 'url' => '/api/dashboard/{id}/shares', 'verb' => 'PUT'],
		['name' => 'dashboardShareApi#destroy', 'url' => '/api/dashboard/share/{shareId}', 'verb' => 'DELETE'],
		['name' => 'dashboardShareApi#searchSharees', 'url' => '/api/sharees', 'verb' => 'GET'],
		// Revoke all for recipient — REQ-SHARE-010.
		['name' => 'dashboardShareApi#revokeForRecipient',
		 'url' => '/api/sharees/{shareType}/{shareWith}', 'verb' => 'DELETE',
		 'requirements' => ['shareType' => '[^/]+', 'shareWith' => '[^/]+']],

		// Dashboard reaction endpoints (REQ-RXN-001..004). Routes use the
		// `{uuid}` segment so they nest cleanly under `/api/dashboards/`
		// — these come AFTER the `/api/dashboards/visible|active|fork`
		// specific routes above to avoid wildcard hijack. The
		// reactors-by-emoji route is registered before the simpler
		// summary route so the `/{emoji}/users` suffix is matched
		// before the parent path.
		['name' => 'dashboardReactionApi#getReactorsByEmoji',
		 'url' => '/api/dashboards/{uuid}/reactions/{emoji}/users', 'verb' => 'GET',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+', 'emoji' => '.+']],
		['name' => 'dashboardReactionApi#removeReaction',
		 'url' => '/api/dashboards/{uuid}/reactions/{emoji}', 'verb' => 'DELETE',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+', 'emoji' => '.+']],
		['name' => 'dashboardReactionApi#getReactions',
		 'url' => '/api/dashboards/{uuid}/reactions', 'verb' => 'GET',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],
		['name' => 'dashboardReactionApi#addReaction',
		 'url' => '/api/dashboards/{uuid}/reactions', 'verb' => 'POST',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],

		// The More menu's favourite dashboards (more-menu-favourites, REQ-SHELL-016).
		['name' => 'favouriteDashboardApi#star',
		 'url' => '/api/dashboards/{uuid}/favourite', 'verb' => 'POST',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],
		['name' => 'favouriteDashboardApi#unstar',
		 'url' => '/api/dashboards/{uuid}/favourite', 'verb' => 'DELETE',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],

		// A person's own arrangement of a dashboard somebody else owns
		// (dashboards-and-who-may-see-them REQ-DWMS-001, REQ-DWMS-002). The
		// id requirement is digits only, so these cannot swallow the
		// uuid-keyed dashboard routes above. DELETE is the reset, and it
		// removes the whole layer.
		['name' => 'personalLayerApi#show',
		 'url' => '/api/dashboards/{dashboardId}/personal-layer', 'verb' => 'GET',
		 'requirements' => ['dashboardId' => '\d+']],
		['name' => 'personalLayerApi#save',
		 'url' => '/api/dashboards/{dashboardId}/personal-layer', 'verb' => 'PUT',
		 'requirements' => ['dashboardId' => '\d+']],
		['name' => 'personalLayerApi#reset',
		 'url' => '/api/dashboards/{dashboardId}/personal-layer', 'verb' => 'DELETE',
		 'requirements' => ['dashboardId' => '\d+']],

		// Personal-settings REQ-PSET-003: every widget the caller hid, across
		// dashboards, for the settings dialog. Caller's own layers only.
		['name' => 'hiddenWidgetsApi#index',
		 'url' => '/api/personal-layer/hidden', 'verb' => 'GET'],
		['name' => 'hiddenWidgetsApi#showAgain',
		 'url' => '/api/personal-layer/hidden/{placementId}', 'verb' => 'DELETE',
		 'requirements' => ['placementId' => '\d+']],
		['name' => 'hiddenWidgetsApi#showAll',
		 'url' => '/api/personal-layer/hidden', 'verb' => 'DELETE'],

		// engagement-announcements: news items and notices. The literal
		// `/reach` and `/follows` routes come before `/{uuid}`.
		['name' => 'announcement#index', 'url' => '/api/announcements', 'verb' => 'GET'],
		['name' => 'announcement#create', 'url' => '/api/announcements', 'verb' => 'POST'],
		['name' => 'announcement#reach', 'url' => '/api/announcements/reach', 'verb' => 'GET'],
		// "Preview as": the people the targeting reaches, searched by name.
		['name' => 'announcement#people', 'url' => '/api/announcements/people', 'verb' => 'GET'],
		// REQ-ANN-008: every announcement for the Announcements tab; managers only.
		['name' => 'announcement#manage', 'url' => '/api/announcements/manage', 'verb' => 'GET'],
		['name' => 'announcementGroups#index', 'url' => '/api/announcements/groups', 'verb' => 'GET'],
		// D1: the groups delegated the announcements setting, for the Roles tab; administrators.
		['name' => 'announcementDelegation#index', 'url' => '/api/announcements/delegation', 'verb' => 'GET'],
		['name' => 'announcementRead#state', 'url' => '/api/announcements/read-state', 'verb' => 'GET'],
		// REQ-ANN-009: the announcements that came into view, batched after render.
		['name' => 'announcementRead#seen', 'url' => '/api/announcements/seen', 'verb' => 'POST'],
		// REQ-ANN-008: seen and confirmed per announcement on the tab's list; managers only.
		['name' => 'announcementRead#counts', 'url' => '/api/announcements/receipt-counts', 'verb' => 'GET'],
		['name' => 'announcementReaction#follow', 'url' => '/api/announcements/follows', 'verb' => 'POST'],
		['name' => 'announcementReaction#unfollow', 'url' => '/api/announcements/follows/{category}', 'verb' => 'DELETE'],
		['name' => 'announcement#show',
		 'url' => '/api/announcements/{uuid}', 'verb' => 'GET',
		 'requirements' => ['uuid' => '[0-9a-f\-]{36}']],
		['name' => 'announcement#update',
		 'url' => '/api/announcements/{uuid}', 'verb' => 'PUT',
		 'requirements' => ['uuid' => '[0-9a-f\-]{36}']],
		['name' => 'announcement#destroy',
		 'url' => '/api/announcements/{uuid}', 'verb' => 'DELETE',
		 'requirements' => ['uuid' => '[0-9a-f\-]{36}']],
		['name' => 'announcement#publish',
		 'url' => '/api/announcements/{uuid}/publish', 'verb' => 'POST',
		 'requirements' => ['uuid' => '[0-9a-f\-]{36}']],
		// REQ-ANN-002: likes and comments, stored by Nextcloud's comments service.
		['name' => 'announcementReaction#comments',
		 'url' => '/api/announcements/{uuid}/comments', 'verb' => 'GET',
		 'requirements' => ['uuid' => '[0-9a-f\-]{36}']],
		['name' => 'announcementReaction#comment',
		 'url' => '/api/announcements/{uuid}/comments', 'verb' => 'POST',
		 'requirements' => ['uuid' => '[0-9a-f\-]{36}']],
		['name' => 'announcementReaction#like',
		 'url' => '/api/announcements/{uuid}/like', 'verb' => 'POST',
		 'requirements' => ['uuid' => '[0-9a-f\-]{36}']],
		// REQ-ANN-007: "I have read this" and the author's read confirmations.
		['name' => 'announcementRead#confirm',
		 'url' => '/api/announcements/{uuid}/read', 'verb' => 'POST',
		 'requirements' => ['uuid' => '[0-9a-f\-]{36}']],
		['name' => 'announcementRead#receipts',
		 'url' => '/api/announcements/{uuid}/receipts', 'verb' => 'GET',
		 'requirements' => ['uuid' => '[0-9a-f\-]{36}']],
		// REQ-ANN-007/-009: the check or the x confirms; Send reminder, once a day.
		['name' => 'announcementRead#confirmVia',
		 'url' => '/api/announcements/{uuid}/confirm', 'verb' => 'POST',
		 'requirements' => ['uuid' => '[0-9a-f\-]{36}']],
		['name' => 'announcementManager#remind',
		 'url' => '/api/announcements/{uuid}/remind', 'verb' => 'POST',
		 'requirements' => ['uuid' => '[0-9a-f\-]{36}']],
		['name' => 'announcementReaction#unlike',
		 'url' => '/api/announcements/{uuid}/like', 'verb' => 'DELETE',
		 'requirements' => ['uuid' => '[0-9a-f\-]{36}']],

		// The shipped reports (dashboards-and-who-may-see-them REQ-DWMS-003).
		['name' => 'reportApi#index', 'url' => '/api/reports', 'verb' => 'GET'],
		['name' => 'reportApi#run', 'url' => '/api/reports/{reportId}', 'verb' => 'GET',
		 'requirements' => ['reportId' => '[a-z0-9-]+']],
		['name' => 'reportApi#save', 'url' => '/api/reports/{reportId}/dashboard', 'verb' => 'POST',
		 'requirements' => ['reportId' => '[a-z0-9-]+']],

		// Mandatory-read acknowledgement endpoints (REQ-ACK-002..006).
		// The `/report/{announcementKey}/csv` route is registered BEFORE the
		// plain report route so the `/csv` suffix is matched first, and both
		// come before the literal `/pending` and root POST routes.
		['name' => 'acknowledgement#reportCsv',
		 'url' => '/api/acknowledgements/report/{announcementKey}/csv', 'verb' => 'GET',
		 'requirements' => ['announcementKey' => '[A-Za-z0-9\-]+']],
		['name' => 'acknowledgement#report',
		 'url' => '/api/acknowledgements/report/{announcementKey}', 'verb' => 'GET',
		 'requirements' => ['announcementKey' => '[A-Za-z0-9\-]+']],
		// REQ-ACK-008: the widgets that ask for confirmation, on the Announcements tab.
		['name' => 'announcementManager#widgets',
		 'url' => '/api/acknowledgements/widgets', 'verb' => 'GET'],
		['name' => 'acknowledgement#pending',
		 'url' => '/api/acknowledgements/pending', 'verb' => 'GET'],
		['name' => 'acknowledgement#acknowledge',
		 'url' => '/api/acknowledgements', 'verb' => 'POST'],

		// Dashboard versioning endpoints (REQ-VERS-001..009).
		// `{uuid}` is the dashboard UUID; `{versionNumber}` is the integer
		// version number. Routes are registered BEFORE the personal
		// `/api/dashboard/{id}` PUT/DELETE handlers because they share
		// the literal `/api/dashboards/...` prefix with the visible /
		// tree / fork routes higher up; they MUST stay grouped under
		// the plural `/api/dashboards/` namespace.
		['name' => 'dashboardVersionApi#listVersions',
		 'url' => '/api/dashboards/{uuid}/versions', 'verb' => 'GET',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],
		['name' => 'dashboardVersionApi#createVersion',
		 'url' => '/api/dashboards/{uuid}/versions', 'verb' => 'POST',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],
		['name' => 'dashboardVersionApi#fetchVersion',
		 'url' => '/api/dashboards/{uuid}/versions/{versionNumber}', 'verb' => 'GET',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+', 'versionNumber' => '\d+']],
		['name' => 'dashboardVersionApi#restoreVersion',
		 'url' => '/api/dashboards/{uuid}/versions/{versionNumber}/restore', 'verb' => 'POST',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+', 'versionNumber' => '\d+']],

		// Widget endpoints
		['name' => 'widgetApi#listAvailable', 'url' => '/api/widgets', 'verb' => 'GET'],
		['name' => 'widgetApi#getItems', 'url' => '/api/widgets/items', 'verb' => 'GET'],
		// REQ-NEWS-003: news widget items endpoint. Registered BEFORE the
		// wildcard `/api/widgets/{placementId}` PUT/DELETE routes so the
		// literal `news` segment is matched first by Symfony's router.
		['name' => 'widgetApi#newsItems', 'url' => '/api/widgets/news/{placementId}/items', 'verb' => 'GET',
		 'requirements' => ['placementId' => '\d+']],
		['name' => 'widgetApi#addWidget', 'url' => '/api/dashboard/{dashboardId}/widgets', 'verb' => 'POST'],
		['name' => 'widgetApi#addTile', 'url' => '/api/dashboard/{dashboardId}/tile', 'verb' => 'POST'],
		// launcher-bookmark-import REQ-BMI-001: chosen browser bookmarks as containers and tiles.
		['name' => 'bookmarkImport#import', 'url' => '/api/dashboard/{dashboardId}/tiles/import', 'verb' => 'POST'],
		// REQ-CAL-003: calendar widget events endpoint. Registered BEFORE
		// the wildcard `/api/widgets/{placementId}` PUT/DELETE so the
		// literal `calendar` segment is matched first.
		['name' => 'widgetApi#calendarEvents',
		 'url' => '/api/widgets/calendar/{placementId}/events', 'verb' => 'GET',
		 'requirements' => ['placementId' => '\d+']],
		// REQ-CAL-002: list the user's calendars for the config-form picker.
		['name' => 'widgetApi#calendars', 'url' => '/api/widgets/calendar/calendars', 'verb' => 'GET'],
		// REQ-VID-005: parse and validate a video URL typed into the widget form.
		['name' => 'videoParse#parse', 'url' => '/api/widgets/video/parse', 'verb' => 'POST'],
		// REQ-VID-006: the streaming address of a video placement's Nextcloud file, for its viewer.
		['name' => 'videoWidget#file',
		 'url' => '/api/widgets/video/{placementId}/file', 'verb' => 'GET',
		 'requirements' => ['placementId' => '\d+']],
		['name' => 'widgetApi#updatePlacement', 'url' => '/api/widgets/{placementId}', 'verb' => 'PUT'],
		['name' => 'widgetApi#removePlacement', 'url' => '/api/widgets/{placementId}', 'verb' => 'DELETE'],

		// Tile endpoints
		['name' => 'tileApi#index', 'url' => '/api/tiles', 'verb' => 'GET'],
		// REQ-DISC-001: the apps in the caller's own app menu, to place as tiles.
		['name' => 'tileApi#discover', 'url' => '/api/tiles/discover', 'verb' => 'GET'],
		['name' => 'tileApi#foundServices', 'url' => '/api/tiles/found-services', 'verb' => 'GET'],
		['name' => 'tileApi#create', 'url' => '/api/tiles', 'verb' => 'POST'],
		['name' => 'tileApi#update', 'url' => '/api/tiles/{id}', 'verb' => 'PUT'],
		['name' => 'tileApi#destroy', 'url' => '/api/tiles/{id}', 'verb' => 'DELETE'],
		// launcher-tile-launch-types D3: the .rdp file of a remote-desktop tile,
		// for a caller who may view the tile's dashboard.
		['name' => 'tileLaunch#rdp', 'url' => '/api/tiles/{placementId}/rdp', 'verb' => 'GET',
		 'requirements' => ['placementId' => '\d+']],

		// Conditional rules endpoints
		['name' => 'ruleApi#getRules', 'url' => '/api/widgets/{placementId}/rules', 'verb' => 'GET'],
		['name' => 'ruleApi#addRule', 'url' => '/api/widgets/{placementId}/rules', 'verb' => 'POST'],
		['name' => 'ruleApi#updateRule', 'url' => '/api/rules/{ruleId}', 'verb' => 'PUT'],
		['name' => 'ruleApi#deleteRule', 'url' => '/api/rules/{ruleId}', 'verb' => 'DELETE'],

		// conditional-visibility-editor: read-only, non-persisting
		// "preview as audience/date" — #[NoAdminRequired] on
		// VisibilityPreviewController::preview().
		['name' => 'visibilityPreview#preview', 'url' => '/api/visibility/preview', 'verb' => 'POST'],
		// #97: the groups a visibility rule may name; every group for an
		// administrator, the caller's own for anyone else.
		['name' => 'visibilityGroups#index', 'url' => '/api/visibility/groups', 'verb' => 'GET'],

		// Role-feature permissions (REQ-RFP-001..010). Admin-only — the
		// controller calls `requireAdmin()` on every method. Sits with
		// the rest of the admin-scoped routes; the duplicate
		// admin#listTemplates / admin#getSettings / resource#upload
		// entries from the PR's original routes diff were dropped here
		// because they already live in dev under the same names.
		['name' => 'roleFeaturePermissionApi#listPermissions',  'url' => '/api/role-feature-permissions', 'verb' => 'GET'],
		['name' => 'roleFeaturePermissionApi#savePermission',   'url' => '/api/role-feature-permissions', 'verb' => 'POST'],
		['name' => 'roleFeaturePermissionApi#deletePermission', 'url' => '/api/role-feature-permissions/{id}', 'verb' => 'DELETE',
		 'requirements' => ['id' => '\d+']],
		['name' => 'roleFeaturePermissionApi#listLayoutDefaults',  'url' => '/api/role-layout-defaults', 'verb' => 'GET'],
		['name' => 'roleFeaturePermissionApi#saveLayoutDefault',   'url' => '/api/role-layout-defaults', 'verb' => 'POST'],
		['name' => 'roleFeaturePermissionApi#deleteLayoutDefault', 'url' => '/api/role-layout-defaults/{id}', 'verb' => 'DELETE',
		 'requirements' => ['id' => '\d+']],

		// File creation endpoint (REQ-LBN-004) — link-button-widget
		// createFile flow. POST-only; validates filename, dir, and the
		// admin-configured extension allow-list before touching storage.
		['name' => 'file#createFile', 'url' => '/api/files/create', 'verb' => 'POST'],
		// integrations-office-tiles: the office tile pack and a new file from an office app's blank template.
		['name' => 'officeTiles#list', 'url' => '/api/office-tiles', 'verb' => 'GET'],
		['name' => 'officeTiles#create', 'url' => '/api/office-tiles/create', 'verb' => 'POST'],

		// Files widget endpoints (REQ-FLS-003, REQ-FLS-007, REQ-FLS-008).
		// All three are scoped to a placement id so the controller can
		// re-read the placement's `widgetContent` JSON and re-validate
		// per-viewer permission on every request.
		['name' => 'filesWidget#contents',
		 'url' => '/api/widgets/files/{placementId}/contents', 'verb' => 'GET',
		 'requirements' => ['placementId' => '\d+']],
		['name' => 'filesWidget#upload',
		 'url' => '/api/widgets/files/{placementId}/upload', 'verb' => 'POST',
		 'requirements' => ['placementId' => '\d+']],
		['name' => 'filesWidget#destroy',
		 'url' => '/api/widgets/files/{placementId}/files/{fileId}', 'verb' => 'DELETE',
		 'requirements' => ['placementId' => '\d+', 'fileId' => '\d+']],

		// Resource endpoints (REQ-RES-001..008).
		// Specific routes precede the wildcard `/resource/{filename}`
		// route so that any future addition of `/resource/...` paths
		// stays unambiguous. The non-OCS `/resource/{filename}`
		// streamer is intentionally NOT under `/api/...` because it
		// returns binary bytes, not a JSON envelope.
		['name' => 'resource#upload', 'url' => '/api/resources', 'verb' => 'POST'],
		// Raw multipart upload — REQ-RES-014. Admin-only (same security as the
		// base64 endpoint above); accepts a single `file` multipart field with
		// no base64 so large images/GIFs never become a huge in-browser string.
		// Registered before the wildcard `/resource/{filename}` streamer.
		['name' => 'resource#uploadMultipart', 'url' => '/api/resources/upload', 'verb' => 'POST'],
		// Resource listing — REQ-RES-007. Logged-in user only (no admin
		// gate); the listed names are already referenced from rendered
		// dashboards so admin gating would lock dashboards out of their
		// own assets.
		['name' => 'resourceServe#listResources', 'url' => '/api/resources', 'verb' => 'GET'],
		// Public resource serving — REQ-RES-006. NON-OCS plain web
		// route returning a StreamResponse with extension-derived
		// Content-Type and a one-year immutable cache header. The
		// `[^/]+` requirement on {filename} blocks path traversal at
		// the routing layer (the controller also re-checks for
		// defence in depth).
		['name' => 'resourceServe#getResource', 'url' => '/resource/{filename}', 'verb' => 'GET',
		 'requirements' => ['filename' => '[^/]+']],

		// Template gallery (REQ-TMPL-014). `gallery` is logged-in-user only
		// (not admin). Registered BEFORE the personal `/api/dashboard/{id}`
		// routes so the literal `templates/gallery` segment wins in the
		// router (Symfony first-match).
		['name' => 'template#gallery', 'url' => '/api/templates/gallery', 'verb' => 'GET'],

		// Admin endpoints
		// Templates LaunchPad ships with (REQ-TMPL-018). Registered BEFORE
		// the `/api/admin/templates/{id}` wildcard routes so the literal
		// `shipped` segment wins.
		['name' => 'adminShippedTemplate#index', 'url' => '/api/admin/templates/shipped', 'verb' => 'GET'],
		['name' => 'adminShippedTemplate#install',
		 'url' => '/api/admin/templates/shipped/{id}/install', 'verb' => 'POST',
		 'requirements' => ['id' => '[a-z0-9\\-]+']],
		// Update an installed shipped template in place (REQ-TMPL-020).
		['name' => 'adminShippedTemplate#update',
		 'url' => '/api/admin/templates/shipped/{id}/update', 'verb' => 'POST',
		 'requirements' => ['id' => '[a-z0-9\\-]+']],
		['name' => 'admin#listTemplates', 'url' => '/api/admin/templates', 'verb' => 'GET'],
		['name' => 'admin#createTemplate', 'url' => '/api/admin/templates', 'verb' => 'POST'],
		// Preview-image upload — REQ-TMPL-017. Registered BEFORE the
		// `/api/admin/templates/{id}` wildcard routes so the literal
		// `{uuid}/preview-image` suffix matches first.
		['name' => 'admin#uploadTemplatePreviewImage', 'url' => '/api/admin/templates/{uuid}/preview-image', 'verb' => 'POST',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],
		// Admin template re-sync (REQ-RESYNC-001). Registered BEFORE the
		// `/api/admin/templates/{id}` wildcard routes so the literal
		// `{id}/resync` suffix matches first, same as preview-image above.
		['name' => 'admin#resyncTemplate', 'url' => '/api/admin/templates/{id}/resync', 'verb' => 'POST'],
		['name' => 'admin#getTemplate', 'url' => '/api/admin/templates/{id}', 'verb' => 'GET'],
		['name' => 'admin#updateTemplate', 'url' => '/api/admin/templates/{id}', 'verb' => 'PUT'],
		['name' => 'admin#deleteTemplate', 'url' => '/api/admin/templates/{id}', 'verb' => 'DELETE'],
		// Activity reporting on named people (dashboards-and-who-may-see-them REQ-DWMS-005/006):
		// off until an administrator turns it on with a purpose; anybody reads their own.
		['name' => 'activityReport#report', 'url' => '/api/activity-report', 'verb' => 'GET'],
		['name' => 'activityReport#export', 'url' => '/api/activity-report/export', 'verb' => 'GET'],
		['name' => 'activityReport#policy', 'url' => '/api/admin/activity-reporting', 'verb' => 'GET'],
		['name' => 'activityReport#updatePolicy', 'url' => '/api/admin/activity-reporting', 'verb' => 'PUT'],
		// Recent colleague activity (dashboards-and-who-may-see-them REQ-DWMS-007): the caller's
		// own activity stream, minus their own actions and what they may no longer see.
		['name' => 'colleagueActivity#index', 'url' => '/api/colleague-activity', 'verb' => 'GET'],
		// The signed-in person's open OpenProject work packages, through the
		// official OpenProject integration (work-packages-widget REQ-WP-001).
		['name' => 'workPackages#index', 'url' => '/api/work-packages', 'verb' => 'GET'],
		// Storage use per workspace and service (dashboards-and-who-may-see-them REQ-DWMS-010):
		// administrators only, with a twelve-month series and the removable total.
		['name' => 'storageReport#report', 'url' => '/api/admin/storage-report', 'verb' => 'GET'],
		['name' => 'storageReport#export', 'url' => '/api/admin/storage-report/export', 'verb' => 'GET'],
		// Status reports (dashboards-and-who-may-see-them REQ-DWMS-004): the product prefills,
		// a person may rewrite the rating and the summary, the kept report records which is which.
		['name' => 'statusReport#draft', 'url' => '/api/status-reports/draft', 'verb' => 'POST'],
		['name' => 'statusReport#keep', 'url' => '/api/status-reports', 'verb' => 'POST'],
		['name' => 'admin#getSettings', 'url' => '/api/admin/settings', 'verb' => 'GET'],
		['name' => 'admin#updateSettings', 'url' => '/api/admin/settings', 'verb' => 'PUT'],
		// REQ-SHARE-015: who may share (Everyone, Only these groups, Nobody) and the public-link switch.
		['name' => 'sharingPolicy#update', 'url' => '/api/admin/sharing-policy', 'verb' => 'PUT'],
		// REQ-SHARE-016: where a leaver's dashboards go.
		['name' => 'sharingPolicy#updateLeaverHandover', 'url' => '/api/admin/leaver-handover', 'verb' => 'PUT'],

		// Admin conditional-visibility overview (Beheer ▸ Versioning &
		// Audit). Admin-only via #[AuthorizedAdminSetting]. Literal URL —
		// no wildcard collision.
		['name' => 'adminWidgetRules#index', 'url' => '/api/admin/widgets/with-rules', 'verb' => 'GET'],

		// ADR-023 action-authorization matrix. Admin-only via
		// #[AuthorizedAdminSetting] on the controller methods.
		['name' => 'actionMatrix#getMatrix', 'url' => '/api/admin/action-matrix', 'verb' => 'GET'],
		['name' => 'actionMatrix#setMatrix', 'url' => '/api/admin/action-matrix', 'verb' => 'PUT'],

		// Global footer settings (REQ-FTR-001, REQ-FTR-010). Both
		// admin-only via runtime `IGroupManager::isAdmin` check inside
		// the controller. The PUT verb is a partial-patch contract —
		// only keys present in the body are mutated.
		['name' => 'admin#getFooterSettings', 'url' => '/api/admin/footer-settings', 'verb' => 'GET'],
		['name' => 'admin#updateFooterSettings', 'url' => '/api/admin/footer-settings', 'verb' => 'PUT'],

		// Administrator CSS, cleaned and scoped on save (REQ-THM-003).
		['name' => 'adminSettings#showCustomCss', 'url' => '/api/admin/custom-css', 'verb' => 'GET'],
		['name' => 'adminSettings#updateCustomCss', 'url' => '/api/admin/custom-css', 'verb' => 'PUT'],
		['name' => 'adminSettings#updateDashboardCustomCss', 'url' => '/api/admin/custom-css/dashboards/{uuid}', 'verb' => 'PUT'],

		// Admin group-priority order endpoints (REQ-ASET-012,
		// REQ-ASET-013, REQ-ASET-014). Both admin-only via runtime
		// `IGroupManager::isAdmin` check inside the controller.
		['name' => 'adminSettings#listGroups', 'url' => '/api/admin/groups', 'verb' => 'GET'],
		['name' => 'adminSettings#updateGroupOrder', 'url' => '/api/admin/groups', 'verb' => 'POST'],
		// sharing-public-start-page REQ-PSP-001: choose the public link signed-out visitors see.
		['name' => 'publicStart#show', 'url' => '/api/admin/public-start', 'verb' => 'GET'],
		['name' => 'publicStart#update', 'url' => '/api/admin/public-start', 'verb' => 'PUT'],
		// REQ-IMG-006: the external hosts image widgets may load from.
		['name' => 'imageHost#show', 'url' => '/api/admin/image-hosts', 'verb' => 'GET'],
		['name' => 'imageHost#update', 'url' => '/api/admin/image-hosts', 'verb' => 'PUT'],
		// REQ-ASET-021: the outside websites launchpad may embed or fetch from.
		['name' => 'allowedSites#show', 'url' => '/api/admin/allowed-sites', 'verb' => 'GET'],
		['name' => 'allowedSites#update', 'url' => '/api/admin/allowed-sites', 'verb' => 'PUT'],
		['name' => 'discoverableServices#show', 'url' => '/api/admin/discoverable-services', 'verb' => 'GET'],
		['name' => 'discoverableServices#update', 'url' => '/api/admin/discoverable-services', 'verb' => 'PUT'],

		// Dashboard export / import (REQ-EXIM-002..004). Both admin-only
		// via runtime `IGroupManager::isAdmin` check inside the
		// controller; the routes carry no CSRF token because the import
		// path accepts multipart uploads from CLI tools as well as the
		// admin UI.
		['name' => 'admin#export', 'url' => '/api/admin/export', 'verb' => 'POST'],
		['name' => 'admin#import', 'url' => '/api/admin/import', 'verb' => 'POST'],

		// People widget (REQ-PPL-003). Paginated user-directory endpoint
		// for the `people` LaunchPad widget. Authenticated users only;
		// returns `{users, total, hasMore}` with offset-based pagination.
		['name' => 'peopleWidget#getUsers', 'url' => '/api/people', 'verb' => 'GET'],
		// REQ-PPL-014: the people widget's New colleagues selection.
		['name' => 'newColleagues#getNew', 'url' => '/api/people/new', 'verb' => 'GET'],

		// Search shortcuts (search-ai-prefix-shortcuts REQ-QSP-001): admin list.
		['name' => 'adminSettings#listSearchShortcuts', 'url' => '/api/admin/search-shortcuts', 'verb' => 'GET'],
		['name' => 'adminSettings#saveSearchShortcuts', 'url' => '/api/admin/search-shortcuts', 'verb' => 'PUT'],

		// Custom profile fields (REQ-PEX-001, REQ-PEX-002): own values for
		// every signed-in person, definitions for administrators.
		// launcher-app-catalogue: the approved apps a user may see and a request
		// for a missing one (REQ-ACAT-002/003), and the admin side (REQ-ACAT-001/004).
		['name' => 'catalogue#index', 'url' => '/api/catalogue', 'verb' => 'GET'],
		['name' => 'catalogue#request', 'url' => '/api/catalogue/requests', 'verb' => 'POST'],
		// The assistant line of Add widget (widget-picker-board-sync, REQ-WDG-045).
		['name' => 'widgetProposal#assistant', 'url' => '/api/widget-picker/assistant', 'verb' => 'GET'],
		['name' => 'widgetProposal#propose', 'url' => '/api/widget-picker/proposal', 'verb' => 'POST'],
		['name' => 'adminCatalogue#index', 'url' => '/api/admin/catalogue', 'verb' => 'GET'],
		['name' => 'adminCatalogue#create', 'url' => '/api/admin/catalogue', 'verb' => 'POST'],
		['name' => 'adminCatalogue#setManagerGroup', 'url' => '/api/admin/catalogue/settings', 'verb' => 'PUT'],
		['name' => 'adminCatalogue#approve', 'url' => '/api/admin/catalogue/requests/{uuid}/approve', 'verb' => 'POST'],
		['name' => 'adminCatalogue#decline', 'url' => '/api/admin/catalogue/requests/{uuid}/decline', 'verb' => 'POST'],
		['name' => 'adminCatalogue#update', 'url' => '/api/admin/catalogue/{uuid}', 'verb' => 'PUT'],
		['name' => 'adminCatalogue#destroy', 'url' => '/api/admin/catalogue/{uuid}', 'verb' => 'DELETE'],
		['name' => 'profileFields#getOwn', 'url' => '/api/profile-fields/me', 'verb' => 'GET'],
		['name' => 'profileFields#saveOwn', 'url' => '/api/profile-fields/me', 'verb' => 'PUT'],
		['name' => 'profileFields#getDefinitions', 'url' => '/api/profile-fields/definitions', 'verb' => 'GET'],
		['name' => 'profileFields#saveDefinitions', 'url' => '/api/profile-fields/definitions', 'verb' => 'PUT'],

		// Setup wizard endpoints (REQ-WIZ-008, REQ-WIZ-009, REQ-WIZ-003).
		// Admin-only via runtime `IGroupManager::isAdmin` check inside the
		// controller. The state endpoint also drives the "Run setup wizard"
		// banner gate on the admin page; the storage endpoint persists the
		// Step 2 choice immediately on `Next`.
		['name' => 'admin#getWizardState', 'url' => '/api/admin/setup-wizard/state', 'verb' => 'GET'],
		['name' => 'admin#completeWizard', 'url' => '/api/admin/setup-wizard/complete', 'verb' => 'POST'],

		// Confluence HTML export importer (REQ-CFLI-001..012). Admin-only
		// via runtime `IGroupManager::isAdmin` check inside the
		// controller. The dry-run route MUST precede the bare /confluence
		// route so the literal `dry-run` segment matches before the
		// import handler claims it.
		['name' => 'confluenceImport#dryRun',
		 'url' => '/api/admin/import/confluence/dry-run', 'verb' => 'POST'],
		['name' => 'confluenceImport#import',
		 'url' => '/api/admin/import/confluence', 'verb' => 'POST'],

		// Admin role-assignment endpoints (REQ-ROLE-004, REQ-ROLE-006).
		// All NC-admin-gated via `requireAdmin()` inside the controller.
		['name' => 'admin#listRoles', 'url' => '/api/admin/roles', 'verb' => 'GET'],
		['name' => 'admin#createRole', 'url' => '/api/admin/roles', 'verb' => 'POST'],
		['name' => 'admin#deleteRole', 'url' => '/api/admin/roles/{id}', 'verb' => 'DELETE',
		 'requirements' => ['id' => '\d+']],
		// Self-introspection endpoint — any authenticated user.
		['name' => 'admin#getMyRole', 'url' => '/api/me/role', 'verb' => 'GET'],

		// Dashboard metadata-fields admin registry (REQ-MDFL-001..003).
		// All admin-only via runtime `IGroupManager::isAdmin` check.
		['name' => 'metadataAdmin#listFields', 'url' => '/api/admin/metadata-fields', 'verb' => 'GET'],
		['name' => 'metadataAdmin#createField', 'url' => '/api/admin/metadata-fields', 'verb' => 'POST'],
		['name' => 'metadataAdmin#getField', 'url' => '/api/admin/metadata-fields/{id}', 'verb' => 'GET',
		 'requirements' => ['id' => '\d+']],
		['name' => 'metadataAdmin#updateField', 'url' => '/api/admin/metadata-fields/{id}', 'verb' => 'PUT',
		 'requirements' => ['id' => '\d+']],
		['name' => 'metadataAdmin#deleteField', 'url' => '/api/admin/metadata-fields/{id}', 'verb' => 'DELETE',
		 'requirements' => ['id' => '\d+']],

		// Dashboard metadata read/write per dashboard
		// (REQ-MDFL-004..006, REQ-MDFL-008). Specific routes already
		// declared above precede the wildcard `{id}` patterns; the
		// `{uuid}/metadata` URLs cannot collide with them because the
		// `metadata` literal is unique to this capability.
		// Field definitions for every logged-in user (the Details tab).
		['name' => 'dashboardMetadata#fields', 'url' => '/api/metadata-fields', 'verb' => 'GET'],
		['name' => 'dashboardMetadata#getMetadata', 'url' => '/api/dashboards/{uuid}/metadata', 'verb' => 'GET'],
		['name' => 'dashboardMetadata#setMetadata', 'url' => '/api/dashboards/{uuid}/metadata', 'verb' => 'PUT'],

		// Dashboard view-analytics admin endpoints (REQ-ANLT-006..010).
		// All admin-only via runtime `IGroupManager::isAdmin` check
		// inside the controller. The literal `top` and `summary` /
		// `export` segments precede the `{uuid}` wildcard so the router
		// matches them before falling through to the per-dashboard
		// breakdown endpoint.
		['name' => 'analytics#topDashboards', 'url' => '/api/admin/analytics/dashboards/top', 'verb' => 'GET'],
		['name' => 'analytics#instanceSummary', 'url' => '/api/admin/analytics/summary', 'verb' => 'GET'],
		['name' => 'analytics#exportCsv', 'url' => '/api/admin/analytics/export', 'verb' => 'GET'],
		// The Retention card of board LpAdminAnalytics (REQ-ANLT-009).
		['name' => 'analytics#retention', 'url' => '/api/admin/analytics/retention', 'verb' => 'GET'],
		['name' => 'analytics#updateRetention', 'url' => '/api/admin/analytics/retention', 'verb' => 'PUT'],
		['name' => 'analytics#dashboardDetail', 'url' => '/api/admin/analytics/dashboards/{uuid}', 'verb' => 'GET',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],

		// Tile usage-analytics admin endpoints (REQ-TANLT-004..005) — a
		// strict downward extension of the dashboard view-analytics admin
		// endpoints above. All admin-only via ADR-023 action authorization
		// inside the controller. The literal `top` and `export` segments
		// and the `by-dashboard` prefix precede any wildcard so the router
		// never confuses them.
		['name' => 'tileAnalytics#topTiles', 'url' => '/api/admin/analytics/tiles/top', 'verb' => 'GET'],
		['name' => 'tileAnalytics#exportCsv', 'url' => '/api/admin/analytics/tiles/export', 'verb' => 'GET'],
		['name' => 'tileAnalytics#dashboardBreakdown',
		 'url' => '/api/admin/analytics/tiles/by-dashboard/{uuid}', 'verb' => 'GET',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],

		// Background feed-refresh trigger (REQ-FRJ-010). Admin-only via
		// runtime `IGroupManager::isAdmin` check inside the controller.
		['name' => 'admin#refreshFeedsNow', 'url' => '/api/admin/feeds/refresh-now', 'verb' => 'POST'],

		// Orphaned-data cleanup admin endpoints (REQ-CLN-004, REQ-CLN-005).
		// Both routes admin-only via runtime `IGroupManager::isAdmin`
		// check inside `AdminCleanupController::requireAdmin()`. Mounted
		// under `/api/admin/cleanup/...` to mirror the existing
		// `/api/admin/...` admin surface.
		['name' => 'adminCleanup#scan', 'url' => '/api/admin/cleanup/scan', 'verb' => 'GET'],
		['name' => 'adminCleanup#purge', 'url' => '/api/admin/cleanup/purge', 'verb' => 'POST'],
		// Public embed render route (embedded-analytics, REQ-EMB-002/003/007/008):
		// the token is checked by EmbedTokenMiddleware, the subject by EmbedController.
		['name' => 'embed#render', 'url' => '/embed/{subjectType}/{subjectId}', 'verb' => 'GET'],
		['name' => 'embed#data', 'url' => '/embed/{subjectType}/{subjectId}/data', 'verb' => 'GET'],
		// The embed SDK bundles, served with the app (embedded-analytics task 24): public and cacheable.
		['name' => 'embedSdk#bundle', 'url' => '/embed-sdk/{file}', 'verb' => 'GET'],
		// Embed tokens (embedded-analytics, REQ-EMB-001/008/009): admin-only.
		['name' => 'embedTokenApi#index', 'url' => '/api/embed-tokens', 'verb' => 'GET'],
		['name' => 'embedTokenApi#create', 'url' => '/api/embed-tokens', 'verb' => 'POST'],
		['name' => 'embedTelemetryApi#show', 'url' => '/api/embed-settings/telemetry', 'verb' => 'GET'],
		['name' => 'embedTelemetryApi#update', 'url' => '/api/embed-settings/telemetry', 'verb' => 'PUT'],
		['name' => 'embedTokenApi#show', 'url' => '/api/embed-tokens/{id}', 'verb' => 'GET'],
		['name' => 'embedTokenApi#update', 'url' => '/api/embed-tokens/{id}', 'verb' => 'PUT'],
		['name' => 'embedTokenApi#revoke', 'url' => '/api/embed-tokens/{id}/revoke', 'verb' => 'POST'],
		['name' => 'embedTokenApi#unrevoke', 'url' => '/api/embed-tokens/{id}/unrevoke', 'verb' => 'POST'],
		['name' => 'embedTokenApi#reissue', 'url' => '/api/embed-tokens/{id}/re-issue', 'verb' => 'POST'],
		['name' => 'embedTokenApi#purgeCache', 'url' => '/api/embed-tokens/{id}/purge-cache', 'verb' => 'POST'],
		['name' => 'embedTokenApi#usage', 'url' => '/api/embed-tokens/{id}/usage', 'verb' => 'GET'],
		// Tenant themes (embedded-analytics, REQ-EMB-005): admin-only.
		['name' => 'tenantThemeApi#index', 'url' => '/api/tenant-themes', 'verb' => 'GET'],
		['name' => 'tenantThemeApi#create', 'url' => '/api/tenant-themes', 'verb' => 'POST'],
		['name' => 'tenantThemeApi#update', 'url' => '/api/tenant-themes/{id}', 'verb' => 'PUT'],
		['name' => 'tenantThemeApi#destroy', 'url' => '/api/tenant-themes/{id}', 'verb' => 'DELETE'],

		// The former organisation menu: 410 Gone for one release, naming the
		// dashboard its Menu widget is on (menu-widget, REQ-MENU-013).
		['name' => 'adminOrgNavigation#getOrgNavigation',
		 'url' => '/api/admin/org-navigation', 'verb' => 'GET'],
		['name' => 'adminOrgNavigation#updateOrgNavigation',
		 'url' => '/api/admin/org-navigation', 'verb' => 'PUT'],

		// Dashboard bulk operations (REQ-BULK-001..011). Admin-only via
		// runtime `IGroupManager::isAdmin` check inside the controller;
		// the all-or-nothing permission pre-check + per-request size cap
		// enforcement live in BulkOperationService.
		['name' => 'adminBulk#bulkDelete',
		 'url' => '/api/admin/dashboards/bulk-delete', 'verb' => 'POST'],
		['name' => 'adminBulk#bulkMove',
		 'url' => '/api/admin/dashboards/bulk-move', 'verb' => 'POST'],
		['name' => 'adminBulk#bulkStatus',
		 'url' => '/api/admin/dashboards/bulk-status', 'verb' => 'POST'],
		['name' => 'adminBulk#bulkReindex',
		 'url' => '/api/admin/dashboards/bulk-reindex', 'verb' => 'POST'],

		// Demo showcases (REQ-DEMO-002..006). Admin-only via runtime
		// `IGroupManager::isAdmin` check inside the controller. The
		// install / destroy routes carry the showcase ID as a path
		// segment with `[a-z0-9\-]+` requirement so curl typos surface
		// as routing 404s rather than reaching the controller.
		['name' => 'adminDemoShowcases#index',
		 'url' => '/api/admin/demo-showcases', 'verb' => 'GET'],
		['name' => 'adminDemoShowcases#install',
		 'url' => '/api/admin/demo-showcases/{id}/install', 'verb' => 'POST',
		 'requirements' => ['id' => '[a-z0-9\-]+']],
		['name' => 'adminDemoShowcases#destroy',
		 'url' => '/api/admin/demo-showcases/{id}', 'verb' => 'DELETE',
		 'requirements' => ['id' => '[a-z0-9\-]+']],

		// Attention feed: what the user's apps declare as needing attention
		// (REQ-ATT-002). Declarations only; the widget runs the counts.
		['name' => 'attention#sources', 'url' => '/api/attention/sources', 'verb' => 'GET'],

		// Weather widget — cached reading for one placement (REQ-WEATHER-001).
		// View-time ACL guarded in the controller; never returns the provider
		// API key or raw provider URL.
		['name' => 'weather#show', 'url' => '/api/weather/{placementId}', 'verb' => 'GET',
		 'requirements' => ['placementId' => '\d+']],

		// Live-data tile widget — cached, resolved value for one placement
		// (REQ-LIVETILE-003). View-time ACL guarded in the controller; never
		// returns the source URL, headers, or credentials. The two
		// multi-segment routes below are registered BEFORE the single-segment
		// `{placementId}` route so a literal `connector/status` /
		// `validate-source` path is never mistaken for a numeric placement id.
		['name' => 'liveTile#connectorStatus', 'url' => '/api/livetile/connector/status', 'verb' => 'GET'],
		['name' => 'liveTile#validateSource', 'url' => '/api/livetile/validate-source', 'verb' => 'POST'],
		['name' => 'liveTile#show', 'url' => '/api/livetile/{placementId}', 'verb' => 'GET',
		 'requirements' => ['placementId' => '\d+']],

		// Iframe-embed widget — save-time allow-list validation
		// (REQ-IFRAME-002). No per-placement data endpoint: the browser
		// embeds the target URL directly, config lives in `widgetContent`.
		['name' => 'iframe#validateUrl', 'url' => '/api/iframe/validate-url', 'verb' => 'POST'],
		// Server-side framing-refusal check (REQ-IFRAME-003) — the browser
		// cannot detect an X-Frame-Options / frame-ancestors block, so the
		// widget asks the server before rendering the iframe.
		['name' => 'iframe#checkFramable', 'url' => '/api/iframe/framable', 'verb' => 'POST'],

		// Scheduled exports (scheduled-exports tasks 10-11): CRUD, run now,
		// preview, run history and retry. Owner-or-admin checked in the service.
		['name' => 'scheduledExport#index', 'url' => '/api/exports', 'verb' => 'GET'],
		['name' => 'scheduledExport#create', 'url' => '/api/exports', 'verb' => 'POST'],
		['name' => 'scheduledExport#show', 'url' => '/api/exports/{id}', 'verb' => 'GET', 'requirements' => ['id' => '[A-Za-z0-9\\-]+']],
		['name' => 'scheduledExport#update', 'url' => '/api/exports/{id}', 'verb' => 'PATCH', 'requirements' => ['id' => '[A-Za-z0-9\\-]+']],
		['name' => 'scheduledExport#destroy', 'url' => '/api/exports/{id}', 'verb' => 'DELETE', 'requirements' => ['id' => '[A-Za-z0-9\\-]+']],
		['name' => 'scheduledExport#run', 'url' => '/api/exports/{id}/run', 'verb' => 'POST', 'requirements' => ['id' => '[A-Za-z0-9\\-]+']],
		['name' => 'scheduledExport#preview', 'url' => '/api/exports/{id}/preview', 'verb' => 'POST', 'requirements' => ['id' => '[A-Za-z0-9\\-]+']],
		['name' => 'scheduledExport#runs', 'url' => '/api/exports/{id}/runs', 'verb' => 'GET', 'requirements' => ['id' => '[A-Za-z0-9\\-]+']],
		['name' => 'scheduledExport#showRun', 'url' => '/api/exports/{id}/runs/{runId}', 'verb' => 'GET', 'requirements' => ['id' => '[A-Za-z0-9\\-]+', 'runId' => '[A-Za-z0-9\\-]+']],
		['name' => 'scheduledExport#retry', 'url' => '/api/exports/{id}/runs/{runId}/retry', 'verb' => 'POST', 'requirements' => ['id' => '[A-Za-z0-9\\-]+', 'runId' => '[A-Za-z0-9\\-]+']],

		// Service health ping — cached online/offline/degraded badge for one
		// placement (REQ-HPING-003). View-time ACL guarded in the controller;
		// never returns the health URL, headers, or upstream response body.
		// The literal `validate` route is registered BEFORE the single-segment
		// `{placementId}` route so it is never mistaken for a numeric placement id.
		['name' => 'healthPing#validate', 'url' => '/api/health-ping/validate', 'verb' => 'POST'],
		['name' => 'healthPing#show', 'url' => '/api/health-ping/{placementId}', 'verb' => 'GET',
		 'requirements' => ['placementId' => '\d+']],

		// Resolve a dashboard's canonical slug-chain path (used by the
		// frontend for outbound URL sync after a sidebar switch).
		// Registered BEFORE the catch-all deep-link route so the literal
		// `/api/dashboards/{uuid}/path` segment is matched first.
		// The drill-down path report over a dashboard's filter events (REQ-CWF-010).
		['name' => 'filterEventReport#report', 'url' => '/api/dashboards/{uuid}/filter-events/report', 'verb' => 'GET',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],
		['name' => 'dashboardApi#computePath', 'url' => '/api/dashboards/{uuid}/path', 'verb' => 'GET',
		 'requirements' => ['uuid' => '[A-Za-z0-9\-]+']],

		// Deep-link slug-chain → dashboard. MUST be the last route in the
		// table so every literal `/api/...` and explicit page route is
		// matched first. The negative-lookahead requirement keeps this
		// catch-all from swallowing API requests if a future API route is
		// inadvertently added below. It also leaves `/resource/...` alone:
		// a server that decodes `%2F` (nginx) turns
		// `/resource/..%2F..%2Fetc%2Fpasswd` into a path the leaf-only
		// `/resource/{filename}` route does not match, and that request must
		// be a 404, not the workspace (REQ-RES-006).
		['name' => 'page#deepLink', 'url' => '/{deepLink}', 'verb' => 'GET',
		 'requirements' => ['deepLink' => '(?!(?:api|resource)(?:/|$)).+']],
	],
]);

# The dashboard discussion becomes a widget

## Why
The Talk discussion of a dashboard (openregister-leaf-integrations, REQ-LEAF-002) is a fixed panel the page renders
above the grid on every shared or group dashboard once OpenRegister and Talk are installed. The owner cannot place,
size or remove it, and on the organisation dashboard "Today" it shows an empty "No conversation linked to this
dashboard yet" box above the hero. Pages are manifest configuration over configurable widgets (Ruben van der Linde,
16 Dec 2026), so the discussion is a widget like any other.

## What changes
- **Widget type `discussion`** ("Discussion", nl "Discussie"): renders the open dashboard's Talk conversation through
  the same integration leaf (`CnIntegrationTab`, integration `talk`, register `launchpad`, schema `dashboard`, object
  the dashboard's uuid) and the same access chain (`DashboardDiscussionMirror`, `PermissionService::canViewDashboard()`;
  a revoked user is refused by OpenRegister). Placed, sized and removed like any widget; on no dashboard unless added.
- **Picker**: offered only when OpenRegister and Talk are both enabled for the viewer (`requiresApp: 'spreed'` plus the
  new `requiresAlso: ['openregister']`); the first-paint shell follows the same rule (`FirstPaintPage::REQUIRES_ALSO`).
- **Not shared**: on a dashboard that is not shared or collaborative the widget says that a discussion needs a shared
  dashboard and requests nothing. With the Sharing tab's switch off (REQ-LEAF-006) it says the conversation is
  switched off. The empty state of a linked dashboard without a conversation stays; the leaf offers starting one when
  the integration supports it.
- **The fixed panel is removed** from `Views.vue`; the page provides `dashboardDiscussionContext` (the open dashboard,
  the dashboards shared with the reader, the reader's id) to the widget instead.
- **Seeds**: none relied on the panel (it showed on every shared dashboard), so no seed gains the widget.

## Out of scope
The server side of the leaf (register.d overlay, `DashboardDiscussionMirror`, the listener) is unchanged.

Synced into the living dashboard-talk-leaf spec (REQ-LEAF-002 renamed and rewritten, REQ-LEAF-004 updated). Checked on a seeded instance with Talk on 27 Dec 2026: on the group dashboard "Vandaag" a placed discussion widget first said the conversation was switched off in the Sharing tab. With the conversation switched on, it showed that no conversation was linked yet. Once a Talk group room for the dashboard existed, it rendered that room. A user outside the dashboard's groups does not reach the dashboard, and the leaf answers that user 404.

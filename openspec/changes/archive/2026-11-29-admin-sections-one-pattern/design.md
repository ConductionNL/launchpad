# Design: admin-sections-one-pattern

## Where the pattern lives

`AdminSettings.vue` already renders the tab strip and lazy-loads one component per tab. The pattern is not a new
component: every tab component is rebuilt from `CnSettingsSection` (nextcloud-vue), the component General already uses,
so the card, its h2, its description line and its footer come from one place. The tab components keep their stores and
endpoints; what changes is their template.

## Decisions

- D1. `CnSettingsSection` is the only container on an admin tab. It takes `title`, `description`, an optional `help`
  link and a footer slot for the Save button. A tab that has one logical feature has one card; Controls has one card per
  block it has today (Health, Metrics, Export and import, Bulk actions, Confluence import, Legacy widgets, Clean up,
  Embed usage, External image hosts, App catalogue), as `LpBeheerOnderhoud` draws them.
- D2. Save semantics follow REQ-ASET-008: a card with settings ends in Save and stores on Save only. A card that is a
  list with per-row actions (playlists, templates, group dashboards, demo data, announcements) has no Save; its row
  actions store at once, after a confirmation when they delete. The label is always "Save" (nl "Opslaan"); the
  per-block names ("Save registry", "Save start page", "Save image hosts", "Save profile fields") go.
- D3. Lists are `<table>` with a header row (`CnDataTable` where the app already has it); the last column holds the
  row's actions as small secondary buttons, destructive ones in the error colour. Lists that scale with the number of
  groups (Roles matrix, Sharing group order, Group dashboards) get the filter field the board draws
  (`LpBeheerGroepsdashboards`) and show display names.
- D4. Form controls: `NcSelect` with `inputLabel` for every select; `NcCheckboxRadioSwitch type="switch"` for a boolean
  that changes behaviour; plain check boxes only inside a form for a new item (Profile fields' three options); radio
  cards (the two-column cards of `LpAankondigingBewerken` Soort) for a choice of two to four kinds; `NcTextField` for
  text and number; `NcDateTimePickerNative` for dates.
- D5. Editing one item opens the dialog shell (`CnDialog` of nextcloud-vue, decision 29 Nov 2026): announcement
  (`LpAankondigingBewerken`), playlist (`LpKioskAfspeellijst`), detail field and profile field (the form of
  `LpBeheerDetailvelden` / `LpBeheerProfielvelden` with the row's values), template (existing dialog), embed token
  (existing dialog). Adding an item uses the inline form the board draws (Detail fields, Profile fields, Allowed
  websites) or the same dialog with an empty form (announcement, playlist).
- D6. Announcement dialog: `AnnouncementForm.vue` moves from the tab's body into `AnnouncementDialog.vue`
  (`src/dialogs/`), opened by `AdminAnnouncementsTab.vue`; the URL fragment stays `#announcements/<uuid>` so a link
  still opens the dialog over the list. Width 960 px, form 480 px plus preview 320 px; under 760 px the preview
  stacks under the form.
- D7. The buildiq button is injected by the shared admin head (nextcloud-vue `CnAdminPageHeader`, from the app
  manifest's `editUrl`). The head takes `showEdit` and admin settings pages pass false; the default stays true for
  app pages. A grep over every Conduction app's admin settings for the `cn_edit` link closes the item fleet-wide.
- D8. The General tab renders its content inside its `tabpanel` like every other tab (today it renders after the tab
  container), so the a11y structure is one shape too.
- D9. Anchors follow the tab labels: `#versions-analytics` and `#controls` are the canonical fragments;
  `#versioning-audit` and `#operations` keep opening the same tabs (REQ-ADM-033 redirects).

## Risks

- Pixel checks against the current General board will not move; the other eleven tabs change bounding boxes, and
  e2e specs that locate h3 headings on those tabs move to the card titles.
- Sharing's top block saves at once today; under D2 it gains a Save and stops autosaving, which an e2e on
  `#sharing` must follow.

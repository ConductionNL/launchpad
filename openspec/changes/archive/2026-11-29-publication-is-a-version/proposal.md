---
kind: spec
depends_on: []
chain: []
---

# Proposal: publication-is-a-version

## Why

Ruben's review of 29 November 2026, launchpad item 62 (and his addition of the same afternoon on viewing an older
version). Today a dashboard has a publication status of its own (`publication_status`, REQ-DASH-031) next to its
versions, and every Save of edit mode or of the settings window is visible to every reader at once (REQ-VERS-010).
There is no draft a colleague cannot see yet, nothing tells the editor what the readers see, and the Versions tab
does not say which version is live.

Ruben: publication is tied to versions. Exactly one version of a dashboard is published at a time; every change goes
into a draft version until that draft is published; publishing the draft can be scheduled (goes live on, comes down
on). While a person works in a draft, in edit mode or in the dashboard settings, a warning bar says they work in a
draft colleagues do not see yet, with Publish (and schedule). People must be able to view an older version on the
page and restore it from a bar.

Boards are canon. Design-system PR feat/launchpad-publication-is-a-version draws `LpPublicatie` (the Publication
tab), `LpConcept` (the draft bar in its four situations), `LpVersieBekijken` (viewing an older version with its bar),
and amends `LpVersies` (Status column, View per version), `LpVersieTerugzetten` and the short Publication dialog on
`LpDashboardInstellingen` (restoring makes a draft).

## What changes

- **dashboards**: REQ-DASH-031..036 (publication state) are replaced by REQ-PUB-001..006: the published version,
  the one draft, scheduling on the version, readers always get the published version, who may publish, and the
  migration. REQ-SCHEDUI-001 is rewritten to `LpPublicatie`. REQ-PUB-007 adds the draft bar (`LpConcept`).
- **dashboard-versioning**: REQ-VERSUI-001 and REQ-VERSUI-003 follow `LpVersies` (status badges, View, restore makes a
  draft); REQ-VERS-006 never prunes the published, scheduled or draft version; REQ-VERSUI-006 adds viewing an older
  version with its bar (`LpVersieBekijken`); REQ-VERS-010 says what a version holds (every language variant).
- **dashboard-language-content**: one line in REQ-LANGUI-002: readers see the published version's variant.

## Decisions taken in this change (for Ruben to confirm or flip)

1. **The working copy is the draft.** The dashboard row, its placements and its language rows stay the thing edit
   mode and the settings write to. Every Save still writes one version (REQ-VERS-010). The newest version is the
   draft whenever it is not the published one. No second set of placement tables.
2. **Readers get the published version's snapshot.** Colleagues, the start page, kiosk, public share and embeds
   render the published version's stored snapshot, never the working copy. Editors (owner, administrators, members
   who may change the dashboard) see the working copy with the draft bar.
3. **One draft, one published, per dashboard, across all languages.** Language variants share one widget tree
   today; a version holds every variant, publishing publishes them all. No per-language publication.
4. **Who may publish stays owner or administrator** (REQ-DASH-032). An editor who may not publish sees the bar
   without buttons and who can publish.
5. **A dashboard nobody else can see publishes on Save.** A personal dashboard with no share, public link, kiosk
   link, embed token or group audience has no readers to protect, so its Save publishes at once and no bar nags.
   The moment it gains a reader (first share, publish of a public link), the draft flow starts.
6. **Comes down on takes the dashboard offline for everyone**; nothing older comes back. Publishing again is a
   deliberate act.
7. **Restore makes a draft**, from the Versions tab and from the viewing bar alike; it never publishes by itself.
8. **Viewing an older version is for whoever may open the Versions tab** (owner, administrators, editors who may
   change the dashboard). A plain reader has no Versions tab and `?version=` answers 403 for them, so drafts and old
   content stay private.
9. **Scheduling is a property of the draft version**: `publish_at` on the version that will go live, `unpublish_at`
   on the version that is live. Lazy materialisation on read stays the correctness contract (REQ-DASH-034).
10. **No data loss in the migration**: the three old columns stay one release, every dashboard gets a version to
    point at (created at upgrade when it has none), and the old status maps onto the pointers.

## Scope

Spec only. The build is a separate change after this one and the boards merge. Group dashboards, templates and
their copies follow the same model; the template re-sync (REQ-RESYNC-001) writes a draft on the copy.

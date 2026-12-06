---
kind: spec
depends_on: []
chain: []
---

# Proposal: widget-texts-per-language

## Why

Ruben's review of 29 November 2026, launchpad item 63, asked what "language" does on a dashboard. Today
(`dashboard-language-content`) every language variant is a row in `oc_launchpad_dash_translations` with its own
name, description and a full `widgetTreeJson` copy. The copy is never rendered: the workspace, kiosk, public share
and embed all read the live placements, and the Languages tab edits only name and description. So a second language
meant a second layout nobody could edit and nobody saw.

Ruben's decision (DECISIONS, 29 Nov ~15:20 CET): ONE widget tree per dashboard. Every widget text field holds a value
per language, edited in the widget window behind a language switch (board `launchpad/LpWidgetInstellen`), rendered in
the reader's Nextcloud language with the primary language as fallback. Dashboard name and description per language
stay. The per-language tree copies are folded into the one tree without data loss, then retired.

The field shape, the switch in the window, the shared field and the resolver come from nextcloud-vue change
`translatable-widget-text-fields` (REQ-TWT-001 to 006). This change covers what launchpad owns: storage, the reader's
language on every render path, the fold, the retirement, the Languages tab and the versions.

## What changes

New capability `widget-texts-per-language`:

- **REQ-WTL-001 (added)**: storage. Content paths hold the map in place; the column texts (`customTitle`,
  `tileTitle`, `acknowledgementPrompt`) keep the primary value in their column and the other languages in one JSON
  column `text_translations`. The API speaks one shape (plain string or map) on every placement field.
- **REQ-WTL-002 (added)**: the primary language is the primary translation row; a plain string is its value; promoting
  another language first pins every plain string to the old primary.
- **REQ-WTL-003 (added)**: resolution per render path: workspace, first paint, quick search, kiosk, public share,
  public start page, embed, exports and MCP, each with its reader language rule.
- **REQ-WTL-004 (added)**: the fold of the per-language tree copies into the one tree, matching widgets by id, and what
  happens to a widget that exists in only one language's copy.
- **REQ-WTL-005 (added)**: `widgetTreeJson` retired with a 410 window, the column dropped one release later.
- **REQ-WTL-006 (added)**: the Languages tab as `LpDashboardInstellingen` draws it: completeness per language, a new
  language starts empty, removing a language removes its widget texts after confirmation.
- **REQ-WTL-007 (added)**: per-language values live inside the one versioned tree: a draft, a version and a restore
  cover every language at once, and the version snapshot carries the name and description rows too.
- **REQ-WTL-008 (added)**: which launchpad-only widget types and fields are translatable, next to nextcloud-vue's list.

In `dashboard-language-content`:

- **REQ-DASH-038 (modified)**: the row holds name, description, language and primary; no widget tree.
- **REQ-DASH-040 (modified)**: creating a variant copies no tree; `copyFrom` copies name and description only.
- **REQ-DASH-041 (modified)**: updating a variant touches name and description; `widgetTreeJson` answers 410.
- **REQ-LANGUI-001 (modified)**: the tab as the board draws it, with completeness, no "copy from".

## Relation to publication-is-a-version

Another design agent writes `publication-is-a-version` (drafts and versions) at the same time. This change keeps every
per-language value inside the placements, which are the one tree that a draft, a version and a publication hold. So a
draft is a draft of all languages, a version restores all languages, and a published version shows every reader the
same tree in their language. Nothing language-specific is versioned or published separately. The only language data
outside the tree, the name and description per language, is included in the version snapshot (REQ-WTL-007) so that
rule stays true.

## Out of scope

Automatic translation of widget texts. A language switch for the reader on the page: the reader's Nextcloud language
decides, `?lang=` stays for kiosk, share and embed links.

---
kind: code
depends_on: []
chain: []
---

# Proposal: header-search-is-core

## Why

Ruben saw the workplace search field on /apps/deck/upcoming but not on /apps/launchpad/start. The audits of 29 Nov 2026
(page-specific shell overrides V1, shell differences per page, first row) found the cause in LaunchPad:

- `src/main.js` calls `mountHeaderSearch()` on every LaunchPad page. `src/utils/headerSearchField.js`
  `resolveSearchField()` creates `input.lp-header-search-field` before core's `.unified-search-input__button` and marks
  the header `.lp-header-search-host`.
- The unscoped style in `src/components/HeaderSearchDropdown.vue` hides core's button with `display: none !important`
  and draws the input for Nextcloud's old coloured bar: 34 px high, radius 8 px, no border, no magnifier.
- thematiq draws the workplace field (352 x 44, radius 22 px, border, 18 px magnifier, 15 px muted label) on core's
  button, so on LaunchPad the field is gone and a bare box stands in its place; the "Meetings" pin runs into it.
- Behaviour differs as well: on LaunchPad typing opens a results list under the field (REQ-SRCH-013); on every other
  page the field opens Nextcloud's search dialog.

Ruben's decision of 29 Nov 2026 (rule of 28 Nov: no page differs from another in the shell): LaunchPad stops replacing
Nextcloud's top bar search field. The same field and the same Nextcloud search dialog work on every page. LaunchPad's
dashboards and widgets reach people through its unified search provider, which it already registers
(`lib/Search/LaunchPadSearchProvider.php`, REQ-SRCH-001 to REQ-SRCH-012) and which already returns the detail line
("Shared by Marieke Jansen · 14 widgets") the list showed.

## What changes

`nc-unified-search-integration`:

- **REMOVED REQ-SRCH-013** (the top bar search shows its results under the field), with the reason and the migration.
- **ADDED REQ-SRCH-014** LaunchPad leaves the top bar's search field to Nextcloud: no LaunchPad page hides, replaces,
  wraps or restyles core's field; the field on /apps/launchpad/start has the same box, icon, label and behaviour as on
  /apps/deck/upcoming.
- **ADDED REQ-SRCH-015** Dashboards and widgets are found from every page through Nextcloud's search dialog, with the
  provider's detail line, and open the dashboard (or the widget's placement) when chosen.

Code that goes when this is built: `mountHeaderSearch` and its call in `src/main.js`, `src/utils/headerSearchMount.js`,
`src/utils/headerSearchField.js`, `src/components/HeaderSearchDropdown.vue` (with its unscoped style),
`src/services/headerSearch.js`, their unit tests and `tests/e2e/header-search-dropdown.spec.ts`, and the strings only
they use. The `searchShortcuts` initial state stays: the search widget reads it (tile-quick-search REQ-SPX-002).

## Later, if wanted: results under the field belong in thematiq

Board LpWerkplek draws a results list under the top bar's field. If Ruben wants that list back, it is a shell feature
and belongs in thematiq for every page: a real input in the workplace field, next to thematiq's `js/search-placeholder.js`,
fed by Nextcloud's unified search API. LaunchPad would then add nothing to the top bar; its provider and its shortcuts
reach the list through that API. That needs its own changes in thematiq (workplace layout) and here, and it is not part
of this change.

## Impact

- Users: on LaunchPad the top bar's field looks and works as on every other page; typing opens Nextcloud's search
  dialog, where Dashboards is one group. The shortcut tip ("Tip: type !top to search TOPdesk directly") is no longer
  shown in the top bar; shortcuts keep working in the search widget and the Workspace quick search (REQ-SPX-002).
- thematiq: none. Its field words (`SearchPlaceholderService`, the theme map's `launchpad` entry "Search dashboards,
  widgets and apps") keep working, now on core's button.
- Boards: LpWerkplek draws the list under the field. It needs a redraw without the list (follow-up for the design
  agent), or a thematiq board if the list moves there.
- Translations: the strings only the list used go from every shipped locale.

## Out of scope

- The search placeholder words per app (thematiq, decided as designed).
- Provider ranking, matching and permission rules (REQ-SRCH-002 to REQ-SRCH-012 stay as they are).
- Search widgets and the Workspace quick search on the canvas (tile-quick-search).

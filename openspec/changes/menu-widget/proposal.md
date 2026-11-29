---
kind: spec
depends_on: []
chain: []
---

# Proposal: menu-widget

## Why

Ruben's review of 29 November 2026, launchpad item 54. The organisation menu is an organisation-wide rail set by the
administrator on the Organisation menu tab (`navigation-editor-org`): one tree per language in app data, a global
position, and a panel drawn beside every dashboard. That makes the menu a property of the installation. Ruben's
decision: the menu is a widget. A Menu widget holds its own tree and sits on a dashboard like every other widget; an
organisation-wide menu is that widget on an organisation-wide dashboard, a team menu is the same widget on the team's
dashboard. The existing Menu widget (`menu-widget`, REQ-MENU-001 to 011) already renders a three-level tree in three
styles; it lacks the groups per item, the keyboard-complete tree editor and the shape the boards draw.

Boards are canon. Design-system PR #1231 draws `LpMenuWidget` (the widget on the group dashboard Intranet
medewerkers, once as a bar and once as a tree, with the groups per item filtering what Sanne sees) and
`LpMenuWidgetInstellen` (its configuration in the dialog shell per `LpWidgetInstellen`: Inhoud with the title and the
tree editor, Opmaak with the style, the active-item mark, icons and open headings). The Organisation menu tab is gone
(`admin-sections-one-pattern` drops it from the tab strip).

## What changes

In `menu-widget`:

- **REQ-MENU-001 (modified)**: an item gains `groupVisibility` (group ids, null for everyone) and `openInNewTab`; the
  widget has a title; the styles are named Tree, Bar and Mega menu on the board (`tree`, `dropdown`, `megamenu` in
  the content).
- **REQ-MENU-009 (modified)**: the configuration dialog as `LpMenuWidgetInstellen` draws it: one row per item with
  handle, level indent, icon picker, label, address, groups and a row menu; drag and Alt+arrows move and nest.
- **REQ-MENU-012 (added)**: items are filtered by the reader's groups on the server before the widget renders, so a
  hidden item never reaches a reader it is not for.
- **REQ-MENU-013 (added)**: the migration of the organisation menu into a Menu widget, without data loss.

In `navigation-editor-org`:

- **REQ-ONAV-004, REQ-ONAV-005, REQ-ONAV-007, REQ-ONAV-010 (removed)**: no global position, no org-nav panel beside
  the dashboards, no admin editor, no mobile rail. **REQ-ONAV-001, REQ-ONAV-002, REQ-ONAV-003 (removed)** once the
  migration has run: the tree files and their endpoints go; the migration keeps a copy of the files.
- REQ-ONAV-006 (icons), REQ-ONAV-009 (active item), REQ-ONAV-011 (URL sanitisation) and REQ-ONAV-012 (i18n) are
  already duplicated by REQ-MENU-010, REQ-MENU-006 and REQ-MENU-008; they are removed with the capability and the Menu
  widget's versions stay.

## Not on the boards

Per-language trees: the organisation menu kept one tree per language (nl, en). The Menu widget holds one tree; the
migration makes one widget per non-empty language file, titled with the language when there are two, as REQ-MENU-013
says. The footer (contact, links, disclaimer) was on the same tab; it is not a menu and moves to the General tab's
"Footer" card unchanged.

## Scope

Spec only. The build is a separate change after this one and the boards are merged; it runs after
`admin-sections-one-pattern` task 1 (the tab strip), and its migration runs before the Organisation menu endpoints
are removed.

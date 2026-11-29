# Delta: menu-widget

## MODIFIED Requirements

### Requirement: REQ-MENU-001 Widget registration and default structure

The system MUST register a widget `type: 'menu'` in `widgetRegistry.js` (board `LpMenuWidget`, review 29 Nov 2026,
item 54) with default `widgetContent` shape:

```json
{
  "title": "Menu",
  "items": [],
  "style": "tree",
  "showIcons": true,
  "expandedByDefault": true,
  "activeItemHighlight": "background"
}
```

The `items` array MUST support objects with:
- `id` (string, uuid, required): stable identity of the item, kept across moves
- `label` (string, required): display text
- `url` (string, optional): destination URL (internal route or external URL); an item without a url is a heading
- `icon` (string, optional): icon identifier (MDI name or URL, follows REQ-MENU-010)
- `openInNewTab` (boolean, default false): the link opens in a new tab with `rel="noopener noreferrer"` and shows the
  external-link icon after its label
- `groupVisibility` (string[] or null, default null): the Nextcloud group ids that see the item and its children;
  null means everyone (REQ-MENU-012)
- `children` (array of items, optional): up to 2 levels of nesting allowed

The styles are `tree` ("Tree", nl "Boom": headings with their items under them, in a column), `dropdown` ("Bar", nl
"Balk": one row, a heading folds out) and `megamenu` ("Mega menu": one row, a heading opens a panel with everything
under it). `orientation` is no longer offered: `tree` is vertical, the other two horizontal; stored content with an
`orientation` keeps validating and the value is ignored. The widget shows its `title` as the widget heading and, under
the tree, the line "You only see the items for your groups" (nl "Je ziet alleen de onderdelen voor jouw groepen") when
any item of the full tree carries `groupVisibility`.

An organisation-wide menu is this widget on an organisation-wide dashboard; a team menu is the same widget on the
team's dashboard. There is no organisation-wide menu outside a dashboard (`navigation-editor-org` removed).

#### Scenario: Widget registers with default config

- GIVEN the widget system initializes
- WHEN a dashboard creator opens the Add widget window
- THEN the menu widget MUST appear in the widget picker
- AND selecting it MUST populate `widgetContent` with the default shape above

#### Scenario: Hierarchical item structure

- GIVEN content `{items: [{id: 'a', label: 'Parent', url: 'https://example.com', children: [{id: 'b', label: 'Child', url: '/route'}]}]}`
- WHEN the widget renders
- THEN the parent and child items MUST both display
- AND the child MUST be nested under the parent visually and in the DOM tree

#### Scenario: Twice on one dashboard, as the board draws

- GIVEN the group dashboard Intranet medewerkers holds a menu widget with style `dropdown` at the top and one with
  style `tree` at the left (board `LpMenuWidget`)
- WHEN Sanne opens the dashboard
- THEN the top widget is one row of its first-level items with a chevron on the headings, and the left widget is the
  tree with its headings open, the active item marked with a background, and the external-link icon on items that
  open in a new tab

### Requirement: REQ-MENU-009 Add/edit form with drag-and-drop editor

The menu form in the widget set-up dialog (board `LpMenuWidgetInstellen`, in the one dialog shell with the kicker
"<dashboard>" and the title "Configure widget: Menu", nl "Widget instellen: Menu") MUST have the two parts every
widget has:

1. **Content** (nl "Inhoud"): the widget title, and "Items" (nl "Onderdelen"), one ordered list with one row per item
   at every level. A row MUST show a drag handle, an indent of one step per level (`aria-level`), the icon picker
   (REQ-MENU-010; "icon" placeholder when none), the label field, the address field with the placeholder "Address,
   empty for a heading", the groups select (REQ-MENU-012; "Everyone" when null) and a row menu with Up, Down, Level up,
   Level down, Add item below, Open in new tab and Remove. Dragging a row at its handle MUST move it, also under
   another item; Alt with ArrowUp or ArrowDown on a focused row MUST move it among its siblings, Alt+ArrowRight MUST
   nest it under the previous sibling, Alt+ArrowLeft MUST lift it to its parent's level; every move MUST announce
   "Moved to position n of m under <parent>" to assistive technology. Level down, Add item below and a drop that would
   make a fourth level MUST be refused and the row menu entries disabled, with the hint "Three levels is the maximum"
   (nl "Drie niveaus is het maximum"). Under the list: "Add item" (nl "Onderdeel toevoegen").
2. **Appearance** (nl "Opmaak"): the style as three radio cards (Tree, Bar, Mega menu, with the one-line hints of the
   board), "Mark the active item" (background, underline, left bar, none), the switch "Show icons" and the switch
   "Show headings open" (tree only).

When editing an existing widget, all fields MUST pre-fill from `editingWidget.content`. The footer is Cancel and Save.

#### Scenario: Config section controls all fields

- GIVEN the form is open for a widget with nine items on three levels
- THEN Content shows the title and nine rows with their indent, icon, label, address, groups and row menu, and
  Appearance shows the three style cards, the mark select and the two switches
- AND changes MUST update the content before save

#### Scenario: Drag-and-drop reorders items

- GIVEN a tree editor with two top-level items [A, B]
- WHEN the user drags A below B
- THEN the order in `items` MUST reverse to [B, A]

#### Scenario: Nest with the keyboard

- GIVEN top-level items [A, B]
- WHEN the user focuses B and presses Alt+ArrowRight
- THEN B MUST become the first child of A and "Moved to position 1 of 1 under A" MUST be announced
- AND Alt+ArrowLeft MUST lift it back after A

#### Scenario: Depth validation prevents overly nested drops

- GIVEN an item that already has 2 ancestors
- WHEN the user opens its row menu
- THEN Level down and Add item below MUST be disabled with the hint "Three levels is the maximum"
- AND dropping another item under it MUST be refused

#### Scenario: Groups per item

- GIVEN the row "Woo-verzoeken"
- WHEN the user picks "Team informatie" in its groups select and saves
- THEN the item's `groupVisibility` MUST be `['team-informatie']`

#### Scenario: Icon picker per item

- GIVEN the tree editor with an item
- WHEN the user clicks the icon button
- THEN an icon picker MUST appear (reusing link-button-widget's icon resolution)
- AND the user MUST be able to select or upload an icon

## ADDED Requirements

### Requirement: REQ-MENU-012 Items are filtered by the reader's groups on the server

Before a dashboard's render payload leaves the server (the dashboard page, a kiosk or screen link, a public share, an
embed, the legacy widget bridge), every menu widget's `items` MUST be filtered: an item whose `groupVisibility` is not
null and shares no group id with the reader's groups MUST be dropped with its children. A reader without an account
(public screen, public share, embed) MUST get only items with `groupVisibility: null`. The full tree MUST be readable
only through the placement read that edit mode uses, which requires edit rights on the dashboard. A heading whose
children were all dropped MUST be dropped too.

#### Scenario: Sanne sees her items

- GIVEN the menu holds "Werkinstructies" for groups Dienstverlening and KCC with the children "Klantcontact" (KCC) and
  "Woo-verzoeken" (Team informatie), and Sanne is in KCC
- WHEN her dashboard payload is built
- THEN it holds Werkinstructies with Klantcontact and without Woo-verzoeken, and Woo-verzoeken is not in the response
  body at all

#### Scenario: A screen gets only public items

- GIVEN the same menu on a dashboard with a screen link
- WHEN `GET /kiosk/{token}` is rendered
- THEN the menu holds only items with `groupVisibility: null`

#### Scenario: The owner edits the whole tree

- GIVEN Communicatie may edit the dashboard
- WHEN the set-up dialog opens
- THEN every item is in the editor, with its groups

### Requirement: REQ-MENU-013 The organisation menu becomes a Menu widget

On upgrade, and through `occ launchpad:migrate-org-menu`, the system MUST turn each non-empty organisation menu tree
(`org-navigation/{lang}.json` of `navigation-editor-org`) into one Menu widget without losing anything: every node's
id, label, url, icon, openInNewTab, groupVisibility and children copied one to one; the style `tree` when the position
was left or right, `dropdown` when it was top; the title "Organisation menu" in that language, with the language name
appended when more than one tree is migrated. The widget MUST be placed on the default group's default dashboard (the
Default group row of the Group dashboards tab), at the top left spanning the first column for left, the first row full
width for top, the last column for right, with the grid making room as in edit mode. When the position was `hidden`,
or there is no default dashboard, the widget MUST go on a new unpublished group dashboard "Organisation menu" of the
admin group, so nothing becomes visible and nothing is lost. Each migrated file MUST be renamed to
`{lang}.migrated.json`, the dashboard uuid and placement id written to the app config `org_navigation_migrated` and
logged. The step MUST be idempotent. The footer settings of the former tab (contact, e-mail, links, disclaimer) MUST
stay as they are under a "Footer" card on General.

#### Scenario: The Zuiddrecht menu moves to Today

- GIVEN `org-navigation/nl.json` holds seven nodes on three levels with groups, the position is `left`, `en.json` is
  empty and the default group's default dashboard is "Vandaag"
- WHEN the upgrade runs
- THEN "Vandaag" holds a Menu widget titled "Organisatiemenu" with style `tree`, the seven nodes with their groups,
  spanning the first column from the top, `nl.json` is renamed `nl.migrated.json` and `org_navigation_migrated` names
  the dashboard and placement
- AND everyone who saw the rail sees the same items in the widget

#### Scenario: Hidden stays hidden

- GIVEN a non-empty tree and the position `hidden`
- WHEN the upgrade runs
- THEN the widget is on a new unpublished group dashboard "Organisation menu" of the admin group and no reader's
  dashboard changed

#### Scenario: Two languages, two widgets

- GIVEN `nl.json` and `en.json` are both non-empty
- WHEN the upgrade runs
- THEN two widgets are placed, "Organisatiemenu (Nederlands)" and "Organisation menu (English)"

#### Scenario: Running it twice

- GIVEN the upgrade ran
- WHEN `occ launchpad:migrate-org-menu` runs again
- THEN nothing is created and the command reports the dashboard the menu is on

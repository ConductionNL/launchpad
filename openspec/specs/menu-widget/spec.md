---
status: done
---

# Menu Widget Specification

## Purpose

The menu widget is a built-in LaunchPad widget type that renders a hierarchical, in-page navigation tree distinct from the application sidebar. It supports up to three levels of nesting and three visual styles — `dropdown`, `megamenu`, and `tree` — so dashboard authors can publish curated link sets that fit the surrounding layout without writing custom Vue code.

The capability is one widget type, one renderer, one sub-form, one registry entry, and one server-side validator — fully additive to the existing widget infrastructure (no schema migration, no new HTTP routes). Active-item highlighting tracks `window.location.pathname` so the menu mirrors the user's current page out of the box, and external URLs are opened in a new tab with `rel="noopener noreferrer"` to satisfy the standard tab-stealing mitigation.

## Data Model

Menu placements use the existing `oc_launchpad_widget_placements` `content` JSON column with the discriminated shape `{type: 'menu', content: {...}}`. No schema migration is required.

The `content` object carries six fields:

- **items** (array, required) — the hierarchical menu tree (max 3 levels deep)
- **style** (`dropdown` | `megamenu` | `tree`, default `dropdown`) — visual style
- **orientation** (`horizontal` | `vertical`, default `horizontal`) — bar layout for `dropdown`/`megamenu` (forced `vertical` for `tree`)
- **showIcons** (boolean, default `true`) — when false, all icon slots collapse to invisible spacers
- **expandedByDefault** (boolean, default `false`) — only meaningful for `tree` style
- **activeItemHighlight** (`background` | `underline` | `left-bar` | `none`, default `underline`) — visual treatment for the active item (its ancestors stay untinted)

Each item carries:

- **label** (string, required) — display text
- **url** (string, optional) — destination URL (internal route or external URL)
- **icon** (string, optional) — MDI registry name OR `/`-/`http`-prefixed URL (REQ-MENU-010)
- **children** (array of items, optional) — up to 2 levels of nesting allowed

## Requirements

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

### Requirement: REQ-MENU-002 Config schema and depth validation

The `items` array MUST allow up to 3 levels of nesting (top-level + 2 child levels). Any item with `children` deeper than 2 levels MUST be rejected at placement-save time with HTTP 400 `{error: 'Menu items can nest at most 3 levels deep'}`.

Server-side validation MUST recursively check all items in the saved placement's `widgetContent.items` and reject the placement if depth > 3.

Valid field values:
- `style` ∈ {`'dropdown'`, `'megamenu'`, `'tree'`} (default `'dropdown'`)
- `orientation` ∈ {`'horizontal'`, `'vertical'`} (default `'horizontal'` for dropdown/megamenu; forced `'vertical'` for tree)
- `showIcons` ∈ {`true`, `false`} (default `true`)
- `expandedByDefault` ∈ {`true`, `false`} (default `false`; only meaningful for tree style)
- `activeItemHighlight` ∈ {`'background'`, `'underline'`, `'left-bar'`, `'none'`} (default `'underline'`)

#### Scenario: Depth validation rejects 4-level nesting

- GIVEN placement content with `items: [{label: 'L1', children: [{label: 'L2', children: [{label: 'L3', children: [{label: 'L4'}]}]}]}]`
- WHEN the user saves the placement
- THEN the API MUST return HTTP 400 with `{error: 'Menu items can nest at most 3 levels deep'}`
- AND the placement MUST NOT be saved

#### Scenario: Three-level nesting is valid

- GIVEN the same structure but with `children` at L3 empty or absent
- WHEN the user saves
- THEN the placement MUST save successfully

#### Scenario: Invalid style value rejected in form validation
@e2e exclude unreachable through the product: the form's style control is a closed NcSelect offering only dropdown/megamenu/tree, and CnMenuWidgetForm (@conduction/nextcloud-vue) coerces any other stored style to `dropdown` on load and its validate() has no style check, so no user action puts 'invalid-style' in the form. The API-level refusal the NOTE relies on is pinned by tests/Unit/Service/MenuServiceTest.php::testInvalidStyleRejected; no unit test exists for a form-side check because none was built

- GIVEN the form has `style: 'invalid-style'` before save
- WHEN the form validates
- THEN it MUST reject the submission and show an error
- NOTE: Schema enforcement prevents invalid styles at the API level; form must also catch it client-side

### Requirement: REQ-MENU-003 Dropdown style

When `style === 'dropdown'`, the renderer MUST:

- Render top-level items in a horizontal bar (or vertical if `orientation === 'vertical'`).
- Open a popover dropdown below (or beside, depending on space) when a top-level item with children is clicked or focused.
- Render level-2 items in the dropdown as clickable; clicking MUST navigate to their `url` or expand their children in a flyout to the right.
- Render level-3 items inline under their parent level-2 item in the flyout.
- Close the dropdown and flyout when Esc is pressed.
- Close dropdowns and move focus to the next top-level item when Tab is pressed.

#### Scenario: Dropdown opens on click

- GIVEN content `{style: 'dropdown', items: [{label: 'Menu', children: [{label: 'Item 1', url: '/path1'}]}]}`
- WHEN the user clicks the "Menu" item
- THEN a dropdown MUST appear below it
- AND "Item 1" MUST be visible and clickable inside

#### Scenario: Level-2 with children opens flyout

- GIVEN the same structure but Item 1 has `children: [{label: 'Sub', url: '/sub'}]`
- AND the user has clicked "Menu" to open the main dropdown
- WHEN the user hovers over or focuses "Item 1"
- THEN a flyout MUST appear to the right
- AND "Sub" MUST be visible inside

#### Scenario: Esc closes dropdown and flyout

- GIVEN the dropdown and flyout are open
- WHEN the user presses Esc
- THEN both MUST close
- AND focus MUST return to the "Menu" button

#### Scenario: Tab closes and moves focus

- GIVEN the dropdown is open with focus on an item
- WHEN the user presses Tab
- THEN the dropdown MUST close
- AND focus MUST move to the next top-level menu item (or off the widget if last)

### Requirement: REQ-MENU-004 Megamenu style

When `style === 'megamenu'`, the renderer MUST:

- Render top-level items in a horizontal bar.
- Open a full-width panel below the bar when any top-level item is clicked, containing all level-2 items grouped by their parent top-level item.
- Display each level-2 item's label and its level-3 children inline as a list.
- Navigate to the item's URL when a level-2 or level-3 item is clicked.
- Switch the panel content to a different section when another top-level item is clicked.
- Close the panel when Esc is pressed.

#### Scenario: Megamenu panel opens full-width

- GIVEN content `{style: 'megamenu', items: [{label: 'Products', children: [{label: 'Widget', url: '/widgets'}, {label: 'Gadget', url: '/gadgets'}]}]}`
- WHEN the user clicks "Products"
- THEN a full-width panel MUST appear below the bar
- AND both "Widget" and "Gadget" MUST be visible and organized in the panel

#### Scenario: Panel switches on top-level click

- GIVEN the panel is open showing Products items
- AND there is another top-level item "Services" with its own children
- WHEN the user clicks "Services"
- THEN the panel content MUST switch to show Services items
- AND Products items MUST no longer be visible

#### Scenario: Level-3 items render inline under level-2

- GIVEN Products > Widget > [FAQ, Docs] (level-3 children)
- WHEN the panel is open
- THEN "Widget" MUST be a clickable item
- AND "FAQ" and "Docs" MUST appear as an inline list below or beside "Widget"

#### Scenario: Esc closes megamenu

- GIVEN the megamenu panel is open
- WHEN the user presses Esc
- THEN the panel MUST close

### Requirement: REQ-MENU-005 Tree style

When `style === 'tree'`, the renderer MUST:

- Render items as a vertical hierarchical list.
- Render top-level items without children as clickable links; items with children MUST show a caret to the left.
- Expand or collapse children when the caret is clicked or the right arrow key is pressed.
- Expand all children on initial render when `expandedByDefault === true`.
- Render level-2 items with a caret if they have level-3 children; clicking the caret MUST expand the level-3 items.
- Render level-3 items as always-leaf nodes (no caret) that are clickable links or labels.

#### Scenario: Tree renders with collapsed children by default

- GIVEN content `{style: 'tree', items: [{label: 'Parent', children: [{label: 'Child'}]}], expandedByDefault: false}`
- WHEN the widget renders
- THEN "Parent" MUST show a closed caret (or right-pointing arrow)
- AND "Child" MUST NOT be visible initially

#### Scenario: Tree expands on caret click

- GIVEN the same structure with the caret visible
- WHEN the user clicks the caret
- THEN the caret MUST rotate or change appearance (to open/down-pointing)
- AND "Child" MUST become visible

#### Scenario: expandedByDefault expands all on load

- GIVEN the same structure but `expandedByDefault: true`
- WHEN the widget renders
- THEN all children at all levels MUST be visible
- AND all carets MUST be in the open position

#### Scenario: Tree with mixed click targets

- GIVEN a structure where Parent has a URL and children: `{label: 'Parent', url: '/parent', children: [...]}`
- WHEN the widget renders
- THEN the caret MUST be separate from the label
- AND clicking the label MUST navigate to `/parent`
- AND clicking the caret MUST only expand/collapse the children (no navigation)

### Requirement: REQ-MENU-006 Active item detection and highlighting

The renderer MUST detect the active item based on the current page URL and highlight only that item, as board `LpMenuWidget` draws it. Its ancestors MUST NOT be tinted; they carry the "in current path" marker class only. The `activeItemHighlight` field controls the style:

- `'underline'`: bottom border on the active item
- `'background'`: light background colour on the active item
- `'left-bar'`: left border (4-6 px wide) on the active item
- `'none'`: no visual highlighting

An item is "active" if its `url` matches the current window location (exact match or route prefix match for internal routes). An item is "in current path" if it is an ancestor of an active item.

#### Scenario: Exact URL match highlights active item

- GIVEN items with `{label: 'Reports', url: '/reports'}`
- AND the current page is `http://localhost:3000/reports`
- WHEN the widget renders
- THEN the "Reports" item MUST be highlighted with the configured style
- AND its ancestors MUST NOT be highlighted

#### Scenario: Route prefix match for internal routes

- GIVEN items with `{label: 'Users', url: '/users'}` and children `{label: 'Alice', url: '/users/alice'}`
- AND the current page is `/users/alice/profile`
- WHEN the widget renders
- THEN "Alice" MUST be highlighted as active
- AND "Users" MUST carry the "in current path" marker
- AND "Users" MUST NOT be highlighted

#### Scenario: External URLs don't auto-highlight

- GIVEN items with `{label: 'External', url: 'https://example.com'}`
- AND the current page is not example.com
- WHEN the widget renders
- THEN the item MUST NOT be highlighted
- NOTE: External URLs are unlikely to match window.location; highlighting is skipped

#### Scenario: activeItemHighlight='left-bar' renders left border

- GIVEN content with `activeItemHighlight: 'left-bar'`
- AND an active item
- WHEN the widget renders
- THEN the active item MUST have a left border
- AND the width MUST be 4-6 px

### Requirement: REQ-MENU-007 Keyboard navigation

The renderer MUST support keyboard navigation conforming to WAI-ARIA Menu/Menubar pattern:

- **Tab**: move focus to the next top-level item; if at the last item, move focus out of the widget. Close any open dropdowns/flyouts.
- **Shift+Tab**: move focus to the previous top-level item; if at the first item, move focus out of the widget. Close any open dropdowns.
- **Enter/Space**: on a top-level item with children, open the dropdown/submenu. On a leaf item, navigate to its URL.
- **ArrowDown**: on a top-level item with children, open the dropdown and move focus to the first child. In an open dropdown, move focus to the next child.
- **ArrowUp**: in an open dropdown, move focus to the previous child.
- **ArrowRight**: on a level-2 item with level-3 children, open the flyout. In tree style, expand the item's children.
- **ArrowLeft**: close the current dropdown/flyout. In tree style, collapse the item's children.
- **Esc**: close any open dropdowns and return focus to the top-level item that opened them.

#### Scenario: Tab moves focus between top-level items

- GIVEN a dropdown menu with 3 top-level items and focus on the first item
- WHEN the user presses Tab
- THEN focus MUST move to the second item
- AND any open dropdown MUST close

#### Scenario: Enter opens dropdown and Space navigates

- GIVEN a top-level item with children and focus on it
- WHEN the user presses Enter
- THEN the dropdown MUST open
- AND focus MUST move to the first child
- NOTE: This assumes Enter behaves like ArrowDown for menu items; if Space should also open, that is implementation-dependent

#### Scenario: Esc closes and returns focus

- GIVEN an open dropdown with focus on a child item
- WHEN the user presses Esc
- THEN the dropdown MUST close
- AND focus MUST return to the parent top-level item

#### Scenario: ArrowRight expands tree node

- GIVEN a tree-style menu with a collapsed item and focus on it
- WHEN the user presses ArrowRight
- THEN the item MUST expand
- AND focus MAY move to the first child (implementation detail)

### Requirement: REQ-MENU-008 External link handling

When an item's `url` starts with `http://` or `https://`, it is treated as an external URL. Clicking an external URL MUST:

1. Open the link in a new tab via `window.open(url, '_blank', 'noopener,noreferrer')`
2. Apply `rel="noopener noreferrer"` to any fallback `<a>` tag for progressive enhancement

Internal URLs (starting with `/` or no protocol) MUST use `router.push()` or a same-tab `<a>` href.

#### Scenario: External URL opens in new tab

- GIVEN content `{label: 'GitHub', url: 'https://github.com'}`
- WHEN the user clicks the item
- THEN the system MUST call `window.open('https://github.com', '_blank', 'noopener,noreferrer')`
- AND a new tab MUST open

#### Scenario: Internal URL uses router.push

- GIVEN content `{label: 'Dashboard', url: '/dashboard'}`
- WHEN the user clicks the item
- THEN the system MUST call `router.push('/dashboard')`
- AND navigation MUST occur in the same tab

#### Scenario: Fallback <a> tag has rel attribute

- GIVEN an item with `url: 'https://external.com'`
- AND fallback rendering for JavaScript-disabled scenarios
- WHEN the HTML is inspected
- THEN the `<a>` MUST have `rel="noopener noreferrer"`

### Requirement: REQ-MENU-009 Add/edit form with drag-and-drop editor

The menu form in the widget set-up dialog (board `LpConfigureMenuWidget`, in the one dialog shell with the kicker
"<dashboard>" and the title "Set up widget: Menu", nl "Widget instellen: Menu") MUST have the two parts every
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

### Requirement: REQ-MENU-010 Icon resolution

The `icon` field of a menu item MUST follow the same dual-mode convention as `link-button-widget` (REQ-LBN-002):

- A custom URL (starts with `/` or `http`) MUST render as `<img>` inside the menu item
- A bare name MUST render via the shared `IconRenderer` (built-in MDI component)
- An empty or null value MUST render no icon (label-only)

Icon size MUST be 16-24 px (smaller than REQ-LBN-002's 48 px, to fit in a menu list). The icon MUST appear to the left of the label in horizontal layouts and to the left in vertical/tree layouts.

#### Scenario: MDI icon in dropdown

- GIVEN content `{style: 'dropdown', items: [{label: 'Settings', icon: 'Cog'}]}`
- WHEN the widget renders
- THEN the item MUST display the settings icon to the left of "Settings"

#### Scenario: Custom URL icon in tree

- GIVEN content `{style: 'tree', items: [{label: 'Custom', icon: '/apps/launchpad/icons/custom.svg'}]}`
- WHEN the widget renders
- THEN the item MUST display the custom SVG icon to the left of "Custom"

### Requirement: REQ-MENU-011 Empty state

When the `items` array is empty or not provided, the renderer MUST display the shared widget empty state (`CnWidgetEmptyState`, compact) saying **"No menu items yet"**. It names no gear icon and uses no emoji.

For an admin/dashboard editor in edit mode it offers one action, "Add menu items", that opens the edit form. For non-editors and in view mode it offers no action.

#### Scenario: Empty menu shows placeholder

- GIVEN content `{items: []}`
- AND the user is viewing the dashboard (not editing)
- WHEN the widget renders
- THEN the empty state "No menu items yet" MUST appear
- AND no action MUST be shown

#### Scenario: Edit mode offers Add menu items

- GIVEN the same empty menu
- AND the user is in edit mode
- WHEN the user clicks "Add menu items"
- THEN the edit form MUST open
- AND they can add items

#### Scenario: Non-empty menu hides placeholder

- GIVEN content `{items: [{label: 'Item', url: '/path'}]}`
- WHEN the widget renders
- THEN the placeholder message MUST NOT appear
- AND the menu MUST be rendered normally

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
@e2e exclude an upgrade repair step with no screen of its own: it runs once inside `occ upgrade` on stored app data, which an e2e run cannot stage without replacing the instance's data. Pinned by tests/Unit/Service/OrgMenuMigrationTest.php::testTheMenuMovesToTheDefaultDashboard

- GIVEN `org-navigation/nl.json` holds seven nodes on three levels with groups, the position is `left`, `en.json` is
  empty and the default group's default dashboard is "Vandaag"
- WHEN the upgrade runs
- THEN "Vandaag" holds a Menu widget titled "Organisatiemenu" with style `tree`, the seven nodes with their groups,
  spanning the first column from the top, `nl.json` is renamed `nl.migrated.json` and `org_navigation_migrated` names
  the dashboard and placement
- AND everyone who saw the rail sees the same items in the widget

#### Scenario: Hidden stays hidden
@e2e exclude an upgrade repair step with no screen of its own (see the scenario above). Pinned by tests/Unit/Service/OrgMenuMigrationTest.php::testHiddenStaysHidden

- GIVEN a non-empty tree and the position `hidden`
- WHEN the upgrade runs
- THEN the widget is on a new unpublished group dashboard "Organisation menu" of the admin group and no reader's
  dashboard changed

#### Scenario: Two languages, two widgets
@e2e exclude an upgrade repair step with no screen of its own (see above). Pinned by tests/Unit/Service/OrgMenuMigrationTest.php::testTwoLanguagesTwoWidgets

- GIVEN `nl.json` and `en.json` are both non-empty
- WHEN the upgrade runs
- THEN two widgets are placed, "Organisatiemenu (Nederlands)" and "Organisation menu (English)"

#### Scenario: Running it twice
@e2e exclude an upgrade repair step and its occ command, with no screen of its own (see above). Pinned by tests/Unit/Service/OrgMenuMigrationTest.php::testRunningItTwiceDoesNothing

- GIVEN the upgrade ran
- WHEN `occ launchpad:migrate-org-menu` runs again
- THEN nothing is created and the command reports the dashboard the menu is on

### Requirement: REQ-MENU-014 A menu placement can draw its links as rows
A menu placement with `content.linkRows: true` MUST draw each link as a row of at least 34px with a chevron at its end,
on the card's 18px inset, its groups as captions. A placement without the option, or with any other value, MUST keep
the flat link list.

#### Scenario: The department page's guide
- GIVEN a menu placement in tree style, opened fully, with `content.linkRows: true`
- WHEN the dashboard renders
- THEN each link is a row of at least 34px with a chevron at its end
- AND the first link's text starts 8px inside the card's 18px inset

@e2e exclude covered by src/styles/__tests__/workspaceMenuLinkRows.spec.js 'draws each link as a row of at least 34px with a chevron at its end' and "starts the first link's text 8px inside the card's 18px inset" (vitest; workspace.css read, jsdom has no layout) and src/components/__tests__/WidgetWrapper.menuLinkRows.spec.js 'marks a menu placement with linkRows true' (vitest)

#### Scenario: The organisation menu keeps its look
- GIVEN a menu placement without `linkRows`
- WHEN the dashboard renders
- THEN the placement is not marked `launchpad-widget--menu-link-rows`

@e2e exclude covered by src/components/__tests__/WidgetWrapper.menuLinkRows.spec.js 'keeps the flat list without the option, or with any other value' (vitest)

### Requirement: REQ-MENU-015 A menu placement can draw its groups as headings over indented links
A menu placement with `content.groupRows: true` MUST draw each group as a heading row of at least 34px with a chevron
at its start that opens and closes the group, and the group's links under it, indented along a straight rule, on the
card's 18px inset. A placement without the option, or with any other value, MUST keep the flat link list.

#### Scenario: The intranet menu on the start page
- GIVEN a menu placement in tree style, opened fully, with `content.groupRows: true`
- WHEN the dashboard renders
- THEN each group heading shows its chevron at the start, pointing down
- AND the group's links stand 22px in from a 2px rule

@e2e exclude covered by src/styles/__tests__/workspaceMenuGroupRows.spec.js (the group-rows stylesheet brings back the depth-1 chevron of a fully opened tree, which nextcloud-vue draws before the label as an unrotated ChevronDown when open; the children carry a 2px rule and the links a 22px inset) and src/components/__tests__/WidgetWrapper.menuGroupRows.spec.js (groupRows true marks the placement) (vitest)

#### Scenario: The organisation menu keeps its look (menu placement can draw its groups as headings over)
- GIVEN a menu placement without `groupRows`
- WHEN the dashboard renders
- THEN the placement is not marked `launchpad-widget--menu-group-rows`

@e2e exclude covered by src/components/__tests__/WidgetWrapper.menuGroupRows.spec.js 'keeps the flat list without the option, or with any other value' (vitest)

# Delta: admin-settings

## MODIFIED Requirements

### Requirement: The administration shows the twelve drawn tabs (REQ-ADM-032)

The administration page SHALL show the twelve tabs the Beheer boards draw, in the order of the tab strip of board
`LpBeheer`: General, Announcements, Templates, Roles and permissions, Sharing, Kiosk, Versions and analytics, Controls,
Demo data, Group dashboards, Detail fields, Profile fields. There SHALL be no Organisation menu tab: the menu is the
Menu widget (`menu-widget`). Embeds and Search shortcuts SHALL be cards of General, Communities (pinned conversations)
a card of Group dashboards and App catalogue a card of Controls. An address that names a former tab (`/admin/embeds`,
`/admin/search-shortcuts`, `/admin/communities`, `/admin/app-catalogue`, `/admin/org-navigation`,
`#org-navigation`) SHALL open the tab that holds it, scrolled to that section, or General for the organisation menu,
keeping the embed form's pre-selection (`embedType`, `embedId`, `embedDashboard`). The check that the reader is a
(delegated) administrator SHALL come before that redirect.

#### Scenario: The tab strip as drawn

- **WHEN** an administrator opens the Launchpad administration
- **THEN** the tab strip shows twelve tabs, General first and Profile fields last, without Organisation menu
- **AND** General holds the Embeds and Search shortcuts cards

#### Scenario: An old address opens its section

- **WHEN** an administrator opens `/apps/launchpad/admin/app-catalogue`
- **THEN** the address becomes `/settings/admin/launchpad#controls` with the App catalogue card in view

#### Scenario: The old organisation menu address

- **WHEN** an administrator opens `/settings/admin/launchpad#org-navigation`
- **THEN** the General tab is open and the page says where the menu went: "The organisation menu is now the Menu
  widget on the dashboard <name>" (nl "Het organisatiemenu is nu de widget Menu op het dashboard <naam>") with a
  link to that dashboard

#### Scenario: A link into the embeds keeps its pre-selection

- **WHEN** an administrator follows a dashboard's "Embed" link to `/apps/launchpad/admin/embeds?embedType=dashboard&embedId=<uuid>`
- **THEN** General opens on the Embeds card with the create form for that dashboard

### Requirement: The admin page lives in Nextcloud's settings framework (REQ-ADM-036)

Launchpad's admin page SHALL be `/settings/admin/launchpad`, registered through `lib/Settings/` (an admin settings
class in Launchpad's admin section) and rendered by a settings entry point, inside Nextcloud's settings shell with
Nextcloud's admin menu on the left and Launchpad selected (boards LpBeheer and LpBeheer*; ADR-004, ADR-079). It SHALL
use nextcloud-vue's admin settings template: on the first tab the version card first (version, Nextcloud, support,
Restart setup, Tour, Documentation), then one settings section per feature. It SHALL NOT show Launchpad's header or More
menu, and SHALL NOT show the buildiq button (REQ-ADM-038).

Every tab SHALL be a tab of this page, in the order of REQ-ADM-032. The former tabs no board draws SHALL be cards of
drawn tabs: Embeds and Search shortcuts of General, Communities of Group dashboards, App catalogue of Controls; their
old fragments and old routes SHALL open the tab that holds them at that card. The open tab SHALL be in the URL
fragment (`/settings/admin/launchpad#templates`), named after the tab (`#general`, `#announcements`, `#templates`,
`#roles-permissions`, `#sharing`, `#kiosk`, `#versions-analytics`, `#controls`, `#demo-data`, `#group-dashboards`,
`#detail-fields`, `#profile-fields`; `#versioning-audit` and `#operations` keep working), so a link opens that tab
and the back button returns to the previous one. A tab SHALL load its content when first opened, inside its own
`tabpanel`.

#### Scenario: An administrator opens the page

- **GIVEN** Noor is a Nextcloud administrator
- **WHEN** she opens `/settings/admin/launchpad`
- **THEN** Nextcloud's admin menu is on the left with Launchpad selected, the General tab is open with the version card
  first, and no Launchpad header, More menu or buildiq button is shown

#### Scenario: A tab by its link

- **WHEN** Noor opens `/settings/admin/launchpad#sharing`
- **THEN** the Sharing tab is open and its content is inside the Sharing `tabpanel`

#### Scenario: A folded tab opens its section

- **WHEN** Noor opens `/settings/admin/launchpad#embeds`
- **THEN** the General tab is open at its Embeds card, and the tab strip has no Embeds tab

## ADDED Requirements

### Requirement: Every admin tab is drawn in one pattern (REQ-ADM-037)

Every tab of the Launchpad administration SHALL be built the way its board draws it (`LpBeheerAlgemeen`,
`LpAankondiging`, `LpBeheerSjablonen`, `LpBeheerRollen`, `LpBeheerDelen`, `LpBeheerKiosk`, `LpBeheerAnalyse`,
`LpBeheerOnderhoud`, `LpBeheerDemogegevens`, `LpBeheerGroepsdashboards`, `LpBeheerDetailvelden`,
`LpBeheerProfielvelden`; review 29 Nov 2026, items 53 and 59):

- A tab is a single column of settings cards (`CnSettingsSection`), at most 1240 px wide. A card has an h2 title, an
  optional one-line description in the muted colour, an optional documentation link after the title, its rows with
  16 px between them, and, when it holds settings, one primary button "Save" (nl "Opslaan") at the right of its foot
  that stores that card's settings and nothing else (REQ-ASET-008). A card that is a list with row actions has no
  Save; a row action stores at once and a destructive one asks first.
- A list is a table with a header row; the last column holds the row's actions as small secondary buttons, a
  destructive one in the error colour. A status is one pill. A list that can hold more than twenty rows (groups,
  group dashboards, templates, embed tokens) has a filter field above it.
- A select is `NcSelect` with `inputLabel`; a boolean that changes behaviour is a switch (`NcCheckboxRadioSwitch
  type="switch"`) with its hint under the label; a choice of two to four kinds is a row of radio cards; hints sit
  under the field they explain.
- Dashboards, groups and people are shown by name, never by uuid or id; dates in the reader's locale, never as ISO
  strings.
- Editing one item of a list opens the dialog shell (nextcloud-vue `CnDialog`: kicker, title at the left, close in
  line, footer Cancel and the primary action; decision 29 Nov 2026), never a form in the page. Adding an item uses the
  form the board draws in the card, or the same dialog empty.
- Headings follow the pattern on every tab: h1 is the page, h2 a card, h3 a sub-heading inside a card
  (`LpBeheerDetailvelden` "Nieuw detailveld"). No tab uses h3 or h4 for a card.

#### Scenario: Sharing looks like General

- **GIVEN** Noor opens `/settings/admin/launchpad#sharing`
- **THEN** the tab shows the cards "Who may share, and with whom", "Order of groups" and "Dashboard register" of board
  `LpBeheerDelen`, each a white card with an h2 and the same padding and spacing as the General cards
- **AND** "Who may share, and with whom" ends in one Save at the right and stores only when it is pressed
- **AND** "Order of groups" is one numbered list with Up on every row but the first and one Save; the inactive groups
  follow at the end of that list under a thin divider labelled Inactive, not in a second column (decision 29 Nov)

#### Scenario: Group dashboards is a filtered table of names

- **GIVEN** 74 Nextcloud groups exist
- **WHEN** Noor opens the Group dashboards tab and types "KCC" in the filter
- **THEN** the table shows the KCC row with the group's display name, the names of its group dashboards and the
  actions View and Manage, and no group id anywhere on the tab

#### Scenario: Profile fields and Detail fields read alike

- **WHEN** Noor opens Profile fields and then Detail fields
- **THEN** each tab is one card with the fields as a table (Label, Key, Type, the field's options, Edit and Remove) and
  under it the sub-heading "New profile field" or "New detail field" with the add form ending in "Add field"
- **AND** Edit on a row opens the same form in the dialog shell with the row's values filled in

#### Scenario: Demo data is a table, not a grid of pictures

- **WHEN** Noor opens Demo data
- **THEN** the showcases are rows of one table with name, language, what is in it, a status pill and Install or
  View and Remove, as `LpBeheerDemogegevens` draws

#### Scenario: Controls keeps its blocks as cards

- **WHEN** Noor opens Controls
- **THEN** Health, Prometheus metrics, Export and import, Bulk actions, Import from Confluence, Legacy Nextcloud
  widgets, Clean up, Embed usage, External image hosts and App catalogue are each a card with an h2, and the
  booleans "Enable the legacy widget bridge" and "Collect embed usage telemetry" are switches in cards that end in Save

### Requirement: No buildiq button on an admin settings page (REQ-ADM-038)

An admin settings page (`/settings/admin/<app>`) SHALL NOT show the buildiq button or any "Edit in buildiq" link, for
Launchpad and for every Conduction app that renders its admin settings with nextcloud-vue's admin page head (review
29 Nov 2026, item 58). The head's edit control SHALL be off for admin settings; an app's own pages keep whatever the
app's manifest says (launchpad opts out everywhere, REQ-SHELL of `no-buildiq-edit-control`).

#### Scenario: No orange button on the admin page

- **GIVEN** buildiq is installed and Noor is an administrator
- **WHEN** she opens `/settings/admin/launchpad` on any tab
- **THEN** the page head shows Documentation and no buildiq button, and no element links to `?cn_edit=1`

#### Scenario: Another app's admin page

- **GIVEN** dossiq renders its admin settings with the same head and its pages show the buildiq control
- **WHEN** Noor opens `/settings/admin/dossiq`
- **THEN** no buildiq button is shown there, while dossiq's own pages keep it

# Delta: admin-settings

## MODIFIED Requirements

### Requirement: The administration shows the thirteen drawn tabs (REQ-ADM-032)

The administration page SHALL show the thirteen tabs the Beheer boards draw, in the order of the tab strip of board
`LpBeheer`: General, Announcements, Templates, Roles and permissions, Sharing, Security, Kiosk, Versions and analytics,
Controls, Demo data, Group dashboards, Detail fields, Profile fields. There SHALL be no Organisation menu tab: the menu
is the Menu widget (`menu-widget`). Search shortcuts SHALL be a card of General, Communities (pinned conversations) a
card of Group dashboards, and Embeds and App catalogue cards of Security (REQ-ADM-039). An address that names a former
tab (`/admin/embeds`, `/admin/search-shortcuts`, `/admin/communities`, `/admin/app-catalogue`, `/admin/org-navigation`,
`#embeds`, `#app-catalogue`, `#org-navigation`) SHALL open the tab that holds it, scrolled to that section, or General
for the organisation menu, keeping the embed form's pre-selection (`embedType`, `embedId`, `embedDashboard`). The check
that the reader is a (delegated) administrator SHALL come before that redirect.

#### Scenario: The tab strip as drawn

- **WHEN** an administrator opens the Launchpad administration
- **THEN** the tab strip shows thirteen tabs, General first, Security sixth after Sharing, and Profile fields last,
  without Organisation menu
- **AND** General holds the Search shortcuts card and no Allowed websites or Embeds card

#### Scenario: An old address opens its section on Security

- **WHEN** an administrator opens `/apps/launchpad/admin/app-catalogue`
- **THEN** the address becomes `/settings/admin/launchpad#security` with the App catalogue card in view

#### Scenario: A link into the embeds keeps its pre-selection

- **WHEN** an administrator follows a dashboard's "Embed" link to `/apps/launchpad/admin/embeds?embedType=dashboard&embedId=<uuid>`
- **THEN** Security opens on the Embed tokens card with the create form for that dashboard

#### Scenario: The old organisation menu address

- **WHEN** an administrator opens `/settings/admin/launchpad#org-navigation`
- **THEN** the General tab is open and the page says where the menu went: "The organisation menu is now the Menu
  widget on the dashboard <name>" (nl "Het organisatiemenu is nu de widget Menu op het dashboard <naam>") with a
  link to that dashboard

### Requirement: The admin page lives in Nextcloud's settings framework (REQ-ADM-036)

Launchpad's admin page SHALL be `/settings/admin/launchpad`, registered through `lib/Settings/` (an admin settings
class in Launchpad's admin section) and rendered by a settings entry point, inside Nextcloud's settings shell with
Nextcloud's admin menu on the left and Launchpad selected (boards LpBeheer and LpBeheer*; ADR-004, ADR-079). It SHALL
use nextcloud-vue's admin settings template: on the first tab the version card first (version, Nextcloud, support,
Restart setup, Tour, Documentation), then one settings section per feature. It SHALL NOT show Launchpad's header or More
menu, and SHALL NOT show the buildiq button (REQ-ADM-038).

Every tab SHALL be a tab of this page, in the order of REQ-ADM-032. The former tabs no board draws SHALL be cards of
drawn tabs: Search shortcuts of General, Communities of Group dashboards, Embeds and App catalogue of Security; their
old fragments and old routes SHALL open the tab that holds them at that card. The open tab SHALL be in the URL
fragment (`/settings/admin/launchpad#templates`), named after the tab (`#general`, `#announcements`, `#templates`,
`#roles-permissions`, `#sharing`, `#security`, `#kiosk`, `#versions-analytics`, `#controls`, `#demo-data`,
`#group-dashboards`, `#detail-fields`, `#profile-fields`; `#versioning-audit` and `#operations` keep working), so a
link opens that tab and the back button returns to the previous one. A tab SHALL load its content when first opened,
inside its own `tabpanel`.

#### Scenario: An administrator opens the page

- **GIVEN** Noor is a Nextcloud administrator
- **WHEN** she opens `/settings/admin/launchpad`
- **THEN** Nextcloud's admin menu is on the left with Launchpad selected, the General tab is open with the version card
  first, and no Launchpad header, More menu or buildiq button is shown

#### Scenario: A tab by its link

- **WHEN** Noor opens `/settings/admin/launchpad#sharing`
- **THEN** the Sharing tab is open and its content is inside the Sharing `tabpanel`

#### Scenario: The Security tab by its link

- **WHEN** Noor opens `/settings/admin/launchpad#security`
- **THEN** the Security tab is open and its content is inside the Security `tabpanel`

#### Scenario: A folded tab opens its section

- **WHEN** Noor opens `/settings/admin/launchpad#embeds`
- **THEN** the Security tab is open at its Embed tokens card, and the tab strip has no Embeds tab

### Requirement: Every admin tab is drawn in one pattern (REQ-ADM-037)

Every tab of the Launchpad administration SHALL be built the way its board draws it (`LpBeheerAlgemeen`,
`LpAankondiging`, `LpBeheerSjablonen`, `LpBeheerRollen`, `LpBeheerDelen`, `LpBeheerBeveiliging`, `LpBeheerKiosk`,
`LpBeheerAnalyse`, `LpBeheerOnderhoud`, `LpBeheerDemogegevens`, `LpBeheerGroepsdashboards`, `LpBeheerDetailvelden`,
`LpBeheerProfielvelden`; review 29 Nov 2026, items 53, 59 and 66):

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
  widgets and Clean up are each a card with an h2, and the boolean "Enable the legacy widget bridge" is a switch in a
  card that ends in Save
- **AND** no Embed usage, External image hosts or App catalogue card is on the tab

### Requirement: One list of allowed websites with a purpose per site, behind a mode (REQ-ASET-021)

The Security tab (board `LpBeheerBeveiliging`) SHALL hold one card "Allowed websites" ("Toegestane websites"). Its
first row SHALL be the mode `allowedSitesMode` (stored as `allowed_sites_mode`), a row of three radios: Allow all
("Alles toestaan"), Allow none ("Niets toestaan") and Only this list ("Alleen deze lijst"), each with the hint the
board draws. Under it, shown only when the mode is Only this list, SHALL be the list of hosts, each with its purpose:
Embed ("Insluiten"), Fetch ("Ophalen") or Embed and fetch, as a table with Remove, the add form (Website, Purpose,
Add website) and one Save that stores the mode and the list together. The list SHALL be stored as one admin setting
in every mode, so switching the mode loses no entry.

The mode SHALL decide what the purposes admit. Embed covers the embedded page widget and images from outside; Fetch
covers live tiles, health pings, external calendar and news feeds and the framability probe. In Only this list, each
feature SHALL check a URL against the hosts allowed for its purpose and SHALL stay fail-closed: a host not on the
list, or on it for the other purpose only, SHALL be refused. In Allow none, every URL SHALL be refused. In Allow all,
every `http(s)` URL with a host SHALL pass the list check; the server-side guard of REQ-ASET-022 SHALL still run on
every fetch. A host SHALL be saved lower case, without scheme, path or port, and an entry that is not a host SHALL
be refused with a message.

The default of `allowedSitesMode` SHALL be `all` for a new install. A repair step that runs on upgrade SHALL write
`list` when no mode is stored, so an install that exists before this change keeps its list and its behaviour, an
empty list included; the step SHALL never overwrite a stored mode. On the first upgrade after `allowed-websites-list`,
the hosts of the former per-feature allow-lists are merged into the list with the purpose they had, so nothing that
worked stops working. `GET /api/admin/settings` (REQ-ASET-001) SHALL return `allowedSitesMode` next to the list.

#### Scenario: A new install allows every website

- **GIVEN** Launchpad is installed for the first time
- **WHEN** Noor opens the Security tab
- **THEN** Allow all is selected and no table or add form is shown
- **AND** an author who places an embedded page from `https://app.powerbi.com/...` sees it render

#### Scenario: An upgraded install keeps its list

- **GIVEN** before the upgrade the allowed websites held `kcc-api.zuiddrecht.nl` with Fetch and `app.powerbi.com` with Embed
- **WHEN** the app is upgraded
- **THEN** Only this list is selected, the table lists both hosts with their purposes, and a live tile on
  `https://status.example.net/` is refused as before

#### Scenario: An upgraded install with an empty list admits nothing

- **GIVEN** before the upgrade the allowed websites were empty
- **WHEN** the app is upgraded
- **THEN** Only this list is selected with an empty table, and an embedded page on any host is refused

#### Scenario: Allow none closes everything

- **GIVEN** Noor selects Allow none and saves
- **WHEN** an author configures a live tile on `https://kcc-api.zuiddrecht.nl/wachttijd`
- **THEN** the tile is refused at save time and `GET /api/admin/settings` returns `allowedSitesMode` `none`

#### Scenario: Power BI may be embedded, not called

- **GIVEN** the mode is Only this list and the list holds `app.powerbi.com` with purpose Embed
- **WHEN** an author places an embedded page from `https://app.powerbi.com/...`
- **THEN** the widget saves and renders
- **AND** a live tile with a URL on `app.powerbi.com` is refused at save time

#### Scenario: The list survives a switch of mode

- **GIVEN** the list holds four hosts
- **WHEN** Noor switches to Allow all, saves, switches back to Only this list and saves
- **THEN** the table shows the same four hosts with their purposes

## ADDED Requirements

### Requirement: The Security tab clusters what reaches outside (REQ-ADM-039)

The Security tab ("Beveiliging", `#security`) SHALL hold, in the order of board `LpBeheerBeveiliging`, the cards:
Allowed websites (REQ-ASET-021), Services to discover (REQ-TILE-044), App catalogue (REQ-ACAT-001 and REQ-ACAT-004,
the approved apps and the open requests), Program and sign-on tiles (REQ-ASET-020), Embed tokens (the admin embed
token list and New embed token, opening the existing dialog), Embed usage (the telemetry switch of REQ-EMB-008) and
Office networks (`officeNetworks`). These cards SHALL NOT be on General or Controls any more. External image hosts
SHALL NOT be a card anywhere: images follow Allowed websites (REQ-IMG-006). Every card SHALL follow REQ-ADM-037; a
list card stores on its row actions, a settings card on its own Save. Sharing keeps public links and the public start
page; Controls keeps Prometheus metrics.

#### Scenario: Everything that reaches outside is on one tab

- **WHEN** Noor opens `/settings/admin/launchpad#security`
- **THEN** the cards Allowed websites, Services to discover, App catalogue, Program and sign-on tiles, Embed tokens,
  Embed usage and Office networks are shown in that order, each a white card with an h2

#### Scenario: General and Controls are lighter

- **WHEN** Noor opens `#general` and then `#controls`
- **THEN** General shows Default settings, Launchpad as default app, Custom CSS, Group-shared dashboards and Search
  shortcuts and no card that moved, and Controls shows no Embed usage, External image hosts or App catalogue card

#### Scenario: A delegated announcements manager does not see it

- **GIVEN** Femke holds only the Launchpad announcements setting (REQ-ADM-034)
- **WHEN** she opens `/settings/admin/launchpad`
- **THEN** she sees only the Announcements tab, and `PUT /api/admin/settings` with `allowedSitesMode` answers 403

### Requirement: The server never fetches private, loopback or link-local addresses (REQ-ASET-022)

Every server-side request Launchpad makes to an address an author or administrator entered (live tiles, health pings,
external calendar and news feeds, the framability probe of the embedded page widget, services to discover) SHALL pass
one egress guard before the connection opens, in every mode of REQ-ASET-021. The guard SHALL resolve every address
(A and AAAA) of the host and SHALL refuse the request when any of them is private (RFC 1918, `fc00::/7`), loopback
(`127.0.0.0/8`, `::1`), link-local (`169.254.0.0/16`, `fe80::/10`), a cloud metadata address (`169.254.169.254`,
`fd00:ec2::254`), unspecified, multicast or reserved, or when the host is an IP literal in one of those ranges. The
guard SHALL connect to an address it checked, so a second lookup cannot answer differently (DNS rebinding); where the
HTTP client cannot pin the address, the guard SHALL resolve again after the response and discard it when the answers
differ. The client SHALL follow no redirect on its own; each hop SHALL pass the guard again, five hops at most. A
refused request SHALL be logged at info level with the host and the reason, without the full URL's query string, and
answered to the widget with the reason `blocked-private` (REQ-ASET-023). A deployment that must reach an intranet
address in Only this list mode SHALL set `allowed_sites_reach_private` through `occ config:app:set`; there is no
setting for it in the page, and it never applies in Allow all mode. The addresses an administrator entered under
Services to discover (REQ-TILE-044) are exempt from the address ranges: the administrator named them, so services on
the server itself (`http://localhost:3000`) stay reachable there. The exemption covers exactly the listed addresses,
fetched without redirects; every other server-side request stays guarded.

#### Scenario: Allow all does not reach the metadata service

- **GIVEN** the mode is Allow all
- **WHEN** an author configures a live tile on `http://169.254.169.254/latest/meta-data/`
- **THEN** the request is refused before a connection opens and the tile shows the blocked-private message

#### Scenario: A public name that resolves privately

- **GIVEN** the mode is Allow all and `inside.example.net` resolves to `203.0.113.10` and `10.0.0.5`
- **WHEN** a health ping on `https://inside.example.net/health` runs
- **THEN** it is refused, because one of the resolved addresses is private

#### Scenario: A redirect to a private address

- **GIVEN** the mode is Allow all and `https://feeds.example.net/ics` answers 302 to `http://127.0.0.1:8080/`
- **WHEN** the calendar widget fetches the feed
- **THEN** the redirect is not followed and the widget shows the blocked-private message

#### Scenario: Services to discover reach the server itself

- **GIVEN** the mode is Allow all and Services to discover lists Grafana at `http://localhost:3000`
- **WHEN** the Add tiles dialog asks which services answer
- **THEN** launchpad asks `http://localhost:3000`, and a live tile on the same address is still refused with blocked-private
@e2e exclude a browser test cannot see which addresses the Nextcloud server asked; pinned by tests/Unit/Service/FoundServicesServiceTest.php testAServiceThatAnswersIsFound and testAnAddressNotOnTheListIsNeverAsked

#### Scenario: A listed intranet host needs the escape hatch

- **GIVEN** the mode is Only this list, `kcc-api.intern` is on the list with Fetch and resolves to `10.20.4.8`
- **WHEN** a live tile on `https://kcc-api.intern/wachttijd` runs without `allowed_sites_reach_private`
- **THEN** it is refused with blocked-private
- **AND** with `allowed_sites_reach_private` set to `yes` the same tile fetches its value

### Requirement: A widget pointing at a blocked site says why (REQ-ASET-023)

When a widget's URL is refused by the mode, the list or the guard, the widget SHALL render, in place of its content,
one of three sentences in the reader's language, with the host, and a second line "An administrator changes this
under Security" (nl "Een beheerder past dit aan onder Beveiliging"): for `blocked-none` "Your organisation allows no
websites in widgets" (nl "Je organisatie staat geen websites toe in widgets"); for `blocked-list` "<host> is not on
the list of allowed websites for <purpose>" (nl "<host> staat niet op de lijst met toegestane websites voor
<doel>"); for `blocked-private` "<host> is a private or local address, which Launchpad never fetches" (nl "<host>
is een privé- of lokaal adres, dat Launchpad nooit ophaalt"). The sentence SHALL be shown at save time in the widget
form and at render time on the dashboard, SHALL carry an icon and text (never colour alone), and SHALL be the same
text in every widget that fetches or embeds: embedded page, image, live tile, health ping, calendar and news feeds.
The reason SHALL travel in the error payload of the refusing endpoint as `reason` with one of the three values.

#### Scenario: A blocked embed on the dashboard

- **GIVEN** the mode is Only this list and `status.example.net` is not on it
- **WHEN** Pieter opens a dashboard with an embedded page on `https://status.example.net/board`
- **THEN** the widget shows "status.example.net is not on the list of allowed websites for embedding" and the line
  about Security, and no frame is loaded

#### Scenario: The form says it before saving

- **GIVEN** the mode is Allow none
- **WHEN** an author enters `https://app.powerbi.com/view` in the embedded page form
- **THEN** the form shows "Your organisation allows no websites in widgets" and Save is refused with `reason`
  `blocked-none`

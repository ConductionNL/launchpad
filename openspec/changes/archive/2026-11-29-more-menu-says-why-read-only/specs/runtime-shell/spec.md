# Delta: runtime-shell

## ADDED Requirements

### Requirement: A dashboard the person cannot change says why in More (REQ-SHELL-021)

When a dashboard is open that the person cannot change (`canEdit` false, REQ-SHELL-002), the This dashboard group of
More (REQ-SHELL-013) MUST open, directly under its heading and before its actions, with one short notice that names
why (board `launchpad/LpMeerAlleenLezen`). The notice MUST be in the information style (light primary background,
information icon), MUST be a note (`role="note"`), not a menu item, and the arrow keys MUST NOT stop on it.

The notice MUST name the first reason that applies, in this order, with these texts (en / nl):

1. Screen view: "This dashboard is in screen view and can only be viewed." / "Dit dashboard staat in schermweergave
   en is alleen te bekijken."
2. Shared with view rights only (the share's `permissionLevel` is `view_only`): "This dashboard was shared with you
   to view." / "Dit dashboard is met je gedeeld om te bekijken."
3. A dashboard the administrator provides for everyone (source `default`): "Your administrator has pinned this
   dashboard." / "Je beheerder heeft dit dashboard vastgezet."
4. A group dashboard (source `group`): "This is a group dashboard. Only the group's managers can change it. Make a
   copy to create your own version." / "Dit is een groepsdashboard. Alleen de beheerders van de groep kunnen het
   aanpassen. Maak een kopie om je eigen versie te maken."

Below the notice This dashboard MUST list only the actions that do not change the dashboard: Copy link to this
dashboard, Duplicate as new dashboard (under its own rule: personal dashboards allowed and the quota not reached) and
Download. Edit, Add widget, Sharing, Set as default and Delete MUST be absent. Settings stays folded at the bottom of
the column as on every page.

A person who can change the dashboard MUST see no notice and the full list of REQ-SHELL-013. The reason MUST come from
what the page already holds (initial state and the active dashboard); opening More MUST NOT send a request for it.

**Why.** Ruben's review of 29 Nov 2026, launchpad item 28: actions disappeared without a word. Board
LpMeerAlleenLezen (design-system#1225) draws the notice and the reduced list.

#### Scenario: A group dashboard says why

- **GIVEN** Pieter, not an administrator, on the group dashboard Vandaag
- **WHEN** he opens More
- **THEN** directly under This dashboard MUST stand "This is a group dashboard. Only the group's managers can change
  it. Make a copy to create your own version."
- **AND** This dashboard MUST list Copy link to this dashboard, Duplicate as new dashboard and Download, in that
  order, and no Edit, Add widget, Sharing, Set as default or Delete

#### Scenario: A dashboard shared to view

- **GIVEN** Noor opens a dashboard Femke shared with her with view rights only
- **WHEN** she opens More
- **THEN** the notice MUST read "This dashboard was shared with you to view."

#### Scenario: The dashboard the administrator provides

- **GIVEN** Pieter on the dashboard the administrator provides for everyone
- **WHEN** he opens More
- **THEN** the notice MUST read "Your administrator has pinned this dashboard."

#### Scenario: The owner sees no notice

- **GIVEN** Femke on her own dashboard
- **WHEN** she opens More
- **THEN** no notice MUST be shown and This dashboard MUST list the full set of REQ-SHELL-013

#### Scenario: The arrow keys skip the notice

- **GIVEN** Pieter on the group dashboard with More open
- **WHEN** he moves down from the last Dashboards item with the arrow keys into This dashboard
- **THEN** focus MUST land on Copy link to this dashboard, not on the notice

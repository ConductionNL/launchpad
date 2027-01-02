## ADDED Requirements

### Requirement: REQ-REF-001 A dashboard link resolves to a reference card
Launchpad SHALL register its own reference provider, with no dependency on OpenRegister, that matches a link on this
instance to `/apps/launchpad/#dashboard/<uuid>` (optionally followed by `;widget=<id>`) and to
`/apps/launchpad/dashboards/<id>`, each with or without `/index.php`. For a dashboard the viewer may see, resolution
SHALL return a card with the dashboard's name as title, one line naming its owner ("Dashboard of <owner>") or group
("Group dashboard of <group>"), Launchpad's icon as image, the link as given as url, and rich object type
`launchpad-dashboard`. Resolving one link SHALL read the dashboard once and SHALL NOT load every visible dashboard.
Whether the viewer may see it SHALL follow the rules of `DashboardService::getVisibleToUser()`: portal-only users see
none, a draft or scheduled dashboard only its owner and administrators, and otherwise ownership, group reach and shares
as `PermissionService::resolveAccessLevel()` answers them.

#### Scenario: A Launchpad dashboard link shows a card
- GIVEN a dashboard "Incidents" shared with the user
- WHEN the user pastes `https://cloud.example.nl/apps/launchpad/#dashboard/<uuid>` in Talk
- THEN Talk shows a card titled "Incidents" with Launchpad's icon and a line naming the owner or group

@e2e tests/e2e/reference-card-paste.spec.ts (the link pasted in a Text document shows the card with the dashboard name; Talk renders the same reference)
@e2e tests/integration/launchpad-api-reference-cards.postman_collection.json (a reader the dashboard is shared with resolves it to a `launchpad-dashboard` reference)
@e2e exclude the owner or group line is asserted by tests/Unit/Reference/LaunchPadReferenceProviderTest.php testAVisibleDashboardResolvesToItsCard and testAGroupDashboardNamesItsGroup

#### Scenario: The manifest route resolves too
- GIVEN the same dashboard
- WHEN the user resolves `https://cloud.example.nl/apps/launchpad/dashboards/<uuid>` or the search link with `;widget=<id>`
- THEN the same card is returned

@e2e exclude asserted by tests/Unit/Reference/LaunchPadReferenceProviderTest.php testMatchesBothLinkForms and testAVisibleDashboardResolvesToItsCard

### Requirement: REQ-REF-002 A dashboard the viewer may not see gets the No access card
A matched link to a dashboard the viewer may not see, or to one that does not exist, SHALL resolve to a reference with
the translated title "No access", no description, no image, the link as given as url, and rich object type
`conduction-no-access` with the rich object `{"app": "launchpad"}`. The card for a hidden and for a missing dashboard
SHALL be identical.

#### Scenario: A Launchpad dashboard the user may not see
- GIVEN a dashboard shared only with the Finance group
- WHEN a user outside Finance resolves its link
- THEN the reference is the `conduction-no-access` card, the same as for a uuid that does not exist

@e2e tests/integration/launchpad-api-reference-cards.postman_collection.json (a user the dashboard is not shared with, and a uuid that does not exist, both get the identical `conduction-no-access` card)
@e2e exclude a dashboard hidden by the publication filters is asserted by tests/Unit/Reference/LaunchPadReferenceProviderTest.php testADashboardTheFiltersHideIsNoAccess

### Requirement: REQ-REF-003 Public pages resolve only public dashboards
Public resolution SHALL return the card only for a dashboard with an active public link (not revoked, not expired)
without a password, and then name no owner or group. Every other matched link SHALL get the "No access" card. The cache
key SHALL be the sharing token.

#### Scenario: A public dashboard
- GIVEN a dashboard with a public share
- WHEN an anonymous visitor of a public page resolves its link
- THEN the card is shown only if the dashboard is public, otherwise the "No access" card

@e2e exclude asserted by tests/Unit/Reference/LaunchPadReferenceProviderTest.php testPublicResolutionOnlyForPublicDashboards

### Requirement: REQ-REF-004 The Smart Picker offers Launchpad dashboards
The provider SHALL be discoverable as a "Launchpad" entry with Launchpad's icon, searching the `launchpad` unified
search provider, which lists only dashboards visible to the user and returns each dashboard's link.

#### Scenario: Picking a dashboard
- GIVEN the user opens the Smart Picker and chooses "Launchpad"
- WHEN they search "Incidents"
- THEN only dashboards visible to them are listed, and choosing one inserts its link

@e2e exclude asserted by tests/Unit/Reference/LaunchPadReferenceProviderTest.php testSmartPickerEntry; the search itself by tests/Unit/Search/LaunchPadSearchProviderTest.php

### Requirement: REQ-REF-005 Cards are cached per viewer and dropped on change
Cards SHALL be cached with the viewer's user id as key (the sharing token in public) under one prefix per dashboard
(`launchpad/dashboard/<uuid>`, and `launchpad/dashboard/<id>` for the numeric route). Saving a dashboard, deleting it,
changing its shares, and creating or revoking a public link SHALL drop every cached card of it.

#### Scenario: Renaming refreshes the card
- GIVEN a resolved dashboard card
- WHEN the dashboard is renamed
- THEN the next resolution shows the new title

@e2e exclude asserted by tests/Unit/Reference/ReferenceCacheInvalidationTest.php testRenamingDropsTheCards, testDeleteDropsTheCards, testAudienceChangeDropsTheCards and testPublicLinkChangesDropTheCards
